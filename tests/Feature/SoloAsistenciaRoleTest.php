<?php

namespace Tests\Feature;

use App\Models\Turno;
use App\Models\User;
use App\Services\AsistenciaService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class SoloAsistenciaRoleTest extends TestCase
{
    use RefreshDatabase;

    public function test_rol_solo_asistencia_existe_y_bloquea_login_y_cualquier_ruta_web(): void
    {
        $rol = Role::where('name', 'Solo Asistencia')->where('guard_name', 'web')->first();
        $this->assertNotNull($rol, 'La migración debe crear el rol Solo Asistencia.');

        $usuario = User::create([
            'name'     => 'PERSONAL BIOMETRICO',
            'user'     => 'solo.asistencia',
            'email'    => 'solo.asistencia@example.com',
            'password' => Hash::make('secret123'),
            'turno'    => 'Matutino',
            'estatus'  => true,
        ]);
        $usuario->assignRole($rol);

        // 1) No puede iniciar sesión en el sistema web
        $respLogin = $this->post(route('login.submit'), [
            'login'    => 'solo.asistencia',
            'password' => 'secret123',
        ]);
        $respLogin->assertSessionHasErrors('login');
        $this->assertGuest();

        // 2) Aun con sesión forzada, cualquier ruta web lo expulsa al login (GET) o devuelve 403 (JSON)
        foreach (['/', '/captura', '/validador-muestreo', '/admin/asistencias', '/admin/dashboard-avance'] as $ruta) {
            $resp = $this->actingAs($usuario)->get($ruta);
            $resp->assertRedirect(route('login'));
            $this->assertGuest();
        }

        $respJson = $this->actingAs($usuario)->getJson('/captura/buscar-pdf');
        $respJson->assertForbidden()->assertJson(['ok' => false]);
        $this->assertGuest();

        // 3) Sí puede registrar asistencia biométrica normalmente mediante AsistenciaService
        $turno = Turno::create([
            'nombre'             => 'Matutino',
            'hora_entrada'       => '08:00:00',
            'hora_salida'        => '14:00:00',
            'tolerancia_minutos' => 10,
            'estatus'            => true,
        ]);
        $usuario->forceFill(['turno_id' => $turno->id])->save();

        $resChequeo = app(AsistenciaService::class)->registrarChequeo(
            $usuario->fresh(),
            null,
            ['dispositivo' => 'KIOSCO-TEST'],
            \Carbon\Carbon::parse('2026-12-01 08:02:00', 'America/Mexico_City')
        );
        $this->assertTrue($resChequeo['ok']);
        $this->assertSame('entrada', $resChequeo['accion']);
        $this->assertSame('a_tiempo', $resChequeo['estatus']);
    }

    public function test_seeder_lic_yuri_crea_10_cuentas_solo_asistencia_sin_sobreescribir_existentes(): void
    {
        $turnoYuri = Turno::create([
            'nombre'             => 'Lic Yuri',
            'hora_entrada'       => '07:00:00',
            'hora_salida'        => '15:00:00',
            'tolerancia_minutos' => 10,
            'estatus'            => true,
        ]);

        // Crear un usuario previo con otro turno y rol para confirmar que NO se sobreescribe
        $rolCaptura = Role::firstOrCreate(['name' => 'Captura', 'guard_name' => 'web']);
        $previo = User::create([
            'name'     => 'USUARIO PREVIO INTACTO',
            'user'     => 'mayra.albores', // mismo login base para probar resolución sin colisión
            'email'    => 'mayra.albores@gmail.com',
            'password' => Hash::make('secret123'),
            'turno'    => 'Matutino',
            'estatus'  => true,
        ]);
        $previo->assignRole($rolCaptura);

        $conteoAntes = User::count();

        $this->seed(\Database\Seeders\PersonalLicYuriSoloAsistenciaSeeder::class);
        $this->assertSame($conteoAntes + 10, User::count());

        // Ejecutar una segunda vez: debe ser 100% idempotente (0 duplicados)
        $this->seed(\Database\Seeders\PersonalLicYuriSoloAsistenciaSeeder::class);
        $this->assertSame($conteoAntes + 10, User::count());

        // Usuario previo quedó intacto
        $previo->refresh();
        $this->assertSame('Matutino', $previo->turno);
        $this->assertTrue($previo->hasRole('Captura'));
        $this->assertFalse($previo->hasRole('Solo Asistencia'));

        // Mayra se creó con login alterno sin pisar al previo, con turno Lic Yuri y rol Solo Asistencia
        $mayra = User::where('name', 'MAYRA YURY ALBORES MARTÍNEZ')->first();
        $this->assertNotNull($mayra);
        $this->assertSame('mayra.albores2', $mayra->user);
        $this->assertSame('Lic Yuri', $mayra->turno);
        $this->assertSame($turnoYuri->id, (int) $mayra->turno_id);
        $this->assertTrue($mayra->hasRole('Solo Asistencia'));
    }
}
