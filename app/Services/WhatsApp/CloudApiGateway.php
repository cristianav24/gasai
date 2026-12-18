<?php

namespace App\Services\WhatsApp;

use App\Models\WhatsappAccount;
use Illuminate\Http\Client\Factory as HttpFactory;
use Throwable;

/**
 * Implementación real contra la WhatsApp Cloud API de Meta (graph.facebook.com).
 */
class CloudApiGateway implements WhatsAppGateway
{
    public function __construct(
        private HttpFactory $http,
        private string $graphUrl,
        private string $graphVersion,
    ) {}

    public function sendText(WhatsappAccount $account, string $recipient, string $text): array
    {
        try {
            $payload = [
                'messaging_product' => 'whatsapp',
                'recipient_type' => 'individual',
                'type' => 'text',
                'text' => ['body' => $text],
            ];

            // WhatsApp usernames: si el cliente oculta su número, el destinatario
            // es un BSUID (ej. "PE.123...") y va en el campo 'recipient', no en 'to'
            // (que espera un teléfono +51...). Chatwoot y otros hacen lo mismo.
            if ($this->isPhoneNumber($recipient)) {
                $payload['to'] = $recipient;
            } else {
                $payload['recipient'] = $recipient;
            }

            $response = $this->http
                ->baseUrl($this->endpoint($account->phone_number_id))
                ->withToken($account->access_token)
                ->acceptJson()
                ->post('/messages', $payload);

            if ($response->failed()) {
                return ['ok' => false, 'error' => "Meta respondió {$response->status()}: " . $response->body()];
            }

            return [
                'ok' => true,
                'wa_message_id' => $response->json('messages.0.id'),
            ];
        } catch (Throwable $e) {
            report($e);

            return ['ok' => false, 'error' => $e->getMessage()];
        }
    }

    public function sendMedia(
        WhatsappAccount $account,
        string $recipient,
        string $type,
        string $absolutePath,
        string $mime,
        string $filename,
        ?string $caption = null,
    ): array {
        try {
            // Paso 1: subir el archivo a Meta -> devuelve un media id reutilizable.
            $upload = $this->http
                ->baseUrl($this->endpoint($account->phone_number_id))
                ->withToken($account->access_token)
                ->acceptJson()
                ->attach('file', fopen($absolutePath, 'r'), $filename, ['Content-Type' => $mime])
                ->post('/media', ['messaging_product' => 'whatsapp', 'type' => $mime]);

            if ($upload->failed()) {
                return ['ok' => false, 'error' => "Meta (subida) respondió {$upload->status()}: " . $upload->body()];
            }

            $mediaId = $upload->json('id');
            if (! $mediaId) {
                return ['ok' => false, 'error' => 'Meta no devolvió un media id.'];
            }

            // Paso 2: enviar el mensaje con ese media id.
            $node = ['id' => $mediaId];
            if ($type === 'document') {
                $node['filename'] = $filename;
            }
            if (filled($caption) && in_array($type, ['image', 'video', 'document'], true)) {
                $node['caption'] = $caption;
            }

            $payload = [
                'messaging_product' => 'whatsapp',
                'recipient_type' => 'individual',
                'type' => $type,
                $type => $node,
            ];
            if ($this->isPhoneNumber($recipient)) {
                $payload['to'] = $recipient;
            } else {
                $payload['recipient'] = $recipient;
            }

            $response = $this->http
                ->baseUrl($this->endpoint($account->phone_number_id))
                ->withToken($account->access_token)
                ->acceptJson()
                ->post('/messages', $payload);

            if ($response->failed()) {
                return ['ok' => false, 'error' => "Meta respondió {$response->status()}: " . $response->body()];
            }

            return [
                'ok' => true,
                'media_id' => $mediaId,
                'wa_message_id' => $response->json('messages.0.id'),
            ];
        } catch (Throwable $e) {
            report($e);

            return ['ok' => false, 'error' => $e->getMessage()];
        }
    }

    public function listTemplates(WhatsappAccount $account): array
    {
        if (blank($account->waba_id)) {
            return ['ok' => false, 'error' => 'La cuenta de WhatsApp no tiene WABA ID configurado.'];
        }

        try {
            $response = $this->http
                ->baseUrl("{$this->graphUrl}/{$this->graphVersion}")
                ->withToken($account->access_token)
                ->acceptJson()
                ->get("/{$account->waba_id}/message_templates", [
                    'fields' => 'name,status,category,language,components',
                    'status' => 'APPROVED',
                    'limit' => 100,
                ]);

            if ($response->failed()) {
                return ['ok' => false, 'error' => "Meta respondió {$response->status()}: " . $response->body()];
            }

            $templates = [];
            foreach ($response->json('data') ?? [] as $t) {
                if (($t['status'] ?? '') !== 'APPROVED') {
                    continue;
                }
                $components = collect($t['components'] ?? []);
                $header = $components->firstWhere('type', 'HEADER');
                $buttons = $components->firstWhere('type', 'BUTTONS');

                // Solo soportamos variables en el cuerpo.
                $headerConVariables = $header && (($header['format'] ?? 'TEXT') !== 'TEXT' || str_contains($header['text'] ?? '', '{{'));
                $botonConVariables = $buttons && str_contains(json_encode($buttons['buttons'] ?? []), '{{');
                if ($headerConVariables || $botonConVariables) {
                    continue;
                }

                $body = (string) ($components->firstWhere('type', 'BODY')['text'] ?? '');
                preg_match_all('/\{\{\s*(\w+)\s*\}\}/', $body, $m);

                $templates[] = [
                    'name' => (string) $t['name'],
                    'language' => (string) $t['language'],
                    'category' => (string) ($t['category'] ?? ''),
                    'body' => $body,
                    'params' => array_values(array_unique($m[1])),
                ];
            }

            return ['ok' => true, 'templates' => $templates];
        } catch (Throwable $e) {
            report($e);

            return ['ok' => false, 'error' => $e->getMessage()];
        }
    }

    public function sendTemplate(WhatsappAccount $account, string $recipient, string $name, string $language, array $params = []): array
    {
        try {
            $template = ['name' => $name, 'language' => ['code' => $language]];

            if ($params !== []) {
                $parameters = [];
                foreach ($params as $key => $value) {
                    $p = ['type' => 'text', 'text' => (string) $value];
                    // Variables con nombre ({{nombre}}) llevan parameter_name;
                    // las numeradas ({{1}}) van por orden.
                    if (! ctype_digit((string) $key)) {
                        $p['parameter_name'] = (string) $key;
                    }
                    $parameters[] = $p;
                }
                $template['components'] = [['type' => 'body', 'parameters' => $parameters]];
            }

            $payload = [
                'messaging_product' => 'whatsapp',
                'recipient_type' => 'individual',
                'type' => 'template',
                'template' => $template,
            ];
            if ($this->isPhoneNumber($recipient)) {
                $payload['to'] = $recipient;
            } else {
                $payload['recipient'] = $recipient;
            }

            $response = $this->http
                ->baseUrl($this->endpoint($account->phone_number_id))
                ->withToken($account->access_token)
                ->acceptJson()
                ->post('/messages', $payload);

            if ($response->failed()) {
                return ['ok' => false, 'error' => "Meta respondió {$response->status()}: " . ($response->json('error.error_data.details') ?: $response->json('error.message') ?: $response->body())];
            }

            return ['ok' => true, 'wa_message_id' => $response->json('messages.0.id')];
        } catch (Throwable $e) {
            report($e);

            return ['ok' => false, 'error' => $e->getMessage()];
        }
    }

    public function downloadMedia(WhatsappAccount $account, string $mediaId): array
    {
        try {
            // Paso 1: pedir la URL temporal del archivo.
            $meta = $this->http
                ->baseUrl("{$this->graphUrl}/{$this->graphVersion}")
                ->withToken($account->access_token)
                ->acceptJson()
                ->get('/' . $mediaId);

            if ($meta->failed() || ! $meta->json('url')) {
                return ['ok' => false, 'error' => "Meta (media) respondió {$meta->status()}: " . $meta->body()];
            }

            // Paso 2: bajar el binario (la URL también exige el token).
            $file = $this->http
                ->withToken($account->access_token)
                ->timeout(60)
                ->get($meta->json('url'));

            if ($file->failed()) {
                return ['ok' => false, 'error' => "Meta (descarga) respondió {$file->status()}"];
            }

            return [
                'ok' => true,
                'contents' => $file->body(),
                'mime' => (string) ($meta->json('mime_type') ?: $file->header('Content-Type') ?: 'application/octet-stream'),
            ];
        } catch (Throwable $e) {
            report($e);

            return ['ok' => false, 'error' => $e->getMessage()];
        }
    }

    public function verifyCredentials(WhatsappAccount $account): array
    {
        try {
            // Consulta simple del número: si las credenciales sirven, responde 200.
            $response = $this->http
                ->baseUrl("{$this->graphUrl}/{$this->graphVersion}")
                ->withToken($account->access_token)
                ->acceptJson()
                ->get("/{$account->phone_number_id}");

            if ($response->failed()) {
                return ['ok' => false, 'error' => "Meta respondió {$response->status()}: " . $response->body()];
            }

            return ['ok' => true];
        } catch (Throwable $e) {
            report($e);

            return ['ok' => false, 'error' => $e->getMessage()];
        }
    }

    private function endpoint(string $phoneNumberId): string
    {
        return "{$this->graphUrl}/{$this->graphVersion}/{$phoneNumberId}";
    }

    /**
     * ¿El destinatario es un número de teléfono (E.164) y no un BSUID?
     * Teléfono: opcional "+" seguido solo de dígitos. BSUID: "PAIS.alfanumérico".
     */
    private function isPhoneNumber(string $recipient): bool
    {
        return (bool) preg_match('/^\+?\d{6,15}$/', $recipient);
    }
}
