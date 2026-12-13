<?php

namespace Tests;

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Facades\Http;
use RuntimeException;

abstract class TestCase extends BaseTestCase
{
    /** Servidores PostgreSQL que una prueba puede tocar: solo el contenedor o la máquina local. */
    public const LOCAL_HOSTS = ['clicktap_db', 'db', 'localhost', '127.0.0.1', '::1'];

    /** Destino sin servicio para que cualquier uso accidental de Supabase falle de inmediato. */
    public const UNREACHABLE_ENDPOINT = 'http://127.0.0.1:9';

    /**
     * Crea la aplicación de pruebas sin depender de las opciones con que se lance el comando.
     *
     * El .env del panel puede contener las credenciales de Supabase, así que la base, el usuario
     * y la contraseña se reemplazan siempre por los del PostgreSQL local antes de cargarlo.
     */
    public function createApplication(): Application
    {
        $usesPostgres = getenv('CLICKTAP_TEST_DATABASE') === 'postgres';
        $connection = $usesPostgres ? 'pgsql' : 'sqlite';

        $this->setEnvironment('DB_CONNECTION', $connection);
        $this->setEnvironment('AUTH_DB_CONNECTION', $connection);
        $this->setEnvironment('DB_DATABASE', $usesPostgres ? 'clicktap_test' : ':memory:');
        $this->setEnvironment('DB_URL', '');
        $this->setEnvironment('DB_HOST', getenv('LOCAL_DB_HOST') ?: 'clicktap_db');
        $this->setEnvironment('DB_PORT', getenv('LOCAL_DB_PORT') ?: '5432');
        $this->setEnvironment('DB_USERNAME', getenv('LOCAL_DB_USERNAME') ?: 'clicktap_user');
        $this->setEnvironment('DB_PASSWORD', getenv('LOCAL_DB_PASSWORD') ?: 'clicktap_secret');
        $this->setEnvironment('DB_SCHEMA', 'public');
        $this->setEnvironment('DB_SSLMODE', 'disable');
        $this->setEnvironment('CLICKTAP_LOCAL_CATALOG', 'false');
        $this->setEnvironment('CLICKTAP_SYNC_CACHE_STORE', 'array');
        $this->setEnvironment('CLICKTAP_PUBLICATION_STORE', 'array');
        $this->setEnvironment('CLICKTAP_MEDIA_DISK', 'public');

        $app = parent::createApplication();
        $this->isolateFromExternalServices($app);

        return $app;
    }

    /**
     * Ninguna prueba sale a internet: cada petición debe estar simulada con Http::fake().
     */
    protected function setUp(): void
    {
        parent::setUp();

        Http::preventStrayRequests();
    }

    /**
     * Detiene las pruebas si apuntan a una base externa y deja sin destino real a Supabase,
     * GitHub, Cloudflare y los servicios de investigación aunque el .env tenga credenciales.
     */
    private function isolateFromExternalServices(Application $app): void
    {
        $config = $app['config'];
        if ($app->configurationIsCached()) {
            throw new RuntimeException('Las pruebas no pueden usar la configuración en caché. Ejecuta php artisan config:clear.');
        }

        $default = $config->get('database.default');
        $database = $config->get("database.connections.{$default}.database");
        $allowed = match ($default) {
            'sqlite' => $database === ':memory:',
            'pgsql' => $database === 'clicktap_test' && in_array($config->get('database.connections.pgsql.host'), self::LOCAL_HOSTS, true),
            default => false,
        };
        if (! $allowed) {
            throw new RuntimeException('Las pruebas solo pueden usar SQLite en memoria o la base clicktap_test del PostgreSQL local.');
        }
        if (! in_array($config->get('database.connections.local.host'), self::LOCAL_HOSTS, true)) {
            throw new RuntimeException('La conexión local de pruebas apunta a un servidor externo; se detienen las pruebas.');
        }

        $config->set([
            'auth.database_connection' => $default,
            'clicktap.local_catalog' => false,
            'database.connections.supabase.url' => null,
            'database.connections.supabase.host' => '127.0.0.1',
            'database.connections.supabase.port' => '9',
            'database.connections.supabase.username' => 'clicktap_test',
            'database.connections.supabase.password' => '',
            'database.connections.supabase.sslmode' => 'disable',
            'filesystems.disks.supabase.key' => 'test',
            'filesystems.disks.supabase.secret' => 'test',
            'filesystems.disks.supabase.endpoint' => self::UNREACHABLE_ENDPOINT,
            'services.github.token' => null,
            'services.cloudflare.token' => null,
            'services.openrouter.key' => null,
            'services.brave.key' => null,
        ]);
    }

    private function setEnvironment(string $name, string $value): void
    {
        putenv("{$name}={$value}");
        $_ENV[$name] = $value;
        $_SERVER[$name] = $value;
    }
}
