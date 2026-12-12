<?php

namespace App\Filament\Resources\ClienteResource\Pages;

use App\Filament\Resources\ClienteResource;
use App\Models\Cliente;
use App\Models\LocalNegocio;
use App\Support\BusinessLedger;
use App\Support\CatalogConnection;
use App\Support\FieldSaleService;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\Page;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;
use Livewire\Attributes\Url;
use Livewire\WithPagination;

/**
 * Clientes y sus locales en una sola vista: tarjetas por cliente, detalle en modal
 * y edición de contacto y locales sin salir de la lista.
 */
class ListClientes extends Page
{
    use WithPagination;

    /** Filtros de la barra de chips. */
    public const FILTERS = ['all', 'incomplete', 'no_locals', 'for_sale', 'orphans'];

    protected static string $resource = ClienteResource::class;

    protected static string $view = 'filament.resources.cliente-resource.pages.clientes';

    protected static ?string $title = 'Clientes';

    protected ?string $maxContentWidth = 'full';

    #[Url(except: '')]
    public string $search = '';

    #[Url(except: 'all')]
    public string $filter = 'all';

    #[Url(except: 'recent')]
    public string $sort = 'recent';

    #[Url(as: 'cliente', except: '')]
    public string $openClientId = '';

    /** Formulario abierto en el detalle: '', 'contact', 'local:new' o 'local:{id}'. */
    public string $editing = '';

    /** @var array{nombre?: string, nombre_contacto?: string, telefono_contacto?: string, correo_contacto?: string, notas_internas?: string} */
    public array $contact = [];

    #[Locked]
    public int $contactRevision = 0;

    /** @var array{nombre_interno?: string, direccion_operativa?: string, notas_internas?: string} */
    public array $localForm = [];

    #[Locked]
    public int $localRevision = 0;

    /** @var array<string, string> Cliente elegido para cada local sin cliente. */
    public array $assignments = [];

    public function mount(): void
    {
        Gate::authorize('viewAny', Cliente::class);
        if (! in_array($this->filter, self::FILTERS, true)) {
            $this->filter = 'all';
        }
        if ($this->openClientId !== '' && ! Cliente::query()->whereKey($this->openClientId)->exists()) {
            $this->openClientId = '';
        }
    }

    #[On('catalog-synced')]
    public function refreshCatalog(): void
    {
        $this->resetPage();
    }

    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    public function updatedSort(): void
    {
        $this->resetPage();
    }

    public function toggleFilter(string $filter): void
    {
        abort_unless(in_array($filter, self::FILTERS, true), 404);
        $this->filter = $this->filter === $filter ? 'all' : $filter;
        $this->resetPage();
    }

    public function clearFilters(): void
    {
        $this->search = '';
        $this->filter = 'all';
        $this->sort = 'recent';
        $this->resetPage();
    }

    public function openClient(string $clientId): void
    {
        Gate::authorize('view', $client = Cliente::query()->findOrFail($clientId));
        $this->openClientId = $client->getKey();
        $this->cancelEdit();
    }

    public function closeClient(): void
    {
        $this->openClientId = '';
        $this->cancelEdit();
    }

    public function newClient(): void
    {
        Gate::authorize('create', Cliente::class);
        $this->openClientId = 'new';
        $this->editing = 'contact';
        $this->contact = ['nombre' => trim($this->search), 'nombre_contacto' => '', 'telefono_contacto' => '', 'correo_contacto' => '', 'notas_internas' => ''];
        $this->contactRevision = 0;
        $this->resetErrorBag();
    }

    public function editContact(): void
    {
        $client = $this->currentClient();
        Gate::authorize('update', $client);
        $this->contact = $client->only(['nombre', 'nombre_contacto', 'telefono_contacto', 'correo_contacto', 'notas_internas']);
        $this->contact = array_map(fn (?string $value): string => (string) $value, $this->contact);
        $this->contactRevision = (int) $client->revision;
        $this->editing = 'contact';
        $this->resetErrorBag();
    }

    public function saveContact(): void
    {
        $data = $this->validate([
            'contact.nombre' => ['required', 'string', 'max:255'],
            'contact.nombre_contacto' => ['nullable', 'string', 'max:255'],
            'contact.telefono_contacto' => ['nullable', 'string', 'max:50'],
            'contact.correo_contacto' => ['nullable', 'email', 'max:255'],
            'contact.notas_internas' => ['nullable', 'string', 'max:5000'],
        ], attributes: [
            'contact.nombre' => 'nombre', 'contact.telefono_contacto' => 'teléfono', 'contact.correo_contacto' => 'correo',
        ])['contact'];
        $data = array_map(fn (?string $value): ?string => trim((string) $value) === '' ? null : trim((string) $value), $data);

        if ($this->openClientId === 'new') {
            Gate::authorize('create', Cliente::class);
            $client = CatalogConnection::transaction(fn (): Cliente => Cliente::query()->create($data));
            $this->openClientId = $client->getKey();
            Notification::make()->success()->title('Cliente «'.$client->nombre.'» creado')->send();
        } else {
            $client = $this->currentClient();
            Gate::authorize('update', $client);
            CatalogConnection::transaction(function () use ($client, $data): Cliente {
                $this->guardRevision($client, $this->contactRevision, 'contact.nombre');
                $client->fill($data)->save();

                return $client;
            });
            Notification::make()->success()->title('Contacto guardado')->send();
        }

        $this->cancelEdit();
    }

    public function addLocal(): void
    {
        Gate::authorize('create', LocalNegocio::class);
        $this->currentClient();
        $this->localForm = ['nombre_interno' => '', 'direccion_operativa' => '', 'notas_internas' => ''];
        $this->localRevision = 0;
        $this->editing = 'local:new';
        $this->resetErrorBag();
    }

    public function editLocal(string $localId): void
    {
        $local = $this->clientLocal($localId);
        Gate::authorize('update', $local);
        $this->localForm = array_map(fn (?string $value): string => (string) $value, $local->only(['nombre_interno', 'direccion_operativa', 'notas_internas']));
        $this->localRevision = (int) $local->revision;
        $this->editing = 'local:'.$local->getKey();
        $this->resetErrorBag();
    }

    public function saveLocal(): void
    {
        $data = $this->validate([
            'localForm.nombre_interno' => ['required', 'string', 'max:255'],
            'localForm.direccion_operativa' => ['nullable', 'string', 'max:255'],
            'localForm.notas_internas' => ['nullable', 'string', 'max:5000'],
        ], attributes: ['localForm.nombre_interno' => 'nombre del local', 'localForm.direccion_operativa' => 'dirección'])['localForm'];
        $data = array_map(fn (?string $value): ?string => trim((string) $value) === '' ? null : trim((string) $value), $data);

        if ($this->editing === 'local:new') {
            Gate::authorize('create', LocalNegocio::class);
            $client = $this->currentClient();
            CatalogConnection::transaction(fn (): LocalNegocio => LocalNegocio::query()->create($data + ['cliente_id' => $client->getKey()]));
            Notification::make()->success()->title('Local agregado')->send();
        } elseif (str_starts_with($this->editing, 'local:')) {
            $local = $this->clientLocal(Str::after($this->editing, 'local:'));
            Gate::authorize('update', $local);
            CatalogConnection::transaction(function () use ($local, $data): LocalNegocio {
                $this->guardRevision($local, $this->localRevision, 'localForm.nombre_interno');
                $local->fill($data)->save();

                return $local;
            });
            Notification::make()->success()->title('Local guardado')->send();
        } else {
            abort(409);
        }

        $this->cancelEdit();
    }

    public function cancelEdit(): void
    {
        $this->editing = '';
        $this->contact = [];
        $this->localForm = [];
        $this->resetErrorBag();
        if ($this->openClientId === 'new') {
            $this->openClientId = '';
        }
    }

    /**
     * Asigna un local sin cliente al cliente elegido en su selector.
     */
    public function updatedAssignments(mixed $clientId, string $localId): void
    {
        if (! is_string($clientId) || $clientId === '') {
            return;
        }
        $local = LocalNegocio::query()->whereKey($localId)->whereNull('cliente_id')->firstOrFail();
        Gate::authorize('update', $local);
        $client = Cliente::query()->findOrFail($clientId);
        CatalogConnection::transaction(function () use ($local, $client): LocalNegocio {
            $local->cliente_id = $client->getKey();
            $local->save();

            return $local;
        });
        unset($this->assignments[$localId]);
        Notification::make()->success()->title('«'.$local->nombre_interno.'» asignado a '.$client->nombre)->send();
    }

    /**
     * Crea un cliente con solo su nombre desde el selector de asignación y devuelve su id.
     */
    public function createClientFromSelector(string $name): string
    {
        Gate::authorize('create', Cliente::class);
        $name = trim($name);
        if ($name === '' || mb_strlen($name) > 255) {
            throw ValidationException::withMessages(['assignments' => 'Escribe un nombre de cliente de 1 a 255 caracteres.']);
        }
        $client = CatalogConnection::transaction(fn (): Cliente => Cliente::query()->create(['nombre' => $name]));
        Notification::make()->success()->title('Cliente «'.$name.'» creado')->send();

        return $client->getKey();
    }

    public function getViewData(): array
    {
        $counts = [
            'all' => Cliente::query()->count(),
            'incomplete' => $this->incomplete(Cliente::query())->count(),
            'no_locals' => Cliente::query()->doesntHave('locales')->count(),
            'for_sale' => $this->withPageForSale(Cliente::query())->count(),
            'orphans' => LocalNegocio::query()->whereNull('cliente_id')->count(),
        ];

        $orphans = null;
        $clients = null;
        if ($this->filter === 'orphans') {
            $orphans = LocalNegocio::query()->whereNull('cliente_id')->with('pagina')
                ->when($this->term() !== '', fn (Builder $query) => $this->like($query, ['nombre_interno', 'direccion_operativa']))
                ->latest('updated_at')->paginate(24);
        } else {
            $query = Cliente::query()->withCount('locales')->with(['locales' => fn ($query) => $query->orderBy('nombre_interno'), 'locales.pagina']);
            if ($this->term() !== '') {
                $query->where(fn (Builder $query) => $this->like($query, ['nombre', 'nombre_contacto', 'telefono_contacto', 'correo_contacto'])
                    ->orWhereHas('locales', fn (Builder $locals) => $this->like($locals, ['nombre_interno', 'direccion_operativa'])));
            }
            match ($this->filter) {
                'incomplete' => $this->incomplete($query),
                'no_locals' => $query->doesntHave('locales'),
                'for_sale' => $this->withPageForSale($query),
                default => null,
            };
            match ($this->sort) {
                'name' => $query->orderBy('nombre'),
                'oldest' => $query->oldest('created_at'),
                default => $query->latest('updated_at'),
            };
            $clients = $query->paginate(24);
        }

        $visibleIds = $clients?->getCollection()->modelKeys() ?? [];
        $detail = $this->openClientId !== '' && $this->openClientId !== 'new'
            ? Cliente::query()->with(['locales' => fn ($query) => $query->orderBy('nombre_interno'), 'locales.pagina'])->find($this->openClientId)
            : null;
        $position = $detail ? array_search($detail->getKey(), $visibleIds, true) : false;
        $totals = $this->salesTotals(array_values(array_unique([...$visibleIds, ...($detail ? [$detail->getKey()] : [])])));

        return [
            'clients' => $clients,
            'orphans' => $orphans,
            'counts' => $counts,
            'totals' => $totals,
            'detail' => $detail,
            'creating' => $this->openClientId === 'new',
            'purchases' => $detail ? $this->purchases($detail->getKey()) : [],
            'detailPrevId' => $position !== false && $position > 0 ? $visibleIds[$position - 1] : null,
            'detailNextId' => $position !== false && $position < count($visibleIds) - 1 ? $visibleIds[$position + 1] : null,
            'clientOptions' => $this->filter === 'orphans' ? Cliente::query()->orderBy('nombre')->pluck('nombre', 'id')->all() : [],
            'canCreate' => Gate::allows('create', Cliente::class),
        ];
    }

    /**
     * Estado comercial de la página de un local, para su chip.
     *
     * @return array{label: string, tone: string}
     */
    public static function pageState(LocalNegocio $local): array
    {
        $page = $local->pagina;

        return match (true) {
            ! $page => ['label' => 'Sin página', 'tone' => 'none'],
            $page->papelera_en !== null => ['label' => 'En papelera', 'tone' => 'none'],
            $page->estado_comercial === 'vendida' => ['label' => 'Vendida', 'tone' => 'sold'],
            $page->estado_comercial === 'rechazada' => ['label' => 'Rechazada', 'tone' => 'rejected'],
            default => ['label' => 'Por vender', 'tone' => 'sale'],
        };
    }

    private function currentClient(): Cliente
    {
        abort_if($this->openClientId === '' || $this->openClientId === 'new', 404);

        return Cliente::query()->findOrFail($this->openClientId);
    }

    private function clientLocal(string $localId): LocalNegocio
    {
        return LocalNegocio::query()->whereKey($localId)->where('cliente_id', $this->currentClient()->getKey())->firstOrFail();
    }

    /**
     * Impide guardar sobre un cambio más reciente de otro socio.
     */
    private function guardRevision(Model $record, int $loadedRevision, string $field): void
    {
        $current = $record->newQuery()->whereKey($record->getKey())->lockForUpdate()->first();
        if (! $current || (int) $current->revision !== $loadedRevision) {
            throw ValidationException::withMessages([
                $field => 'Otro socio modificó este registro mientras lo editabas. Cancela y vuelve a abrirlo para ver sus cambios.',
            ]);
        }
    }

    private function term(): string
    {
        return mb_strtolower(trim($this->search));
    }

    /**
     * @param  list<string>  $columns
     */
    private function like(Builder $query, array $columns): Builder
    {
        $term = '%'.str_replace(['%', '_'], ['\\%', '\\_'], $this->term()).'%';

        return $query->where(function (Builder $query) use ($columns, $term): void {
            foreach ($columns as $column) {
                $query->orWhereRaw('LOWER(COALESCE('.$column.", '')) LIKE ?", [$term]);
            }
        });
    }

    private function incomplete(Builder $query): Builder
    {
        return $query->where(fn (Builder $query) => $query
            ->whereNull('nombre_contacto')->orWhere('nombre_contacto', '')
            ->orWhereNull('telefono_contacto')->orWhere('telefono_contacto', ''));
    }

    private function withPageForSale(Builder $query): Builder
    {
        return $query->whereHas('locales.pagina', fn (Builder $pages) => $pages->where('estado_comercial', 'por_vender')->whereNull('papelera_en'));
    }

    /**
     * Total comprado por cliente (ventas confirmadas de las páginas de sus locales).
     *
     * @param  list<string>  $clientIds
     * @return array<string, int>
     */
    private function salesTotals(array $clientIds): array
    {
        if ($clientIds === []) {
            return [];
        }
        try {
            return app(BusinessLedger::class)->connection()->table('venta_items as vi')
                ->join('ventas as v', 'v.id', '=', 'vi.venta_id')
                ->join('paginas as p', 'p.id', '=', 'v.pagina_id')
                ->join('locales as l', 'l.id', '=', 'p.local_id')
                ->where('v.estado', 'confirmada')->whereIn('l.cliente_id', $clientIds)
                ->groupBy('l.cliente_id')
                ->selectRaw('l.cliente_id, SUM(vi.cantidad * vi.precio_unitario_clp) AS total')
                ->pluck('total', 'cliente_id')->map(fn (mixed $total): int => (int) $total)->all();
        } catch (\Throwable $exception) {
            report($exception);

            return [];
        }
    }

    /**
     * Compras confirmadas de un cliente: fecha, local, producto, cantidad y subtotal.
     *
     * @return list<array{fecha: ?string, local: string, producto: string, cantidad: int, subtotal: int}>
     */
    private function purchases(string $clientId): array
    {
        try {
            return app(BusinessLedger::class)->connection()->table('venta_items as vi')
                ->join('ventas as v', 'v.id', '=', 'vi.venta_id')
                ->join('paginas as p', 'p.id', '=', 'v.pagina_id')
                ->join('locales as l', 'l.id', '=', 'p.local_id')
                ->join('inventario_productos as i', 'i.id', '=', 'vi.producto_id')
                ->where('v.estado', 'confirmada')->where('l.cliente_id', $clientId)
                ->groupBy('v.id', 'v.confirmada_en', 'l.nombre_interno', 'i.sku', 'i.nombre')
                ->orderByDesc('v.confirmada_en')
                ->selectRaw('v.confirmada_en, l.nombre_interno, i.sku, i.nombre, SUM(vi.cantidad) AS cantidad, SUM(vi.cantidad * vi.precio_unitario_clp) AS subtotal')
                ->limit(20)->get()
                ->map(fn (object $row): array => [
                    'fecha' => $row->confirmada_en ? Carbon::parse($row->confirmada_en)->format('d/m/Y') : null,
                    'local' => (string) $row->nombre_interno,
                    'producto' => FieldSaleService::PRODUCTS[$row->sku]['nombre'] ?? $row->nombre,
                    'cantidad' => (int) $row->cantidad,
                    'subtotal' => (int) $row->subtotal,
                ])->all();
        } catch (\Throwable $exception) {
            report($exception);

            return [];
        }
    }
}
