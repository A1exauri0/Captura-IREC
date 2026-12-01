<?php

namespace Tests\Feature;

use App\Models\ArchivoSesion;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class PdfCacheTest extends TestCase
{
    use RefreshDatabase;

    private string $tempCacheDir;

    protected function setUp(): void
    {
        parent::setUp();

        $this->tempCacheDir = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'pdf_cache_test_' . uniqid();
        @mkdir($this->tempCacheDir, 0775, true);

        config([
            'services.stellum_bridge.url'              => 'https://stellum.test/api/captura-bridge',
            'services.stellum_bridge.token'            => 'secret-token-test',
            'services.stellum_bridge.pdf_cache_dir'    => $this->tempCacheDir,
            'services.stellum_bridge.pdf_cache_max_mb' => 256,
            'services.stellum_bridge.pdf_cache_ttl_h'  => 12,
            'services.stellum_bridge.pdf_cache_xaccel' => false,
            'services.stellum_bridge.pdf_prefetch_buf' => 10,
        ]);
    }

    protected function tearDown(): void
    {
        foreach (glob($this->tempCacheDir . DIRECTORY_SEPARATOR . 'by_hash' . DIRECTORY_SEPARATOR . '*') ?: [] as $file) {
            @unlink($file);
        }
        @rmdir($this->tempCacheDir . DIRECTORY_SEPARATOR . 'by_hash');
        foreach (glob($this->tempCacheDir . DIRECTORY_SEPARATOR . '*') ?: [] as $file) {
            @unlink($file);
        }
        @rmdir($this->tempCacheDir);

        parent::tearDown();
    }

    private function crearUsuario(): User
    {
        return User::create([
            'name'     => 'Capturista Cache',
            'user'     => 'cap_cache_' . uniqid(),
            'email'    => 'cap_cache_' . uniqid() . '@example.com',
            'password' => Hash::make('secret123'),
            'estatus'  => true,
        ]);
    }

    private function pdfValidoBytes(): string
    {
        return "%PDF-1.4\n" . str_repeat('0123456789ABCDEF', 20) . "\n%%EOF";
    }

    public function test_ver_pdf_descarga_sin_token_en_url_cachea_y_reutiliza_en_segunda_peticion(): void
    {
        $user = $this->crearUsuario();
        $pdfBytes = $this->pdfValidoBytes();

        Http::fake([
            'https://stellum.test/api/captura-bridge/indice-pdfs/42/stream' => Http::response($pdfBytes, 200, [
                'Content-Type' => 'application/pdf',
            ]),
        ]);

        // 1ra petición: baja de Stellum y guarda en caché
        $res1 = $this->actingAs($user)->get('/captura/ver-pdf?ruta=stellum:42');
        $res1->assertOk();
        $res1->assertHeader('Content-Type', 'application/pdf');
        $this->assertFileExists($this->tempCacheDir . DIRECTORY_SEPARATOR . '42.pdf');

        // 2da petición: sirve desde caché sin volver a llamar a Stellum
        $res2 = $this->actingAs($user)->get('/captura/ver-pdf?ruta=stellum:42');
        $res2->assertOk();
        $res2->assertHeader('Content-Type', 'application/pdf');

        Http::assertSentCount(1);
        Http::assertSent(function ($request) {
            return $request->url() === 'https://stellum.test/api/captura-bridge/indice-pdfs/42/stream'
                && !str_contains($request->url(), 'bridge_token')
                && $request->hasHeader('Authorization', 'Bearer secret-token-test');
        });
    }

    public function test_ver_pdf_usa_x_accel_redirect_cuando_esta_habilitado(): void
    {
        config(['services.stellum_bridge.pdf_cache_xaccel' => true]);

        $user = $this->crearUsuario();
        file_put_contents($this->tempCacheDir . DIRECTORY_SEPARATOR . '77.pdf', $this->pdfValidoBytes());

        Http::fake();

        $res = $this->actingAs($user)->get('/captura/ver-pdf?ruta=stellum:77');
        $res->assertOk();
        $res->assertHeader('X-Accel-Redirect', '/_internal_pdf_cache/77.pdf');
        $res->assertHeader('Content-Type', 'application/pdf');

        Http::assertNothingSent();
    }

    public function test_ver_pdf_devuelve_504_limpio_en_timeout_de_stellum(): void
    {
        $user = $this->crearUsuario();

        Http::fake(function () {
            throw new ConnectionException('cURL error 28: Operation timed out');
        });

        $res = $this->actingAs($user)->get('/captura/ver-pdf?ruta=stellum:99');
        $res->assertStatus(504);
        $this->assertFileDoesNotExist($this->tempCacheDir . DIRECTORY_SEPARATOR . '99.pdf');
    }

    public function test_comando_prefetch_descarga_pendientes_y_omite_completados(): void
    {
        $user = $this->crearUsuario();

        ArchivoSesion::create([
            'user_id'        => $user->id,
            'indice_pdf_id'  => 10,
            'tipo_archivo'   => 'sellos',
            'archivo_nombre' => 'ya_completado.pdf',
            'ruta_origen'    => '/tmp/ya_completado.pdf',
            'ruta_hash'      => hash('sha256', '/tmp/ya_completado.pdf'),
            'estado'         => 'completado',
            'tomado_en'      => now()->subMinutes(10),
            'completado_en'  => now(),
        ]);

        $pdfBytes = $this->pdfValidoBytes();

        Http::fake([
            'https://stellum.test/api/captura-bridge/indice-pdfs/11/stream' => Http::response($pdfBytes, 200),
            'https://stellum.test/api/captura-bridge/indice-pdfs/12/stream' => Http::response($pdfBytes, 200),
            'https://stellum.test/api/captura-bridge/indice-pdfs*' => Http::response([
                'ok'    => true,
                'items' => [
                    ['id' => 10, 'nombre' => 'ya_completado.pdf'],
                    ['id' => 11, 'nombre' => 'pendiente_1.pdf'],
                    ['id' => 12, 'nombre' => 'pendiente_2.pdf'],
                ],
                'next_after_id' => 12,
            ], 200),
        ]);

        $this->artisan('pdfs:prefetch', ['--buffer' => 5])
            ->assertExitCode(0);

        $this->assertFileDoesNotExist($this->tempCacheDir . DIRECTORY_SEPARATOR . '10.pdf');
        $this->assertFileExists($this->tempCacheDir . DIRECTORY_SEPARATOR . '11.pdf');
        $this->assertFileExists($this->tempCacheDir . DIRECTORY_SEPARATOR . '12.pdf');
    }

    public function test_semaforo_global_crea_libera_slot_y_purga_no_elimina_slots(): void
    {
        config([
            'services.stellum_bridge.pdf_cache_max_concurrent' => 2,
            'services.stellum_bridge.pdf_download_timeout'     => 180,
        ]);

        $user = $this->crearUsuario();
        $pdfBytes = $this->pdfValidoBytes();

        Http::fake([
            'https://stellum.test/api/captura-bridge/indice-pdfs/55/stream' => Http::response($pdfBytes, 200, [
                'Content-Type' => 'application/pdf',
            ]),
        ]);

        $res = $this->actingAs($user)->get('/captura/ver-pdf?ruta=stellum:55');
        $res->assertOk();
        $this->assertFileExists($this->tempCacheDir . DIRECTORY_SEPARATOR . '55.pdf');

        // Debe existir al menos un archivo download_slot_*.lock y estar desbloqueado tras concluir la descarga
        $slotFiles = glob($this->tempCacheDir . DIRECTORY_SEPARATOR . 'download_slot_*.lock') ?: [];
        $this->assertNotEmpty($slotFiles);

        foreach ($slotFiles as $slotFile) {
            $fp = fopen($slotFile, 'c+');
            $this->assertNotFalse($fp);
            $this->assertTrue(flock($fp, LOCK_EX | LOCK_NB), 'El slot global debe quedar liberado tras la descarga.');
            flock($fp, LOCK_UN);
            fclose($fp);

            // Simular antigüedad > 20 min para confirmar que purgarExcedentes() NO borra los slots
            touch($slotFile, time() - 3600);
        }

        $cache = app(\App\Services\PdfCacheService::class);
        $cache->purgarExcedentes();

        foreach ($slotFiles as $slotFile) {
            $this->assertFileExists($slotFile);
        }
    }

    public function test_prefetch_usa_orden_reciente_sin_datos_al_final_de_indice_bridge(): void
    {
        $pdfBytes = $this->pdfValidoBytes();

        Http::fake([
            'https://stellum.test/api/captura-bridge/indice-pdfs/201/stream' => Http::response($pdfBytes, 200),
            'https://stellum.test/api/captura-bridge/indice-pdfs*' => Http::response([
                'ok'       => true,
                'has_more' => false,
                'items'    => [
                    ['id' => 201, 'nombre' => '01_01_01_01_00_00_2025_0001_00.pdf', 'delegacion' => 'TUXTLA GUTIERREZ', 'paginas' => 3],
                ],
            ], 200),
        ]);

        $this->artisan('pdfs:prefetch', ['--buffer' => 1])
            ->assertExitCode(0);

        $this->assertFileExists($this->tempCacheDir . DIRECTORY_SEPARATOR . '201.pdf');

        Http::assertSent(function ($request) {
            return str_contains($request->url(), '/indice-pdfs?')
                && str_contains($request->url(), 'orden=reciente_sin_datos_al_final');
        });
    }

    public function test_panel_cache_pdfs_solo_administrador_y_acciones_de_control(): void
    {
        \Spatie\Permission\Models\Role::firstOrCreate(['name' => 'administrador', 'guard_name' => 'web']);
        \Spatie\Permission\Models\Role::firstOrCreate(['name' => 'Supervisor - IREC', 'guard_name' => 'web']);

        $admin = $this->crearUsuario();
        $admin->assignRole('administrador');

        $supervisor = $this->crearUsuario();
        $supervisor->assignRole('Supervisor - IREC');

        // Supervisor NO tiene acceso (solo superadmin / administrador)
        $this->actingAs($supervisor)->get('/admin/cache-pdfs')->assertStatus(403);
        $this->actingAs($supervisor)->getJson('/admin/cache-pdfs/estado')->assertStatus(403);

        // Administrador SÍ tiene acceso a la vista y al estado JSON
        $this->actingAs($admin)->get('/admin/cache-pdfs')->assertOk();

        $pdfBytes = $this->pdfValidoBytes();
        Http::fake([
            'https://stellum.test/api/captura-bridge/indice-pdfs/301/stream' => Http::response($pdfBytes, 200),
            'https://stellum.test/api/captura-bridge/indice-pdfs*' => Http::response([
                'ok'       => true,
                'has_more' => false,
                'items'    => [
                    ['id' => 301, 'nombre' => '01_01_01_01_00_00_2025_0010_00.pdf', 'delegacion' => 'TUXTLA GUTIERREZ', 'paginas' => 2],
                ],
            ], 200),
        ]);

        $this->actingAs($admin)->getJson('/admin/cache-pdfs/estado?limite=10')
            ->assertOk()
            ->assertJsonPath('ok', true)
            ->assertJsonPath('proximos.0.id', 301)
            ->assertJsonPath('proximos.0.en_cache', false);

        // Re-cachear PDF #301
        $this->actingAs($admin)->postJson('/admin/cache-pdfs/recachear/301', ['forzar' => true])
            ->assertOk()
            ->assertJsonPath('ok', true)
            ->assertJsonPath('id', 301);
        $this->assertFileExists($this->tempCacheDir . DIRECTORY_SEPARATOR . '301.pdf');

        // Proteger PDF en_captura al limpiar todo
        file_put_contents($this->tempCacheDir . DIRECTORY_SEPARATOR . '302.pdf', $pdfBytes);
        ArchivoSesion::create([
            'user_id'        => $admin->id,
            'indice_pdf_id'  => 302,
            'tipo_archivo'   => 'sellos',
            'archivo_nombre' => 'activo_302.pdf',
            'ruta_origen'    => 'stellum:302',
            'ruta_hash'      => hash('sha256', 'stellum:302'),
            'estado'         => 'en_captura',
            'tomado_en'      => now(),
        ]);

        $this->actingAs($admin)->postJson('/admin/cache-pdfs/limpiar-todo')
            ->assertOk()
            ->assertJsonPath('resultado.deleted', 1)
            ->assertJsonPath('resultado.skipped_active', 1);

        $this->assertFileDoesNotExist($this->tempCacheDir . DIRECTORY_SEPARATOR . '301.pdf');
        $this->assertFileExists($this->tempCacheDir . DIRECTORY_SEPARATOR . '302.pdf');
    }

    public function test_cache_service_emite_eventos_reverb_al_descargar_y_eliminar(): void
    {
        \Illuminate\Support\Facades\Event::fake([\App\Events\PdfCacheActualizadoEvent::class]);

        $pdfBytes = $this->pdfValidoBytes();
        Http::fake([
            'https://stellum.test/api/captura-bridge/indice-pdfs/405/stream' => Http::response($pdfBytes, 200),
        ]);

        $cache = app(\App\Services\PdfCacheService::class);
        $res = $cache->asegurarEnCache(405, 60);
        $this->assertTrue($res['ok']);

        \Illuminate\Support\Facades\Event::assertDispatched(
            \App\Events\PdfCacheActualizadoEvent::class,
            fn ($e) => $e->accion === 'descargando' && ($e->datos['id'] ?? null) === 405
        );
        \Illuminate\Support\Facades\Event::assertDispatched(
            \App\Events\PdfCacheActualizadoEvent::class,
            fn ($e) => $e->accion === 'descargado' && ($e->datos['id'] ?? null) === 405
        );

        $cache->eliminarDeCache(405);
        \Illuminate\Support\Facades\Event::assertDispatched(
            \App\Events\PdfCacheActualizadoEvent::class,
            fn ($e) => $e->accion === 'eliminado' && ($e->datos['id'] ?? null) === 405
        );
    }

    public function test_calcular_rangos_multiparte_cubre_todos_los_bytes_sin_solapes(): void
    {
        $total = 40007356;
        $rangos = \App\Services\StellumBridgeService::calcularRangosMultiparte($total, 4);

        $this->assertCount(4, $rangos);
        $this->assertSame(0, $rangos[0][0]);
        $this->assertSame($total - 1, $rangos[3][1]);

        $suma = 0;
        for ($i = 0; $i < count($rangos); $i++) {
            $suma += ($rangos[$i][1] - $rangos[$i][0]) + 1;
            if ($i > 0) {
                $this->assertSame($rangos[$i - 1][1] + 1, $rangos[$i][0]);
            }
        }
        $this->assertSame($total, $suma);
    }

    public function test_deduplicacion_por_hash_reutiliza_archivo_sin_redescargar_en_captura(): void
    {
        $user = $this->crearUsuario();
        $pdfBytes = $this->pdfValidoBytes();
        $sha = hash('sha256', $pdfBytes);

        ArchivoSesion::create([
            'user_id'        => $user->id,
            'indice_pdf_id'  => 601,
            'tipo_archivo'   => 'sellos',
            'archivo_nombre' => 'doc_601.pdf',
            'ruta_origen'    => 'stellum:601',
            'ruta_hash'      => hash('sha256', 'stellum:601'),
            'hash_pdf'       => $sha,
            'estado'         => 'en_captura',
            'tomado_en'      => now(),
        ]);
        ArchivoSesion::create([
            'user_id'        => $user->id,
            'indice_pdf_id'  => 602,
            'tipo_archivo'   => 'sellos',
            'archivo_nombre' => 'doc_602.pdf',
            'ruta_origen'    => 'stellum:602',
            'ruta_hash'      => hash('sha256', 'stellum:602'),
            'hash_pdf'       => $sha,
            'estado'         => 'en_captura',
            'tomado_en'      => now(),
        ]);

        Http::fake([
            'https://stellum.test/api/captura-bridge/indice-pdfs/601/stream' => Http::response($pdfBytes, 200, [
                'Content-Type' => 'application/pdf',
            ]),
        ]);

        // 1. Descargar #601 -> debe descargar 1 sola vez, indexar en by_hash y vincular #602 automáticamente
        $this->actingAs($user)->get('/captura/ver-pdf?ruta=stellum:601')->assertOk();
        $this->assertFileExists($this->tempCacheDir . DIRECTORY_SEPARATOR . '601.pdf');
        $this->assertFileExists($this->tempCacheDir . DIRECTORY_SEPARATOR . 'by_hash' . DIRECTORY_SEPARATOR . $sha . '.pdf');
        $this->assertFileExists($this->tempCacheDir . DIRECTORY_SEPARATOR . '602.pdf');

        // 2. Abrir #602 en captura -> sirve sin llamar de nuevo a Stellum
        $this->actingAs($user)->get('/captura/ver-pdf?ruta=stellum:602')->assertOk();

        // 3. Un tercer ID #603 registrado después con el mismo hash también se vincula sin red
        ArchivoSesion::create([
            'user_id'        => $user->id,
            'indice_pdf_id'  => 603,
            'tipo_archivo'   => 'sellos',
            'archivo_nombre' => 'doc_603.pdf',
            'ruta_origen'    => 'stellum:603',
            'ruta_hash'      => hash('sha256', 'stellum:603'),
            'hash_pdf'       => $sha,
            'estado'         => 'en_captura',
            'tomado_en'      => now(),
        ]);
        $this->actingAs($user)->get('/captura/ver-pdf?ruta=stellum:603')->assertOk();
        $this->assertFileExists($this->tempCacheDir . DIRECTORY_SEPARATOR . '603.pdf');

        // Solo se hizo 1 descarga HTTP real para los 3 PDFs con el mismo hash
        Http::assertSentCount(1);
    }
}
