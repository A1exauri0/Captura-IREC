<?php

namespace Database\Seeders;

use App\Models\Turno;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class UsersSeeder extends Seeder
{
    /**
     * Crea los usuarios base del sistema y el personal de captura de ingreso (30 Nov)
     * con su turno correspondiente y correo generado automáticamente como usuario@gmail.com.
     */
    public function run(): void
    {
        $turnoMatutino   = Turno::where('nombre', 'Matutino')->first();
        $turnoVespertino = Turno::where('nombre', 'Vespertino')->first();
        $turnoNocturno   = Turno::where('nombre', 'Nocturno')->first();

        $usuariosBase = [
            [
                'name'     => 'Administrador General',
                'user'     => 'Administrador',
                'email'    => 'admin@gmail.com',
                'password' => 'makintosh96@',
                'rol'      => 'superadmin',
                'turno'    => $turnoMatutino?->nombre ?? 'Matutino',
                'turno_id' => $turnoMatutino?->id,
            ],
            [
                'name'     => 'Supervisor Administrativo',
                'user'     => 'admin.operativo',
                'email'    => 'administrador@irec.gob.mx',
                'password' => 'admin1234',
                'rol'      => 'administrador',
                'turno'    => $turnoMatutino?->nombre ?? 'Matutino',
                'turno_id' => $turnoMatutino?->id,
            ],
            [
                'name'     => 'Capturista Operativo',
                'user'     => 'capturista',
                'email'    => 'capturista@irec.gob.mx',
                'password' => 'captura1234',
                'rol'      => 'Captura',
                'turno'    => $turnoMatutino?->nombre ?? 'Matutino',
                'turno_id' => $turnoMatutino?->id,
            ],
            [
                'name'     => 'Supervisor Operativo IREC',
                'user'     => 'supervisor.irec',
                'email'    => 'supervisor.irec@irec.gob.mx',
                'password' => 'supirec1234',
                'rol'      => 'Supervisor - IREC',
                'turno'    => $turnoMatutino?->nombre ?? 'Matutino',
                'turno_id' => $turnoMatutino?->id,
            ],
            [
                'name'     => 'Supervisor Operativo CIS',
                'user'     => 'supervisor.cis',
                'email'    => 'supervisor.cis@irec.gob.mx',
                'password' => 'supcis1234',
                'rol'      => 'Supervisor - CIS',
                'turno'    => $turnoVespertino?->nombre ?? 'Vespertino',
                'turno_id' => $turnoVespertino?->id,
            ],
            [
                'name'     => 'Validador de Calidad',
                'user'     => 'calidad',
                'email'    => 'calidad@irec.gob.mx',
                'password' => 'calidad1234',
                'rol'      => 'Calidad',
                'turno'    => $turnoVespertino?->nombre ?? 'Vespertino',
                'turno_id' => $turnoVespertino?->id,
            ],
            [
                'name'     => 'Auditor Documental',
                'user'     => 'auditor',
                'email'    => 'auditor@irec.gob.mx',
                'password' => 'auditor1234',
                'rol'      => 'Auditor',
                'turno'    => $turnoMatutino?->nombre ?? 'Matutino',
                'turno_id' => $turnoMatutino?->id,
            ],
        ];

        $capturistasIngreso = [
            // Turno Matutino (17)
            ['name' => 'RAMON ALEJANDRO MARTINEZ SALDAÑA',   'user' => 'ramon.martinez',      'turno' => 'Matutino'],
            ['name' => 'LUIS ALONSO MARTINEZ LOPEZ',         'user' => 'luis.martinez',       'turno' => 'Matutino'],
            ['name' => 'DIEGO NARCIA JUAREZ',                'user' => 'diego.narcia',        'turno' => 'Matutino'],
            ['name' => 'ADRIANA CASTILLO SANCHES',           'user' => 'adriana.castillo',    'turno' => 'Matutino'],
            ['name' => 'ZULEIMA GUADALUPE MORENO JUAREZ',    'user' => 'zuleima.moreno',      'turno' => 'Matutino'],
            ['name' => 'ANTHONY MARIN MORENO JUAREZ',        'user' => 'anthony.moreno',      'turno' => 'Matutino'],
            ['name' => 'IRMA FERNANDA NATAREN ORANTES',      'user' => 'irma.nataren',        'turno' => 'Matutino'],
            ['name' => 'MARIA ASUNCION HERNANDEZ ALTUNAR',   'user' => 'maria.hernandez',     'turno' => 'Matutino'],
            ['name' => 'LUIS ANGEL TRUJILLO HERNANDEZ',      'user' => 'luis.trujillo',       'turno' => 'Matutino'],
            ['name' => 'MONICE ARGUELLO BERMUDEZ',           'user' => 'monice.arguello',     'turno' => 'Matutino'],
            ['name' => 'CARLOS ERICK GARCIA CRUZ',           'user' => 'carlos.garcia',       'turno' => 'Matutino'],
            ['name' => 'JOSE ALFONSO MOGUEL PEREZ',          'user' => 'jose.moguel',         'turno' => 'Matutino'],
            ['name' => 'LIZETH IBARRA MENDOZA',              'user' => 'lizeth.ibarra',       'turno' => 'Matutino'],
            ['name' => 'BRENDA YANETH MORALES JIMENEZ',      'user' => 'brenda.morales',      'turno' => 'Matutino'],
            ['name' => 'FERNANDO DANIEL BALBUENA PADILLA',   'user' => 'fernando.balbuena',   'turno' => 'Matutino'],
            ['name' => 'ORLANDO HERNANDEZ ARIAS',            'user' => 'orlando.hernandez',   'turno' => 'Matutino'],
            ['name' => 'KARINA ESMERALDA LEON ESPINOZA',     'user' => 'karina.leon',         'turno' => 'Matutino'],

            // Turno Vespertino (14)
            ['name' => 'LUIS ALBERTO MONTESINOS AVENDAÑO',   'user' => 'luis.montesinos',     'turno' => 'Vespertino'],
            ['name' => 'MONTSERRAT GUADALUPE PEREZ VELASCO', 'user' => 'montserrat.perez',    'turno' => 'Vespertino'],
            ['name' => 'SARAI ALEJANDRA GUTIERREZ MELCHOR',  'user' => 'sarai.gutierrez',     'turno' => 'Vespertino'],
            ['name' => 'ERNESTO SANTOS MORALES',             'user' => 'ernesto.santos',      'turno' => 'Vespertino'],
            ['name' => 'SELENE RUIZ MORENO',                 'user' => 'selene.ruiz',         'turno' => 'Vespertino'],
            ['name' => 'YESENIA GUADALUPE LOPEZ PEREZ',      'user' => 'yesenia.lopez',       'turno' => 'Vespertino'],
            ['name' => 'GABRIELA CANDELARIA RUIZ',           'user' => 'gabriela.candelaria', 'turno' => 'Vespertino'],
            ['name' => 'JESSICA JADIRA GUTIERREZ ABARCA',    'user' => 'jessica.gutierrez',   'turno' => 'Vespertino'],
            ['name' => 'JOSE MAXIMILIANO VAZQUEZ CORTES',    'user' => 'jose.vazquez',        'turno' => 'Vespertino'],
            ['name' => 'LILIA PAOLA BORGES POPOMEYA',        'user' => 'lilia.borges',        'turno' => 'Vespertino'],
            ['name' => 'KEVIN PATRICIO LOPEZ GARCIA',        'user' => 'kevin.lopez',         'turno' => 'Vespertino'],
            ['name' => 'DAVD ARTURO CINCO RAMOS',            'user' => 'david.cinco',         'turno' => 'Vespertino'],
            ['name' => 'ROXANA JANETH GONZALEZ HERNANDEZ',   'user' => 'roxana.gonzalez',     'turno' => 'Vespertino'],
            ['name' => 'JOSE RICARDO CHUMBA CASTILLO',       'user' => 'jose.chumba',         'turno' => 'Vespertino'],
        ];

        $usuariosTodos = $usuariosBase;

        foreach ($capturistasIngreso as $persona) {
            $esVespertino = $persona['turno'] === 'Vespertino';
            $turnoObj = $esVespertino ? $turnoVespertino : $turnoMatutino;

            $usuariosTodos[] = [
                'name'     => $persona['name'],
                'user'     => $persona['user'],
                'email'    => User::generarEmailDesdeUsuario($persona['user']),
                'password' => 'captura1234',
                'rol'      => 'Captura',
                'turno'    => $turnoObj?->nombre ?? $persona['turno'],
                'turno_id' => $turnoObj?->id,
            ];
        }

        $usuariosPermitidos = collect($usuariosTodos)->pluck('user')->all();

        // Eliminar usuarios excedentes antiguos que no pertenecen al set limpio
        User::whereNotIn('user', $usuariosPermitidos)->delete();

        foreach ($usuariosTodos as $item) {
            $usuario = User::updateOrCreate(
                ['user' => $item['user']],
                [
                    'name'     => $item['name'],
                    'email'    => $item['email'],
                    'password' => Hash::make($item['password']),
                    'turno'    => $item['turno'],
                    'turno_id' => $item['turno_id'],
                    'estatus'  => true,
                ]
            );

            $usuario->syncRoles([$item['rol']]);
        }
    }
}
