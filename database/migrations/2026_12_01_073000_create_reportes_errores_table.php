<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('reportes_errores')) {
            return;
        }

        Schema::create('reportes_errores', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('user_id')->nullable()->index();
            $table->unsignedBigInteger('delegacion_id')->nullable()->index();
            $table->unsignedBigInteger('indice_pdf_id')->nullable()->index();
            $table->string('archivo_nombre', 255)->nullable();
            $table->string('ruta_origen', 500)->nullable();
            $table->string('tipo_error', 80)->default('Error general');
            $table->text('descripcion');
            $table->text('error_tecnico')->nullable();
            $table->string('url_actual', 500)->nullable();
            $table->string('estado', 30)->default('pendiente')->index();
            $table->unsignedBigInteger('atendido_por')->nullable();
            $table->timestamp('atendido_en')->nullable();
            $table->text('notas_admin')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('reportes_errores');
    }
};
