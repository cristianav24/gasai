<?php

namespace App\Filament\Pages;

use App\Models\Conversation;
use App\Models\Message;
use App\Models\WhatsappAccount;
use App\Services\WhatsApp\WhatsAppGateway;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Facades\Filament;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Text;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Livewire\WithFileUploads;

/**
 * Bandeja de handoff: el operador ve las conversaciones, toma el control de un
 * hilo (pasa a modo humano), responde manualmente y luego lo devuelve al agente.
 */
class Conversaciones extends Page
{
    use WithFileUploads;

    protected string $view = 'filament.pages.conversaciones';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedInbox;

    protected static ?string $title = 'Conversaciones';

    protected static ?string $navigationLabel = 'Conversaciones';

    protected static ?int $navigationSort = 9;

    public function getMaxContentWidth(): \Filament\Support\Enums\Width|string|null
    {
        return \Filament\Support\Enums\Width::Full;
    }

    public function getHeading(): string
    {
        return '';
    }

    public ?int $selectedId = null;

    public string $draft = '';

    /** Cuántos mensajes del hilo se muestran (se sube al pedir "ver anteriores"). */
    public int $threadLimit = self::THREAD_PAGE;

    private const THREAD_PAGE = 40;

    /** Caché por-render del hilo, para no repetir la consulta en la vista. */
    private ?Collection $threadCache = null;

    private bool $threadHasMore = false;

    /** Abre directo la conversación indicada en la URL (?c=ID), ej. desde el push. */
    public function mount(): void
    {
        $id = (int) request()->query('c', 0);
        if ($id > 0 && Conversation::whereKey($id)->exists()) {
            $this->selectedId = $id;
        }
    }

    /** Archivo adjunto que el operador está por enviar (imagen/documento/etc.). */
    public $attachment = null;

    /** Colapsar la lista de conversaciones para dar más espacio al chat. */
    public bool $listCollapsed = false;

    public function toggleList(): void
    {
        $this->listCollapsed = ! $this->listCollapsed;
    }

    /** Colapsar el panel derecho (datos del cliente) para ensanchar el chat. */
    public bool $detailsCollapsed = false;

    public function toggleDetails(): void
    {
        $this->detailsCollapsed = ! $this->detailsCollapsed;
    }

    /** Pestaña activa: all | bot | humano. */
    public string $filter = 'all';

    public function setFilter(string $filter): void
    {
        $this->filter = $filter;
        $this->listLimit = self::LIST_PAGE;
    }

    /** Texto del buscador de la lista (nombre, teléfono, @usuario). */
    public string $search = '';

    /** Cuántas conversaciones se muestran en la lista (crece con el scroll). */
    public int $listLimit = self::LIST_PAGE;

    private const LIST_PAGE = 30;

    private ?Collection $listCache = null;

    private bool $listHasMore = false;

    /** Al cambiar la búsqueda, la lista vuelve a empezar desde arriba. */
    public function updatedSearch(): void
    {
        $this->listLimit = self::LIST_PAGE;
    }

    /** Carga otra tanda de conversaciones (scroll infinito de la lista). */
    public function loadMoreConversations(): void
    {
        $this->listLimit += self::LIST_PAGE;
        $this->listCache = null;
    }

    public function hasMoreConversations(): bool
    {
        $this->conversations();

        return $this->listHasMore;
    }

    /**
     * Escucha en tiempo real (WebSocket / Reverb) los cambios de conversaciones
     * del tenant. Al llegar un evento, Livewire re-renderiza y la bandeja se
     * actualiza sola, sin recargar la página.
     *
     * @return array<string, string>
     */
    public function getListeners(): array
    {
        $listeners = parent::getListeners();

        if ($tenantId = Filament::getTenant()?->getKey()) {
            $listeners["echo-private:tenant.{$tenantId},.conversation.updated"] = 'onRealtimeUpdate';
        }

        return $listeners;
    }

    public function onRealtimeUpdate(): void
    {
        // El solo hecho de que Livewire llame este método re-renderiza la vista,
        // recalculando la lista de conversaciones y el hilo abierto.
    }

    /** Máximo de variables por plantilla que muestra el formulario. */
    private const MAX_TEMPLATE_PARAMS = 6;

    /**
     * Plantillas aprobadas de la cuenta, cacheadas 10 min (las pide a Meta).
     *
     * @return list<array{name: string, language: string, category: string, body: string, params: list<string>}>
     */
    private function templates(): array
    {
        $account = WhatsappAccount::where('tenant_id', Filament::getTenant()?->getKey())->first();
        if (! $account) {
            return [];
        }

        return cache()->remember("wa-templates:{$account->id}", now()->addMinutes(10), function () use ($account) {
            $r = app(WhatsAppGateway::class)->listTemplates($account);

            return ($r['ok'] ?? false) ? $r['templates'] : [];
        });
    }

    /** @return array{name: string, language: string, category: string, body: string, params: list<string>}|null */
    private function templateByKey(?string $key): ?array
    {
        foreach ($this->templates() as $t) {
            if ($t['name'] . '|' . $t['language'] === $key) {
                return $t;
            }
        }

        return null;
    }

    /**
     * "Nuevo chat": escribir a un número que no nos escribió. WhatsApp solo lo
     * permite con una plantilla aprobada por Meta (cada envío se cobra). Cuando
     * el cliente responde, se abre la ventana de 24 h y ya se chatea libre.
     */
    public function nuevoChatAction(): Action
    {
        return Action::make('nuevoChat')
            ->label('Nuevo chat')
            ->icon('heroicon-o-pencil-square')
            ->size('xs')
            ->modalHeading('Escribir a un número nuevo')
            ->modalDescription('WhatsApp solo permite iniciar la conversación con una plantilla aprobada por Meta (se cobra por envío). Cuando el cliente responda, podrás chatear libremente durante 24 h.')
            ->modalSubmitActionLabel('Enviar plantilla')
            ->modalWidth('lg')
            ->schema(fn (): array => array_merge([
                TextInput::make('phone')
                    ->label('Número de WhatsApp')
                    ->placeholder('987 654 321 o +51 987 654 321')
                    ->helperText('Sin código de país se asume Perú (+51).')
                    ->required()
                    ->tel(),
                Select::make('template')
                    ->label('Plantilla')
                    ->options(collect($this->templates())->mapWithKeys(fn ($t) => [
                        $t['name'] . '|' . $t['language'] => "{$t['name']} ({$t['language']}) · " . ucfirst(strtolower($t['category'])),
                    ])->all())
                    ->required()
                    ->live()
                    ->native(false)
                    ->helperText(fn (): ?string => $this->templates() === []
                        ? 'No hay plantillas aprobadas. Créalas en WhatsApp Manager › Plantillas de mensajes.'
                        : null),
                Text::make(fn (Get $get): string => $this->templateByKey($get('template'))['body'] ?? '')
                    ->visible(fn (Get $get): bool => $this->templateByKey($get('template')) !== null),
            ], collect(range(0, self::MAX_TEMPLATE_PARAMS - 1))->map(fn (int $i) => TextInput::make("p{$i}")
                ->label(function (Get $get) use ($i): string {
                    $name = $this->templateByKey($get('template'))['params'][$i] ?? (string) ($i + 1);

                    return 'Variable {{' . $name . '}}';
                })
                ->required()
                ->maxLength(200)
                ->visible(fn (Get $get): bool => isset($this->templateByKey($get('template'))['params'][$i]))
            )->all()))
            ->action(function (array $data, Action $action): void {
                $this->startNewChat($data, $action);
            });
    }

    /** Normaliza a E.164. Sin código de país (9 dígitos que empiezan en 9) → Perú. */
    public static function normalizePhone(string $input): ?string
    {
        $digits = preg_replace('/\D/', '', $input) ?? '';
        if (strlen($digits) === 9 && str_starts_with($digits, '9')) {
            $digits = '51' . $digits;
        }

        return (strlen($digits) >= 8 && strlen($digits) <= 15) ? '+' . $digits : null;
    }

    private function startNewChat(array $data, Action $action): void
    {
        $tenantId = Filament::getTenant()?->getKey();
        $phone = self::normalizePhone((string) ($data['phone'] ?? ''));
        $template = $this->templateByKey($data['template'] ?? null);
        $account = WhatsappAccount::where('tenant_id', $tenantId)->first();

        if (! $phone) {
            Notification::make()->danger()->title('Número no válido')->send();
            $action->halt();
        }
        if (! $template || ! $account) {
            Notification::make()->danger()->title('Falta la plantilla o la cuenta de WhatsApp')->send();
            $action->halt();
        }

        $params = [];
        $body = $template['body'];
        foreach ($template['params'] as $i => $name) {
            $value = trim((string) ($data["p{$i}"] ?? ''));
            $params[$name] = $value;
            $body = preg_replace('/\{\{\s*' . preg_quote($name, '/') . '\s*\}\}/', addcslashes($value, '\\$'), $body);
        }

        $result = app(WhatsAppGateway::class)->sendTemplate($account, $phone, $template['name'], $template['language'], $params);
        if (! ($result['ok'] ?? false)) {
            Notification::make()->danger()->title('WhatsApp no aceptó el envío')->body($result['error'] ?? '')->persistent()->send();
            $action->halt();
        }

        // Reutiliza el chat si ya existía con ese número; si no, lo crea.
        $digits = ltrim($phone, '+');
        $conversation = Conversation::where('channel', 'whatsapp')
            ->where(fn ($q) => $q->where('phone', $phone)->orWhere('wa_user_id', $digits))
            ->first();

        if (! $conversation) {
            $customer = \App\Models\Customer::where('phone', $phone)->first();
            $conversation = Conversation::create([
                'tenant_id' => $tenantId,
                'channel' => 'whatsapp',
                'wa_user_id' => $customer?->wa_user_id ?: $digits,
                'phone' => $phone,
                'customer_id' => $customer?->id,
                'contact_name' => $customer?->name,
                // Lo inició una persona: la respuesta del cliente la atiende ella.
                'status' => 'humano',
                'assigned_user_id' => auth()->id(),
            ]);
        }

        $conversation->messages()->create([
            'tenant_id' => $tenantId,
            'role' => 'assistant',
            'content' => $body,
            'wa_message_id' => $result['wa_message_id'] ?? null,
            'raw_payload' => ['template' => ['name' => $template['name'], 'language' => $template['language'], 'params' => $params]],
        ]);
        $conversation->update(['last_activity_at' => now()]);

        $this->search = '';
        $this->filter = 'all';
        $this->listLimit = self::LIST_PAGE;
        $this->select($conversation->id);

        Notification::make()->success()->title('Plantilla enviada')
            ->body('Cuando el cliente responda podrás chatear libremente.')->send();
    }

    /**
     * Lista de conversaciones del tenant, filtrada por pestaña y buscador. Se
     * cargan de a LIST_PAGE; el resto llega con el scroll (loadMoreConversations).
     */
    public function conversations(): Collection
    {
        if ($this->listCache !== null) {
            return $this->listCache;
        }

        $rows = Conversation::query()
            ->with(['customer', 'lastMessage'])
            ->when($this->filter === 'bot', fn ($q) => $q->where('status', 'bot'))
            ->when($this->filter === 'humano', fn ($q) => $q->where('status', 'humano'))
            ->when(trim($this->search) !== '', fn ($q) => $this->applySearch($q, trim($this->search)))
            ->orderByDesc('last_activity_at')
            ->orderByDesc('id')
            ->limit($this->listLimit + 1) // uno de más para saber si quedan
            ->get();

        $this->listHasMore = $rows->count() > $this->listLimit;

        return $this->listCache = $rows->take($this->listLimit)->values();
    }

    /**
     * Busca en TODAS las conversaciones (no solo las cargadas): nombre de
     * WhatsApp, teléfono, BSUID, y nombre/teléfono/@usuario del cliente.
     * LOWER+LIKE para que funcione igual en PostgreSQL y en SQLite (tests).
     */
    private function applySearch($query, string $term): void
    {
        $like = '%' . mb_strtolower($term) . '%';
        // Para teléfonos: "987 654 321" o "+51987..." → solo dígitos.
        $digits = preg_replace('/\D/', '', $term);
        $digitsLike = strlen($digits) >= 3 ? '%' . $digits . '%' : null;

        $query->where(function ($q) use ($like, $digitsLike): void {
            $q->whereRaw('LOWER(contact_name) LIKE ?', [$like])
                ->orWhereRaw('LOWER(wa_user_id) LIKE ?', [$like])
                ->orWhereRaw('LOWER(phone) LIKE ?', [$like])
                ->orWhereHas('customer', function ($c) use ($like, $digitsLike): void {
                    $c->where(function ($c) use ($like, $digitsLike): void {
                        $c->whereRaw('LOWER(name) LIKE ?', [$like])
                            ->orWhereRaw('LOWER(username) LIKE ?', [$like])
                            ->orWhereRaw('LOWER(phone) LIKE ?', [$like]);
                        if ($digitsLike) {
                            $c->orWhere('phone', 'like', $digitsLike);
                        }
                    });
                });
            if ($digitsLike) {
                $q->orWhere('phone', 'like', $digitsLike);
            }
        });
    }

    /** Contadores para las pestañas. */
    public function counts(): array
    {
        $rows = Conversation::query()
            ->selectRaw('status, count(*) as total')
            ->groupBy('status')
            ->pluck('total', 'status');

        return [
            'all' => (int) $rows->sum(),
            'bot' => (int) ($rows['bot'] ?? 0),
            'humano' => (int) ($rows['humano'] ?? 0),
        ];
    }

    public function selected(): ?Conversation
    {
        return $this->selectedId
            ? Conversation::with('customer')->find($this->selectedId)
            : null;
    }

    /**
     * Datos del cliente de la conversación seleccionada para el panel lateral.
     *
     * @return array<string, mixed>|null
     */
    public function customerPanel(): ?array
    {
        $conversation = $this->selected();
        if (! $conversation) {
            return null;
        }

        $customer = $conversation->customer;

        if (! $customer) {
            // Contacto no registrado: mostramos el nombre de WhatsApp si vino,
            // y el teléfono o el ID según lo que traiga WhatsApp.
            return [
                'registered' => false,
                'name' => $conversation->contact_name,
                'phone' => $conversation->phone ?: $conversation->wa_user_id,
            ];
        }

        $addresses = $customer->addresses()
            ->orderByDesc('is_primary')->orderByDesc('created_at')
            ->get(['address', 'reference', 'is_primary', 'lat', 'lng']);

        $envases = \App\Models\ContainerBalance::withoutGlobalScopes()
            ->with('containerType')
            ->where('customer_id', $customer->id)
            ->where('balance', '!=', 0)
            ->get();

        $ultimoPedido = \App\Models\Order::where('customer_id', $customer->id)
            ->latest('id')->first(['id', 'status', 'total', 'scheduled_date']);

        return [
            'registered' => true,
            'name' => $customer->name,
            'phone' => $customer->phone,
            'notes' => $customer->notes,
            'addresses' => $addresses,
            'envases' => $envases,
            'orders_count' => \App\Models\Order::where('customer_id', $customer->id)->count(),
            'last_order' => $ultimoPedido,
        ];
    }

    /**
     * Últimos $threadLimit mensajes del hilo, en orden cronológico. No cargamos
     * todo el historial de golpe: los chats crecen y traerlos completos vuelve la
     * bandeja lenta. Los más antiguos se piden bajo demanda (loadMore).
     *
     * @return Collection<int, Message>
     */
    public function thread(): Collection
    {
        if ($this->threadCache !== null) {
            return $this->threadCache;
        }
        if (! $this->selectedId) {
            return $this->threadCache = collect();
        }

        // Traemos uno de más para saber si aún quedan mensajes anteriores.
        $rows = Message::where('conversation_id', $this->selectedId)
            ->whereIn('role', ['user', 'assistant'])
            ->orderByDesc('id')
            ->limit($this->threadLimit + 1)
            ->get();

        $this->threadHasMore = $rows->count() > $this->threadLimit;

        return $this->threadCache = $rows->take($this->threadLimit)->reverse()->values();
    }

    /** ¿Quedan mensajes más antiguos por cargar en el hilo abierto? */
    public function hasMoreMessages(): bool
    {
        $this->thread(); // asegura el cálculo de $threadHasMore

        return $this->threadHasMore;
    }

    /** Carga una tanda más de mensajes antiguos (scroll infinito hacia arriba). */
    public function loadMore(): void
    {
        $this->threadLimit += self::THREAD_PAGE;
        $this->threadCache = null; // recalcula con el nuevo límite
    }

    public function select(int $id): void
    {
        $this->selectedId = $id;
        $this->draft = '';
        $this->threadLimit = self::THREAD_PAGE; // volver a empezar por los últimos
        $this->threadCache = null;
        $this->dispatch('conversation-selected'); // móvil: saltar al chat
    }

    /**
     * Borrado lógico: la conversación se oculta de la bandeja (soft delete). El
     * historial no se pierde; si el contacto vuelve a escribir, empieza una nueva.
     */
    public function deleteConversation(int $id): void
    {
        $conversation = Conversation::find($id);
        if (! $conversation) {
            return;
        }

        $conversation->delete();

        if ($this->selectedId === $id) {
            $this->selectedId = null;
            $this->draft = '';
        }

        Notification::make()->success()->title('Conversación eliminada')->send();
    }

    public function takeControl(): void
    {
        $conversation = $this->selected();
        if (! $conversation) {
            return;
        }

        $conversation->update([
            'status' => 'humano',
            'assigned_user_id' => auth()->id(),
        ]);

        Notification::make()->success()->title('Tomaste el control de la conversación')->send();
    }

    public function returnToBot(): void
    {
        $conversation = $this->selected();
        if (! $conversation) {
            return;
        }

        $conversation->update([
            'status' => 'bot',
            'assigned_user_id' => null,
        ]);

        Notification::make()->success()->title('Conversación devuelta al agente')->send();
    }

    public function sendMessage(WhatsAppGateway $gateway): void
    {
        $conversation = $this->selected();
        $text = trim($this->draft);

        if (! $conversation || $text === '') {
            return;
        }

        // Registramos el mensaje del operador como saliente (assistant).
        $conversation->messages()->create([
            'tenant_id' => $conversation->tenant_id,
            'role' => 'assistant',
            'content' => $text,
        ]);
        $conversation->update(['last_activity_at' => now()]);

        // Envío real solo por WhatsApp y dentro de la ventana de 24 h.
        if ($conversation->channel === 'whatsapp') {
            if (! $conversation->within24hWindow()) {
                Notification::make()->warning()
                    ->title('Fuera de la ventana de 24h')
                    ->body('El mensaje quedó registrado pero WhatsApp no permite texto libre fuera de 24h.')
                    ->send();
            } else {
                $account = WhatsappAccount::where('tenant_id', $conversation->tenant_id)->first();
                $recipient = $conversation->phone ?: $conversation->wa_user_id;
                if ($account && filled($recipient)) {
                    $result = $gateway->sendText($account, $recipient, $text);
                    if (! ($result['ok'] ?? false)) {
                        Notification::make()->danger()->title('No se pudo enviar por WhatsApp')
                            ->body($result['error'] ?? '')->send();
                    }
                }
            }
        }

        $this->draft = '';
    }

    /**
     * Envía el archivo adjunto al cliente por WhatsApp. El texto del cuadro (draft)
     * viaja como descripción (caption). Guarda el archivo en el disco público para
     * mostrarlo en el hilo. Igual que el texto: solo se manda dentro de las 24 h.
     */
    public function sendFile(WhatsAppGateway $gateway): void
    {
        $conversation = $this->selected();
        if (! $conversation || ! $this->attachment) {
            return;
        }

        $this->validate(
            ['attachment' => 'file|max:16384'], // 16 MB
            ['attachment.max' => 'El archivo no puede superar 16 MB.'],
        );

        /** @var TemporaryUploadedFile $file */
        $file = $this->attachment;
        $mime = $file->getMimeType() ?: 'application/octet-stream';
        $type = $this->mediaTypeFor($mime);
        $original = $file->getClientOriginalName() ?: ('archivo.' . ($file->getClientOriginalExtension() ?: 'bin'));
        $caption = trim($this->draft);

        // Guardamos en el disco público para poder mostrarlo en el panel.
        $stored = $file->storeAs(
            'whatsapp/out/' . $conversation->tenant_id,
            Str::random(24) . '-' . Str::slug(pathinfo($original, PATHINFO_FILENAME)) . '.' . ($file->getClientOriginalExtension() ?: 'bin'),
            'public',
        );
        $url = Storage::disk('public')->url($stored);

        $label = match ($type) {
            'image' => '📷 Imagen',
            'video' => '🎥 Video',
            'audio' => '🎙️ Audio',
            default => '📎 ' . $original,
        } . ($caption !== '' ? ' · ' . $caption : '');

        $conversation->messages()->create([
            'tenant_id' => $conversation->tenant_id,
            'role' => 'assistant',
            'content' => $label,
            'raw_payload' => ['local_media' => [
                'url' => $url, 'type' => $type, 'mime' => $mime, 'filename' => $original, 'caption' => $caption ?: null,
            ]],
        ]);
        $conversation->update(['last_activity_at' => now()]);

        if ($conversation->channel === 'whatsapp') {
            if (! $conversation->within24hWindow()) {
                Notification::make()->warning()
                    ->title('Fuera de la ventana de 24h')
                    ->body('El archivo quedó registrado pero WhatsApp no permite enviarlo fuera de 24h.')
                    ->send();
            } else {
                $account = WhatsappAccount::where('tenant_id', $conversation->tenant_id)->first();
                $recipient = $conversation->phone ?: $conversation->wa_user_id;
                if ($account && filled($recipient)) {
                    $result = $gateway->sendMedia(
                        $account, $recipient, $type,
                        Storage::disk('public')->path($stored), $mime, $original,
                        $caption !== '' ? $caption : null,
                    );
                    if (! ($result['ok'] ?? false)) {
                        Notification::make()->danger()->title('No se pudo enviar el archivo')
                            ->body($result['error'] ?? '')->send();
                    }
                }
            }
        }

        $this->reset('attachment');
        $this->draft = '';
    }

    /** Mapea el mime del archivo al tipo de media de WhatsApp. */
    private function mediaTypeFor(string $mime): string
    {
        return match (true) {
            str_starts_with($mime, 'image/') => 'image',
            str_starts_with($mime, 'video/') => 'video',
            str_starts_with($mime, 'audio/') => 'audio',
            default => 'document',
        };
    }
}
