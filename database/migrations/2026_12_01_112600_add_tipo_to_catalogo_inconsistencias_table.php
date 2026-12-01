<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasColumn('catalogo_inconsistencias', 'tipo')) {
            Schema::table('catalogo_inconsistencias', function (Blueprint $table) {
                $table->string('tipo', 30)->default('imagenes')->after('codigo')->index();
            });
        }

        $codigosIndexacion = ['EI', 'II', 'AC', 'NC', 'SS', 'RS', 'R05', 'R06', 'R07', 'R08'];
        DB::table('catalogo_inconsistencias')
            ->whereIn('codigo', $codigosIndexacion)
            ->update(['tipo' => 'indexacion']);

        DB::table('catalogo_inconsistencias')
            ->whereNotIn('codigo', $codigosIndexacion)
            ->update(['tipo' => 'imagenes']);
    }

    public function down(): void
    {
        if (Schema::hasColumn('catalogo_inconsistencias', 'tipo')) {
            Schema::table('catalogo_inconsistencias', function (Blueprint $table) {
                $table->dropColumn('tipo');
            });
        }
    }
};
