<?php

namespace Tests\Feature;

use App\Models\ArchivoSesion;
use App\Models\Delegaciones;
use App\Models\User;
use App\Services\StellumBridgeService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Mockery;
use Tests\TestCase;

class CapturaMismoHashYSelloAdicionalTest extends TestCase
{
    use RefreshDatabase;

    private function crearCapturista(): User
    {
        $suffix = uniqid();

        return User::create([
            'name'     => 'Capturista Test',
            'user'     => 'cap_' . $suffix,
            'email'    => 'cap_' . $suffix . '@example.com',
            'password' => Hash::make('secret123'),
            'turno'    => 'Matutino',
            'estatus'  => true,
        ]);
    }

    public function test_sello_base_no_sobreescribe_sello_adicional_guardado_previamente(): void
    {
        $user = $this->crearCapturista();
        $hashPdf = str_repeat('a', 64);

        $mockBridge = Mockery::mock(StellumBridgeService::class);
        $mockBridge->shouldReceive('verificarExistenciaEnEntregables')
            ->andReturn(['existe' => false, 'coincidencia' => null]);
        $this->app->instance(StellumBridgeService::class, $mockBridge);

        $sesion = ArchivoSesion::create([
            'user_id'        => $user->id,
            'indice_pdf_id'  => 9001,
            'disco'          => 'indice_archivos_pdfs',
            'tipo_archivo'   => 'sellos',
            'pc'             => 'PC-TEST',
            'archivo_nombre' => '01_01_14_02_00_00_2010_3257_00',
            'ruta_origen'    => '\\\\172.40.5.84\\ssdirec\\01_01_14_02_00_00_2010_3257_00.PDF',
            'ruta_hash'      => hash('sha256', '\\\\172.40.5.84\\ssdirec\\01_01_14_02_00_00_2010_3257_00.PDF'),
            'paginas'        => 10,
            'hash_pdf'       => $hashPdf,
            'estado'         => 'en_captura',
            'tomado_en'      => now(),
            'expira_en'      => now()->addMinutes(45),
        ]);

        // 1. El capturista guarda primero el "+ Sello 1" (agregar-sello) mientras aún queda el sello base pendiente
        $resAdicional = $this->actingAs($user)->postJson(route('admin.captura.agregarSello'), [
            'sesion_id'                => $sesion->id,
            'indice_pdf_id'            => 9001,
            'ruta_origen'              => $sesion->ruta_origen,
            'archivo_original'         => '01_01_14_02_00_00_2010_3257_00',
            'nuevo_nombre'             => '01_02_08_00_00_00_2010_3516_00',
            'paginas'                  => 10,
            'hash'                     => $hashPdf,
            'tipo_documento'           => 'sellos',
            'quedan_pendientes_en_pdf' => true,
            'detalles'                 => 'Sello adicional agregado desde el mismo PDF en doble captura',
        ]);

        $resAdicional->assertOk()->assertJsonPath('ok', true);
        // La sesión debe mantenerse abierta porque falta el sello base
        $this->assertDatabaseHas('archivos_sesiones', ['id' => $sesion->id, 'estado' => 'en_captura']);

        // 2. Ahora el capturista guarda el sello base (sin pasar auditoria_id)
        $resBase = $this->actingAs($user)->postJson(route('admin.captura.validar'), [
            'sesion_id'        => $sesion->id,
            'indice_pdf_id'    => 9001,
            'ruta_origen'      => $sesion->ruta_origen,
            'archivo_original' => '01_01_14_02_00_00_2010_3257_00',
            'nuevo_nombre'     => '01_01_14_02_00_00_2010_3257_00',
            'paginas'          => 10,
            'hash'             => $hashPdf,
            'tipo_documento'   => 'sellos',
            'detalles'         => 'Validado en primera captura',
        ]);

        $resBase->assertOk()->assertJsonPath('ok', true);

        // Deben existir 2 filas separadas en auditoria_sellos, conservando ambos nombres sin sobreescritura
        $filas = DB::table('auditoria_sellos')->where('indice_pdf_id', 9001)->orderBy('id')->get();
        $this->assertCount(2, $filas);
        $this->assertSame('01_02_08_00_00_00_2010_3516_00', $filas[0]->archivo_nuevo);
        $this->assertSame('renombrado', $filas[0]->accion);
        $this->assertSame('01_01_14_02_00_00_2010_3257_00', $filas[1]->archivo_nuevo);
        $this->assertSame('validado', $filas[1]->accion);
        $this->assertStringNotContainsString('| Sello adicional', (string) $filas[1]->detalles);
        $this->assertDatabaseHas('archivos_sesiones', ['id' => $sesion->id, 'estado' => 'completado']);
    }

    public function test_sello_base_sigue_actualizando_registro_intermedio_de_rotar_pagina(): void
    {
        $user = $this->crearCapturista();
        $hashPdf = str_repeat('b', 64);

        $mockBridge = Mockery::mock(StellumBridgeService::class);
        $mockBridge->shouldReceive('verificarExistenciaEnEntregables')
            ->andReturn(['existe' => false, 'coincidencia' => null]);
        $this->app->instance(StellumBridgeService::class, $mockBridge);

        $rotId = DB::table('auditoria_sellos')->insertGetId([
            'fecha_hora'       => now()->format('Y-m-d H:i:s'),
            'turno'            => 'Matutino',
            'user_id'          => $user->id,
            'categoria'        => 'Rotación',
            'pc'               => 'PC-TEST',
            'directorio'       => 'D1',
            'lote'             => 'LOTE',
            'accion'           => 'rotar_pagina',
            'archivo_original' => '01_01_14_02_00_00_2010_3300_00',
            'archivo_nuevo'    => '01_01_14_02_00_00_2010_3300_00',
            'indice_pdf_id'    => 9002,
            'hash'             => $hashPdf,
            'paginas'          => 8,
            'detalles'         => 'Página 2 rotada 90°',
            'created_at'       => now(),
            'updated_at'       => now(),
        ]);

        $res = $this->actingAs($user)->postJson(route('admin.captura.validar'), [
            'indice_pdf_id'    => 9002,
            'archivo_original' => '01_01_14_02_00_00_2010_3300_00',
            'nuevo_nombre'     => '01_01_14_02_00_00_2010_3300_00',
            'paginas'          => 8,
            'hash'             => $hashPdf,
            'tipo_documento'   => 'sellos',
            'detalles'         => 'Validado en primera captura',
        ]);

        $res->assertOk()->assertJsonPath('auditoria_id', $rotId);
        $filas = DB::table('auditoria_sellos')->where('indice_pdf_id', 9002)->get();
        $this->assertCount(1, $filas);
        $this->assertSame('validado', $filas[0]->accion);
        $this->assertStringContainsString('Página 2 rotada 90°', (string) $filas[0]->detalles);
    }

    public function test_hermano_huerfano_de_mismo_hash_puede_asignarse_y_no_se_asigna_grupo_si_stellum_falla_en_hash(): void
    {
        $user = $this->crearCapturista();
        Delegaciones::create(['clave' => '01', 'nombre' => 'Tuxtla Gutiérrez']);

        $hashFallo   = str_repeat('c', 64);
        $hashHuerfan = str_repeat('d', 64);

        // Hermano A (5001) del hashHuerfan ya fue completado, pero Hermano B (5002) quedó huérfano sin capturar
        ArchivoSesion::create([
            'user_id'        => $user->id,
            'indice_pdf_id'  => 5001,
            'disco'          => 'indice_archivos_pdfs',
            'tipo_archivo'   => 'sellos',
            'pc'             => 'PC-1',
            'archivo_nombre' => '01_01_15_01_00_00_2010_3358_01',
            'ruta_origen'    => '\\\\172.40.5.84\\ssdirec\\3358.PDF',
            'ruta_hash'      => hash('sha256', '\\\\172.40.5.84\\ssdirec\\3358.PDF'),
            'paginas'        => 5,
            'hash_pdf'       => $hashHuerfan,
            'estado'         => 'completado',
            'tomado_en'      => now()->subHours(2),
            'completado_en'  => now()->subHours(2),
        ]);
        DB::table('auditoria_sellos')->insert([
            'fecha_hora'       => now()->subHours(2)->format('Y-m-d H:i:s'),
            'turno'            => 'Matutino',
            'user_id'          => $user->id,
            'categoria'        => 'Captura',
            'pc'               => 'PC-1',
            'directorio'       => 'Tuxtla Gutiérrez',
            'lote'             => 'LOTE',
            'accion'           => 'validado',
            'archivo_original' => '01_01_15_01_00_00_2010_3358_01',
            'archivo_nuevo'    => '01_01_15_01_00_00_2010_3358_01',
            'indice_pdf_id'    => 5001,
            'hash'             => $hashHuerfan,
            'paginas'          => 5,
            'created_at'       => now()->subHours(2),
            'updated_at'       => now()->subHours(2),
        ]);

        $itemFallo = [
            'id'            => 5000,
            'nombre'        => '01_01_15_01_00_00_2010_9999_00.PDF',
            'ruta'          => '\\\\172.40.5.84\\ssdirec\\9999.PDF',
            'hash'          => $hashFallo,
            'paginas'       => 4,
            'tipo'          => 'sellos',
            'clasificacion' => 'entregable',
            'delegacion'    => 'Tuxtla Gutiérrez',
        ];
        $itemHermanoA = [
            'id'            => 5001,
            'nombre'        => '01_01_15_01_00_00_2010_3358_01.PDF',
            'ruta'          => '\\\\172.40.5.84\\ssdirec\\3358.PDF',
            'hash'          => $hashHuerfan,
            'paginas'       => 5,
            'tipo'          => 'sellos',
            'clasificacion' => 'entregable',
            'delegacion'    => 'Tuxtla Gutiérrez',
        ];
        $itemHermanoB = [
            'id'            => 5002,
            'nombre'        => '01_02_08_00_00_00_2010_3641_02.PDF',
            'ruta'          => '\\\\172.40.5.84\\ssdirec\\3641.PDF',
            'hash'          => $hashHuerfan,
            'paginas'       => 5,
            'tipo'          => 'sellos',
            'clasificacion' => 'entregable',
            'delegacion'    => 'Tuxtla Gutiérrez',
        ];

        $mockBridge = Mockery::mock(StellumBridgeService::class);
        $mockBridge->shouldReceive('listarIndice')->andReturnUsing(function (array $params) use ($hashFallo, $hashHuerfan, $itemFallo, $itemHermanoA, $itemHermanoB) {
            if (!empty($params['hash'])) {
                if ($params['hash'] === $hashFallo) {
                    // Simular timeout de Stellum al buscar hermanos del hashFallo -> NO debe asignarse partido
                    return ['ok' => false, 'error' => 'cURL error 28: timeout', 'items' => []];
                }
                if ($params['hash'] === $hashHuerfan) {
                    return ['ok' => true, 'items' => [$itemHermanoA, $itemHermanoB]];
                }
            }
            return [
                'ok'       => true,
                'items'    => [$itemFallo, $itemHermanoA, $itemHermanoB],
                'has_more' => false,
                'last_id'  => 5002,
            ];
        });
        $this->app->instance(StellumBridgeService::class, $mockBridge);

        $resp = $this->actingAs($user)->getJson(route('admin.captura.buscarPdf'));
        $resp->assertOk();
        $this->assertTrue((bool) $resp->json('ok'), 'Respuesta buscarPdf: ' . json_encode($resp->json()));

        // Debe omitir 5000 (timeout en lookup de hash) y 5001 (ya completado), y asignar exactamente 5002 (hermano huérfano)
        $archivos = $resp->json('archivos');
        $this->assertCount(1, $archivos);
        $this->assertSame(5002, $archivos[0]['indice_pdf_id']);
    }

    public function test_prefetch_excluye_grupo_actual_y_no_reaparecen_hermanos_eliminados(): void
    {
        $user = $this->crearCapturista();
        $hashG1 = '1111111111111111111111111111111111111111111111111111111111111111';
        $hashG2 = '2222222222222222222222222222222222222222222222222222222222222222';

        // Grupo 1 (más antiguo): pendiente en_captura
        $sesG1 = ArchivoSesion::create([
            'user_id'        => $user->id,
            'indice_pdf_id'  => 6001,
            'disco'          => 'indice_archivos_pdfs',
            'tipo_archivo'   => 'sellos',
            'archivo_nombre' => '01_01_17_01_00_00_2010_4001_00',
            'ruta_origen'    => '\\\\172.40.5.84\\ssdirec\\6001.PDF',
            'ruta_hash'      => hash('sha256', 'ruta-6001'),
            'paginas'        => 2,
            'hash_pdf'       => $hashG1,
            'estado'         => 'en_captura',
            'tomado_en'      => now()->subMinutes(2),
            'expira_en'      => now()->addMinutes(40),
        ]);

        // Grupo 2 (en pantalla): 3 hermanos -> 6002 validado, 6003 eliminado (×), 6004 en_captura
        $sesG2Val = ArchivoSesion::create([
            'user_id'        => $user->id,
            'indice_pdf_id'  => 6002,
            'disco'          => 'indice_archivos_pdfs',
            'tipo_archivo'   => 'sellos',
            'archivo_nombre' => '01_01_17_01_00_00_2010_4002_00',
            'ruta_origen'    => '\\\\172.40.5.84\\ssdirec\\6002.PDF',
            'ruta_hash'      => hash('sha256', 'ruta-6002'),
            'paginas'        => 3,
            'hash_pdf'       => $hashG2,
            'estado'         => 'completado',
            'tomado_en'      => now()->subMinute(),
            'completado_en'  => now()->subSeconds(30),
            'expira_en'      => now()->addMinutes(40),
        ]);
        $sesG2Elim = ArchivoSesion::create([
            'user_id'        => $user->id,
            'indice_pdf_id'  => 6003,
            'disco'          => 'indice_archivos_pdfs',
            'tipo_archivo'   => 'sellos',
            'archivo_nombre' => '01_02_09_00_00_00_2010_4003_00',
            'ruta_origen'    => '\\\\172.40.5.84\\ssdirec\\6003.PDF',
            'ruta_hash'      => hash('sha256', 'ruta-6003'),
            'paginas'        => 3,
            'hash_pdf'       => $hashG2,
            'estado'         => 'completado',
            'tomado_en'      => now()->subMinute(),
            'completado_en'  => now()->subSeconds(25),
            'expira_en'      => now()->addMinutes(40),
        ]);
        $sesG2Pend = ArchivoSesion::create([
            'user_id'        => $user->id,
            'indice_pdf_id'  => 6004,
            'disco'          => 'indice_archivos_pdfs',
            'tipo_archivo'   => 'sellos',
            'archivo_nombre' => '01_02_09_00_00_00_2010_4004_00',
            'ruta_origen'    => '\\\\172.40.5.84\\ssdirec\\6004.PDF',
            'ruta_hash'      => hash('sha256', 'ruta-6004'),
            'paginas'        => 3,
            'hash_pdf'       => $hashG2,
            'estado'         => 'en_captura',
            'tomado_en'      => now()->subMinute(),
            'expira_en'      => now()->addMinutes(40),
        ]);

        DB::table('auditoria_sellos')->insert([
            [
                'user_id'          => $user->id,
                'pc'               => 'PC-TEST',
                'lote'             => 'LOTE',
                'accion'           => 'validado',
                'archivo_original' => '01_01_17_01_00_00_2010_4002_00',
                'archivo_nuevo'    => '01_01_17_01_00_00_2010_4002_00',
                'indice_pdf_id'    => 6002,
                'hash'             => $hashG2,
                'paginas'          => 3,
                'fecha_hora'       => now()->subSeconds(30),
                'created_at'       => now()->subSeconds(30),
                'updated_at'       => now()->subSeconds(30),
            ],
            [
                'user_id'          => $user->id,
                'pc'               => 'PC-TEST',
                'lote'             => 'LOTE',
                'accion'           => 'eliminar',
                'archivo_original' => '01_02_09_00_00_00_2010_4003_00',
                'archivo_nuevo'    => '01_02_09_00_00_00_2010_4003_00',
                'indice_pdf_id'    => 6003,
                'hash'             => $hashG2,
                'paginas'          => 3,
                'fecha_hora'       => now()->subSeconds(25),
                'created_at'       => now()->subSeconds(25),
                'updated_at'       => now()->subSeconds(25),
            ],
        ]);

        // 1) Si el usuario está trabajando Grupo 2 y pide prefetch excluyendo hashG2, debe devolver Grupo 1 (NO Grupo 2)
        $respPref = $this->actingAs($user)->getJson(route('admin.captura.buscarPdf', [
            'prefetch'           => 1,
            'excluir_hash'       => $hashG2,
            'excluir_sesion_ids' => implode(',', [$sesG2Val->id, $sesG2Pend->id]),
        ]));
        $respPref->assertOk();
        $this->assertTrue((bool) $respPref->json('ok'));
        $this->assertCount(1, $respPref->json('archivos'));
        $this->assertSame(6001, $respPref->json('archivos.0.indice_pdf_id'));

        // 2) Al recargar Grupo 2 (marcando Grupo 1 completado para que Grupo 2 sea el principal),
        //    debe devolver 6002 (capturado=true) y 6004 (capturado=false), NUNCA 6003 (eliminado)
        $sesG1->update(['estado' => 'completado', 'completado_en' => now()]);
        $respG2 = $this->actingAs($user)->getJson(route('admin.captura.buscarPdf'));
        $respG2->assertOk();
        $archivosG2 = $respG2->json('archivos');
        $idsG2 = array_column($archivosG2, 'indice_pdf_id');
        $this->assertSame([6002, 6004], $idsG2);
        $this->assertTrue((bool) $archivosG2[0]['capturado']);
        $this->assertFalse((bool) $archivosG2[1]['capturado']);
    }
}
