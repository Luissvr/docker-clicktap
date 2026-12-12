<?php

namespace App\Console\Commands;

use App\Models\EnlacePagina;
use App\Models\Pagina;
use App\Support\CatalogConnection;
use App\Support\LogoCache;
use App\Support\MenuFile;
use App\Support\PublishedRepositoryFile;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Throwable;

#[Signature('clicktap:migrate-media-from-supabase {--apply : Copiar, verificar y actualizar las páginas; sin esta opción solo informa}')]
#[Description('Copia logos y menús del almacenamiento de Supabase al disco del servidor sin sobrescribir archivos distintos')]
class MigrateMediaFromSupabase extends Command
{
    private const SOURCE_DISK = 'supabase';

    private const RECOVERABLE = 'Por recuperar de la publicación';

    /** @var array<string, array<string, list<string>>> */
    private array $results = ['Logos' => [], 'Menús' => []];

    /**
     * Copia cada archivo al disco configurado en CLICKTAP_MEDIA_DISK y, para los logos, cambia
     * el disco de la página sin tocar su revisión: es una reubicación, no una edición.
     * Lo que ya no está en Supabase se recupera de la caché local o de la última publicación en GitHub.
     */
    public function handle(LogoCache $cache, PublishedRepositoryFile $published): int
    {
        if (CatalogConnection::enabled()) {
            $this->error('Ejecuta este comando en el servidor con base propia (CLICKTAP_LOCAL_CATALOG=false). Con la copia local activa, el cambio afectaría a quienes aún leen de Supabase.');

            return self::FAILURE;
        }
        $targetName = (string) config('clicktap.media_disk');
        if ($targetName === '' || $targetName === self::SOURCE_DISK) {
            $this->error('Configura CLICKTAP_MEDIA_DISK con el disco del servidor (public) antes de migrar.');

            return self::FAILURE;
        }

        $apply = (bool) $this->option('apply');
        $target = Storage::disk($targetName);
        $source = Storage::disk(self::SOURCE_DISK);

        $pages = Pagina::query()->where('logo_disk', self::SOURCE_DISK)->whereNotNull('logo_path')->orderBy('slug')->get();
        foreach ($pages as $page) {
            $this->record('Logos', $this->migrateLogo($page, $source, $target, $targetName, $cache, $published, $apply), $page->slug);
        }

        $menus = EnlacePagina::query()->with('pagina')->where('tipo', 'menu')->whereNotNull('archivo_path')
            ->orderBy('archivo_path')->get()->groupBy('archivo_path');
        foreach ($menus as $path => $links) {
            $owners = $links->pluck('pagina')->filter()->unique('id')->values();
            $this->record('Menús', $this->migrateMenu((string) $path, $owners, $source, $target, $published, $apply), (string) $path);
        }

        return $this->report($apply, $targetName);
    }

    private function migrateLogo(Pagina $page, Filesystem $source, Filesystem $target, string $targetName, LogoCache $cache, PublishedRepositoryFile $published, bool $apply): string
    {
        $path = (string) $page->logo_path;
        if (preg_match('~^https?://~i', $path)) {
            return 'Externo (revisar a mano)';
        }
        if (! $this->isSafeRelativePath($path)) {
            return 'Ruta no válida';
        }

        try {
            if (! $apply) {
                $planned = $this->plannedResult($path, $source, $target, $cache->isCached($page));

                return $planned === 'Sin origen' && $published->isAvailableFor($page) ? self::RECOVERABLE : $planned;
            }
            $contents = $source->exists($path) ? $source->get($path) : null;
            if (! is_string($contents)) {
                $recovered = $cache->path($page, retryMissing: true);
                $contents = $recovered !== null ? file_get_contents($recovered) : null;
            }
            if (! is_string($contents)) {
                return 'Sin origen';
            }
            $result = $this->copyVerified($path, $contents, $target);
            if ($result === 'Conflicto') {
                return $result;
            }
            $updated = Pagina::query()->toBase()
                ->where('id', $page->getKey())
                ->where('logo_disk', self::SOURCE_DISK)
                ->where('logo_path', $path)
                ->update(['logo_disk' => $targetName]);
            if ($updated !== 1) {
                throw new RuntimeException('La página cambió durante la copia.');
            }

            return $result;
        } catch (Throwable $exception) {
            report($exception);

            return 'Error';
        }
    }

    /**
     * @param  Collection<int, Pagina>  $owners  Páginas que enlazan el menú, por si hay que recuperarlo de su publicación.
     */
    private function migrateMenu(string $path, Collection $owners, Filesystem $source, Filesystem $target, PublishedRepositoryFile $published, bool $apply): string
    {
        if (! MenuFile::isValidPath($path)) {
            return 'Ruta no válida';
        }

        try {
            if (! $apply) {
                $planned = $this->plannedResult($path, $source, $target, false);

                return $planned === 'Sin origen' && $owners->contains(fn (Pagina $page): bool => $published->isAvailableFor($page))
                    ? self::RECOVERABLE
                    : $planned;
            }
            $contents = $source->exists($path) ? $source->get($path) : null;
            if (! is_string($contents) && $target->exists($path)) {
                return 'Ya presente';
            }
            foreach ($owners as $page) {
                if (is_string($contents)) {
                    break;
                }
                $contents = $published->fetch($page, 'public/generated/menus/'.rawurlencode($page->slug).'/'.basename($path), MenuFile::MAX_UPLOAD_KB * 1024);
            }
            if (! is_string($contents)) {
                return 'Sin origen';
            }

            return $this->copyVerified($path, $contents, $target);
        } catch (Throwable $exception) {
            report($exception);

            return 'Error';
        }
    }

    private function plannedResult(string $path, Filesystem $source, Filesystem $target, bool $cachedLocally): string
    {
        if ($target->exists($path)) {
            return 'Ya en destino (se comparará)';
        }
        if ($source->exists($path)) {
            return 'Por copiar';
        }

        return $cachedLocally ? 'Por recuperar de la caché local' : 'Sin origen';
    }

    private function copyVerified(string $path, string $contents, Filesystem $target): string
    {
        $expected = hash('sha256', $contents);
        if ($target->exists($path)) {
            return hash_equals($expected, hash('sha256', (string) $target->get($path))) ? 'Ya presente' : 'Conflicto';
        }
        if (! $target->put($path, $contents) || ! hash_equals($expected, hash('sha256', (string) $target->get($path)))) {
            throw new RuntimeException('La copia no coincide con el original.');
        }

        return 'Copiado';
    }

    private function isSafeRelativePath(string $path): bool
    {
        return $path !== '' && ! str_starts_with($path, '/') && ! str_contains($path, '..') && ! str_contains($path, '\\');
    }

    private function record(string $type, string $result, string $item): void
    {
        $this->results[$type][$result][] = $item;
    }

    private function report(bool $apply, string $targetName): int
    {
        $rows = [];
        foreach ($this->results as $type => $results) {
            foreach ($results as $result => $items) {
                $rows[] = [$type, $result, count($items)];
            }
        }
        $this->info(($apply ? 'Migración' : 'Simulación').' hacia el disco «'.$targetName.'»:');
        $rows === [] ? $this->info('No hay logos ni menús en Supabase.') : $this->table(['Tipo', 'Resultado', 'Cantidad'], $rows);

        $failed = false;
        foreach ($this->results as $type => $results) {
            foreach (['Conflicto', 'Error', 'Ruta no válida'] as $problem) {
                if (! empty($results[$problem])) {
                    $failed = true;
                    $this->error("{$type} · {$problem}: ".implode(', ', $results[$problem]));
                }
            }
            foreach (['Sin origen', 'Externo (revisar a mano)'] as $warning) {
                if (! empty($results[$warning])) {
                    $this->warn("{$type} · {$warning}: ".implode(', ', $results[$warning]));
                }
            }
        }
        if (! $apply) {
            $this->info('Simulación: no se copiaron archivos ni se modificaron páginas. Repite con --apply.');
        } elseif ($failed) {
            $this->error('Quedaron elementos sin migrar. Los originales de Supabase no se tocaron; corrige y vuelve a ejecutar.');
        } else {
            $this->info('Archivos verificados en el disco del servidor. Los originales de Supabase no se tocaron.');
        }

        return $failed ? self::FAILURE : self::SUCCESS;
    }
}
