<?php

namespace App\Services\WhatsApp;

use App\Models\WhatsappAccount;

/**
 * Interfaz de la conexión con WhatsApp. Todo el resto del sistema (webhook, job,
 * pantalla de conexión) depende de esto, no de la Cloud API directamente. Así,
 * cuando llegue el Embedded Signup de Meta, solo cambia la implementación.
 */
interface WhatsAppGateway
{
    /**
     * Envía un mensaje de texto libre a un número.
     *
     * @return array{ok: bool, wa_message_id?: string, error?: string}
     */
    public function sendText(WhatsappAccount $account, string $toPhone, string $text): array;

    /**
     * Envía un archivo (imagen, documento, audio o video) a un número. Sube el
     * archivo a Meta y luego manda el mensaje con el media id resultante.
     *
     * @param  string  $type  image|document|audio|video
     * @return array{ok: bool, wa_message_id?: string, media_id?: string, error?: string}
     */
    public function sendMedia(
        WhatsappAccount $account,
        string $toPhone,
        string $type,
        string $absolutePath,
        string $mime,
        string $filename,
        ?string $caption = null,
    ): array;

    /**
     * Plantillas APROBADAS de la WABA que se pueden mandar desde el panel (solo
     * con variables en el cuerpo; las de cabecera multimedia o botones con URL
     * variable se omiten).
     *
     * @return array{ok: bool, templates?: list<array{name: string, language: string, category: string, body: string, params: list<string>}>, error?: string}
     */
    public function listTemplates(WhatsappAccount $account): array;

    /**
     * Envía una plantilla aprobada. Es la única forma de escribirle a alguien que
     * no nos escribió en las últimas 24 h (o nunca).
     *
     * @param  array<string, string>  $params  nombre de variable ("1", "2" o "nombre") => valor
     * @return array{ok: bool, wa_message_id?: string, error?: string}
     */
    public function sendTemplate(WhatsappAccount $account, string $recipient, string $name, string $language, array $params = []): array;

    /**
     * Descarga un archivo recibido (imagen, audio, video, documento, sticker) a
     * partir de su media id. Meta solo lo conserva ~30 días y la URL de descarga
     * caduca en minutos, por eso hay que bajarlo apenas llega.
     *
     * @return array{ok: bool, contents?: string, mime?: string, error?: string}
     */
    public function downloadMedia(WhatsappAccount $account, string $mediaId): array;

    /**
     * Verifica que las credenciales de la cuenta funcionan (para el botón "probar conexión").
     *
     * @return array{ok: bool, error?: string}
     */
    public function verifyCredentials(WhatsappAccount $account): array;
}
