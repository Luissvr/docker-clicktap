<?php

namespace Database\Factories\Contabilidad;

use App\Models\Contabilidad\Tercero;
use App\Support\Contabilidad\ValidadorRut;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Tercero>
 */
class TerceroFactory extends Factory
{
    protected $model = Tercero::class;

    public function definition(): array
    {
        $cuerpo = (string) fake()->unique()->numberBetween(76000000, 79999999);

        return [
            'tipo' => 'ambos',
            'rut' => $cuerpo.'-'.ValidadorRut::digitoVerificador($cuerpo),
            'razon_social' => fake()->company(),
        ];
    }
}
