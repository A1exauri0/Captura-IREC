<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('auditoria_sellos')) {
            Schema::table('auditoria_sellos', function (Blueprint $table) {
                if (!Schema::hasColumn('auditoria_sellos', 'hash_anterior')) {
                    $table->string('hash_anterior', 128)->nullable()->after('hash');
                }
                if (!Schema::hasColumn('auditoria_sellos', 'hash_nuevo')) {
                    $table->string('hash_nuevo', 128)->nullable()->after('hash_anterior');
                }
            });
        }

        if (Schema::hasTable('archivos_sesiones')) {
            Schema::table('archivos_sesiones', function (Blueprint $table) {
                if (!Schema::hasColumn('archivos_sesiones', 'hash_anterior')) {
                    $table->string('hash_anterior', 128)->nullable()->after('hash_pdf');
                }
                if (!Schema::hasColumn('archivos_sesiones', 'hash_nuevo')) {
                    $table->string('hash_nuevo', 128)->nullable()->after('hash_anterior');
                }
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('auditoria_sellos')) {
            Schema::table('auditoria_sellos', function (Blueprint $table) {
                if (Schema::hasColumn('auditoria_sellos', 'hash_nuevo')) {
                    $table->dropColumn('hash_nuevo');
                }
                if (Schema::hasColumn('auditoria_sellos', 'hash_anterior')) {
                    $table->dropColumn('hash_anterior');
                }
            });
        }

        if (Schema::hasTable('archivos_sesiones')) {
            Schema::table('archivos_sesiones', function (Blueprint $table) {
                if (Schema::hasColumn('archivos_sesiones', 'hash_nuevo')) {
                    $table->dropColumn('hash_nuevo');
                }
                if (Schema::hasColumn('archivos_sesiones', 'hash_anterior')) {
                    $table->dropColumn('hash_anterior');
                }
            });
        }
    }
};
