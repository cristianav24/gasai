<?php

namespace Tests\Feature;

use App\Filament\Pages\Conversaciones;
use App\Models\Conversation;
use App\Models\Message;
use App\Models\Tenant;
use App\Models\User;
use App\Models\WhatsappAccount;
use App\Services\WhatsApp\WhatsAppGateway;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\Support\FakeWhatsAppGateway;
use Tests\TestCase;

class ConversacionesTest extends TestCase
{
    use RefreshDatabase;

    private Tenant $tenant;
    private User $operator;
    private FakeWhatsAppGateway $gateway;

    protected function setUp(): void
    {
        parent::setUp();

        $this->tenant = Tenant::create(['name' => 'H2O', 'slug' => 'h2o', 'rubro' => 'agua']);
        $this->operator = User::factory()->create();
        $this->tenant->users()->attach($this->operator->id, ['role' => 'operator']);
        $this->actingAs($this->operator);
        Filament::setTenant($this->tenant, isQuiet: true);

        $this->gateway = new FakeWhatsAppGateway;
        $this->app->instance(WhatsAppGateway::class, $this->gateway);
    }

    private function conversation(string $channel = 'whatsapp', bool $recentInbound = true): Conversation
    {
        return Conversation::create([
            'tenant_id' => $this->tenant->id,
            'phone' => '+51987654321',
            'channel' => $channel,
            'status' => 'bot',
            'last_inbound_at' => $recentInbound ? now() : now()->subHours(30),
            'last_activity_at' => now(),
        ]);
    }

    public function test_tomar_control_pasa_a_humano_y_asigna_al_operador(): void
    {
        $c = $this->conversation();

        Livewire::test(Conversaciones::class)
            ->call('select', $c->id)
            ->call('takeControl');

        $c->refresh();
        $this->assertSame('humano', $c->status);
        $this->assertSame($this->operator->id, $c->assigned_user_id);
    }

    public function test_devolver_al_agente_restaura_el_modo_bot(): void
    {
        $c = $this->conversation();
        $c->update(['status' => 'humano', 'assigned_user_id' => $this->operator->id]);

        Livewire::test(Conversaciones::class)
            ->call('select', $c->id)
            ->call('returnToBot');

        $c->refresh();
        $this->assertSame('bot', $c->status);
        $this->assertNull($c->assigned_user_id);
    }

    public function test_el_operador_envia_un_mensaje_y_se_manda_por_whatsapp(): void
    {
        WhatsappAccount::withoutGlobalScopes()->create([
            'tenant_id' => $this->tenant->id,
            'phone_number_id' => 'PHONE_1',
            'access_token' => 'token',
            'status' => 'connected',
        ]);

        $c = $this->conversation();
        $c->update(['status' => 'humano', 'assigned_user_id' => $this->operator->id]);

        Livewire::test(Conversaciones::class)
            ->call('select', $c->id)
            ->set('draft', 'Hola, te atiendo yo directamente.')
            ->call('sendMessage');

        // Se registró como saliente (assistant) y se envió por el gateway.
        $this->assertDatabaseHas('messages', [
            'conversation_id' => $c->id,
            'role' => 'assistant',
            'content' => 'Hola, te atiendo yo directamente.',
        ]);
        $this->assertCount(1, $this->gateway->sent);
        $this->assertSame('+51987654321', $this->gateway->sent[0]['to']);
    }

    public function test_fuera_de_ventana_registra_pero_no_envia(): void
    {
        WhatsappAccount::withoutGlobalScopes()->create([
            'tenant_id' => $this->tenant->id,
            'phone_number_id' => 'PHONE_1', 'access_token' => 'token', 'status' => 'connected',
        ]);

        $c = $this->conversation(recentInbound: false); // último entrante hace 30h
        $c->update(['status' => 'humano', 'assigned_user_id' => $this->operator->id]);

        Livewire::test(Conversaciones::class)
            ->call('select', $c->id)
            ->set('draft', 'Mensaje tardío')
            ->call('sendMessage');

        $this->assertDatabaseHas('messages', ['conversation_id' => $c->id, 'content' => 'Mensaje tardío']);
        $this->assertCount(0, $this->gateway->sent); // no se envió
    }

    public function test_el_operador_envia_un_archivo_por_whatsapp(): void
    {
        Storage::fake('public');
        WhatsappAccount::withoutGlobalScopes()->create([
            'tenant_id' => $this->tenant->id,
            'phone_number_id' => 'PHONE_1', 'access_token' => 'token', 'status' => 'connected',
        ]);

        $c = $this->conversation();
        $c->update(['status' => 'humano', 'assigned_user_id' => $this->operator->id]);

        Livewire::test(Conversaciones::class)
            ->call('select', $c->id)
            ->set('attachment', UploadedFile::fake()->image('comprobante.jpg'))
            ->set('draft', 'Aquí tu comprobante')
            ->call('sendFile');

        // Se registró como saliente con la media local y su descripción.
        $msg = Message::where('conversation_id', $c->id)->where('role', 'assistant')->latest('id')->first();
        $this->assertNotNull($msg);
        $this->assertSame('image', $msg->raw_payload['local_media']['type']);
        $this->assertSame('Aquí tu comprobante', $msg->raw_payload['local_media']['caption']);

        // Se envió por el gateway como media (no como texto).
        $this->assertCount(1, $this->gateway->sentMedia);
        $this->assertSame('image', $this->gateway->sentMedia[0]['type']);
        $this->assertSame('+51987654321', $this->gateway->sentMedia[0]['to']);
    }

    public function test_toggle_oculta_y_restaura_el_panel_de_datos(): void
    {
        Livewire::test(Conversaciones::class)
            ->assertSet('detailsCollapsed', false)
            ->call('toggleDetails')
            ->assertSet('detailsCollapsed', true)
            ->call('toggleDetails')
            ->assertSet('detailsCollapsed', false);
    }

    public function test_toggle_minimiza_y_restaura_la_lista(): void
    {
        Livewire::test(Conversaciones::class)
            ->assertSet('listCollapsed', false)
            ->call('toggleList')
            ->assertSet('listCollapsed', true)
            ->call('toggleList')
            ->assertSet('listCollapsed', false);
    }

    public function test_eliminar_conversacion_la_oculta_de_la_bandeja(): void
    {
        $c = $this->conversation();

        $comp = Livewire::test(Conversaciones::class);
        $this->assertTrue($comp->instance()->conversations()->contains('id', $c->id));

        $comp->call('deleteConversation', $c->id)
            ->assertSet('selectedId', null);

        $this->assertSoftDeleted('conversations', ['id' => $c->id]);
        $this->assertFalse(
            Livewire::test(Conversaciones::class)->instance()->conversations()->contains('id', $c->id)
        );
    }

    public function test_el_hilo_carga_por_tandas_y_loadmore_trae_los_antiguos(): void
    {
        $c = $this->conversation();
        // 90 mensajes: más que una tanda (40), para probar la paginación.
        for ($i = 1; $i <= 90; $i++) {
            Message::create([
                'tenant_id' => $this->tenant->id,
                'conversation_id' => $c->id,
                'role' => $i % 2 ? 'user' : 'assistant',
                'content' => "msg {$i}",
            ]);
        }

        $comp = Livewire::test(Conversaciones::class)->call('select', $c->id);
        $inst = $comp->instance();

        // Primera tanda: solo los últimos 40, y en orden cronológico.
        $this->assertCount(40, $inst->thread());
        $this->assertTrue($inst->hasMoreMessages());
        $this->assertSame('msg 51', $inst->thread()->first()->content);
        $this->assertSame('msg 90', $inst->thread()->last()->content);

        // loadMore trae 40 más; ya solo quedan hasta el 90 desde el 11.
        $comp->call('loadMore');
        $inst = $comp->instance();
        $this->assertCount(80, $inst->thread());
        $this->assertTrue($inst->hasMoreMessages());

        // Otra tanda cubre los 90; ya no quedan anteriores.
        $comp->call('loadMore');
        $inst = $comp->instance();
        $this->assertCount(90, $inst->thread());
        $this->assertFalse($inst->hasMoreMessages());
        $this->assertSame('msg 1', $inst->thread()->first()->content);
    }

    public function test_seleccionar_otra_conversacion_reinicia_la_paginacion(): void
    {
        $c1 = $this->conversation();
        for ($i = 1; $i <= 60; $i++) {
            Message::create(['tenant_id' => $this->tenant->id, 'conversation_id' => $c1->id, 'role' => 'user', 'content' => "a{$i}"]);
        }

        $comp = Livewire::test(Conversaciones::class)->call('select', $c1->id)->call('loadMore');
        $this->assertSame(80, $comp->get('threadLimit'));

        $comp->call('select', $c1->id); // reabrir vuelve a la primera tanda
        $this->assertSame(40, $comp->get('threadLimit'));
    }

    public function test_la_bandeja_solo_muestra_conversaciones_del_tenant(): void
    {
        $mia = $this->conversation();

        $otro = Tenant::create(['name' => 'Otro', 'slug' => 'otro', 'rubro' => 'gas']);
        Conversation::withoutGlobalScopes()->create([
            'tenant_id' => $otro->id, 'phone' => '+51900000000', 'channel' => 'whatsapp', 'status' => 'bot',
        ]);

        $ids = Livewire::test(Conversaciones::class)->instance()->conversations()->pluck('id');
        $this->assertTrue($ids->contains($mia->id));
        $this->assertSame(1, $ids->count());
    }

    private function muchas(int $n): void
    {
        for ($i = 1; $i <= $n; $i++) {
            Conversation::create([
                'tenant_id' => $this->tenant->id,
                'wa_user_id' => "5190000{$i}",
                'phone' => '+5190000' . str_pad((string) $i, 4, '0', STR_PAD_LEFT),
                'contact_name' => "Cliente {$i}",
                'channel' => 'whatsapp',
                'status' => 'bot',
                'last_activity_at' => now()->subMinutes($i),
            ]);
        }
    }

    public function test_la_lista_carga_por_tandas_con_scroll(): void
    {
        $this->muchas(70);

        $lw = Livewire::test(Conversaciones::class);
        $this->assertCount(30, $lw->instance()->conversations());
        $this->assertTrue($lw->instance()->hasMoreConversations());

        $lw->call('loadMoreConversations')->call('loadMoreConversations');
        $this->assertCount(70, $lw->instance()->conversations());
        $this->assertFalse($lw->instance()->hasMoreConversations());
    }

    public function test_el_buscador_encuentra_conversaciones_fuera_de_la_primera_tanda(): void
    {
        $this->muchas(70);

        // "Cliente 65" es de las más antiguas: no está en las primeras 30.
        $porNombre = Livewire::test(Conversaciones::class)->set('search', 'cliente 65')
            ->instance()->conversations();
        $this->assertSame(['Cliente 65'], $porNombre->pluck('contact_name')->all());

        // Por teléfono (+51900000065), escrito con espacios y prefijo.
        $porTelefono = Livewire::test(Conversaciones::class)->set('search', '+51 900 000 065')
            ->instance()->conversations();
        $this->assertSame(['Cliente 65'], $porTelefono->pluck('contact_name')->all());

        $nada = Livewire::test(Conversaciones::class)->set('search', 'zzz-no-existe')
            ->instance()->conversations();
        $this->assertCount(0, $nada);
    }

    private function cuentaWhatsapp(): void
    {
        WhatsappAccount::withoutGlobalScopes()->create([
            'tenant_id' => $this->tenant->id, 'phone_number_id' => 'PN_NEW', 'waba_id' => 'WABA_1',
            'access_token' => 't', 'status' => 'connected',
        ]);
    }

    public function test_nuevo_chat_envia_plantilla_y_crea_la_conversacion(): void
    {
        $this->cuentaWhatsapp();

        Livewire::test(Conversaciones::class)
            ->callAction('nuevoChat', ['phone' => '912 345 678', 'template' => 'contacto_cliente|es', 'p0' => 'Rosa'])
            ->assertHasNoActionErrors();

        $this->assertSame([['to' => '+51912345678', 'name' => 'contacto_cliente', 'language' => 'es', 'params' => ['1' => 'Rosa']]],
            $this->gateway->sentTemplates);

        $c = Conversation::firstWhere('phone', '+51912345678');
        $this->assertNotNull($c);
        $this->assertSame('humano', $c->status);
        $this->assertSame('Hola Rosa, te escribimos de H2O Wanka.', $c->messages()->first()->content);
    }

    public function test_nuevo_chat_reutiliza_la_conversacion_existente(): void
    {
        $this->cuentaWhatsapp();
        $c = $this->conversation(recentInbound: false); // +51987654321

        Livewire::test(Conversaciones::class)
            ->callAction('nuevoChat', ['phone' => '+51 987 654 321', 'template' => 'contacto_cliente|es', 'p0' => 'Ana']);

        $this->assertSame(1, Conversation::count());
        $this->assertSame(1, $c->messages()->count());
    }

    public function test_si_meta_rechaza_la_plantilla_no_crea_nada(): void
    {
        $this->cuentaWhatsapp();
        $this->gateway->templateOk = false;

        Livewire::test(Conversaciones::class)
            ->callAction('nuevoChat', ['phone' => '912345678', 'template' => 'contacto_cliente|es', 'p0' => 'X']);

        $this->assertSame(0, Conversation::count());
    }

    public function test_la_respuesta_del_cliente_con_bsuid_cae_en_el_chat_iniciado_por_numero(): void
    {
        $this->cuentaWhatsapp();
        Livewire::test(Conversaciones::class)
            ->callAction('nuevoChat', ['phone' => '912345678', 'template' => 'contacto_cliente|es', 'p0' => 'Rosa']);

        // El cliente responde: Meta manda su BSUID en user_id.
        app(\App\Services\WhatsApp\WhatsAppInboundService::class)->handlePayload(['entry' => [['changes' => [['value' => [
            'metadata' => ['phone_number_id' => 'PN_NEW'],
            'contacts' => [['profile' => ['name' => 'Rosa'], 'wa_id' => '51912345678', 'user_id' => 'PE.ABC123']],
            'messages' => [['from' => '51912345678', 'user_id' => 'PE.ABC123', 'id' => 'wamid.r1', 'type' => 'text', 'text' => ['body' => 'Hola, sí']]],
        ]]]]]]);

        $this->assertSame(1, Conversation::count());
        $c = Conversation::first();
        $this->assertSame('PE.ABC123', $c->wa_user_id);
        $this->assertTrue($c->within24hWindow());
        $this->assertSame(2, $c->messages()->count());
    }

    public function test_normaliza_numeros_peruanos(): void
    {
        $this->assertSame('+51912345678', Conversaciones::normalizePhone('912 345 678'));
        $this->assertSame('+51912345678', Conversaciones::normalizePhone('+51 912-345-678'));
        $this->assertNull(Conversaciones::normalizePhone('123'));
    }
}
