<?php

namespace Tests\Support;

use App\Models\WhatsappAccount;
use App\Services\WhatsApp\WhatsAppGateway;

/**
 * Gateway de WhatsApp falso para tests: no llama a Meta; registra los envíos.
 */
class FakeWhatsAppGateway implements WhatsAppGateway
{
    /** @var array<int, array{to: string, text: string}> */
    public array $sent = [];

    /** @var array<int, array{to: string, type: string, filename: string, caption: ?string}> */
    public array $sentMedia = [];

    public bool $credentialsValid = true;

    public function sendText(WhatsappAccount $account, string $toPhone, string $text): array
    {
        $this->sent[] = ['to' => $toPhone, 'text' => $text];

        return ['ok' => true, 'wa_message_id' => 'wamid.fake' . count($this->sent)];
    }

    public function sendMedia(
        WhatsappAccount $account,
        string $toPhone,
        string $type,
        string $absolutePath,
        string $mime,
        string $filename,
        ?string $caption = null,
    ): array {
        $this->sentMedia[] = ['to' => $toPhone, 'type' => $type, 'filename' => $filename, 'caption' => $caption];

        return ['ok' => true, 'media_id' => 'media.fake' . count($this->sentMedia), 'wa_message_id' => 'wamid.media' . count($this->sentMedia)];
    }

    /** @var list<array{name: string, language: string, category: string, body: string, params: list<string>}> */
    public array $templates = [[
        'name' => 'contacto_cliente', 'language' => 'es', 'category' => 'UTILITY',
        'body' => 'Hola {{1}}, te escribimos de H2O Wanka.', 'params' => ['1'],
    ]];

    /** @var array<int, array{to: string, name: string, language: string, params: array<string, string>}> */
    public array $sentTemplates = [];

    public bool $templateOk = true;

    public function listTemplates(WhatsappAccount $account): array
    {
        return ['ok' => true, 'templates' => $this->templates];
    }

    public function sendTemplate(WhatsappAccount $account, string $recipient, string $name, string $language, array $params = []): array
    {
        if (! $this->templateOk) {
            return ['ok' => false, 'error' => 'Plantilla rechazada (fake).'];
        }
        $this->sentTemplates[] = ['to' => $recipient, 'name' => $name, 'language' => $language, 'params' => $params];

        return ['ok' => true, 'wa_message_id' => 'wamid.tpl' . count($this->sentTemplates)];
    }

    /** @var array<int, string> media ids pedidos */
    public array $downloaded = [];

    /** Respuesta de downloadMedia (se puede cambiar en el test). */
    public array $mediaResponse = ['ok' => true, 'contents' => 'FAKE-BYTES', 'mime' => 'image/jpeg'];

    public function downloadMedia(WhatsappAccount $account, string $mediaId): array
    {
        $this->downloaded[] = $mediaId;

        return $this->mediaResponse;
    }

    public function verifyCredentials(WhatsappAccount $account): array
    {
        return $this->credentialsValid
            ? ['ok' => true]
            : ['ok' => false, 'error' => 'Credenciales inválidas (fake).'];
    }
}
