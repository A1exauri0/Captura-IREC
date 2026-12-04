<?php

namespace Tests\Feature;

use App\Models\Huella;
use App\Models\Turno;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class BiometricoWebTest extends TestCase
{
    use RefreshDatabase;

    private function crearAdmin(): User
    {
        Role::firstOrCreate(['name' => 'superadmin', 'guard_name' => 'web']);
        $admin = User::create([
            'name'     => 'Admin Biometrico',
            'user'     => 'admin_bio_' . uniqid(),
            'email'    => 'admin_bio_' . uniqid() . '@example.com',
            'password' => Hash::make('secret123'),
            'estatus'  => true,
        ]);
        $admin->assignRole('superadmin');

        return $admin;
    }

    public function test_admin_puede_abrir_checador_y_enrolamiento_web(): void
    {
        $admin = $this->crearAdmin();

        $this->actingAs($admin)->get(route('admin.asistencias.checador'))
            ->assertOk()
            ->assertSee('Checador Biométrico Web')
            ->assertSee('zkbioonline.js');

        $this->actingAs($admin)->get(route('admin.asistencias.enrolamiento'))
            ->assertOk()
            ->assertSee('Registro de Huellas Biométricas')
            ->assertSee('zkbioonline.js');
    }

    public function test_flujo_web_enrolar_checar_y_eliminar_huella(): void
    {
        $admin = $this->crearAdmin();
        $turno = Turno::create([
            'nombre'             => 'Matutino Test',
            'hora_entrada'       => '08:00:00',
            'hora_salida'        => '16:00:00',
            'tolerancia_minutos' => 10,
            'estatus'            => true,
        ]);

        $empleado = User::create([
            'name'     => 'Empleado Huella',
            'user'     => 'emp_bio_' . uniqid(),
            'email'    => 'emp_bio_' . uniqid() . '@example.com',
            'password' => Hash::make('secret123'),
            'turno_id' => $turno->id,
            'estatus'  => true,
        ]);

        // 1. Ping & usuarios
        $this->actingAs($admin)->getJson(route('admin.asistencias.biometrico.ping'))
            ->assertOk()
            ->assertJsonPath('ok', true);

        $this->actingAs($admin)->getJson(route('admin.asistencias.biometrico.usuarios'))
            ->assertOk()
            ->assertJsonPath('ok', true);

        // 2. Registrar 3 muestras de huella vía sesión web (registrado_por automático)
        $resStore = $this->actingAs($admin)->postJson(route('admin.asistencias.biometrico.huellas.store'), [
            'user_id'            => $empleado->id,
            'dedo'               => 'pulgar_derecho',
            'muestra_1'          => base64_encode('tpl_sample_1_zkfp10_data'),
            'muestra_2'          => base64_encode('tpl_sample_2_zkfp10_data'),
            'muestra_3'          => base64_encode('tpl_sample_3_zkfp10_data'),
            'formato'            => 'zkfp10',
            'calidad'            => 88,
            'dispositivo_modelo' => 'ZKTeco ZK9500 (ZKBioOnline v5.2)',
        ]);

        $resStore->assertStatus(201)
            ->assertJsonPath('ok', true)
            ->assertJsonPath('total_creadas', 3);

        $huellaId = (int) $resStore->json('huella.id');
        $this->assertSame($admin->id, (int) Huella::find($huellaId)->registrado_por);

        // 3. Checar asistencia vía sesión web
        $resChecar = $this->actingAs($admin)->postJson(route('admin.asistencias.biometrico.checar'), [
            'user_id'     => $empleado->id,
            'huella_id'   => $huellaId,
            'score'       => 95,
            'dispositivo' => 'ZKTeco ZK9500 (ZKBioOnline v5.2)',
        ]);

        $resChecar->assertOk()
            ->assertJsonPath('ok', true)
            ->assertJsonPath('accion', 'entrada');

        // 4. Listar chequeos de hoy
        $this->actingAs($admin)->getJson(route('admin.asistencias.biometrico.hoy'))
            ->assertOk()
            ->assertJsonPath('ok', true)
            ->assertJsonCount(1, 'registros');

        // 5. Desactivar las 3 huellas del dedo
        $this->actingAs($admin)->deleteJson(route('admin.asistencias.biometrico.huellas.destroy', ['id' => $huellaId]) . '?todo_el_dedo=1')
            ->assertOk()
            ->assertJsonPath('ok', true)
            ->assertJsonPath('desactivadas', 3);
    }

    public function test_salida_antes_de_hora_pide_confirmacion_y_registra_al_confirmar(): void
    {
        $admin = $this->crearAdmin();
        $turno = Turno::create([
            'nombre'             => 'Vespertino Test',
            'hora_entrada'       => '14:00:00',
            'hora_salida'        => '22:00:00',
            'tolerancia_minutos' => 10,
            'estatus'            => true,
        ]);

        $empleado = User::create([
            'name'     => 'Empleado Salida Temprana',
            'user'     => 'emp_early_' . uniqid(),
            'email'    => 'emp_early_' . uniqid() . '@example.com',
            'password' => Hash::make('secret123'),
            'turno_id' => $turno->id,
            'estatus'  => true,
        ]);

        $service = app(\App\Services\AsistenciaService::class);

        // 1. Entrada a las 14:02
        $ent = $service->registrarChequeo($empleado, null, [], \Carbon\Carbon::parse('2026-12-02 14:02:00', 'America/Mexico_City'));
        $this->assertTrue($ent['ok']);
        $this->assertSame('entrada', $ent['accion']);

        // 2. Intento de salida a las 21:59 (1 min antes de las 22:00) SIN confirmación -> pide confirmación y NO cierra salida
        $pre = $service->registrarChequeo($empleado, null, [], \Carbon\Carbon::parse('2026-12-02 21:59:00', 'America/Mexico_City'));
        $this->assertTrue($pre['ok']);
        $this->assertSame('confirmar_salida_temprana', $pre['accion']);
        $this->assertTrue($pre['requiere_confirmacion']);
        $this->assertNull($pre['asistencia']->hora_salida);

        // 3. Con confirmar_salida_temprana = true -> registra la salida
        $sal = $service->registrarChequeo(
            $empleado,
            null,
            ['confirmar_salida_temprana' => true],
            \Carbon\Carbon::parse('2026-12-02 21:59:00', 'America/Mexico_City')
        );
        $this->assertTrue($sal['ok']);
        $this->assertSame('salida', $sal['accion']);
        $this->assertNotNull($sal['asistencia']->hora_salida);
    }

    public function test_entrada_se_ajusta_al_primer_registro_en_auditoria_sellos(): void
    {
        $turno = Turno::create([
            'nombre'             => 'Matutino Ajuste',
            'hora_entrada'       => '08:00:00',
            'hora_salida'        => '16:00:00',
            'tolerancia_minutos' => 10,
            'estatus'            => true,
        ]);

        $empleado = User::create([
            'name'     => 'Empleado Captura Temprano',
            'user'     => 'emp_aud_' . uniqid(),
            'email'    => 'emp_aud_' . uniqid() . '@example.com',
            'password' => Hash::make('secret123'),
            'turno_id' => $turno->id,
            'estatus'  => true,
        ]);

        // El usuario comenzó a trabajar en auditoria_sellos a las 08:03:00 (dentro de tolerancia)
        \App\Models\AuditoriaSellos::create([
            'fecha_hora'       => '2026-12-03 08:03:00',
            'turno'            => 'Matutino Ajuste',
            'user_id'          => $empleado->id,
            'categoria'        => 'Captura',
            'accion'           => 'validado',
            'archivo_original' => '01_01_01_00_00_00_2025_0001_00',
            'archivo_nuevo'    => '01_01_01_00_00_00_2025_0001_00',
            'paginas'          => 2,
        ]);

        $service = app(\App\Services\AsistenciaService::class);

        // Checa en el biométrico a las 08:25:00 -> debe ajustarse a 08:03:00 (a_tiempo, 0 min retardo)
        $ent = $service->registrarChequeo(
            $empleado,
            null,
            [],
            \Carbon\Carbon::parse('2026-12-03 08:25:00', 'America/Mexico_City')
        );

        $this->assertTrue($ent['ok']);
        $this->assertSame('entrada', $ent['accion']);
        $this->assertTrue($ent['entrada_ajustada']);
        $this->assertSame('a_tiempo', $ent['estatus']);
        $this->assertSame(0, $ent['minutos_retardo']);
        $this->assertSame('2026-12-03 08:03:00', $ent['asistencia']->hora_entrada->format('Y-m-d H:i:s'));
        $this->assertStringContainsString('08:03:00', (string) $ent['asistencia']->observaciones);
    }

    public function test_chequeos_recientes_y_salida_respetan_turno_vigente_del_usuario(): void
    {
        $admin = $this->crearAdmin();
        $matutino = Turno::create([
            'nombre'             => 'Matutino Vigente',
            'hora_entrada'       => '06:00:00',
            'hora_salida'        => '14:00:00',
            'tolerancia_minutos' => 10,
            'estatus'            => true,
        ]);
        $vespertino = Turno::create([
            'nombre'             => 'Vespertino Previo',
            'hora_entrada'       => '14:00:00',
            'hora_salida'        => '22:00:00',
            'tolerancia_minutos' => 10,
            'estatus'            => true,
        ]);

        $empleado = User::create([
            'name'     => 'Empleado Cambio Turno',
            'user'     => 'emp_shift_' . uniqid(),
            'email'    => 'emp_shift_' . uniqid() . '@example.com',
            'password' => Hash::make('secret123'),
            'turno'    => 'Vespertino Previo',
            'turno_id' => $vespertino->id,
            'estatus'  => true,
        ]);

        $service = app(\App\Services\AsistenciaService::class);
        $ent = $service->registrarChequeo(
            $empleado,
            null,
            [],
            \Carbon\Carbon::parse('2026-12-03 06:04:00', 'America/Mexico_City')
        );
        $this->assertTrue($ent['ok']);

        // 5 minutos después el admin corrige el turno del usuario a Matutino
        $empleado->update([
            'turno'    => 'Matutino Vigente',
            'turno_id' => $matutino->id,
        ]);

        // En chequeos recientes debe salir bajo Matutino (turno del usuario), no Vespertino
        $respMat = $this->actingAs($admin)
            ->getJson('/admin/asistencias/biometrico/hoy?fecha=2026-12-03&turno_id=' . $matutino->id);
        $respMat->assertOk();
        $this->assertCount(1, $respMat->json('registros'));
        $this->assertSame('Matutino Vigente', $respMat->json('registros.0.turno_nombre'));
        $this->assertSame($matutino->id, $respMat->json('registros.0.turno_id'));

        $respVesp = $this->actingAs($admin)
            ->getJson('/admin/asistencias/biometrico/hoy?fecha=2026-12-03&turno_id=' . $vespertino->id);
        $respVesp->assertOk();
        $this->assertCount(0, $respVesp->json('registros'));

        // Al checar salida a las 14:00:10 NO debe pedir salida temprana (usa 14:00 del Matutino, no 22:00 del Vespertino)
        $sal = $service->registrarChequeo(
            $empleado->fresh('turnoRelacion'),
            null,
            [],
            \Carbon\Carbon::parse('2026-12-03 14:00:10', 'America/Mexico_City')
        );
        $this->assertTrue($sal['ok']);
        $this->assertSame('salida', $sal['accion']);
        $this->assertSame($matutino->id, $sal['asistencia']->turno_id);
        $this->assertSame('Matutino Vigente', $sal['asistencia']->turno_nombre);
    }

    public function test_kiosco_publico_permite_entrada_y_solo_salida_desde_hora_de_salida_del_turno(): void
    {
        $turno = Turno::create([
            'nombre'             => 'Matutino Kiosco',
            'hora_entrada'       => '06:00:00',
            'hora_salida'        => '14:00:00',
            'tolerancia_minutos' => 10,
            'estatus'            => true,
        ]);

        $empleado = User::create([
            'name'     => 'Empleado Kiosco Publico',
            'user'     => 'emp_kiosco_' . uniqid(),
            'email'    => 'emp_kiosco_' . uniqid() . '@example.com',
            'password' => Hash::make('secret123'),
            'turno'    => 'Matutino Kiosco',
            'turno_id' => $turno->id,
            'estatus'  => true,
        ]);

        // 1. La vista del kiosco abre sin sesión de administrador y no expone links de /admin/
        $respVista = $this->get('/checador-entradas');
        $respVista->assertOk();
        $respVista->assertSee('Iniciar Checador');
        $respVista->assertDontSee('/admin/asistencias');

        // 2. Sin sesión NO se puede acceder a endpoints administrativos de biométrico
        $this->postJson('/admin/asistencias/biometrico/checar', ['user_id' => $empleado->id])
            ->assertUnauthorized();
        $this->postJson('/admin/asistencias/biometrico/huellas', [])
            ->assertUnauthorized();

        // 3. Primer escaneo en kiosco -> registra ENTRADA
        \Carbon\Carbon::setTestNow(\Carbon\Carbon::parse('2026-12-03 06:05:00', 'America/Mexico_City'));
        $r1 = $this->postJson('/checador-entradas/registrar', [
            'user_id' => $empleado->id,
            'score'   => 95,
        ]);
        $r1->assertOk()
            ->assertJsonPath('ok', true)
            ->assertJsonPath('accion', 'entrada')
            ->assertJsonPath('usuario.name', 'Empleado Kiosco Publico');

        $this->assertSame(1, \App\Models\Asistencia::where('user_id', $empleado->id)->count());
        $asist1 = \App\Models\Asistencia::where('user_id', $empleado->id)->first();
        $this->assertNull($asist1->hora_salida);

        // 4. Intento de salida ANTES de las 14:00 (13:59:00), incluso enviando confirmar_salida_temprana=true
        //    -> NO permite salida aún
        \Carbon\Carbon::setTestNow(\Carbon\Carbon::parse('2026-12-03 13:59:00', 'America/Mexico_City'));
        $rTemprana = $this->postJson('/checador-entradas/registrar', [
            'user_id'                   => $empleado->id,
            'score'                     => 97,
            'confirmar_salida_temprana' => true,
        ]);
        $rTemprana->assertOk()
            ->assertJsonPath('ok', true)
            ->assertJsonPath('accion', 'salida_no_permitida_aun')
            ->assertJsonPath('hora_salida_esperada', '14:00');
        $this->assertNull($asist1->fresh()->hora_salida);

        // 5. Escaneo a las 14:00:00 (o en adelante) -> SÍ registra SALIDA
        \Carbon\Carbon::setTestNow(\Carbon\Carbon::parse('2026-12-03 14:00:00', 'America/Mexico_City'));
        $rSalida = $this->postJson('/checador-entradas/registrar', [
            'user_id' => $empleado->id,
            'score'   => 98,
        ]);
        $rSalida->assertOk()
            ->assertJsonPath('ok', true)
            ->assertJsonPath('accion', 'salida')
            ->assertJsonPath('asistencia.hora_salida', '14:00:00');
        $this->assertNotNull($asist1->fresh()->hora_salida);
        $this->assertSame(475, (int) $asist1->fresh()->minutos_trabajados);

        // 6. Escaneo posterior -> jornada_completa (no duplica ni sobrescribe)
        \Carbon\Carbon::setTestNow(\Carbon\Carbon::parse('2026-12-03 14:15:00', 'America/Mexico_City'));
        $rDup = $this->postJson('/checador-entradas/registrar', [
            'user_id' => $empleado->id,
            'score'   => 99,
        ]);
        $rDup->assertOk()
            ->assertJsonPath('ok', true)
            ->assertJsonPath('accion', 'jornada_completa');
        $this->assertSame(1, \App\Models\Asistencia::where('user_id', $empleado->id)->count());
        $this->assertSame('14:00:00', $asist1->fresh()->hora_salida->format('H:i:s'));
        \Carbon\Carbon::setTestNow();
    }
}
