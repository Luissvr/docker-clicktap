<x-filament-panels::page>
    <div class="rounded-xl border border-ct-line bg-white p-8 shadow-sm">
        <div class="max-w-xl">
            <span class="inline-flex items-center gap-1.5 rounded-full bg-[#EDF3FF] px-3 py-1 text-xs font-semibold text-[#1E40AF]">
                <span class="h-1.5 w-1.5 rounded-full bg-[#1E40AF]"></span>
                En preparación
            </span>
            <h2 class="mt-4 text-xl font-bold tracking-tight text-ct-ink">
                {{ static::getTitle() }}
            </h2>
            <p class="mt-2 text-sm leading-relaxed text-ct-muted">
                Este módulo está planificado en el sistema ClickTap y su interfaz completa se habilitará próximamente. Puedes navegar por las secciones activas desde la barra superior.
            </p>
            <div class="mt-6 flex items-center gap-3">
                <a href="{{ route('filament.admin.pages.dashboard') }}" class="inline-flex items-center justify-center rounded-lg bg-ct-blue px-4 py-2.5 text-sm font-semibold text-white shadow-sm hover:brightness-95 transition">
                    Volver a Inicio
                </a>
            </div>
        </div>
    </div>
</x-filament-panels::page>
