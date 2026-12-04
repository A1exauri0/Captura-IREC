<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('documento_reglas')) {
            Schema::create('documento_reglas', function (Blueprint $table) {
                $table->id();
                $table->string('titulo', 180)->default('Reglas de Captura');
                $table->unsignedInteger('version')->unique();
                $table->string('archivo_path', 500);
                $table->string('nombre_original', 255);
                $table->text('notas_version')->nullable();
                $table->unsignedBigInteger('subido_por')->nullable()->index();
                $table->boolean('activo')->default(true)->index();
                $table->timestamps();
            });
        }

        if (!Schema::hasTable('documento_regla_aceptaciones')) {
            Schema::create('documento_regla_aceptaciones', function (Blueprint $table) {
                $table->id();
                $table->foreignId('documento_regla_id')->constrained('documento_reglas')->cascadeOnDelete();
                $table->unsignedBigInteger('user_id')->index();
                $table->unsignedInteger('version');
                $table->timestamp('aceptado_en')->useCurrent();
                $table->string('ip', 45)->nullable();
                $table->timestamps();

                $table->unique(['documento_regla_id', 'user_id'], 'uq_doc_regla_usuario');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('documento_regla_aceptaciones');
        Schema::dropIfExists('documento_reglas');
    }
};
