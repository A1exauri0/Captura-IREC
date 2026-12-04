<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('archivos_muestreos')) {
            Schema::table('archivos_muestreos', function (Blueprint $table) {
                if (!Schema::hasColumn('archivos_muestreos', 'comentario_error_valido')) {
                    $table->text('comentario_error_valido')->nullable()->after('error_valido');
                }
                if (!Schema::hasColumn('archivos_muestreos', 'error_valido_por')) {
                    $table->unsignedBigInteger('error_valido_por')->nullable()->after('comentario_error_valido');
                }
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('archivos_muestreos')) {
            Schema::table('archivos_muestreos', function (Blueprint $table) {
                $cols = [];
                if (Schema::hasColumn('archivos_muestreos', 'error_valido_por')) {
                    $cols[] = 'error_valido_por';
                }
                if (Schema::hasColumn('archivos_muestreos', 'comentario_error_valido')) {
                    $cols[] = 'comentario_error_valido';
                }
                if (!empty($cols)) {
                    $table->dropColumn($cols);
                }
            });
        }
    }
};
