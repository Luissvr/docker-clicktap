<?php

namespace App\Livewire;

use App\Support\CatalogConnection;
use App\Support\CatalogSyncState;
use App\Support\PublicationHistory;
use App\Support\PublicationQueue;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Locked;
use Livewire\Component;

class PublicationActivity extends Component
{
    private const PER_PAGE = 5;

    #[Locked]
    public ?string $pageId = null;

    public int $historyPage = 1;

    public function goToPage(int $page): void
    {
        $this->historyPage = max(1, $page);
    }

    public function render(): View
    {
        abort_unless(auth()->user()?->activo, 403);

        $activity = app(PublicationHistory::class)->recent($this->pageId);
        $status = app(PublicationQueue::class)->status();
        foreach (['running', 'pending', 'trackingTask'] as $key) {
            $operation = $status[$key] ?? null;
            if ($operation && ($this->pageId === null || ($operation['page_id'] ?? null) === $this->pageId)) {
                array_unshift($activity, $operation + ['state' => $key]);
            }
        }

        $syncEnabled = CatalogConnection::enabled();
        $sync = $syncEnabled ? app(CatalogSyncState::class)->status() : [];
        $latest = $activity[0] ?? null;

        // El sondeo puede acortar la lista: la página pedida se ajusta a lo que hay.
        $pages = max(1, (int) ceil(count($activity) / self::PER_PAGE));
        $this->historyPage = min(max(1, $this->historyPage), $pages);

        return view('livewire.publication-activity', [
            'activity' => array_slice($activity, ($this->historyPage - 1) * self::PER_PAGE, self::PER_PAGE),
            'pages' => $pages,
            'total' => count($activity),
            'syncEnabled' => $syncEnabled,
            'sync' => $sync,
            'publicationStatus' => $status,
            'latestOperation' => $latest,
            'supabaseUrl' => $this->serviceUrl(config('services.supabase.dashboard_url'), 'supabase.com'),
            'cloudflareUrl' => $this->serviceUrl(config('services.cloudflare.dashboard_url'), 'dash.cloudflare.com'),
        ]);
    }

    private function serviceUrl(mixed $value, string $host): ?string
    {
        if (! is_string($value) || ! filter_var($value, FILTER_VALIDATE_URL)) {
            return null;
        }

        return parse_url($value, PHP_URL_SCHEME) === 'https' && parse_url($value, PHP_URL_HOST) === $host
            ? $value
            : null;
    }
}
