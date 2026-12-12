<?php

namespace App\Policies;

use App\Models\Contabilidad\Documento;
use App\Models\Contabilidad\Pago;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;

/**
 * Acceso al módulo contable: lo usan los socios activos. Documentos y pagos no se editan ni se borran: se anulan.
 */
class RegistroContablePolicy
{
    public function viewAny(User $user): bool
    {
        return (bool) $user->activo;
    }

    public function view(User $user, Model $registro): bool
    {
        return (bool) $user->activo;
    }

    public function create(User $user): bool
    {
        return (bool) $user->activo;
    }

    public function update(User $user, Model $registro): bool
    {
        return $user->activo && ! $registro instanceof Documento && ! $registro instanceof Pago;
    }

    public function delete(User $user, Model $registro): bool
    {
        return false;
    }

    public function deleteAny(User $user): bool
    {
        return false;
    }
}
