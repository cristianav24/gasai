<?php

namespace App\Jobs;

use App\Events\ConversationUpdated;
use App\Models\Message;
use App\Models\WhatsappAccount;
use App\Services\WhatsApp\WhatsAppGateway;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Descarga el archivo de un mensaje entrante de WhatsApp (imagen, audio, video,
 * documento o sticker) y lo guarda en el disco público para verlo en el panel.
 *
 * Deja los datos en raw_payload['local_media'] con el mismo formato que usan los
 * archivos enviados desde Conversaciones, así la vista los muestra igual.
 */
class DownloadWhatsAppMedia implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    /** Tipos de mensaje que traen archivo. */
    public const MEDIA_TYPES = ['image', 'video', 'audio', 'document', 'sticker'];

    public int $tries = 4;

    /** @var array<int, int> */
    public array $backoff = [10, 30, 90];

    public function __construct(public int $messageId) {}

    public function handle(WhatsAppGateway $gateway): void
    {
        $message = Message::withoutGlobalScopes()->find($this->messageId);
        $payload = $message?->raw_payload;

        if (! $message || ! is_array($payload) || isset($payload['local_media'])) {
            return; // No existe o ya se descargó.
        }

        $type = $payload['type'] ?? null;
        $node = is_string($type) ? ($payload[$type] ?? []) : [];
        $mediaId = $node['id'] ?? null;

        if (! in_array($type, self::MEDIA_TYPES, true) || blank($mediaId)) {
            return;
        }

        $account = WhatsappAccount::withoutGlobalScopes()->where('tenant_id', $message->tenant_id)->first();
        if (! $account) {
            return;
        }

        $result = $gateway->downloadMedia($account, (string) $mediaId);
        if (! ($result['ok'] ?? false)) {
            // Excepción → la cola reintenta con backoff.
            throw new RuntimeException('No se pudo descargar media ' . $mediaId . ': ' . ($result['error'] ?? ''));
        }

        $mime = strtolower(trim(explode(';', (string) ($result['mime'] ?? $node['mime_type'] ?? ''))[0])) ?: 'application/octet-stream';
        $original = (string) ($node['filename'] ?? '');
        $ext = $this->safeExtension(pathinfo($original, PATHINFO_EXTENSION) ?: $this->extensionFor($mime));
        $base = $original !== '' ? Str::slug(pathinfo($original, PATHINFO_FILENAME)) : $type;

        $path = 'whatsapp/in/' . $message->tenant_id . '/' . now()->format('Y/m') . '/'
            . Str::random(24) . '-' . ($base ?: 'archivo') . '.' . $ext;

        Storage::disk('public')->put($path, $result['contents'] ?? '');

        $payload['local_media'] = [
            'url' => Storage::disk('public')->url($path),
            'path' => $path,
            // Los stickers son imágenes webp: se muestran como imagen.
            'type' => $type === 'sticker' ? 'image' : $type,
            'mime' => $mime,
            'filename' => $original !== '' ? $original : basename($path),
            'caption' => blank($node['caption'] ?? null) ? null : $node['caption'],
        ];

        $message->forceFill(['raw_payload' => $payload])->save();

        ConversationUpdated::dispatch($message->tenant_id, $message->conversation_id);
    }

    public function failed(\Throwable $e): void
    {
        Log::warning('DownloadWhatsAppMedia falló definitivamente', [
            'message_id' => $this->messageId,
            'error' => $e->getMessage(),
        ]);
    }

    /**
     * El archivo queda bajo public/storage: un .php se ejecutaría y un .html/.svg
     * correría JS en nuestro dominio. Esas extensiones se guardan como .bin.
     */
    private function safeExtension(string $ext): string
    {
        $ext = strtolower(preg_replace('/[^A-Za-z0-9]/', '', $ext) ?? '');
        $peligrosas = ['php', 'php3', 'php4', 'php5', 'php7', 'php8', 'phtml', 'phar', 'pht',
            'html', 'htm', 'xhtml', 'shtml', 'svg', 'svgz', 'js', 'mjs', 'xml', 'htaccess', 'cgi', 'pl', 'py', 'sh'];

        return ($ext === '' || strlen($ext) > 8 || in_array($ext, $peligrosas, true)) ? 'bin' : $ext;
    }

    private function extensionFor(string $mime): string
    {
        return match ($mime) {
            'image/jpeg' => 'jpg',
            'image/png' => 'png',
            'image/webp' => 'webp',
            'image/gif' => 'gif',
            'video/mp4' => 'mp4',
            'video/3gpp' => '3gp',
            'audio/ogg' => 'ogg',
            'audio/mpeg' => 'mp3',
            'audio/mp4' => 'm4a',
            'audio/aac' => 'aac',
            'audio/amr' => 'amr',
            'application/pdf' => 'pdf',
            default => 'bin',
        };
    }
}
