<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('inconsistencias_sellos')) {
            Schema::create('inconsistencias_sellos', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('auditoria_sello_id')->index();
                $table->string('codigo', 20)->index();
                $table->string('tipo', 25)->default('imagenes')->index();
                $table->string('estado', 25)->default('pendiente')->index();
                $table->text('comentario')->nullable();
                $table->timestamps();

                $table->unique(['auditoria_sello_id', 'codigo'], 'inconsistencias_sellos_aud_cod_uniq');
            });
        }

        // Respaldar/poblar con las inconsistencias ya existentes en auditoria_sellos
        if (Schema::hasTable('auditoria_sellos') && Schema::hasColumn('auditoria_sellos', 'inconsistencia_codigo')) {
            $existentes = DB::table('auditoria_sellos as a')
                ->leftJoin('catalogo_inconsistencias as ci', 'ci.codigo', '=', 'a.inconsistencia_codigo')
                ->whereNotNull('a.inconsistencia_codigo')
                ->where('a.inconsistencia_codigo', '!=', '')
                ->select(
                    'a.id',
                    'a.inconsistencia_codigo',
                    'a.inconsistencia_estado',
                    'a.inconsistencia_comentario',
                    'a.created_at',
                    'a.updated_at',
                    'ci.tipo as cat_tipo'
                )
                ->get();

            $lote = [];
            foreach ($existentes as $row) {
                $lote[] = [
                    'auditoria_sello_id' => $row->id,
                    'codigo'             => strtoupper(trim((string) $row->inconsistencia_codigo)),
                    'tipo'               => ($row->cat_tipo === 'indexacion') ? 'indexacion' : 'imagenes',
                    'estado'             => $row->inconsistencia_estado ?: 'pendiente',
                    'comentario'         => $row->inconsistencia_comentario,
                    'created_at'         => $row->created_at ?? now(),
                    'updated_at'         => $row->updated_at ?? now(),
                ];
                if (count($lote) >= 500) {
                    DB::table('inconsistencias_sellos')->insertOrIgnore($lote);
                    $lote = [];
                }
            }
            if (!empty($lote)) {
                DB::table('inconsistencias_sellos')->insertOrIgnore($lote);
            }
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('inconsistencias_sellos');
    }
};
