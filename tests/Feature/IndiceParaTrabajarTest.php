<?php

namespace Tests\Feature;

use App\Models\IndiceArchivoPdf;
use App\Models\User;
use App\Services\IndicePdfLocalService;
use App\Services\PdfCacheService;
use App\Services\StellumBridgeService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class IndiceParaTrabajarTest extends TestCase
{
    use RefreshDatabase;

    private string $tempCacheDir;

    protected function setUp(): void
    {
        parent::setUp();

        IndicePdfLocalService::resetSchemaCache();
        config(['services.stellum_bridge.indice_local_activo' => true]);

        $this->tempCacheDir = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'pdf_cache_pt_test_' . uniqid();
        @mkdir($this->tempCacheDir, 0775, true);
        config(['services.stellum_bridge.pdf_cache_dir' => $this->tempCacheDir]);
    }

    protected function tearDown(): void
    {
        $this->limpiarDirectorio($this->tempCacheDir);
        IndicePdfLocalService::resetSchemaCache();
        parent::tearDown();
    }

    private function limpiarDirectorio(string $dir): void
    {
        if (!is_dir($dir)) {
            return;
        }
        foreach (scandir($dir) ?: [] as $item) {
            if ($item === '.' || $item === '..') {
                continue;
            }
            $path = $dir . DIRECTORY_SEPARATOR . $item;
            if (is_dir($path)) {
                $this->limpiarDirectorio($path);
            } else {
                @unlink($path);
            }
        }
        @rmdir($dir);
    }

    private function insertarPdf(array $attrs): void
    {
        $nombre = $attrs['nombre'] ?? ('01_01_0001_0001_2025_A_' . $attrs['id'] . '.pdf');
        $clave = $attrs['clave_delegacion'] ?? substr($nombre, 0, 2);

        DB::table('indice_archivos_pdfs')->insert(array_merge([
            'id'               => 1,
            'hash'             => str_repeat('a', 64),
            'delegacion'       => $clave === '01' ? 'Tuxtla Gutiérrez' : 'Tapachula',
            'paginas'          => 10,
            'ruta'             => '/entregables/' . $nombre,
            'nombre'           => $nombre,
            'tipo'             => 'sellos',
            'clasificacion'    => 'entregable',
            'observaciones'    => null,
            'trabajado'        => 0,
            'cacheado'         => 0,
            'para_trabajar'    => 1,
            'trabajado_en'     => null,
            'trabajado_por'    => null,
            'asignado_a'       => null,
            'asignado_en'      => null,
            'clave_delegacion' => $clave,
            'sin_datos_nombre' => 0,
            'anio_nombre'      => 2025,
            'created_at'       => now(),
            'updated_at'       => now(),
        ], $attrs));
    }

    public function test_reservar_siguiente_excluye_para_trabajar_cero_y_respeta_orden_exacto(): void
    {
        $user = User::factory()->create(['user' => 'capturista_pt_1']);

        // Excluido aunque esté cacheado y sea el más reciente: NUNCA debe salir
        $this->insertarPdf([
            'id'               => 10,
            'hash'             => str_repeat('0', 64),
            'nombre'           => '01_01_0001_0001_2026_A_10.pdf',
            'cacheado'         => 1,
            'para_trabajar'    => 0,
            'sin_datos_nombre' => 0,
            'anio_nombre'      => 2026,
        ]);

        // 1º: cacheado=1, sin_datos=0, anio=2025
        $this->insertarPdf([
            'id'               => 11,
            'hash'             => str_repeat('1', 64),
            'nombre'           => '01_01_0001_0001_2025_A_11.pdf',
            'cacheado'         => 1,
            'para_trabajar'    => 1,
            'sin_datos_nombre' => 0,
            'anio_nombre'      => 2025,
        ]);

        // 2º: no cacheado, sin_datos=0, anio=2026
        $this->insertarPdf([
            'id'               => 12,
            'hash'             => str_repeat('2', 64),
            'nombre'           => '01_01_0001_0001_2026_A_12.pdf',
            'cacheado'         => 0,
            'para_trabajar'    => 1,
            'sin_datos_nombre' => 0,
            'anio_nombre'      => 2026,
        ]);

        // 3º: no cacheado, sin_datos=0, anio=2024
        $this->insertarPdf([
            'id'               => 13,
            'hash'             => str_repeat('3', 64),
            'nombre'           => '01_01_0001_0001_2024_A_13.pdf',
            'cacheado'         => 0,
            'para_trabajar'    => 1,
            'sin_datos_nombre' => 0,
            'anio_nombre'      => 2024,
        ]);

        // 4º: sin_datos=1 siempre al final aunque tenga año 2026
        $this->insertarPdf([
            'id'               => 14,
            'hash'             => str_repeat('4', 64),
            'nombre'           => '01_00_00_00_00_00_2026_A_14.pdf',
            'cacheado'         => 0,
            'para_trabajar'    => 1,
            'sin_datos_nombre' => 1,
            'anio_nombre'      => 2026,
        ]);

        $svc = app(IndicePdfLocalService::class);
        $ordenObtenido = [];

        for ($i = 0; $i < 5; $i++) {
            $res = $svc->reservarSiguiente($user->id, 'sellos');
            if ($res === null) {
                break;
            }
            $ordenObtenido[] = $res['principal']->id;
        }

        $this->assertSame([11, 12, 13, 14], $ordenObtenido);
        $this->assertNull(IndiceArchivoPdf::find(10)->asignado_a);
    }

    public function test_reservar_siguiente_mismo_hash_omite_grupos_con_para_trabajar_cero(): void
    {
        $user = User::factory()->create(['user' => 'capturista_pt_2']);

        // Grupo excluido (3 copias con para_trabajar=0)
        $hash3 = str_repeat('b', 64);
        foreach ([21, 22, 23] as $id) {
            $this->insertarPdf([
                'id'            => $id,
                'hash'          => $hash3,
                'nombre'        => "01_01_0001_0001_2026_A_{$id}.pdf",
                'para_trabajar' => 0,
                'anio_nombre'   => 2026,
            ]);
        }

        // Grupo válido (2 copias con para_trabajar=1)
        $hash2 = str_repeat('c', 64);
        foreach ([31, 32] as $id) {
            $this->insertarPdf([
                'id'            => $id,
                'hash'          => $hash2,
                'nombre'        => "01_01_0001_0001_2025_A_{$id}.pdf",
                'para_trabajar' => 1,
                'anio_nombre'   => 2025,
            ]);
        }

        $svc = app(IndicePdfLocalService::class);
        $res = $svc->reservarSiguiente($user->id, 'sellos');

        $this->assertNotNull($res);
        $this->assertSame(31, $res['principal']->id);
        $this->assertSame([31, 32], $res['grupo']->pluck('id')->all());
        $this->assertNull($svc->reservarSiguiente($user->id, 'sellos'));
    }

    public function test_cache_service_y_controller_rechazan_para_trabajar_cero_y_existe_nombre_se_mantiene(): void
    {
        $this->insertarPdf([
            'id'            => 50,
            'hash'          => str_repeat('d', 64),
            'nombre'        => '01_01_0001_0001_2026_A_50.pdf',
            'para_trabajar' => 0,
            'anio_nombre'   => 2026,
        ]);
        $this->insertarPdf([
            'id'            => 51,
            'hash'          => str_repeat('e', 64),
            'nombre'        => '01_01_0001_0001_2025_A_51.pdf',
            'para_trabajar' => 1,
            'anio_nombre'   => 2025,
        ]);

        $indiceSvc = app(IndicePdfLocalService::class);
        $proximos = $indiceSvc->proximosEnCola('sellos', 10);
        $this->assertSame([51], array_keys($proximos));

        // existeNombre() debe seguir detectando colisión aunque para_trabajar = 0
        $colision = $indiceSvc->existeNombre('01_01_0001_0001_2026_A_50', 'sellos');
        $this->assertTrue($colision['existe']);
        $this->assertSame(50, (int) ($colision['coincidencia']['id'] ?? 0));

        // PdfCacheService::asegurarEnCache debe rechazar id=50 con status 422
        $bridgeMock = $this->createMock(StellumBridgeService::class);
        $bridgeMock->expects($this->never())->method('descargarPdfAArchivo');
        $cacheSvc = new PdfCacheService($bridgeMock);

        $resCache = $cacheSvc->asegurarEnCache(50);
        $this->assertFalse($resCache['ok']);
        $this->assertSame(422, $resCache['status']);

        // PdfCacheService::obtenerProximosCandidatosOrdenados tampoco debe incluir id=50
        $ordenados = $cacheSvc->obtenerProximosCandidatosOrdenados(10, 'sellos');
        $this->assertSame([51], array_column($ordenados['items'], 'id'));

        // PdfCacheController::recachear debe responder 422
        Role::firstOrCreate(['name' => 'superadmin', 'guard_name' => 'web']);
        $admin = User::factory()->create(['user' => 'admin_pt_1']);
        $admin->assignRole('superadmin');

        $resp = $this->actingAs($admin)->postJson(route('admin.cache_pdfs.recachear', ['id' => 50]));
        $resp->assertStatus(422)->assertJson(['ok' => false, 'id' => 50]);
    }

    public function test_grupo_mismo_hash_solo_devuelve_para_trabajar_uno(): void
    {
        $hashExcluido = str_repeat('f', 64);
        foreach ([61, 62, 63] as $id) {
            $this->insertarPdf([
                'id'            => $id,
                'hash'          => $hashExcluido,
                'nombre'        => "01_01_0001_0001_2026_A_{$id}.pdf",
                'para_trabajar' => 0,
            ]);
        }

        $hashValido = str_repeat('9', 64);
        foreach ([71, 72] as $id) {
            $this->insertarPdf([
                'id'            => $id,
                'hash'          => $hashValido,
                'nombre'        => "01_01_0001_0001_2025_A_{$id}.pdf",
                'para_trabajar' => 1,
            ]);
        }

        $res = app(IndicePdfLocalService::class)->grupoMismoHash('sellos');
        $this->assertTrue($res['ok']);
        $this->assertSame($hashValido, $res['hash']);
        $this->assertSame(2, $res['count']);
    }

    public function test_comando_marcar_para_trabajar_solo_tuxtla_dry_run_y_purgar_cache(): void
    {
        // Tuxtla (01): 3 copias (debe marcarse en 0)
        $hashTux3 = str_repeat('1', 64);
        foreach ([101, 102, 103] as $id) {
            $this->insertarPdf([
                'id'               => $id,
                'hash'             => $hashTux3,
                'clave_delegacion' => '01',
                'nombre'           => "01_01_0001_0001_2025_A_{$id}.pdf",
                'cacheado'         => $id === 101 ? 1 : 0,
                'para_trabajar'    => 1,
            ]);
        }

        // Tuxtla (01): 2 copias (debe quedar en 1)
        $hashTux2 = str_repeat('2', 64);
        foreach ([104, 105] as $id) {
            $this->insertarPdf([
                'id'               => $id,
                'hash'             => $hashTux2,
                'clave_delegacion' => '01',
                'nombre'           => "01_01_0001_0001_2025_A_{$id}.pdf",
                'cacheado'         => $id === 104 ? 1 : 0,
                'para_trabajar'    => 1,
            ]);
        }

        // Tapachula (02): 3 copias (NO debe tocarse cuando se corre solo Tuxtla por defecto)
        $hashTap3 = str_repeat('3', 64);
        foreach ([201, 202, 203] as $id) {
            $this->insertarPdf([
                'id'               => $id,
                'hash'             => $hashTap3,
                'clave_delegacion' => '02',
                'nombre'           => "02_01_0001_0001_2025_A_{$id}.pdf",
                'para_trabajar'    => 1,
            ]);
        }

        // Crear archivos físicos simulados en caché SSD para 101 (se purgará) y 104 (se conserva)
        $pdfDummy = "%PDF-1.4\n" . str_repeat('X', 200);
        file_put_contents($this->tempCacheDir . DIRECTORY_SEPARATOR . '101.pdf', $pdfDummy);
        file_put_contents($this->tempCacheDir . DIRECTORY_SEPARATOR . '104.pdf', $pdfDummy);

        // 1. Dry-run no debe modificar BD ni borrar archivos
        $exitDry = Artisan::call('indice:marcar-para-trabajar', ['--dry-run' => true, '--purgar-cache' => true]);
        $this->assertSame(0, $exitDry);
        $this->assertSame(0, IndiceArchivoPdf::where('para_trabajar', 0)->count());
        $this->assertFileExists($this->tempCacheDir . DIRECTORY_SEPARATOR . '101.pdf');

        // 2. Ejecución real solo Tuxtla + purga de caché
        $exitReal = Artisan::call('indice:marcar-para-trabajar', ['--purgar-cache' => true]);
        $this->assertSame(0, $exitReal);

        $this->assertSame([101, 102, 103], IndiceArchivoPdf::where('para_trabajar', 0)->orderBy('id')->pluck('id')->all());
        $this->assertFalse((bool) IndiceArchivoPdf::find(101)->cacheado);
        $this->assertTrue((bool) IndiceArchivoPdf::find(104)->cacheado);
        $this->assertFileDoesNotExist($this->tempCacheDir . DIRECTORY_SEPARATOR . '101.pdf');
        $this->assertFileExists($this->tempCacheDir . DIRECTORY_SEPARATOR . '104.pdf');

        // Tapachula (02) intacta en para_trabajar = 1
        $this->assertSame(3, IndiceArchivoPdf::where('clave_delegacion', '02')->where('para_trabajar', 1)->count());

        // 3. Probar modo --solo-purgar-cache independientemente
        file_put_contents($this->tempCacheDir . DIRECTORY_SEPARATOR . '102.pdf', $pdfDummy);
        IndiceArchivoPdf::where('id', 102)->update(['cacheado' => 1]);

        $exitSoloPurga = Artisan::call('indice:marcar-para-trabajar', ['--solo-purgar-cache' => true]);
        $this->assertSame(0, $exitSoloPurga);
        $this->assertFileDoesNotExist($this->tempCacheDir . DIRECTORY_SEPARATOR . '102.pdf');
        $this->assertFalse((bool) IndiceArchivoPdf::find(102)->cacheado);
        $this->assertFileExists($this->tempCacheDir . DIRECTORY_SEPARATOR . '104.pdf');
    }
}
