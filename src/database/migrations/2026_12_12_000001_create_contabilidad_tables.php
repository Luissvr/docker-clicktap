<?php

use Database\Seeders\PlanCuentasSeeder;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Módulo contable: terceros, plan de cuentas, documentos tributarios, pagos, asientos y declaraciones F29.
 *
 * Solo agrega tablas nuevas; no modifica las existentes. En PostgreSQL añade además los controles
 * de integridad de los asientos (una sola columna con monto por línea y cuadre al confirmar la transacción).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('contabilidad_terceros', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('tipo')->default('cliente');
            $table->string('rut', 12)->unique();
            $table->string('razon_social');
            $table->string('giro')->nullable();
            $table->string('direccion')->nullable();
            $table->string('comuna')->nullable();
            $table->string('email')->nullable();
            $table->timestamps();
        });

        Schema::create('contabilidad_cuentas', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('codigo', 10)->unique();
            $table->string('nombre');
            $table->string('naturaleza');
            $table->string('clase');
            $table->boolean('activa')->default(true);
            $table->timestamps();
        });

        Schema::create('contabilidad_asientos', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->unsignedSmallInteger('anio');
            $table->unsignedInteger('numero');
            $table->date('fecha');
            $table->string('glosa');
            $table->string('origen');
            $table->uuid('origen_id')->nullable();
            $table->string('estado')->default('contabilizado');
            $table->uuid('revierte_asiento_id')->nullable();
            $table->foreignUuid('registrado_por')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['anio', 'numero']);
            $table->index(['fecha', 'estado']);
            $table->index(['origen', 'origen_id']);
        });

        Schema::create('contabilidad_asiento_lineas', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('asiento_id')->constrained('contabilidad_asientos')->cascadeOnDelete();
            $table->foreignUuid('cuenta_id')->constrained('contabilidad_cuentas');
            $table->unsignedBigInteger('debe')->default(0);
            $table->unsignedBigInteger('haber')->default(0);
            $table->string('detalle')->nullable();
            $table->index('cuenta_id');
        });

        Schema::create('contabilidad_documentos', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('direccion');
            $table->string('tipo');
            $table->string('folio')->nullable();
            $table->date('fecha_emision');
            $table->date('fecha_vencimiento')->nullable();
            $table->foreignUuid('tercero_id')->nullable()->constrained('contabilidad_terceros');
            $table->foreignUuid('cuenta_resultado_id')->constrained('contabilidad_cuentas');
            $table->text('detalle')->nullable();
            $table->unsignedBigInteger('neto')->default(0);
            $table->unsignedBigInteger('iva')->default(0);
            $table->unsignedBigInteger('retencion')->default(0);
            $table->unsignedBigInteger('total')->default(0);
            $table->string('estado_pago')->default('pendiente');
            $table->uuid('documento_ref_id')->nullable();
            $table->char('periodo_iva', 7);
            $table->string('adjunto_path')->nullable();
            $table->foreignUuid('asiento_id')->nullable()->constrained('contabilidad_asientos');
            $table->foreignUuid('venta_id')->nullable()->constrained('ventas')->nullOnDelete();
            $table->foreignUuid('compra_id')->nullable()->constrained('inventario_compras')->nullOnDelete();
            $table->foreignUuid('registrado_por')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('anulado_en')->nullable();
            $table->foreignUuid('anulado_por')->nullable()->constrained('users')->nullOnDelete();
            $table->string('motivo_anulacion')->nullable();
            $table->timestamps();
            $table->index(['periodo_iva', 'direccion']);
            $table->index(['direccion', 'tipo', 'folio']);
        });

        Schema::table('contabilidad_asientos', function (Blueprint $table): void {
            $table->foreign('revierte_asiento_id')->references('id')->on('contabilidad_asientos');
        });

        Schema::table('contabilidad_documentos', function (Blueprint $table): void {
            $table->foreign('documento_ref_id')->references('id')->on('contabilidad_documentos');
        });

        Schema::create('contabilidad_pagos', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('documento_id')->nullable()->constrained('contabilidad_documentos');
            $table->foreignUuid('tercero_id')->nullable()->constrained('contabilidad_terceros');
            $table->string('direccion');
            $table->date('fecha');
            $table->unsignedBigInteger('monto');
            $table->string('medio');
            $table->foreignUuid('cuenta_id')->constrained('contabilidad_cuentas');
            $table->string('n_operacion')->nullable();
            $table->string('comprobante_path')->nullable();
            $table->foreignUuid('asiento_id')->nullable()->constrained('contabilidad_asientos');
            $table->foreignUuid('aplicacion_asiento_id')->nullable()->constrained('contabilidad_asientos');
            $table->boolean('registrado_con_documento')->default(false);
            $table->foreignUuid('registrado_por')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('anulado_en')->nullable();
            $table->foreignUuid('anulado_por')->nullable()->constrained('users')->nullOnDelete();
            $table->string('motivo_anulacion')->nullable();
            $table->timestamps();
            $table->index(['direccion', 'documento_id']);
        });

        Schema::create('contabilidad_declaraciones', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->char('periodo', 7)->unique();
            $table->string('estado');
            $table->string('folio')->nullable();
            $table->date('fecha_declaracion')->nullable();
            $table->unsignedBigInteger('monto_declarado')->default(0);
            $table->date('fecha_pago')->nullable();
            $table->string('notas')->nullable();
            $table->foreignUuid('registrado_por')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('contabilidad_correlativos', function (Blueprint $table): void {
            $table->unsignedSmallInteger('anio')->primary();
            $table->unsignedInteger('ultimo')->default(0);
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE contabilidad_asiento_lineas ADD CONSTRAINT contabilidad_linea_un_lado CHECK ((debe > 0 AND haber = 0) OR (haber > 0 AND debe = 0))');
            DB::unprepared(<<<'SQL'
                CREATE FUNCTION contabilidad_verificar_cuadre() RETURNS trigger AS $$
                DECLARE
                    v_asiento uuid;
                    v_estado text;
                    v_debe numeric;
                    v_haber numeric;
                    v_lineas integer;
                BEGIN
                    IF TG_TABLE_NAME = 'contabilidad_asientos' THEN
                        v_asiento := NEW.id;
                    ELSIF TG_OP = 'DELETE' THEN
                        v_asiento := OLD.asiento_id;
                    ELSE
                        v_asiento := NEW.asiento_id;
                    END IF;

                    SELECT estado INTO v_estado FROM contabilidad_asientos WHERE id = v_asiento;
                    IF v_estado IS NULL OR v_estado = 'borrador' THEN
                        RETURN NULL;
                    END IF;

                    SELECT coalesce(sum(debe), 0), coalesce(sum(haber), 0), count(*)
                        INTO v_debe, v_haber, v_lineas
                        FROM contabilidad_asiento_lineas WHERE asiento_id = v_asiento;

                    IF v_lineas < 2 OR v_debe <> v_haber THEN
                        RAISE EXCEPTION 'El asiento % no cuadra: debe %, haber %, % líneas', v_asiento, v_debe, v_haber, v_lineas;
                    END IF;

                    RETURN NULL;
                END;
                $$ LANGUAGE plpgsql;

                CREATE CONSTRAINT TRIGGER contabilidad_cuadre_lineas
                    AFTER INSERT OR UPDATE OR DELETE ON contabilidad_asiento_lineas
                    DEFERRABLE INITIALLY DEFERRED
                    FOR EACH ROW EXECUTE FUNCTION contabilidad_verificar_cuadre();

                CREATE CONSTRAINT TRIGGER contabilidad_cuadre_asientos
                    AFTER INSERT OR UPDATE ON contabilidad_asientos
                    DEFERRABLE INITIALLY DEFERRED
                    FOR EACH ROW EXECUTE FUNCTION contabilidad_verificar_cuadre();
                SQL);
        }

        (new PlanCuentasSeeder)->run();
    }

    public function down(): void
    {
        if (DB::getDriverName() === 'pgsql') {
            DB::unprepared('DROP TRIGGER IF EXISTS contabilidad_cuadre_asientos ON contabilidad_asientos');
            DB::unprepared('DROP TRIGGER IF EXISTS contabilidad_cuadre_lineas ON contabilidad_asiento_lineas');
            DB::unprepared('DROP FUNCTION IF EXISTS contabilidad_verificar_cuadre()');
        }

        Schema::dropIfExists('contabilidad_correlativos');
        Schema::dropIfExists('contabilidad_declaraciones');
        Schema::dropIfExists('contabilidad_pagos');
        Schema::dropIfExists('contabilidad_documentos');
        Schema::dropIfExists('contabilidad_asiento_lineas');
        Schema::dropIfExists('contabilidad_asientos');
        Schema::dropIfExists('contabilidad_cuentas');
        Schema::dropIfExists('contabilidad_terceros');
    }
};
