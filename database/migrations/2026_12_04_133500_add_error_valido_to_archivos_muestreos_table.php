<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('archivos_muestreos') && !Schema::hasColumn('archivos_muestreos', 'error_valido')) {
            Schema::table('archivos_muestreos', function (Blueprint $table) {
                $table->boolean('error_valido')->nullable()->after('es_correcto');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('archivos_muestreos') && Schema::hasColumn('archivos_muestreos', 'error_valido')) {
            Schema::table('archivos_muestreos', function (Blueprint $table) {
                $table->dropColumn('error_valido');
            });
        }
    }
};
