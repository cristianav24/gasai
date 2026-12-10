<?php

namespace Tests\Feature;

use App\Jobs\DownloadWhatsAppMedia;
use App\Models\Message;
use App\Models\Tenant;
use App\Models\WhatsappAccount;
use App\Services\WhatsApp\WhatsAppGateway;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Tests\Support\FakeWhatsAppGateway;
use Tests\TestCase;

class DownloadWhatsAppMediaTest extends TestCase
{
    use RefreshDatabase;

    private FakeWhatsAppGateway $gateway;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('public');
        $this->gateway = new FakeWhatsAppGateway;
        $this->app->instance(WhatsAppGateway::class, $this->gateway);
    }

    private function tenant(): Tenant
    {
        $tenant = Tenant::create(['name' => 'H2O', 'slug' => 'h2o-media', 'rubro' => 'agua']);
        WhatsappAccount::withoutGlobalScopes()->create([
            'tenant_id' => $tenant->id,
            'phone_number_id' => 'PHONE_M',
            'access_token' => 'token-x',
            'status' => 'connected',
        ]);

        return $tenant;
    }

    /** @param array<string, mixed> $message */
    private function webhook(array $message): void
    {
        $this->postJson('/webhooks/whatsapp', [
            'object' => 'whatsapp_business_account',
            'entry' => [['changes' => [['field' => 'messages', 'value' => [
                'metadata' => ['phone_number_id' => 'PHONE_M'],
                'contacts' => [['profile' => ['name' => 'Ana'], 'wa_id' => '51911111111']],
                'messages' => [array_merge(['from' => '51911111111'], $message)],
            ]]]]],
        ])->assertOk();
    }

    public function test_un_audio_entrante_encola_la_descarga(): void
    {
        Queue::fake();
        $this->tenant();

        $this->webhook(['id' => 'wamid.a1', 'type' => 'audio', 'audio' => ['id' => 'MEDIA_A1', 'mime_type' => 'audio/ogg; codecs=opus']]);

        Queue::assertPushed(DownloadWhatsAppMedia::class);
    }

    public function test_un_texto_no_encola_descarga(): void
    {
        Queue::fake();
        $this->tenant();

        $this->webhook(['id' => 'wamid.t1', 'type' => 'text', 'text' => ['body' => 'hola']]);

        Queue::assertNotPushed(DownloadWhatsAppMedia::class);
    }

    public function test_la_descarga_guarda_el_archivo_y_lo_deja_listo_para_el_panel(): void
    {
        Queue::fake();
        $this->tenant();
        $this->gateway->mediaResponse = ['ok' => true, 'contents' => 'OGG-BYTES', 'mime' => 'audio/ogg; codecs=opus'];

        $this->webhook(['id' => 'wamid.a2', 'type' => 'audio', 'audio' => ['id' => 'MEDIA_A2']]);
        $msg = Message::withoutGlobalScopes()->firstWhere('wa_message_id', 'wamid.a2');

        (new DownloadWhatsAppMedia($msg->id))->handle($this->gateway);

        $media = $msg->fresh()->raw_payload['local_media'];
        $this->assertSame(['MEDIA_A2'], $this->gateway->downloaded);
        $this->assertSame('audio', $media['type']);
        $this->assertSame('audio/ogg', $media['mime']);
        $this->assertStringEndsWith('.ogg', $media['path']);
        Storage::disk('public')->assertExists($media['path']);
        $this->assertSame('OGG-BYTES', Storage::disk('public')->get($media['path']));

        // Idempotente: una segunda corrida no vuelve a descargar.
        (new DownloadWhatsAppMedia($msg->id))->handle($this->gateway);
        $this->assertCount(1, $this->gateway->downloaded);
    }

    public function test_un_documento_conserva_nombre_y_caption_y_bloquea_extensiones_peligrosas(): void
    {
        Queue::fake();
        $this->tenant();
        $this->gateway->mediaResponse = ['ok' => true, 'contents' => '<?php echo 1;', 'mime' => 'application/x-php'];

        $this->webhook(['id' => 'wamid.d1', 'type' => 'document', 'document' => [
            'id' => 'MEDIA_D1', 'filename' => 'shell.php', 'caption' => 'mira esto',
        ]]);
        $msg = Message::withoutGlobalScopes()->firstWhere('wa_message_id', 'wamid.d1');

        (new DownloadWhatsAppMedia($msg->id))->handle($this->gateway);

        $media = $msg->fresh()->raw_payload['local_media'];
        $this->assertSame('document', $media['type']);
        $this->assertSame('shell.php', $media['filename']);
        $this->assertSame('mira esto', $media['caption']);
        $this->assertStringEndsWith('.bin', $media['path']);
    }

    public function test_un_sticker_se_muestra_como_imagen(): void
    {
        Queue::fake();
        $this->tenant();
        $this->gateway->mediaResponse = ['ok' => true, 'contents' => 'WEBP', 'mime' => 'image/webp'];

        $this->webhook(['id' => 'wamid.s1', 'type' => 'sticker', 'sticker' => ['id' => 'MEDIA_S1']]);
        $msg = Message::withoutGlobalScopes()->firstWhere('wa_message_id', 'wamid.s1');

        (new DownloadWhatsAppMedia($msg->id))->handle($this->gateway);

        $this->assertSame('image', $msg->fresh()->raw_payload['local_media']['type']);
    }

    public function test_si_meta_falla_lanza_para_que_la_cola_reintente(): void
    {
        Queue::fake();
        $this->tenant();
        $this->gateway->mediaResponse = ['ok' => false, 'error' => '404'];

        $this->webhook(['id' => 'wamid.f1', 'type' => 'image', 'image' => ['id' => 'MEDIA_F1']]);
        $msg = Message::withoutGlobalScopes()->firstWhere('wa_message_id', 'wamid.f1');

        $this->expectException(\RuntimeException::class);
        (new DownloadWhatsAppMedia($msg->id))->handle($this->gateway);
    }
}
