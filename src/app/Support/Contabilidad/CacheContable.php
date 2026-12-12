<?php

namespace App\Support\Contabilidad;

use App\Models\Contabilidad\Asiento;
use App\Models\Contabilidad\AsientoLinea;
use App\Models\Contabilidad\Cuenta;
use App\Models\Contabilidad\Declaracion;
use App\Models\Contabilidad\Documento;
use App\Models\Contabilidad\Pago;
use App\Models\Contabilidad\Tercero;
use Carbon\Carbon;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon as LaravelCarbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use stdClass;
use Throwable;

/**
 * Guarda los reportes contables ya calculados para no repetir consultas remotas
 * en cada navegación. Toda escritura de un registro contable cambia la versión,
 * así que nunca se sirve un reporte de antes de un cambio hecho desde el panel.
 */
class CacheContable
{
    private const VERSION = 'contabilidad:version';

    private const MINUTOS = 10;

    /**
     * La caché global no deserializa clases (config cache.serializable_classes);
     * aquí se guarda el reporte serializado y solo se reconstruyen estas clases.
     *
     * @var list<class-string>
     */
    private const CLASES = [
        Asiento::class, AsientoLinea::class, Cuenta::class, Declaracion::class, Documento::class, Pago::class, Tercero::class,
        EloquentCollection::class, Collection::class, Carbon::class, CarbonImmutable::class, LaravelCarbon::class, stdClass::class,
    ];

    /**
     * @template T
     *
     * @param  Closure(): T  $calcular
     * @return T
     */
    public static function recordar(string $clave, Closure $calcular): mixed
    {
        $version = Cache::get(self::VERSION, 0);
        $dia = now('America/Santiago')->toDateString();

        $llave = "contabilidad:{$version}:{$dia}:{$clave}";

        try {
            $guardado = Cache::get($llave);
        } catch (Throwable $error) {
            report($error);
            $guardado = null;
        }

        if (is_string($guardado)) {
            return unserialize($guardado, ['allowed_classes' => self::CLASES]);
        }

        $valor = $calcular();

        try {
            Cache::put($llave, serialize($valor), now()->addMinutes(self::MINUTOS));
        } catch (Throwable $error) {
            report($error);
        }

        return $valor;
    }

    public static function invalidar(): void
    {
        try {
            Cache::forever(self::VERSION, (int) Cache::get(self::VERSION, 0) + 1);
        } catch (Throwable $error) {
            // El registro ya se guardó: avisar en el log sin convertirlo en un error para el socio.
            report($error);
        }
    }

    /**
     * Invalida cuando la transacción del registro confirma, para que una lectura
     * concurrente no guarde datos anteriores bajo la versión nueva.
     */
    public static function alGuardar(Model $registro): void
    {
        self::invalidar();
        $registro->getConnection()->afterCommit(fn () => self::invalidar());
    }
}
