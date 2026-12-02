<?php

namespace Database\Seeders;

use App\Models\Turno;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

class PersonalLicYuriSoloAsistenciaSeeder extends Seeder
{
    /**
     * Inserta las cuentas de Solo Asistencia de la lista "lista IREC Tuxtla Remesas Yury.xlsx"
     * asignándoles el rol "Solo Asistencia" y el turno "Lic Yuri".
     *
     * Nunca sobreescribe ni modifica usuarios existentes.
     */
    public function run(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $rolSoloAsistencia = Role::firstOrCreate([
            'name'       => 'Solo Asistencia',
            'guard_name' => 'web',
        ]);

        $turnoLicYuri = Turno::whereRaw('LOWER(nombre) = ?', ['lic yuri'])->first();
        if (!$turnoLicYuri) {
            $turnoLicYuri = Turno::create([
                'nombre'             => 'Lic Yuri',
                'hora_entrada'       => '07:00:00',
                'hora_salida'        => '15:00:00',
                'tolerancia_minutos' => 10,
                'cruza_medianoche'   => false,
                'color_hex'          => '#034d6d',
                'estatus'            => true,
            ]);
        }

        $personas = [
            ['name' => 'MAYRA YURY ALBORES MARTÍNEZ',         'login' => 'mayra.albores'],
            ['name' => 'DARVIN ALBERTO SOLIS VILCHIS',         'login' => 'darvin.solis'],
            ['name' => 'CECILIA DEL CARMEN CARRILLO GORDILLO', 'login' => 'cecilia.carrillo'],
            ['name' => 'MANUEL ALEJANDRO RODRIGUEZ ALVAREZ',   'login' => 'manuel.rodriguez'],
            ['name' => 'VICTOR DE JESUS GÓMEZ ZEA',            'login' => 'victor.gomez'],
            ['name' => 'MARIA ITZEL BECERRA RINCÓN',           'login' => 'maria.becerra'],
            ['name' => 'HÉCTOR MANUEL GUTIÉRREZ GARCÍA',       'login' => 'hector.gutierrez'],
            ['name' => 'LUIS ANGEL BARCENAS DOMINGUEZ',        'login' => 'luis.barcenas'],
            ['name' => 'ANGEL GABRIEL GÓMEZ TREJO',            'login' => 'angel.gomez'],
            ['name' => 'JAIME MAURICIO VELAZQUEZ CABRERA',     'login' => 'jaime.velazquez'],
        ];

        $normalizarNombre = static function (string $s): string {
            $s = mb_strtoupper(trim($s), 'UTF-8');
            $s = str_replace(
                ['Á', 'À', 'Ä', 'Â', 'É', 'È', 'Ë', 'Ê', 'Í', 'Ì', 'Ï', 'Î', 'Ó', 'Ò', 'Ö', 'Ô', 'Ú', 'Ù', 'Ü', 'Û'],
                ['A', 'A', 'A', 'A', 'E', 'E', 'E', 'E', 'I', 'I', 'I', 'I', 'O', 'O', 'O', 'O', 'U', 'U', 'U', 'U'],
                $s
            );
            return (string) preg_replace('/\s+/', ' ', $s);
        };

        $nombresExistentes = User::all(['name'])
            ->map(fn (User $u) => $normalizarNombre((string) $u->name))
            ->flip()
            ->all();

        $passwordHash = Hash::make('asistencia123');

        foreach ($personas as $p) {
            $nombreLimpio = trim($p['name']);
            $nombreNorm = $normalizarNombre($nombreLimpio);

            // Nunca sobreescribir un usuario existente (por nombre normalizado)
            if (isset($nombresExistentes[$nombreNorm])) {
                continue;
            }

            // Garantizar login y correo únicos sin tocar usuarios previos
            $baseLogin = $p['login'];
            $loginFinal = $baseLogin;
            $sufijo = 2;
            while (
                User::whereRaw('LOWER(user) = ?', [strtolower($loginFinal)])
                    ->orWhereRaw('LOWER(email) = ?', [strtolower($loginFinal . '@gmail.com')])
                    ->exists()
            ) {
                $loginFinal = $baseLogin . $sufijo;
                $sufijo++;
            }

            $nuevo = User::create([
                'name'     => $nombreLimpio,
                'user'     => $loginFinal,
                'email'    => $loginFinal . '@gmail.com',
                'password' => $passwordHash,
                'turno'    => $turnoLicYuri->nombre,
                'turno_id' => $turnoLicYuri->id,
                'estatus'  => true,
            ]);

            $nuevo->assignRole($rolSoloAsistencia);
            $nombresExistentes[$nombreNorm] = true;
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
}
