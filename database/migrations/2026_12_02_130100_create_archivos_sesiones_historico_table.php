<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('archivos_sesiones_historico') || !Schema::hasTable('archivos_sesiones')) {
            return;
        }

        DB::statement('CREATE TABLE `archivos_sesiones_historico` LIKE `archivos_sesiones`');
    }

    public function down(): void
    {
        Schema::dropIfExists('archivos_sesiones_historico');
    }
};
