<x-filament-panels::page>
    @php($selected = $this->selected())

    <style>
        .gx {
            --page: #f8fafc; --surface: #ffffff; --elev: #f1f5f9; --text: #0f172a;
            --muted: #64748b; --border: #e2e8f0; --in-bg: #f1f5f9; --in-text: #0f172a;
            --shadow: 0 1px 3px rgba(15,23,42,.08), 0 1px 2px rgba(15,23,42,.04);
        }
        .dark .gx {
            --page: #0b1220; --surface: #1e293b; --elev: #273449; --text: #f1f5f9;
            --muted: #94a3b8; --border: #334155; --in-bg: #273449; --in-text: #f1f5f9;
            --shadow: 0 1px 3px rgba(0,0,0,.5);
        }
        .gx { display: grid; grid-template-columns: 340px 1fr 320px; gap: 1rem;
              height: calc(100vh - 130px); align-items: stretch; transition: grid-template-columns .18s ease; }
        .gx.collapsed { grid-template-columns: 1fr 320px; }
        .gx.details-collapsed { grid-template-columns: 340px 1fr; }
        .gx.collapsed.details-collapsed { grid-template-columns: 1fr; }
        .gx.details-collapsed .details { display: none; }
        @media (max-width: 1100px) { .gx, .gx.collapsed, .gx.details-collapsed, .gx.collapsed.details-collapsed { grid-template-columns: 320px 1fr; } .gx .details { display: none; } }
        @media (max-width: 800px) { .gx, .gx.collapsed, .gx.details-collapsed, .gx.collapsed.details-collapsed { grid-template-columns: 1fr; height: auto; min-height: calc(100vh - 130px); } }
        .gx .collapse-btn, .gx .expand-btn { display:flex; align-items:center; justify-content:center; width:30px; height:30px;
            border-radius:.5rem; border:1px solid var(--border); background:var(--elev); color:var(--muted); cursor:pointer; }
        .gx .collapse-btn:hover, .gx .expand-btn:hover { color:var(--text); }
        .gx .details .row { padding: .55rem 0; border-bottom: 1px solid var(--border); }
        .gx .details .lbl { font-size: .7rem; text-transform: uppercase; letter-spacing: .03em; color: var(--muted); }
        .gx .details .val { font-size: .9rem; margin-top: 2px; }
        .gx .chipx { display: inline-block; font-size: .74rem; border-radius: 999px; padding: .1rem .55rem;
            background: var(--elev); border: 1px solid var(--border); margin: 2px 4px 2px 0; }
        .gx .panel { background: var(--surface); border: 1px solid var(--border); border-radius: 1rem; box-shadow: var(--shadow);
            overflow: hidden; display: flex; flex-direction: column; min-height: 0; }
        .gx .details { overflow-y: auto; }
        .gx .muted { color: var(--muted); }

        /* Lista */
        /* Cabecera + pestañas */
        .gx .list-head { padding: .9rem .85rem .6rem; border-bottom: 1px solid var(--border); }
        .gx .lh-title { display:flex; align-items:center; gap:.4rem; font-size:1.05rem; font-weight:800; }
        .gx .tabs { display:flex; gap:.4rem; margin-top:.7rem; background:var(--bg2); padding:.25rem; border-radius:.7rem; }
        .gx .tab { flex:1; display:flex; align-items:center; justify-content:center; gap:.35rem; padding:.4rem .3rem;
            border:0; background:transparent; color:var(--muted); font-size:.82rem; font-weight:600; border-radius:.55rem; cursor:pointer; }
        .gx .tab.active { background:var(--surface); color:var(--text); box-shadow:var(--shadow); }
        .gx .cbadge { font-size:.7rem; background:var(--elev); color:var(--muted); border-radius:999px; padding:0 .4rem; min-width:18px; text-align:center; }
        .gx .tab.active .cbadge { background:#f59e0b; color:#1c1917; }

        .gx .list { display: flex; flex-direction: column; overflow-y: auto; flex:1; }
        .gx .search { position:relative; margin-top:.6rem; }
        .gx .search input { width:100%; padding:.45rem .7rem .45rem 2rem; font-size:.84rem; color:var(--text);
            background:var(--elev); border:1px solid var(--border); border-radius:.6rem; outline:none; }
        .gx .search input:focus { border-color:#f59e0b; }
        .gx .search-ic { position:absolute; left:.6rem; top:50%; transform:translateY(-50%); width:15px; height:15px; color:var(--muted); }
        .gx .search-spin { position:absolute; right:.6rem; top:50%; transform:translateY(-50%); color:var(--muted); font-size:.8rem; }
        .gx .list-end { min-height:1px; }
        .gx .list-more { display:block; width:calc(100% - 1.7rem); margin:.6rem auto; font-size:.78rem; font-weight:600; color:var(--muted);
            background:var(--elev); border:1px solid var(--border); border-radius:999px; padding:.35rem .9rem; cursor:pointer; }
        .gx .list-more:hover { color:var(--text); }
        .gx .conv { display: flex; gap: .7rem; align-items: center; width: 100%; text-align: left;
            padding: .65rem .85rem; border: 0; border-bottom: 1px solid var(--border); background: transparent;
            color: var(--text); cursor: pointer; transition: background .15s ease; }
        .gx .conv:hover { background: var(--elev); }
        .gx .conv-del { flex:0 0 auto; background:transparent; border:0; color:var(--muted); cursor:pointer; opacity:0;
            padding:5px; border-radius:6px; transition:opacity .12s ease, color .12s ease, background .12s ease; }
        .gx .conv:hover .conv-del { opacity:.65; }
        .gx .conv-del:hover { color:#ef4444; opacity:1; background:rgba(239,68,68,.12); }
        .gx .conv.active { background: var(--elev); box-shadow: inset 3px 0 0 #f59e0b; }
        .gx .av { width: 42px; height: 42px; border-radius: 50%; flex: 0 0 42px; display: flex;
            align-items: center; justify-content: center; background: #fde68a; color: #92400e; font-weight:700; font-size:.85rem; }
        .dark .gx .av { background: #78500a; color: #fde68a; }
        .gx .av svg { width: 20px; height: 20px; }
        .gx .conv-top { display:flex; justify-content:space-between; align-items:baseline; gap:.5rem; }
        .gx .conv .name { font-weight: 600; font-size: .9rem; line-height: 1.1; white-space:nowrap; overflow:hidden; text-overflow:ellipsis; }
        .gx .time { font-size:.7rem; color:var(--muted); flex:0 0 auto; }
        .gx .conv-bottom { display:flex; justify-content:space-between; align-items:center; gap:.5rem; margin-top:2px; }
        .gx .conv .sub { font-size: .78rem; white-space:nowrap; overflow:hidden; text-overflow:ellipsis; }
        .gx .dot { width: 9px; height: 9px; border-radius: 50%; flex: 0 0 9px; }
        .gx .dot.bot { background: #22c55e; } .gx .dot.human { background: #f59e0b; }

        /* Thread */
        .gx .thread-wrap { display: flex; flex-direction: column; flex: 1; min-height: 0; }
        .gx .thead { display: flex; align-items: center; justify-content: space-between; gap: .75rem;
            padding: .8rem 1rem; border-bottom: 1px solid var(--border); }
        .gx .pill { font-size: .72rem; font-weight: 600; border-radius: 999px; padding: .12rem .55rem; }
        .gx .pill.bot { background: #dcfce7; color: #166534; } .gx .pill.human { background: #fef3c7; color: #92400e; }
        .gx .body { flex: 1; overflow-y: auto; padding: 1.1rem; background: var(--page);
            display: flex; flex-direction: column; gap: .7rem; scroll-behavior: smooth; }
        .gx .bubble { max-width: 100%; width: fit-content; padding: .55rem .85rem; border-radius: 1.1rem; font-size: .9rem;
            line-height: 1.4; white-space: pre-wrap; overflow-wrap: break-word; box-shadow: var(--shadow); }
        .gx .bubble.in { background: var(--in-bg); color: var(--in-text); border-bottom-left-radius: .3rem; }
        .gx .bubble.out { background: #f59e0b; color: #1c1917; border-bottom-right-radius: .3rem; }
        .gx .msg { display:flex; flex-direction:column; max-width:76%; }
        .gx .msg.in { align-self:flex-start; align-items:flex-start; }
        .gx .msg.out { align-self:flex-end; align-items:flex-end; }
        .gx .btime { font-size:.65rem; color:var(--muted); margin:2px .4rem 0; }
        .gx .daysep { text-align:center; margin:.4rem 0; }
        .gx .daysep span { font-size:.72rem; color:var(--muted); background:var(--elev); padding:.15rem .7rem; border-radius:999px; }
        .gx .load-older { align-self:center; margin:.1rem auto .5rem; font-size:.78rem; font-weight:600; color:var(--muted);
            background:var(--elev); border:1px solid var(--border); border-radius:999px; padding:.3rem .95rem; cursor:pointer; }
        .gx .load-older:hover { color:var(--text); }
        /* Media en burbujas */
        .gx .bimg { max-width: 240px; max-height: 280px; border-radius: .7rem; display:block; }
        .gx .bfile { display:flex; align-items:center; gap:.4rem; font-weight:600; color:inherit; text-decoration:none; }
        .gx .bfile svg { width:18px; height:18px; flex:0 0 18px; }
        .gx .bcap { margin-top:.35rem; font-size:.86rem; }
        /* Barra de adjuntar */
        .gx .attach-preview { display:flex; align-items:center; gap:.5rem; font-size:.82rem; margin-bottom:.5rem;
            background:var(--elev); border:1px solid var(--border); border-radius:.6rem; padding:.4rem .6rem; }
        .gx .attach-preview .fname { font-weight:600; overflow:hidden; text-overflow:ellipsis; white-space:nowrap; max-width:60%; }
        .gx .attach-preview button { margin-left:auto; border:0; background:transparent; color:var(--muted); cursor:pointer; font-size:1rem; }
        .gx .attach-preview button:hover { color:#ef4444; }
        .gx .attach-btn { display:flex; align-items:center; justify-content:center; width:38px; height:38px; flex:0 0 38px;
            border:1px solid var(--border); border-radius:.6rem; background:var(--elev); color:var(--muted); cursor:pointer; }
        .gx .attach-btn:hover { color:var(--text); }
        .gx .hidden-file { display:none; }
        .gx .empty { margin: auto; text-align: center; color: var(--muted); }
        .gx .empty svg { width: 42px; height: 42px; margin: 0 auto .6rem; opacity: .5; }
        .gx .foot { padding: .8rem 1rem; border-top: 1px solid var(--border); }
    </style>

    @php($tz = \Filament\Facades\Filament::getTenant()?->timezone ?: 'America/Lima')
    <div class="gx {{ $listCollapsed ? 'collapsed' : '' }} {{ $detailsCollapsed ? 'details-collapsed' : '' }}">
        {{-- Lista --}}
        <div class="panel" @if($listCollapsed) style="display:none;" @endif>
            @php($cnt = $this->counts())
            <div class="list-head">
                <div class="lh-title" style="display:flex;justify-content:space-between;align-items:center;">
                    <span style="display:flex;align-items:center;gap:.4rem;"><x-heroicon-s-chat-bubble-left-right style="width:20px;height:20px;color:#f59e0b;" /> Conversaciones</span>
                    <span style="display:flex;align-items:center;gap:.4rem;">
                        {{ $this->nuevoChatAction }}
                        <button class="collapse-btn" wire:click="toggleList" title="Minimizar lista"><x-heroicon-o-chevron-double-left style="width:16px;height:16px;" /></button>
                    </span>
                </div>
                <div class="tabs">
                    <button class="tab {{ $filter === 'all' ? 'active' : '' }}" wire:click="setFilter('all')">
                        Todos <span class="cbadge">{{ $cnt['all'] }}</span>
                    </button>
                    <button class="tab {{ $filter === 'bot' ? 'active' : '' }}" wire:click="setFilter('bot')">
                        🤖 IA <span class="cbadge">{{ $cnt['bot'] }}</span>
                    </button>
                    <button class="tab {{ $filter === 'humano' ? 'active' : '' }}" wire:click="setFilter('humano')">
                        🧑 Míos <span class="cbadge">{{ $cnt['humano'] }}</span>
                    </button>
                </div>
                <div class="search">
                    <x-heroicon-o-magnifying-glass class="search-ic" />
                    <input type="search" wire:model.live.debounce.350ms="search"
                           placeholder="Buscar nombre, teléfono o @usuario" autocomplete="off">
                    <span wire:loading wire:target="search" class="search-spin">…</span>
                </div>
            </div>
            <div class="list" wire:key="list-{{ $filter }}-{{ md5($search) }}"
                 x-init="
                    const el = $el;
                    new IntersectionObserver((e) => {
                        if (e[0].isIntersecting && el.querySelector('.list-more') && !el.__loading) {
                            el.__loading = true;
                            $wire.loadMoreConversations().then(() => { el.__loading = false; });
                        }
                    }, { root: el, rootMargin: '120px' }).observe(el.querySelector('.list-end'));
                 ">
                @forelse ($this->conversations() as $c)
                    @php($preview = \Illuminate\Support\Str::limit($c->lastMessage?->content, 38))
                    <div wire:click="select({{ $c->id }})" class="conv {{ $selectedId === $c->id ? 'active' : '' }}" role="button" tabindex="0">
                        <span class="av">{{ \Illuminate\Support\Str::of($c->contactLabel())->substr(0,2)->upper() }}</span>
                        <span style="flex:1; min-width:0;">
                            <div class="conv-top">
                                <span class="name">{{ $c->contactLabel() }}</span>
                                <span class="time">{{ $c->last_activity_at?->diffForHumans(short: true) }}</span>
                            </div>
                            <div class="conv-bottom">
                                <span class="sub muted">{{ $preview ?: $c->channel }}</span>
                                <span class="dot {{ $c->status === 'humano' ? 'human' : 'bot' }}" title="{{ $c->status === 'humano' ? 'Humano' : 'Bot' }}"></span>
                            </div>
                        </span>
                        <button type="button" class="conv-del" title="Eliminar conversación"
                            wire:click.stop="deleteConversation({{ $c->id }})"
                            wire:confirm="¿Eliminar esta conversación? Se ocultará de la bandeja (no se borra el historial).">
                            <x-heroicon-o-trash style="width:15px;height:15px;" />
                        </button>
                    </div>
                @empty
                    <div class="empty" style="padding:2.5rem 1rem;">
                        <x-heroicon-o-inbox />
                        @if (trim($search) !== '')
                            Ninguna conversación coincide con “{{ $search }}”.
                        @else
                            No hay conversaciones en esta pestaña.
                        @endif
                    </div>
                @endforelse
                {{-- Centinela del scroll infinito: al verse, pide otra tanda. --}}
                <div class="list-end">
                    @if ($this->hasMoreConversations())
                        <button type="button" class="list-more" wire:click="loadMoreConversations">
                            <span wire:loading.remove wire:target="loadMoreConversations">Ver más conversaciones</span>
                            <span wire:loading wire:target="loadMoreConversations">Cargando…</span>
                        </button>
                    @endif
                </div>
            </div>
        </div>

        {{-- Thread --}}
        <div class="panel" id="gx-thread">
            <div class="thread-wrap">
                @if (! $selected)
                    @if ($listCollapsed)
                        <div class="thead" style="justify-content:flex-start;">
                            <button class="expand-btn" wire:click="toggleList" title="Mostrar lista">
                                <x-heroicon-o-chevron-double-right style="width:16px;height:16px;" />
                            </button>
                            <span class="muted" style="font-size:.85rem;">Lista minimizada</span>
                        </div>
                    @endif
                    <div class="body" style="align-items:center; justify-content:center;">
                        <div class="empty">
                            <x-heroicon-o-chat-bubble-left-right />
                            Selecciona una conversación de la izquierda.
                        </div>
                    </div>
                @else
                    <div class="thead">
                        <div style="display:flex; align-items:center; gap:.6rem;">
                            @if ($listCollapsed)
                                <button class="expand-btn" wire:click="toggleList" title="Mostrar lista">
                                    <x-heroicon-o-chevron-double-right style="width:16px;height:16px;" />
                                </button>
                            @endif
                            <span class="av"><x-heroicon-s-user /></span>
                            <div>
                                <div style="font-weight:600;">{{ $selected->contactLabel() }}</div>
                                <div class="muted" style="font-size:.75rem;">
                                    <span class="pill {{ $selected->status === 'humano' ? 'human' : 'bot' }}">
                                        {{ $selected->status === 'humano' ? 'Atendido por humano' : 'Atendido por el bot' }}
                                    </span>
                                </div>
                            </div>
                        </div>
                        <div class="flex gap-2 items-center">
                            @if ($selected->status === 'humano')
                                <x-filament::button size="xs" color="gray" icon="heroicon-o-arrow-uturn-left" wire:click="returnToBot">Devolver al agente</x-filament::button>
                            @else
                                <x-filament::button size="xs" icon="heroicon-o-hand-raised" wire:click="takeControl">Tomar control</x-filament::button>
                            @endif
                            <button class="collapse-btn" wire:click="toggleDetails"
                                title="{{ $detailsCollapsed ? 'Mostrar datos del cliente' : 'Ocultar datos del cliente' }}">
                                <x-heroicon-o-information-circle style="width:16px;height:16px;" />
                            </button>
                        </div>
                    </div>

                    {{-- El cuerpo del chat: se ancla al fondo con mensajes nuevos, pero al
                         subir carga los antiguos SIN saltar (scroll infinito hacia arriba). --}}
                    <div class="body" wire:key="body-{{ $selectedId }}" x-data="{ pin: true }"
                         x-init="
                            const el = $el;
                            const nearBottom = () => el.scrollHeight - el.scrollTop - el.clientHeight < 120;
                            el.addEventListener('scroll', () => { pin = nearBottom(); });
                            const toBottom = () => { el.scrollTop = el.scrollHeight; };
                            $nextTick(() => toBottom());
                            new MutationObserver(() => {
                                if (window.__gxAnchor) {          // acabamos de prepender antiguos
                                    el.scrollTop = el.scrollHeight - window.__gxPrevH;
                                    window.__gxAnchor = false; window.__gxLoading = false;
                                    return;
                                }
                                if (pin) toBottom();               // mensaje nuevo: seguir al fondo
                            }).observe(el, { childList: true, subtree: true });
                            const sentinel = el.querySelector('.load-older');
                            if (sentinel) new IntersectionObserver((e) => {
                                if (e[0].isIntersecting && !window.__gxLoading) {
                                    window.__gxLoading = true;
                                    window.__gxPrevH = el.scrollHeight;
                                    window.__gxAnchor = true;
                                    $wire.loadMore();
                                }
                            }, { root: el }).observe(sentinel);
                         ">
                        @if ($this->hasMoreMessages())
                            <button type="button" class="load-older" wire:key="load-older-{{ $selectedId }}" wire:click="loadMore"
                                    x-on:click="window.__gxPrevH = $el.closest('.body').scrollHeight; window.__gxAnchor = true; window.__gxLoading = true;">
                                <span wire:loading.remove wire:target="loadMore">Ver mensajes anteriores</span>
                                <span wire:loading wire:target="loadMore">Cargando…</span>
                            </button>
                        @endif
                        @php($lastDay = null)
                        @forelse ($this->thread() as $m)
                            @php($day = $m->created_at?->timezone($tz)->format('Y-m-d'))
                            @if ($day !== $lastDay)
                                <div class="daysep"><span>{{ $m->created_at?->timezone($tz)->isoFormat('D [de] MMMM') }}</span></div>
                                @php($lastDay = $day)
                            @endif
                            @php($media = is_array($m->raw_payload ?? null) ? ($m->raw_payload['local_media'] ?? null) : null)
                            <div class="msg {{ $m->role === 'user' ? 'in' : 'out' }}" wire:key="msg-{{ $m->id }}">
                                <div class="bubble {{ $m->role === 'user' ? 'in' : 'out' }}">
                                    @if ($media)
                                        @if ($media['type'] === 'image')
                                            <a href="{{ $media['url'] }}" target="_blank" rel="noopener"><img src="{{ $media['url'] }}" class="bimg" alt="imagen"></a>
                                        @elseif ($media['type'] === 'video')
                                            <video src="{{ $media['url'] }}" controls class="bimg"></video>
                                        @elseif ($media['type'] === 'audio')
                                            <audio src="{{ $media['url'] }}" controls style="max-width:220px;"></audio>
                                        @else
                                            <a href="{{ $media['url'] }}" target="_blank" rel="noopener" class="bfile"><x-heroicon-s-document-arrow-down /> {{ $media['filename'] }}</a>
                                        @endif
                                        @if (!empty($media['caption']))<div class="bcap">{{ $media['caption'] }}</div>@endif
                                    @else
                                        {{ $m->content }}
                                    @endif
                                </div>
                                <span class="btime">{{ $m->created_at?->timezone($tz)->format('H:i') }}</span>
                            </div>
                        @empty
                            <div class="empty" style="margin:auto;"><x-heroicon-o-chat-bubble-oval-left />Sin mensajes aún.</div>
                        @endforelse
                    </div>

                    <div class="foot">
                        @if ($selected->status === 'humano')
                            @if ($attachment)
                                <div class="attach-preview">
                                    <x-heroicon-s-paper-clip style="width:15px;height:15px;" />
                                    <span class="fname">{{ $attachment->getClientOriginalName() }}</span>
                                    <span class="muted" wire:loading wire:target="attachment">subiendo…</span>
                                    <button type="button" wire:click="$set('attachment', null)" title="Quitar">✕</button>
                                </div>
                            @endif
                            @error('attachment')<p class="text-xs" style="color:#ef4444;margin-bottom:.4rem;">{{ $message }}</p>@enderror
                            <form wire:submit="{{ $attachment ? 'sendFile' : 'sendMessage' }}" class="flex gap-2 items-end">
                                <label class="attach-btn" title="Adjuntar archivo">
                                    <x-heroicon-o-paper-clip style="width:18px;height:18px;" />
                                    <input type="file" wire:model="attachment" class="hidden-file"
                                           accept="image/*,video/*,audio/*,.pdf,.doc,.docx,.xls,.xlsx,.txt" />
                                </label>
                                <div class="flex-1">
                                    <x-filament::input.wrapper>
                                        <x-filament::input type="text" wire:model="draft"
                                            placeholder="{{ $attachment ? 'Descripción (opcional)…' : 'Escribe tu respuesta…' }}" />
                                    </x-filament::input.wrapper>
                                </div>
                                <x-filament::button type="submit" icon="heroicon-o-paper-airplane"
                                    wire:loading.attr="disabled" wire:target="attachment">
                                    {{ $attachment ? 'Enviar archivo' : 'Enviar' }}
                                </x-filament::button>
                            </form>
                        @else
                            <p class="text-xs muted">Toma el control para responder manualmente al cliente.</p>
                        @endif
                    </div>
                @endif
            </div>
        </div>

        {{-- Datos del cliente --}}
        <div class="panel details" style="padding: 1rem;">
            @php($cp = $this->customerPanel())
            @if (! $cp)
                <div class="empty" style="padding:2rem 0;">
                    <x-heroicon-o-identification />
                    Selecciona una conversación para ver los datos del cliente.
                </div>
            @elseif (! $cp['registered'])
                <div style="text-align:center; padding:1rem 0;">
                    <span class="av" style="margin:0 auto .6rem;"><x-heroicon-s-user /></span>
                    <div style="font-weight:600;">{{ $cp['name'] ?? 'Contacto no registrado' }}</div>
                    <div class="muted" style="font-size:.85rem;">{{ $cp['phone'] }}</div>
                    @if ($cp['name'])<div class="muted" style="font-size:.75rem;">(aún no registrado)</div>@endif
                </div>
            @else
                <div style="text-align:center; padding:.25rem 0 .75rem;">
                    <span class="av" style="margin:0 auto .5rem; width:52px; height:52px; flex-basis:52px;">
                        <x-heroicon-s-user />
                    </span>
                    <div style="font-weight:700; font-size:1rem;">{{ $cp['name'] ?? 'Sin nombre' }}</div>
                    <div class="muted" style="font-size:.85rem;">{{ $cp['phone'] }}</div>
                </div>

                @if ($cp['notes'])
                    <div class="row"><div class="lbl">Notas</div><div class="val">{{ $cp['notes'] }}</div></div>
                @endif

                <div class="row">
                    <div class="lbl">Direcciones</div>
                    @forelse ($cp['addresses'] as $a)
                        <div class="val" style="margin-top:6px;">
                            <x-heroicon-s-map-pin style="width:14px;height:14px;display:inline;vertical-align:-2px;color:#f59e0b;" />
                            {{ $a->address }}
                            @if ($a->is_primary)<span class="chipx">principal</span>@endif
                            @if ($a->reference)<div class="muted" style="font-size:.78rem;">Ref: {{ $a->reference }}</div>@endif
                            @if ($a->mapUrl())<a href="{{ $a->mapUrl() }}" target="_blank" rel="noopener" style="font-size:.78rem;color:#0891a6;font-weight:600;"><x-heroicon-s-map style="width:12px;height:12px;display:inline;vertical-align:-1px;" /> Ver en mapa</a>@endif
                        </div>
                    @empty
                        <div class="muted val">Sin direcciones guardadas.</div>
                    @endforelse
                </div>

                @if ($cp['envases']->isNotEmpty())
                    <div class="row">
                        <div class="lbl">Envases en su poder</div>
                        <div class="val" style="margin-top:4px;">
                            @foreach ($cp['envases'] as $e)
                                <span class="chipx">{{ $e->containerType?->name ?? 'Envase' }}: <strong>{{ $e->balance }}</strong></span>
                            @endforeach
                        </div>
                    </div>
                @endif

                <div class="row" style="border-bottom:0;">
                    <div class="lbl">Pedidos</div>
                    <div class="val">
                        {{ $cp['orders_count'] }} en total
                        @if ($cp['last_order'])
                            <div class="muted" style="font-size:.8rem; margin-top:2px;">
                                Último: #{{ $cp['last_order']->displayNumber() }} · {{ \App\Models\Order::LABELS[$cp['last_order']->status] ?? $cp['last_order']->status }} · S/ {{ number_format((float) $cp['last_order']->total, 2) }}
                            </div>
                        @endif
                    </div>
                </div>
            @endif
        </div>
    </div>

    {{-- Móvil: al elegir una conversación, saltar directo al chat (no bajar toda la lista). --}}
    <script>
        (function () {
            if (window.__gxConvBound) return;
            window.__gxConvBound = true;
            const bind = () => Livewire.on('conversation-selected', () => {
                if (window.innerWidth <= 800) {
                    requestAnimationFrame(() =>
                        document.getElementById('gx-thread')?.scrollIntoView({ behavior: 'smooth', block: 'start' }));
                }
            });
            if (window.Livewire) bind();
            else document.addEventListener('livewire:init', bind);
        })();
    </script>
</x-filament-panels::page>
