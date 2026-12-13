<?php

namespace App\Models;

use App\Support\BusinessLedger;
use App\Support\MenuFile;
use App\Support\PageRoute;
use App\Support\TracksCatalogChanges;
use App\Support\UsesCatalogConnection;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use LogicException;

class Pagina extends Model
{
    use HasFactory, HasUuids, TracksCatalogChanges;
    use UsesCatalogConnection;

    protected $table = 'paginas';

    protected $fillable = [
        'local_id',
        'slug',
        'nombre_publico',
        'descripcion',
        'direccion_publica',
        'telefono_publico',
        'correo_publico',
        'logo_path',
        'logo_layout',
        'logo_width',
        'paleta_personalizada',
        'tema',
        'tipografia',
        'color_fondo',
        'color_texto',
        'color_boton',
        'color_texto_boton',
        'activo',
        'estado_comercial',
        'venta_id',
        'contenido_extra',
        'actualizada_por',
        'publicacion_estado',
        'publicacion_commit',
        'publicacion_error',
        'publicada_en',
        'papelera_en',
    ];

    protected static function booted(): void
    {
        static::creating(function (Pagina $pagina): void {
            $pagina->logo_disk ??= config('clicktap.media_disk', 'public');
            $pagina->slug = PageRoute::clean($pagina->slug);
            PageRoute::assertAvailable($pagina->slug);
        });

        static::deleting(function (Pagina $pagina): void {
            $pagina->enlaces()->where('tipo', 'menu')->get()
                ->each(fn (EnlacePagina $enlace) => MenuFile::delete($enlace->archivo_path));
        });

        static::updating(function (Pagina $pagina): void {
            if ($pagina->isDirty('slug')) {
                throw new LogicException('El slug de una página no se puede modificar.');
            }
            // Un logo nuevo se sube siempre al disco configurado; la página deja el disco anterior (p. ej. Supabase).
            if ($pagina->isDirty('logo_path') && filled($pagina->logo_path) && ! $pagina->isDirty('logo_disk')) {
                $pagina->logo_disk = config('clicktap.media_disk', 'public');
            }
            if ($pagina->isDirty('activo') && $pagina->activo) {
                if (($pagina->estado_comercial ?? 'por_vender') !== 'por_vender') {
                    throw new LogicException('Solo una página Por vender puede activarse.');
                }
                if ($pagina->papelera_en !== null) {
                    throw new LogicException('Restaura la página desde la papelera antes de activarla.');
                }
                $rejected = app(BusinessLedger::class)->connection()->table('ventas')
                    ->where('pagina_id', $pagina->getKey())
                    ->whereIn('estado', ['rechazada', 'cancelacion_pendiente'])
                    ->exists();
                if ($rejected) {
                    throw new LogicException('Resuelve la venta rechazada antes de activar la página.');
                }
            }
        });
    }

    protected function casts(): array
    {
        return [
            'activo' => 'boolean',
            'paleta_personalizada' => 'boolean',
            'publicada_en' => 'datetime',
            'papelera_en' => 'datetime',
            'contenido_extra' => 'array',
        ];
    }

    public function local(): BelongsTo
    {
        return $this->belongsTo(LocalNegocio::class, 'local_id');
    }

    public function albumes(): BelongsToMany
    {
        return $this->belongsToMany(AlbumPagina::class, 'album_pagina', 'pagina_id', 'album_id');
    }

    public function enlaces(): HasMany
    {
        return $this->hasMany(EnlacePagina::class, 'pagina_id')->orderBy('posicion');
    }

    public function actualizadaPor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'actualizada_por');
    }
}
