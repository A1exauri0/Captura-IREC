<?php

namespace Tests\Feature;

use App\Models\ArchivoSesion;
use App\Models\IndiceArchivoPdf;
use App\Models\User;
use App\Services\IndicePdfLocalService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class CapturaDuplicadoCriterioTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        IndicePdfLocalService::resetSchemaCache();
        config(['services.stellum_bridge.indice_local_activo' => true]);
    }

    private function crearCapturista(): User
    {
        $suffix = uniqid();

        return User::create([
            'name'     => 'Capturista Criterio',
            'user'     => 'cap_crit_' . $suffix,
            'email'    => 'cap_crit_' . $suffix . '@example.com',
            'password' => Hash::make('secret123'),
            'turno'    => 'Matutino',
            'estatus'  => true,
        ]);
    }

    private function crearParDuplicado(User $user, string $hashPdf): array
    {
        $p1 = [
            'id'               => 8101,
            'hash'             => $hashPdf,
            'delegacion'       => 'Tuxtla Gutiérrez',
            'paginas'          => 12,
            'ruta'             => '/entregables/01_02_14_02_00_00_2010_3257_00.PDF',
            'nombre'           => '01_02_14_02_00_00_2010_3257_00.PDF',
            'tipo'             => 'sellos',
            'clasificacion'    => 'entregable',
            'trabajado'        => 0,
            'cacheado'         => 0,
            'para_trabajar'    => 1,
            'asignado_a'       => $user->id,
            'asignado_en'      => now(),
            'clave_delegacion' => '01',
            'sin_datos_nombre' => 0,
            'anio_nombre'      => 2010,
            'created_at'       => now(),
            'updated_at'       => now(),
        ];

        $p2 = [
            'id'               => 8102,
            'hash'             => $hashPdf,
            'delegacion'       => 'Tuxtla Gutiérrez',
            'paginas'          => 12,
            'ruta'             => '/entregables/01_01_14_02_00_00_2010_9999_00.PDF',
            'nombre'           => '01_01_14_02_00_00_2010_9999_00.PDF',
            'tipo'             => 'sellos',
            'clasificacion'    => 'entregable',
            'trabajado'        => 0,
            'cacheado'         => 0,
            'para_trabajar'    => 1,
            'asignado_a'       => $user->id,
            'asignado_en'      => now(),
            'clave_delegacion' => '01',
            'sin_datos_nombre' => 0,
            'anio_nombre'      => 2010,
            'created_at'       => now(),
            'updated_at'       => now(),
        ];

        DB::table('indice_archivos_pdfs')->insert([$p1, $p2]);

        $s1 = ArchivoSesion::create([
            'user_id'        => $user->id,
            'indice_pdf_id'  => 8101,
            'disco'          => 'indice_archivos_pdfs',
            'tipo_archivo'   => 'sellos',
            'pc'             => 'PC-TEST',
            'archivo_nombre' => '01_02_14_02_00_00_2010_3257_00',
            'ruta_origen'    => $p1['ruta'],
            'ruta_hash'      => hash('sha256', $p1['ruta']),
            'paginas'        => 12,
            'hash_pdf'       => $hashPdf,
            'estado'         => 'en_captura',
            'tomado_en'      => now(),
            'expira_en'      => now()->addMinutes(45),
        ]);

        $s2 = ArchivoSesion::create([
            'user_id'        => $user->id,
            'indice_pdf_id'  => 8102,
            'disco'          => 'indice_archivos_pdfs',
            'tipo_archivo'   => 'sellos',
            'pc'             => 'PC-TEST',
            'archivo_nombre' => '01_01_14_02_00_00_2010_9999_00',
            'ruta_origen'    => $p2['ruta'],
            'ruta_hash'      => hash('sha256', $p2['ruta']),
            'paginas'        => 12,
            'hash_pdf'       => $hashPdf,
            'estado'         => 'en_captura',
            'tomado_en'      => now(),
            'expira_en'      => now()->addMinutes(45),
        ]);

        return [$s1, $s2];
    }

    public function test_al_guardar_una_copia_duplicada_la_otra_se_elimina_por_criterio_y_conserva_regla_revision(): void
    {
        $user = $this->crearCapturista();
        $hashPdf = str_repeat('e', 64);
        [$s1, $s2] = $this->crearParDuplicado($user, $hashPdf);

        // El capturista elige la copia #8101 (sección 02 > 01 -> debe conservar revisar=1)
        $resp = $this->actingAs($user)->postJson(route('admin.captura.validar'), [
            'sesion_id'        => $s1->id,
            'indice_pdf_id'    => 8101,
            'ruta_origen'      => $s1->ruta_origen,
            'archivo_original' => '01_02_14_02_00_00_2010_3257_00',
            'nuevo_nombre'     => '01_02_14_02_00_00_2010_3257_00',
            'paginas'          => 12,
            'hash'             => $hashPdf,
            'mismo_hash'       => true,
            'tipo_documento'   => 'sellos',
        ]);

        $resp->assertOk()
            ->assertJsonPath('ok', true)
            ->assertJsonPath('lote_completado', true)
            ->assertJsonPath('revisar', true)
            ->assertJsonCount(1, 'hermanos_eliminados_criterio')
            ->assertJsonPath('hermanos_eliminados_criterio.0.indice_pdf_id', 8102);

        // Registro 1 (elegido): validado + revisar=1 (regla 4 conservada)
        $aud1 = DB::table('auditoria_sellos')->where('indice_pdf_id', 8101)->first();
        $this->assertNotNull($aud1);
        $this->assertSame('validado', $aud1->accion);
        $this->assertEquals(1, $aud1->revisar);

        // Registro 2 (hermano no elegido): no_considerado + criterio 02/12/2026 + cuenta en productividad
        $aud2 = DB::table('auditoria_sellos')->where('indice_pdf_id', 8102)->first();
        $this->assertNotNull($aud2);
        $this->assertSame('no_considerado', $aud2->accion);
        $this->assertSame($user->id, (int) $aud2->user_id);
        $this->assertSame(12, (int) $aud2->paginas);
        $this->assertNull($aud2->ruta_propuesta);
        $this->assertSame('pendiente', $aud2->estado_aplicacion);
        $this->assertStringContainsString('No considerado por criterio 02/12/2026', (string) $aud2->detalles);
        $this->assertStringContainsString('ID #8101', (string) $aud2->detalles);

        // Ambos marcados trabajados en indice_archivos_pdfs y el #8102 con observaciones de criterio
        $idx1 = IndiceArchivoPdf::find(8101);
        $idx2 = IndiceArchivoPdf::find(8102);
        $this->assertTrue((bool) $idx1->trabajado);
        $this->assertTrue((bool) $idx2->trabajado);
        $this->assertNull($idx1->asignado_a);
        $this->assertNull($idx2->asignado_a);
        $this->assertSame('No considerado por criterio 02/12/2026', $idx2->observaciones);

        // No quedan sesiones en_captura del lote
        $this->assertSame(0, ArchivoSesion::where('user_id', $user->id)->where('estado', 'en_captura')->count());
    }

    public function test_al_marcar_inconsistencia_en_duplicado_el_otro_hermano_se_elimina_por_criterio(): void
    {
        $user = $this->crearCapturista();
        $hashPdf = str_repeat('f', 64);
        [$s1, $s2] = $this->crearParDuplicado($user, $hashPdf);

        $resp = $this->actingAs($user)->postJson(route('admin.captura.inconsistencia'), [
            'sesion_id'                 => $s1->id,
            'indice_pdf_id'             => 8101,
            'ruta_origen'               => $s1->ruta_origen,
            'archivo_original'          => '01_02_14_02_00_00_2010_3257_00',
            'paginas'                   => 12,
            'hash'                      => $hashPdf,
            'tipo_documento'            => 'sellos',
            'inconsistencia_codigo'     => 'NL',
            'inconsistencia_comentario' => 'Ilegible',
        ]);

        $resp->assertOk()
            ->assertJsonPath('ok', true)
            ->assertJsonPath('accion', 'inconsistencia')
            ->assertJsonPath('lote_completado', true)
            ->assertJsonCount(1, 'hermanos_eliminados_criterio')
            ->assertJsonPath('hermanos_eliminados_criterio.0.indice_pdf_id', 8102);

        $aud1 = DB::table('auditoria_sellos')->where('indice_pdf_id', 8101)->first();
        $aud2 = DB::table('auditoria_sellos')->where('indice_pdf_id', 8102)->first();

        $this->assertSame('inconsistencia', $aud1->accion);
        $this->assertSame('no_considerado', $aud2->accion);
        $this->assertStringContainsString('No considerado por criterio 02/12/2026', (string) $aud2->detalles);
        $this->assertSame('No considerado por criterio 02/12/2026', IndiceArchivoPdf::find(8102)->observaciones);
        $this->assertSame(0, ArchivoSesion::where('user_id', $user->id)->where('estado', 'en_captura')->count());
    }

    public function test_liberar_lote_y_recargar_vista_captura_liberan_archivos_en_captura_e_indice_local(): void
    {
        $user = $this->crearCapturista();
        $hashPdf = str_repeat('7', 64);
        [$s1, $s2] = $this->crearParDuplicado($user, $hashPdf);

        // 1. Al salir de la vista (beacon a liberar-lote), debe liberar archivos_sesiones e indice_archivos_pdfs.asignado_a
        $respBeacon = $this->actingAs($user)->postJson(route('admin.captura.liberarLote'));
        $respBeacon->assertOk()->assertJsonPath('ok', true);

        $this->assertSame(0, ArchivoSesion::where('user_id', $user->id)->where('estado', 'en_captura')->count());
        $this->assertNull(IndiceArchivoPdf::find(8101)->asignado_a);
        $this->assertNull(IndiceArchivoPdf::find(8102)->asignado_a);

        // 2. Re-asignar y simular recarga (GET a la vista de captura) -> también debe liberar previos en_captura
        DB::table('indice_archivos_pdfs')->whereIn('id', [8101, 8102])->update(['asignado_a' => $user->id, 'asignado_en' => now()]);
        ArchivoSesion::create([
            'user_id'        => $user->id,
            'indice_pdf_id'  => 8101,
            'disco'          => 'indice_archivos_pdfs',
            'tipo_archivo'   => 'sellos',
            'pc'             => 'PC-TEST',
            'archivo_nombre' => '01_02_14_02_00_00_2010_3257_00',
            'ruta_origen'    => '/entregables/01_02_14_02_00_00_2010_3257_00.PDF',
            'ruta_hash'      => hash('sha256', '/entregables/01_02_14_02_00_00_2010_3257_00.PDF'),
            'paginas'        => 12,
            'hash_pdf'       => $hashPdf,
            'estado'         => 'en_captura',
            'tomado_en'      => now(),
            'expira_en'      => now()->addMinutes(45),
        ]);

        $this->actingAs($user)->get(route('admin.captura.index'))->assertOk();

        $this->assertSame(0, ArchivoSesion::where('user_id', $user->id)->where('estado', 'en_captura')->count());
        $this->assertNull(IndiceArchivoPdf::find(8101)->asignado_a);
        $this->assertNull(IndiceArchivoPdf::find(8102)->asignado_a);
    }
}
