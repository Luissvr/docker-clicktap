<?php

namespace App\Console\Commands;

use App\Models\Pagina;
use App\Models\User;
use App\Support\CatalogConnection;
use App\Support\PublicationQueue;
use App\Support\Research\BusinessResearchQueue;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use PDO;
use Throwable;

#[Signature('clicktap:check-production')]
#[Description('Comprueba que el servidor está listo para producción: entorno, base propia, archivos, seguridad y procesos')]
class CheckProductionReadiness extends Command
{
    private const PASSED = 'OK';

    private const WARNING = 'Aviso';

    private const FAILED = 'Falla';

    /** @var list<array{string, string, string}> */
    private array $rows = [];

    /**
     * Revisa la configuración sin mostrar secretos: solo nombres de variables y estados.
     */
    public function handle(PublicationQueue $publications, BusinessResearchQueue $research): int
    {
        $this->checkEnvironment();
        $databaseResponds = $this->checkDatabase();
        $this->checkMedia($databaseResponds);
        $this->checkSecurity();
        $this->checkProcesses($publications, $research);
        $this->checkIntegrations();

        $this->table(['Comprobación', 'Estado', 'Detalle'], $this->rows);
        $failures = count(array_filter($this->rows, fn (array $row): bool => $row[1] === self::FAILED));
        $warnings = count(array_filter($this->rows, fn (array $row): bool => $row[1] === self::WARNING));
        if ($failures > 0) {
            $this->error("No está listo para producción: {$failures} fallas y {$warnings} avisos.");

            return self::FAILURE;
        }
        $warnings > 0
            ? $this->warn("Listo para producción, con {$warnings} avisos por revisar.")
            : $this->info('Listo para producción.');

        return self::SUCCESS;
    }

    private function checkEnvironment(): void
    {
        $this->add('Entorno', app()->isProduction(), 'production', 'APP_ENV='.app()->environment().'; usa production');
        $this->add('Modo depuración', ! config('app.debug'), 'Desactivado', 'APP_DEBUG=true muestra errores internos; usa false');
        $this->add('Clave de la aplicación', filled(config('app.key')), 'Configurada', 'Falta APP_KEY; genera una con php artisan key:generate --show');
        $this->add('Dirección pública', str_starts_with((string) config('app.url'), 'https://'), (string) config('app.url'), 'APP_URL debe empezar con https://');
        $this->add('Configuración en caché', app()->configurationIsCached(), 'Sí', 'Ejecuta php artisan optimize al desplegar', self::WARNING);
    }

    private function checkDatabase(): bool
    {
        $this->add('Base propia', ! CatalogConnection::enabled(), 'Sin copia local ni Supabase', 'CLICKTAP_LOCAL_CATALOG=true; en el servidor debe ser false');

        $connection = DB::connection();
        if (str_contains((string) config('database.connections.'.$connection->getName().'.host'), 'supabase')) {
            $this->add('Base de datos', false, '', 'DB_HOST todavía apunta a Supabase');

            return false;
        }
        try {
            $connection->select('select 1');
        } catch (Throwable) {
            $this->add('Base de datos', false, '', 'No responde: revisa DB_HOST, las credenciales y el contenedor db');

            return false;
        }
        $driver = $connection->getDriverName();
        $version = (string) $connection->getPdo()->getAttribute(PDO::ATTR_SERVER_VERSION);
        $this->add('Base de datos', $driver === 'pgsql', 'PostgreSQL '.$version, "Responde, pero se esperaba PostgreSQL ({$driver})", self::WARNING);

        $migrator = app('migrator');
        if (! $migrator->repositoryExists()) {
            $this->add('Migraciones', false, '', 'Falta la tabla migrations: restaura la base o ejecuta php artisan migrate --force');

            return true;
        }
        $pending = array_diff(array_keys($migrator->getMigrationFiles([database_path('migrations')])), $migrator->getRepository()->getRan());
        $this->add('Migraciones', $pending === [], 'Al día', count($pending).' pendientes: ejecuta php artisan migrate --force');

        $activeUsers = User::query()->where('activo', true)->count();
        $this->add('Cuentas activas', $activeUsers > 0, (string) $activeUsers, 'No hay usuarios activos: crea uno con clicktap:create-partner');

        return true;
    }

    private function checkMedia(bool $databaseResponds): void
    {
        $disk = (string) config('clicktap.media_disk');
        if ($disk === 'supabase') {
            $this->add('Archivos de páginas', false, '', 'CLICKTAP_MEDIA_DISK=supabase; usa public tras migrar los archivos');
        } else {
            try {
                $storage = Storage::disk($disk);
                $writable = $storage->put('.clicktap-check', 'ok') && $storage->get('.clicktap-check') === 'ok';
                $storage->delete('.clicktap-check');
            } catch (Throwable) {
                $writable = false;
            }
            $this->add('Archivos de páginas', $writable, "Disco «{$disk}» con escritura", "No se puede escribir en el disco «{$disk}»");
            if ($disk === 'public') {
                $this->add('Enlace público de archivos', file_exists(public_path('storage')), 'public/storage', 'Falta public/storage: ejecuta php artisan storage:link');
            }
        }

        if ($databaseResponds) {
            $onSupabase = Pagina::query()->where('logo_disk', 'supabase')->whereNotNull('logo_path')->count();
            $this->add('Logos en Supabase', $onSupabase === 0, 'Ninguno', "{$onSupabase} páginas: ejecuta clicktap:migrate-media-from-supabase --apply", self::WARNING);
        }
    }

    private function checkSecurity(): void
    {
        $this->add('Cookie de sesión segura', (bool) config('session.secure'), 'Solo por HTTPS', 'SESSION_SECURE_COOKIE=true');
        $proxies = config('trustedproxy.proxies');
        $this->add('Proxies de confianza', filled($proxies), is_string($proxies) ? $proxies : 'Configurados', 'Sin TRUSTED_PROXIES: detrás del túnel no se detectará HTTPS', self::WARNING);
    }

    private function checkProcesses(PublicationQueue $publications, BusinessResearchQueue $research): void
    {
        $this->add('Publicador', $publications->status()['workerAvailable'], 'Con señal reciente', 'Sin señal: revisa el contenedor publication-worker', self::WARNING);
        $this->add('Investigación de negocios', $research->status()['workerAvailable'], 'Con señal reciente', 'Sin señal: revisa el contenedor research-worker', self::WARNING);
    }

    private function checkIntegrations(): void
    {
        $github = filled(config('services.github.token')) && filled(config('services.github.repository'));
        $this->add('Publicación en GitHub', $github, (string) config('services.github.repository'), 'Faltan GITHUB_API_TOKEN o GITHUB_REPOSITORY: no se podrá publicar', self::WARNING);
        $cloudflare = filled(config('services.cloudflare.account_id')) && filled(config('services.cloudflare.pages_project')) && filled(config('services.cloudflare.token'));
        $this->add('Seguimiento de Cloudflare', $cloudflare, 'Configurado', 'Faltan credenciales de Cloudflare Pages: no se verificará el despliegue', self::WARNING);
    }

    private function add(string $check, bool $passed, string $detail, string $problem, string $severity = self::FAILED): void
    {
        $this->rows[] = $passed ? [$check, self::PASSED, $detail] : [$check, $severity, $problem];
    }
}
