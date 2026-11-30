<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('solicitudes_rotacion')) {
            Schema::create('solicitudes_rotacion', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('indice_pdf_id')->nullable()->index();
                $table->unsignedBigInteger('delegacion_id')->nullable()->index();
                $table->string('archivo_original', 255)->index();
                $table->text('ruta_origen')->nullable();
                $table->string('hash_anterior', 64)->nullable()->index();
                $table->string('hash_nuevo', 64)->nullable()->index();
                $table->unsignedInteger('pagina')->default(1);
                $table->integer('grados')->default(90); // 90, -90, 180
                $table->unsignedInteger('total_paginas')->default(1);
                $table->unsignedInteger('total_pdfs_grupo')->default(1);
                $table->json('archivos_grupo')->nullable(); // Lista de {indice_pdf_id, nombre, ruta_origen} que comparten el mismo hash
                $table->string('estado', 25)->default('pendiente')->index(); // pendiente, aplicada, descartada
                $table->unsignedBigInteger('solicitado_por')->nullable()->index();
                $table->unsignedBigInteger('procesado_por')->nullable()->index();
                $table->timestamp('procesado_en')->nullable();
                $table->text('observaciones')->nullable();
                $table->timestamps();

                $table->index(['estado', 'created_at']);
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('solicitudes_rotacion');
    }
};
