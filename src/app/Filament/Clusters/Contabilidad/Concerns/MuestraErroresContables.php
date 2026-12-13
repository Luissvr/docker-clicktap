<?php

namespace App\Filament\Clusters\Contabilidad\Concerns;

use Filament\Notifications\Notification;
use Filament\Support\Exceptions\Halt;
use Illuminate\Validation\ValidationException;

/**
 * Traduce los rechazos del libro contable a mensajes del formulario o a un aviso, sin perder lo escrito.
 */
trait MuestraErroresContables
{
    /**
     * @template T
     *
     * @param  callable(): T  $operacion
     * @return T
     */
    protected function enFormulario(callable $operacion, string $prefijo = 'data.'): mixed
    {
        try {
            return $operacion();
        } catch (ValidationException $e) {
            throw ValidationException::withMessages(collect($e->errors())->mapWithKeys(fn (array $mensajes, string $campo): array => [$prefijo.$campo => $mensajes])->all());
        }
    }

    /**
     * @template T
     *
     * @param  callable(): T  $operacion
     * @return T
     */
    protected static function conAviso(callable $operacion): mixed
    {
        try {
            return $operacion();
        } catch (ValidationException $e) {
            Notification::make()->title('No se pudo registrar')->body(collect($e->errors())->flatten()->implode(' '))->danger()->persistent()->send();

            throw new Halt;
        }
    }
}
