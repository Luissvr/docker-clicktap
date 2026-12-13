<x-filament-panels::page>
    @php($money = fn (int $value): string => ($value < 0 ? '−$' : '$').number_format(abs($value), 0, ',', '.'))
    <div class="ct-home">
        <div class="ct-home-head">
            <p class="ct-home-hello">Hola, {{ \Illuminate\Support\Str::before(auth()->user()->name, ' ') }}</p>
            <button type="button" class="ct-inv-btn is-primary" wire:click="registerSale" wire:loading.attr="disabled">Registrar venta</button>
        </div>

        @if ($summary === null)
            <p class="ct-inv-card ct-home-empty">No se pudo cargar el resumen. Revisa la conexión y vuelve a cargar la página.</p>
        @else
            <section class="ct-inv-card">
                <h2>Por hacer</h2>
                @forelse ($summary['todo'] as $item)
                    @if ($item['url'])
                        <a class="ct-home-row" href="{{ $item['url'] }}">{{ $item['label'] }}<x-filament::icon icon="heroicon-m-chevron-right" /></a>
                    @else
                        <button type="button" class="ct-home-row is-bad" x-on:click="$dispatch('open-connection-panel')">{{ $item['label'] }}<x-filament::icon icon="heroicon-m-chevron-right" /></button>
                    @endif
                @empty
                    <p class="ct-home-empty">Todo al día.</p>
                @endforelse
            </section>

            <section class="ct-inv-card">
                <h2>Este mes</h2>
                <dl class="ct-home-figures">
                    <div><dt>Vendido</dt><dd>{{ $money($summary['revenue']) }}</dd></div>
                    <div><dt>Ganancia</dt><dd>{{ $summary['profit'] === null ? 'Faltan costos' : $money($summary['profit']) }}</dd></div>
                    <div><dt>Caja hoy</dt><dd>{{ $money($summary['cash']) }}</dd></div>
                </dl>
            </section>

            <div class="ct-inv-cols">
                <section class="ct-inv-card">
                    <h2>Por acabarse</h2>
                    @forelse ($summary['low'] as $product)
                        <a class="ct-home-row" href="{{ \App\Filament\Pages\StockTarjetas::getUrl(['item' => $product->id]) }}">
                            <span>{{ $product->nombre }}</span>
                            <span class="ct-home-meta">{{ $product->libre === 1 ? 'queda 1' : 'quedan '.$product->libre }}@if ($product->dias !== null), ~{{ $product->dias }} días @endif</span>
                        </a>
                    @empty
                        <p class="ct-home-empty">Nada bajo el mínimo.</p>
                    @endforelse
                </section>

                <section class="ct-inv-card">
                    <h2>Páginas</h2>
                    <a class="ct-home-row" href="{{ \App\Filament\Resources\PaginaResource::getUrl() }}"><span>Por vender</span><span class="ct-home-meta">{{ $summary['toSell'] }}</span></a>
                    <a class="ct-home-row" href="{{ \App\Filament\Resources\PaginaResource::getUrl() }}"><span>Vendidas</span><span class="ct-home-meta">{{ $summary['sold'] }}</span></a>
                </section>
            </div>
        @endif
    </div>
</x-filament-panels::page>
