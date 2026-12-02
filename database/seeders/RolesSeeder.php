<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Role;
use Spatie\Permission\Models\Permission;

class RolesSeeder extends Seeder
{
    public function run(): void
    {
        // Eliminar roles obsoletos Digitalizador y Soporte si existían previamente
        Role::whereIn('name', ['Digitalizador', 'Soporte'])->delete();

        $roles = [
            'superadmin',
            'administrador',
            'Supervisor - IREC',
            'Supervisor - CIS',
            'Validador - IREC',
            'Calidad',
            'Auditor',
            'Captura',
            'Solo Asistencia',
            'Estadísticas',
            'Sistemas',
        ];

        foreach ($roles as $r) {
            Role::firstOrCreate(['name' => $r, 'guard_name' => 'web']);
        }

        $permisos = [
            'Captura',
            'Validación',
            'analiticas',
            'usuarios',
            'superadmin',
        ];

        foreach ($permisos as $p) {
            Permission::firstOrCreate(['name' => $p, 'guard_name' => 'web']);
        }
    }
}
