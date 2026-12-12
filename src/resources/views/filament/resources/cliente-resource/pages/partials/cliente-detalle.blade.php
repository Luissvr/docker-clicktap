{{-- Detalle de un cliente (o alta de uno nuevo) con contacto, locales y compras editables en el mismo modal. --}}
@php
    $client = $detail;
    $name = $creating ? 'Nuevo cliente' : $client->nombre;
    $missing = $client ? array_filter([blank($client->nombre_contacto) ? 'contacto' : null, blank($client->telefono_contacto) ? 'teléfono' : null]) : [];
    $purchaseTotal = array_sum(array_column($purchases, 'subtotal'));
@endphp
<div
    class="ct-detail-backdrop"
    wire:key="ct-client-detail"
    x-data="{
        closing: false,
        close() { this.closing = true; document.documentElement.classList.remove('ct-modal-open'); this.$wire.closeClient(); },
        init() { document.documentElement.classList.add('ct-modal-open'); this.$nextTick(() => (this.$root.querySelector('[data-autofocus]') ?? this.$refs.dialog).focus({ preventScroll: true })); },
        destroy() { document.documentElement.classList.remove('ct-modal-open'); },
        typing(event) { return ['INPUT', 'TEXTAREA', 'SELECT'].includes(event.target.tagName) || event.target.isContentEditable; },
        go(id) { if (id) { this.$wire.openClient(id); } },
        escape() { if (this.$wire.editing && ! @js($creating)) { this.$wire.cancelEdit(); } else { this.close(); } },
    }"
    x-show="! closing"
    x-on:keydown.escape.window="escape()"
    x-on:keydown.arrow-left.window="typing($event) || $wire.editing || go(@js($detailPrevId))"
    x-on:keydown.arrow-right.window="typing($event) || $wire.editing || go(@js($detailNextId))"
    x-on:click.self="close()"
>
    <section x-ref="dialog" tabindex="-1" class="ct-detail" role="dialog" aria-modal="true" aria-labelledby="ct-client-title" wire:loading.class="is-busy" wire:target="openClient">
        <header class="ct-detail-head">
            <div class="ct-client-avatar is-large" aria-hidden="true">{{ $creating ? '+' : mb_strtoupper(collect(preg_split('/\s+/', trim($client->nombre)) ?: [])->filter()->take(2)->map(fn ($w) => mb_substr($w, 0, 1))->implode('')) }}</div>
            <div class="ct-detail-heading">
                <h2 id="ct-client-title">{{ $name }}</h2>
                <p>
                    @if ($creating)
                        Solo el nombre es obligatorio
                    @else
                        Cliente desde {{ $client->created_at?->format('d/m/Y') ?? '—' }} · {{ $client->locales->count() }} {{ $client->locales->count() === 1 ? 'local' : 'locales' }}
                    @endif
                </p>
            </div>
            <div class="ct-detail-nav">
                @unless ($creating)
                    <button type="button" x-on:click="go(@js($detailPrevId))" @disabled(! $detailPrevId) class="ct-detail-icon" aria-label="Cliente anterior" title="Cliente anterior (←)">
                        <svg aria-hidden="true" viewBox="0 0 20 20" fill="none"><path d="m12 5-5 5 5 5" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"/></svg>
                    </button>
                    <button type="button" x-on:click="go(@js($detailNextId))" @disabled(! $detailNextId) class="ct-detail-icon" aria-label="Cliente siguiente" title="Cliente siguiente (→)">
                        <svg aria-hidden="true" viewBox="0 0 20 20" fill="none"><path d="m8 5 5 5-5 5" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"/></svg>
                    </button>
                @endunless
                <button type="button" x-on:click="close()" class="ct-detail-icon" aria-label="Cerrar" title="Cerrar (Esc)">
                    <svg aria-hidden="true" viewBox="0 0 20 20" fill="none"><path d="m6 6 8 8M14 6l-8 8" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"/></svg>
                </button>
            </div>
        </header>

        <div class="ct-detail-body">
            {{-- Contacto --}}
            @if ($editing === 'contact')
                <form wire:submit="saveContact" class="ct-client-form" aria-label="{{ $creating ? 'Datos del nuevo cliente' : 'Editar contacto' }}">
                    <label class="is-wide">
                        <span>Nombre del cliente</span>
                        <input type="text" wire:model="contact.nombre" maxlength="255" required autocomplete="off" data-autofocus placeholder="Nombre del negocio o persona">
                        @error('contact.nombre') <em role="alert">{{ $message }}</em> @enderror
                    </label>
                    <label>
                        <span>Persona de contacto</span>
                        <input type="text" wire:model="contact.nombre_contacto" maxlength="255" autocomplete="off" placeholder="Nombre y apellido">
                    </label>
                    <label>
                        <span>Teléfono</span>
                        <input type="tel" wire:model="contact.telefono_contacto" maxlength="50" autocomplete="off" inputmode="tel" placeholder="+56 9 …">
                        @error('contact.telefono_contacto') <em role="alert">{{ $message }}</em> @enderror
                    </label>
                    <label class="is-wide">
                        <span>Correo</span>
                        <input type="email" wire:model="contact.correo_contacto" maxlength="255" autocomplete="off" placeholder="correo@negocio.cl">
                        @error('contact.correo_contacto') <em role="alert">{{ $message }}</em> @enderror
                    </label>
                    <label class="is-wide">
                        <span>Notas internas</span>
                        <textarea wire:model="contact.notas_internas" rows="2" maxlength="5000"></textarea>
                    </label>
                    <div class="ct-client-form-actions">
                        <button type="submit" wire:loading.attr="disabled" wire:target="saveContact" class="ct-detail-btn ct-detail-btn-primary">{{ $creating ? 'Crear cliente' : 'Guardar contacto' }}</button>
                        <button type="button" wire:click="cancelEdit" class="ct-detail-btn ct-detail-btn-quiet">Cancelar</button>
                    </div>
                </form>
            @else
                <div class="ct-client-contact">
                    <dl class="ct-detail-facts">
                        <div><dt>Contacto</dt><dd>{{ $client->nombre_contacto ?: 'Sin contacto' }}</dd></div>
                        <div><dt>Teléfono</dt><dd>
                            @if ($client->telefono_contacto)
                                <a href="tel:{{ preg_replace('/[^\d+]/', '', $client->telefono_contacto) }}" class="ct-detail-link">{{ $client->telefono_contacto }}</a>
                            @else
                                Sin teléfono
                            @endif
                        </dd></div>
                        <div class="is-wide"><dt>Correo</dt><dd>
                            @if ($client->correo_contacto)
                                <a href="mailto:{{ $client->correo_contacto }}" class="ct-detail-link">{{ $client->correo_contacto }}</a>
                            @else
                                Sin correo
                            @endif
                        </dd></div>
                    </dl>
                    @if ($client->notas_internas)
                        <p class="ct-client-notes">{{ $client->notas_internas }}</p>
                    @endif
                    <button type="button" wire:click="editContact" @class(['ct-detail-btn', 'ct-detail-btn-primary' => $missing !== []])>{{ $missing ? 'Añadir '.implode(' y ', $missing) : 'Editar contacto' }}</button>
                </div>
            @endif

            @unless ($creating)
                {{-- Locales --}}
                <section class="ct-client-section" aria-labelledby="ct-client-locals-title">
                    <h3 id="ct-client-locals-title">Locales</h3>
                    @if ($client->locales->isNotEmpty() || $editing === 'local:new')
                        <ul class="ct-client-rows">
                            @foreach ($client->locales as $local)
                                @php $state = \App\Filament\Resources\ClienteResource\Pages\ListClientes::pageState($local); @endphp
                                <li wire:key="detail-local-{{ $local->id }}">
                                    @if ($editing === 'local:'.$local->id)
                                        @include('filament.resources.cliente-resource.pages.partials.local-form', ['isNew' => false])
                                    @else
                                        <div class="ct-client-row">
                                            <div class="min-w-0">
                                                <p class="ct-client-row-name">{{ $local->nombre_interno }}</p>
                                                <p class="ct-client-meta">{{ $local->direccion_operativa ?: 'Sin dirección' }}</p>
                                            </div>
                                            <span class="ct-local-chip is-{{ $state['tone'] }}">{{ $state['label'] }}</span>
                                            <div class="ct-client-row-actions">
                                                @if ($local->pagina)
                                                    <a href="{{ \App\Filament\Pages\PublicacionesSitio::getUrl(['pagina' => $local->pagina->id]) }}" wire:navigate class="ct-detail-icon" aria-label="Abrir la página de {{ $local->nombre_interno }}" title="Abrir página">
                                                        <svg aria-hidden="true" viewBox="0 0 20 20" fill="none"><path d="M8 5h7v7M15 5l-9 9" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"/></svg>
                                                    </a>
                                                @else
                                                    <a href="{{ \App\Filament\Resources\PaginaResource::getUrl('create', ['local_id' => $local->id]) }}" wire:navigate class="ct-client-mini">Crear página</a>
                                                @endif
                                                <button type="button" wire:click="editLocal('{{ $local->id }}')" class="ct-detail-icon" aria-label="Editar {{ $local->nombre_interno }}" title="Editar local">
                                                    <svg aria-hidden="true" viewBox="0 0 20 20" fill="none"><path d="m12.5 5.5 2 2M4.5 15.5l1-3.5 7.5-7.5 2.5 2.5-7.5 7.5-3.5 1Z" stroke="currentColor" stroke-width="1.5" stroke-linejoin="round"/></svg>
                                                </button>
                                            </div>
                                        </div>
                                    @endif
                                </li>
                            @endforeach
                            @if ($editing === 'local:new')
                                <li wire:key="detail-local-new">@include('filament.resources.cliente-resource.pages.partials.local-form', ['isNew' => true])</li>
                            @endif
                        </ul>
                    @else
                        <p class="ct-detail-muted">Este cliente todavía no tiene locales.</p>
                    @endif
                    @if ($editing !== 'local:new')
                        <button type="button" wire:click="addLocal" class="ct-client-add">
                            <svg aria-hidden="true" viewBox="0 0 20 20" fill="none"><path d="M10 4.5v11M4.5 10h11" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"/></svg>
                            Agregar local
                        </button>
                    @endif
                </section>

                {{-- Compras --}}
                <section class="ct-client-section" aria-labelledby="ct-client-buys-title">
                    <h3 id="ct-client-buys-title">Compras</h3>
                    @if ($purchases === [])
                        <p class="ct-detail-muted">Sin compras confirmadas.</p>
                    @else
                        <div class="ct-detail-sold">
                            <ul>
                                @foreach ($purchases as $line)
                                    <li><span>{{ $line['fecha'] ?? '—' }} · {{ $line['cantidad'] }} × {{ $line['producto'] }} <small>({{ $line['local'] }})</small></span><span>${{ number_format($line['subtotal'], 0, ',', '.') }}</span></li>
                                @endforeach
                            </ul>
                            <p><span>Total comprado</span><strong>${{ number_format($purchaseTotal, 0, ',', '.') }}</strong></p>
                        </div>
                    @endif
                </section>
            @endunless
        </div>
    </section>
</div>
