<?php

use App\Models\User;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

return new class extends Migration
{
    /**
     * Personal faltante del archivo "PERSONAL INGRESO RPP KERUUM.xlsx"
     * (se omiten quienes ya existen en BD, Jessica Calidad y el duplicado Luvia/Lluvia).
     */
    private function usuariosFaltantes(): array
    {
        return [
            // Supervisores faltantes (4)
            ['name' => 'ADRIAN ALEJANDRO VAZQUEZ GOMEZ',   'user' => 'adrian.vazquez',      'turno' => 'Matutino',   'rol' => 'Supervisor - CIS', 'password' => 'supcis1234'],
            ['name' => 'DANIEL CAMEY HERNANDEZ',           'user' => 'daniel.camey',        'turno' => 'Matutino',   'rol' => 'Supervisor - CIS', 'password' => 'supcis1234'],
            ['name' => 'DANIEL HERNANDEZ GUTIERREZ',       'user' => 'daniel.hernandez',    'turno' => 'Matutino',   'rol' => 'Supervisor - CIS', 'password' => 'supcis1234'],
            ['name' => 'HECTOR MERCADO LOPEZ',             'user' => 'hector.mercado',      'turno' => 'Matutino',   'rol' => 'Supervisor - CIS', 'password' => 'supcis1234'],

            // Capturistas Turno Matutino faltantes (14)
            ['name' => 'KARINA MORENO MOLINA',             'user' => 'karina.moreno',       'turno' => 'Matutino',   'rol' => 'Captura',          'password' => 'captura1234'],
            ['name' => 'EDUARDO DAVID REYES GUTIERRES',    'user' => 'eduardo.reyes',       'turno' => 'Matutino',   'rol' => 'Captura',          'password' => 'captura1234'],
            ['name' => 'MICHEL RAFID ESTEBAN CISNEROS',    'user' => 'michel.esteban',      'turno' => 'Matutino',   'rol' => 'Captura',          'password' => 'captura1234'],
            ['name' => 'ANGEL GABRIEL SARMIENTO MATUS',    'user' => 'angel.sarmiento',     'turno' => 'Matutino',   'rol' => 'Captura',          'password' => 'captura1234'],
            ['name' => 'JENNIFER GARCIA FERNANDEZ',        'user' => 'jennifer.garcia',     'turno' => 'Matutino',   'rol' => 'Captura',          'password' => 'captura1234'],
            ['name' => 'ANA ISABEL HERNANDEZ HERNANDEZ',   'user' => 'ana.hernandez',       'turno' => 'Matutino',   'rol' => 'Captura',          'password' => 'captura1234'],
            ['name' => 'CARLOS EDUARDO GOMEZ CORDOVA',     'user' => 'carlos.gomez',        'turno' => 'Matutino',   'rol' => 'Captura',          'password' => 'captura1234'],
            ['name' => 'ROSA IRENE HERNANDEZ JIMENEZ',     'user' => 'rosa.hernandez',      'turno' => 'Matutino',   'rol' => 'Captura',          'password' => 'captura1234'],
            ['name' => 'ANA KAREN HERNANDEZ JIMENEZ',      'user' => 'anakaren.hernandez',  'turno' => 'Matutino',   'rol' => 'Captura',          'password' => 'captura1234'],
            ['name' => 'JOSE DAGOBERTO RUIZ ALBORES',      'user' => 'jose.ruiz',           'turno' => 'Matutino',   'rol' => 'Captura',          'password' => 'captura1234'],
            ['name' => 'LIZBETH ALEJANDRA BAUTISTA MARIN', 'user' => 'lizbeth.bautista',    'turno' => 'Matutino',   'rol' => 'Captura',          'password' => 'captura1234'],
            ['name' => 'VALERIA CRUZ RINCON',              'user' => 'valeria.cruz',        'turno' => 'Matutino',   'rol' => 'Captura',          'password' => 'captura1234'],
            ['name' => 'FATIMA GUADALUPE NUÑEZ PANANA',    'user' => 'fatima.nunez',        'turno' => 'Matutino',   'rol' => 'Captura',          'password' => 'captura1234'],
            ['name' => 'GILBERTO HERNANDEZ GUILLEN',       'user' => 'gilberto.hernandez',  'turno' => 'Matutino',   'rol' => 'Captura',          'password' => 'captura1234'],

            // Capturistas Turno Vespertino faltantes (14)
            ['name' => 'LUZ DANIELA DIAZ VELAZQUEZ',       'user' => 'luz.diaz',            'turno' => 'Vespertino', 'rol' => 'Captura',          'password' => 'captura1234'],
            ['name' => 'MARIA VIRGINIA CASTRO AGUILAR',    'user' => 'maria.castro',        'turno' => 'Vespertino', 'rol' => 'Captura',          'password' => 'captura1234'],
            ['name' => 'DORA LUZ PEREIRA LOPEZ',           'user' => 'dora.pereira',        'turno' => 'Vespertino', 'rol' => 'Captura',          'password' => 'captura1234'],
            ['name' => 'YENIFER HERNANDEZ PEREYRA',        'user' => 'yenifer.hernandez',   'turno' => 'Vespertino', 'rol' => 'Captura',          'password' => 'captura1234'],
            ['name' => 'MARTHA PATRICIA GONZALEZ GOMEZ',   'user' => 'martha.gonzalez',     'turno' => 'Vespertino', 'rol' => 'Captura',          'password' => 'captura1234'],
            ['name' => 'SANDY SADITT MARTINEZ ORTIZ',      'user' => 'sandy.martinez',      'turno' => 'Vespertino', 'rol' => 'Captura',          'password' => 'captura1234'],
            ['name' => 'LLUVIA JUDITH MARTINEZ PEREZ',     'user' => 'lluvia.martinez',     'turno' => 'Vespertino', 'rol' => 'Captura',          'password' => 'captura1234'],
            ['name' => 'LILIANA MENDEZ MENDOZA',           'user' => 'liliana.mendez',      'turno' => 'Vespertino', 'rol' => 'Captura',          'password' => 'captura1234'],
            ['name' => 'OLGA LIDIA CUESTA MUÑOZ',          'user' => 'olga.cuesta',         'turno' => 'Vespertino', 'rol' => 'Captura',          'password' => 'captura1234'],
            ['name' => 'ESVEIDY MOLINA SAROS',             'user' => 'esveidy.molina',      'turno' => 'Vespertino', 'rol' => 'Captura',          'password' => 'captura1234'],
            ['name' => 'PAULA FRANCISCA',                  'user' => 'paula.francisca',     'turno' => 'Vespertino', 'rol' => 'Captura',          'password' => 'captura1234'],
            ['name' => 'OMAR COUTIÑO RUIZ',                'user' => 'omar.coutino',        'turno' => 'Vespertino', 'rol' => 'Captura',          'password' => 'captura1234'],
            ['name' => 'BELLA STEPHANY DE LA CRUZ LOPEZ',  'user' => 'bella.delacruz',      'turno' => 'Vespertino', 'rol' => 'Captura',          'password' => 'captura1234'],
            ['name' => 'EDUARDO VAZQUEZ CORTES',           'user' => 'eduardo.vazquez',     'turno' => 'Vespertino', 'rol' => 'Captura',          'password' => 'captura1234'],
        ];
    }

    public function up(): void
    {
        if (!Schema::hasTable('users')) {
            return;
        }

        $turnosPorNombre = Schema::hasTable('turnos')
            ? DB::table('turnos')->pluck('id', 'nombre')->all()
            : [];

        $tieneRoles = Schema::hasTable('roles') && Schema::hasTable('model_has_roles');
        if ($tieneRoles) {
            app(PermissionRegistrar::class)->forgetCachedPermissions();
        }

        foreach ($this->usuariosFaltantes() as $item) {
            $email = User::generarEmailDesdeUsuario($item['user']);

            $existente = User::where('user', $item['user'])
                ->orWhere('email', $email)
                ->first();

            if ($existente) {
                continue;
            }

            $usuario = User::create([
                'name'     => $item['name'],
                'user'     => $item['user'],
                'email'    => $email,
                'password' => Hash::make($item['password']),
                'turno'    => $item['turno'],
                'turno_id' => $turnosPorNombre[$item['turno']] ?? null,
                'estatus'  => true,
            ]);

            if ($tieneRoles) {
                Role::firstOrCreate(['name' => $item['rol'], 'guard_name' => 'web']);
                $usuario->assignRole($item['rol']);
            }
        }

        if ($tieneRoles) {
            app(PermissionRegistrar::class)->forgetCachedPermissions();
        }
    }

    public function down(): void
    {
        if (!Schema::hasTable('users')) {
            return;
        }

        $usernames = array_column($this->usuariosFaltantes(), 'user');
        $usuarios = User::whereIn('user', $usernames)->get();

        foreach ($usuarios as $usuario) {
            if (Schema::hasTable('model_has_roles')) {
                $usuario->syncRoles([]);
            }
            $usuario->delete();
        }

        if (Schema::hasTable('roles')) {
            app(PermissionRegistrar::class)->forgetCachedPermissions();
        }
    }
};
