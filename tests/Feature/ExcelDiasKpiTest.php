<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use PhpOffice\PhpSpreadsheet\IOFactory;
use Tests\TestCase;

class ExcelDiasKpiTest extends TestCase
{
    use RefreshDatabase;

    private function crearUsuario(string $name, string $turno): User
    {
        $suffix = uniqid();

        return User::create([
            'name'     => $name,
            'user'     => 'usr_' . $suffix,
            'email'    => 'usr_' . $suffix . '@example.com',
            'password' => Hash::make('secret123'),
            'turno'    => $turno,
            'estatus'  => true,
        ]);
    }

    private function insertarAuditoria(array $data): void
    {
        DB::table('auditoria_sellos')->insert(array_merge([
            'fecha_hora'       => '2026-11-30 10:00:00',
            'turno'            => 'Matutino',
            'user_id'          => null,
            'categoria'        => 'Sellos',
            'pc'               => 'PC-01',
            'directorio'       => 'D1',
            'lote'             => 'LOTE-1',
            'accion'           => 'validado',
            'tipo_sello'       => 'Sellos',
            'archivo_original' => 'doc_' . uniqid() . '.pdf',
            'archivo_nuevo'    => 'doc_nuevo.pdf',
            'paginas'          => 10,
            'created_at'       => now(),
            'updated_at'       => now(),
        ], $data));
    }

    private function cargarSpreadsheetDesdeRespuesta($response)
    {
        $binary = $response->streamedContent();
        $this->assertNotEmpty($binary, 'La respuesta Excel no debe estar vacía.');

        $tmpPath = tempnam(sys_get_temp_dir(), 'kpi_dias_') . '.xlsx';
        file_put_contents($tmpPath, $binary);

        try {
            return IOFactory::load($tmpPath);
        } finally {
            @unlink($tmpPath);
        }
    }

    public function test_descargar_excel_dias_genera_hoja_por_dia_con_lote_consecutivo_desde_30_nov(): void
    {
        $admin  = $this->crearUsuario('Admin KPI', 'Matutino');
        $ana    = $this->crearUsuario('Ana López', 'Matutino');
        $juan   = $this->crearUsuario('Juan Ruiz', 'Matutino');
        $carlos = $this->crearUsuario('Carlos Pérez', 'Vespertino');

        // Día 2026-11-30 (Lote 001) - Ana López (Matutino)
        // EN PRODUCCIÓN: 2 validado (10 + 15) + 1 renombrado (20) = 3 PDFs, 45 imágenes
        $this->insertarAuditoria(['user_id' => $ana->id, 'turno' => 'Matutino', 'fecha_hora' => '2026-11-30 09:30:00', 'accion' => 'validado', 'paginas' => 10]);
        $this->insertarAuditoria(['user_id' => $ana->id, 'turno' => 'Matutino', 'fecha_hora' => '2026-11-30 10:00:00', 'accion' => 'validado', 'paginas' => 15]);
        $this->insertarAuditoria(['user_id' => $ana->id, 'turno' => 'Matutino', 'fecha_hora' => '2026-11-30 10:15:00', 'accion' => 'renombrado', 'paginas' => 20]);

        // EN REVISIÓN: 1 eliminar (5) + 1 inconsistencia (8) + 1 rotar_pagina (12, pdf 101)
        $this->insertarAuditoria(['user_id' => $ana->id, 'turno' => 'Matutino', 'fecha_hora' => '2026-11-30 11:00:00', 'accion' => 'eliminar', 'paginas' => 5]);
        $this->insertarAuditoria(['user_id' => $ana->id, 'turno' => 'Matutino', 'fecha_hora' => '2026-11-30 11:10:00', 'accion' => 'inconsistencia', 'paginas' => 8]);
        $this->insertarAuditoria(['user_id' => $ana->id, 'turno' => 'Matutino', 'fecha_hora' => '2026-11-30 11:20:00', 'accion' => 'rotar_pagina', 'paginas' => 12, 'indice_pdf_id' => 101, 'archivo_original' => 'rotado_101.pdf']);

        // Solicitudes de rotación (pdf 101 no duplicar, pdf 102 deduplicar 2 págs -> 1 PDF / 10 págs, pdf 103 rechazada -> excluir)
        DB::table('solicitudes_rotacion')->insert([
            [
                'indice_pdf_id'    => 101,
                'archivo_original' => 'rotado_101.pdf',
                'ruta_origen'      => '/tmp/rotado_101.pdf',
                'pagina'           => 1,
                'grados'           => 90,
                'total_paginas'    => 12,
                'estado'           => 'pendiente',
                'solicitado_por'   => $ana->id,
                'created_at'       => '2026-11-30 11:25:00',
                'updated_at'       => '2026-11-30 11:25:00',
            ],
            [
                'indice_pdf_id'    => 102,
                'archivo_original' => 'rotado_102.pdf',
                'ruta_origen'      => '/tmp/rotado_102.pdf',
                'pagina'           => 1,
                'grados'           => 90,
                'total_paginas'    => 10,
                'estado'           => 'pendiente',
                'solicitado_por'   => $ana->id,
                'created_at'       => '2026-11-30 11:30:00',
                'updated_at'       => '2026-11-30 11:30:00',
            ],
            [
                'indice_pdf_id'    => 102,
                'archivo_original' => 'rotado_102.pdf',
                'ruta_origen'      => '/tmp/rotado_102.pdf',
                'pagina'           => 2,
                'grados'           => 180,
                'total_paginas'    => 10,
                'estado'           => 'pendiente',
                'solicitado_por'   => $ana->id,
                'created_at'       => '2026-11-30 11:31:00',
                'updated_at'       => '2026-11-30 11:31:00',
            ],
            [
                'indice_pdf_id'    => 103,
                'archivo_original' => 'rotado_103.pdf',
                'ruta_origen'      => '/tmp/rotado_103.pdf',
                'pagina'           => 1,
                'grados'           => 90,
                'total_paginas'    => 25,
                'estado'           => 'rechazada',
                'solicitado_por'   => $ana->id,
                'created_at'       => '2026-11-30 11:32:00',
                'updated_at'       => '2026-11-30 11:32:00',
            ],
        ]);

        // Acciones excluidas (NO deben sumarse)
        $this->insertarAuditoria(['user_id' => $ana->id, 'turno' => 'Matutino', 'fecha_hora' => '2026-11-30 12:00:00', 'accion' => 'mover_libros', 'paginas' => 50]);
        $this->insertarAuditoria(['user_id' => $ana->id, 'turno' => 'Matutino', 'fecha_hora' => '2026-11-30 12:05:00', 'accion' => 'Correccion renombre', 'paginas' => 30]);

        // Día 2026-11-30 - Juan Ruiz (Matutino) -> también debe llevar IREC_M_001
        $this->insertarAuditoria(['user_id' => $juan->id, 'turno' => 'Matutino', 'fecha_hora' => '2026-11-30 10:30:00', 'accion' => 'validado', 'paginas' => 15]);

        // Día 2026-11-30 - Carlos Pérez (Vespertino): 4 validados (40 páginas) -> IREC_V_001
        for ($i = 0; $i < 4; $i++) {
            $this->insertarAuditoria(['user_id' => $carlos->id, 'turno' => 'Vespertino', 'fecha_hora' => '2026-11-30 16:00:00', 'accion' => 'validado', 'paginas' => 10]);
        }

        // Día 2026-12-01 (Lote 002) - Ana (Matutino -> IREC_M_002) y Carlos (Vespertino -> IREC_V_002)
        $this->insertarAuditoria(['user_id' => $ana->id, 'turno' => 'Matutino', 'fecha_hora' => '2026-12-01 09:00:00', 'accion' => 'renombrado', 'paginas' => 14]);
        $this->insertarAuditoria(['user_id' => $ana->id, 'turno' => 'Matutino', 'fecha_hora' => '2026-12-01 09:15:00', 'accion' => 'eliminar', 'paginas' => 6]);
        $this->insertarAuditoria(['user_id' => $carlos->id, 'turno' => 'Vespertino', 'fecha_hora' => '2026-12-01 16:00:00', 'accion' => 'validado', 'paginas' => 18]);

        // Día 2026-12-02 (Lote 003) - Ana (Matutino -> IREC_M_003)
        $this->insertarAuditoria(['user_id' => $ana->id, 'turno' => 'Matutino', 'fecha_hora' => '2026-12-02 10:00:00', 'accion' => 'validado', 'paginas' => 12]);

        $response = $this->actingAs($admin)->post(route('admin.analytics_sellos.reportes.descargar_excel_dias'), [
            'inicio' => '2026-11-30',
            'fin'    => '2026-12-02',
        ]);

        $response->assertOk();
        $spreadsheet = $this->cargarSpreadsheetDesdeRespuesta($response);

        // Debe generar 1 hoja por cada día del rango + hoja resumen POR FECHA
        $this->assertSame(['30-11-2026', '01-12-2026', '02-12-2026', 'POR FECHA'], $spreadsheet->getSheetNames());

        // Validar hoja del 30-11-2026
        $hoja1 = $spreadsheet->getSheetByName('30-11-2026');
        $this->assertSame('finanzas', $hoja1->getCell('F4')->getValue());
        $this->assertSame('REVISADO GENERAL', $hoja1->getCell('F5')->getValue());
        $this->assertSame('EN PRODUCCIÓN', $hoja1->getCell('H5')->getValue());
        $this->assertSame('EN REVISIÓN', $hoja1->getCell('K5')->getValue());
        $this->assertSame('PERSONA', $hoja1->getCell('C6')->getValue());
        $this->assertSame('TURNO', $hoja1->getCell('D6')->getValue());
        $this->assertSame('LOTE', $hoja1->getCell('E6')->getValue());
        $this->assertSame('IREC', $hoja1->getCell('B7')->getValue());

        // Fila 7: Ana López (MATUTINO -> IREC_M_001)
        $this->assertSame('Ana López', $hoja1->getCell('C7')->getValue());
        $this->assertSame('MATUTINO', $hoja1->getCell('D7')->getValue());
        $this->assertSame('IREC_M_001', $hoja1->getCell('E7')->getValue());
        $this->assertEquals(7, $hoja1->getCell('F7')->getCalculatedValue());
        $this->assertEquals(80, $hoja1->getCell('G7')->getCalculatedValue());
        $this->assertEquals(3, $hoja1->getCell('H7')->getValue());
        $this->assertEquals(45, $hoja1->getCell('I7')->getValue());
        $this->assertEqualsWithDelta(3 / 7, $hoja1->getCell('J7')->getCalculatedValue(), 0.0001);
        $this->assertEquals(4, $hoja1->getCell('K7')->getValue());
        $this->assertEquals(35, $hoja1->getCell('L7')->getValue());
        $this->assertEqualsWithDelta(4 / 7, $hoja1->getCell('M7')->getCalculatedValue(), 0.0001);

        // Fila 8: Juan Ruiz (MATUTINO -> IREC_M_001)
        $this->assertSame('Juan Ruiz', $hoja1->getCell('C8')->getValue());
        $this->assertSame('MATUTINO', $hoja1->getCell('D8')->getValue());
        $this->assertSame('IREC_M_001', $hoja1->getCell('E8')->getValue());
        $this->assertEquals(1, $hoja1->getCell('F8')->getCalculatedValue());
        $this->assertEquals(15, $hoja1->getCell('G8')->getCalculatedValue());

        // Fila 9: Carlos Pérez (VESPERTINO -> IREC_V_001)
        $this->assertSame('Carlos Pérez', $hoja1->getCell('C9')->getValue());
        $this->assertSame('VESPERTINO', $hoja1->getCell('D9')->getValue());
        $this->assertSame('IREC_V_001', $hoja1->getCell('E9')->getValue());
        $this->assertEquals(4, $hoja1->getCell('F9')->getCalculatedValue());
        $this->assertEquals(40, $hoja1->getCell('G9')->getCalculatedValue());
        $this->assertEquals(4, $hoja1->getCell('H9')->getValue());
        $this->assertEquals(40, $hoja1->getCell('I9')->getValue());
        $this->assertEqualsWithDelta(1.0, $hoja1->getCell('J9')->getCalculatedValue(), 0.0001);
        $this->assertEquals(0, $hoja1->getCell('K9')->getValue());
        $this->assertEquals(0, $hoja1->getCell('L9')->getValue());
        $this->assertEqualsWithDelta(0.0, $hoja1->getCell('M9')->getCalculatedValue(), 0.0001);

        // Fila 11: TOTAL GENERAL (fila 10 es separador)
        $this->assertSame('TOTAL GENERAL', $hoja1->getCell('B11')->getValue());
        $this->assertEquals(12, $hoja1->getCell('F11')->getCalculatedValue());
        $this->assertEquals(135, $hoja1->getCell('G11')->getCalculatedValue());
        $this->assertEquals(8, $hoja1->getCell('H11')->getCalculatedValue());
        $this->assertEquals(100, $hoja1->getCell('I11')->getCalculatedValue());
        $this->assertEqualsWithDelta(8 / 12, $hoja1->getCell('J11')->getCalculatedValue(), 0.0001);
        $this->assertEquals(4, $hoja1->getCell('K11')->getCalculatedValue());
        $this->assertEquals(35, $hoja1->getCell('L11')->getCalculatedValue());
        $this->assertEqualsWithDelta(4 / 12, $hoja1->getCell('M11')->getCalculatedValue(), 0.0001);

        // Validar hoja del 01-12-2026 (Lote 002)
        $hoja2 = $spreadsheet->getSheetByName('01-12-2026');
        $this->assertSame('Ana López', $hoja2->getCell('C7')->getValue());
        $this->assertSame('IREC_M_002', $hoja2->getCell('E7')->getValue());
        $this->assertEquals(2, $hoja2->getCell('F7')->getCalculatedValue());
        $this->assertEquals(20, $hoja2->getCell('G7')->getCalculatedValue());
        $this->assertSame('Carlos Pérez', $hoja2->getCell('C8')->getValue());
        $this->assertSame('IREC_V_002', $hoja2->getCell('E8')->getValue());
        $this->assertEquals(1, $hoja2->getCell('F8')->getCalculatedValue());
        $this->assertEquals(18, $hoja2->getCell('G8')->getCalculatedValue());

        // Validar hoja del 02-12-2026 (Lote 003)
        $hoja3 = $spreadsheet->getSheetByName('02-12-2026');
        $this->assertSame('Ana López', $hoja3->getCell('C7')->getValue());
        $this->assertSame('IREC_M_003', $hoja3->getCell('E7')->getValue());
        $this->assertEquals(1, $hoja3->getCell('F7')->getCalculatedValue());
        $this->assertEquals(12, $hoja3->getCell('G7')->getCalculatedValue());

        // Validar hoja resumen POR FECHA (5 filas de fecha/turno: filas 7..11, total en fila 13)
        $hojaResumen = $spreadsheet->getSheetByName('POR FECHA');
        $this->assertSame('LOTE', $hojaResumen->getCell('E6')->getValue());
        $this->assertSame('IREC_M_001', $hojaResumen->getCell('E7')->getValue());
        $this->assertSame('IREC_V_001', $hojaResumen->getCell('E8')->getValue());
        $this->assertSame('IREC_M_002', $hojaResumen->getCell('E9')->getValue());
        $this->assertSame('IREC_V_002', $hojaResumen->getCell('E10')->getValue());
        $this->assertSame('IREC_M_003', $hojaResumen->getCell('E11')->getValue());
        $this->assertSame('TOTAL GENERAL', $hojaResumen->getCell('B13')->getValue());
        $this->assertEquals(16, $hojaResumen->getCell('F13')->getCalculatedValue());
        $this->assertEquals(185, $hojaResumen->getCell('G13')->getCalculatedValue());

        // Validar sub-rango 01-12-2026 al 02-12-2026: solo incluye esos 2 días y respeta numeración desde 30 nov (002 y 003)
        $resSub = $this->actingAs($admin)->post(route('admin.analytics_sellos.reportes.descargar_excel_dias'), [
            'inicio' => '2026-12-01',
            'fin'    => '2026-12-02',
        ]);
        $resSub->assertOk();
        $ssSub = $this->cargarSpreadsheetDesdeRespuesta($resSub);
        $this->assertSame(['01-12-2026', '02-12-2026', 'POR FECHA'], $ssSub->getSheetNames());
        $this->assertSame('IREC_M_002', $ssSub->getSheetByName('01-12-2026')->getCell('E7')->getValue());
        $this->assertSame('IREC_V_002', $ssSub->getSheetByName('01-12-2026')->getCell('E8')->getValue());
        $this->assertSame('IREC_M_003', $ssSub->getSheetByName('02-12-2026')->getCell('E7')->getValue());
    }

    public function test_descargar_excel_dias_filtra_por_turno(): void
    {
        $admin  = $this->crearUsuario('Admin KPI', 'Matutino');
        $ana    = $this->crearUsuario('Ana López', 'Matutino');
        $carlos = $this->crearUsuario('Carlos Pérez', 'Vespertino');

        $this->insertarAuditoria(['user_id' => $ana->id, 'turno' => 'Matutino', 'fecha_hora' => '2026-11-30 10:00:00', 'accion' => 'validado', 'paginas' => 10]);
        $this->insertarAuditoria(['user_id' => $carlos->id, 'turno' => 'Vespertino', 'fecha_hora' => '2026-11-30 16:00:00', 'accion' => 'renombrado', 'paginas' => 25]);
        $this->insertarAuditoria(['user_id' => $carlos->id, 'turno' => 'Vespertino', 'fecha_hora' => '2026-11-30 16:30:00', 'accion' => 'eliminar', 'paginas' => 5]);

        $response = $this->actingAs($admin)->post(route('admin.analytics_sellos.reportes.descargar_excel_dias'), [
            'inicio' => '2026-11-30',
            'fin'    => '2026-11-30',
            'turno'  => 'Vespertino',
        ]);

        $response->assertOk();
        $spreadsheet = $this->cargarSpreadsheetDesdeRespuesta($response);

        $this->assertSame(['30-11-2026'], $spreadsheet->getSheetNames());
        $hoja = $spreadsheet->getSheetByName('30-11-2026');
        $this->assertSame('Carlos Pérez', $hoja->getCell('C7')->getValue());
        $this->assertSame('VESPERTINO', $hoja->getCell('D7')->getValue());
        $this->assertSame('IREC_V_001', $hoja->getCell('E7')->getValue());
        $this->assertEquals(2, $hoja->getCell('F7')->getCalculatedValue());
        $this->assertEquals(30, $hoja->getCell('G7')->getCalculatedValue());
        $this->assertEquals(1, $hoja->getCell('H7')->getValue());
        $this->assertEquals(25, $hoja->getCell('I7')->getValue());
        $this->assertEquals(1, $hoja->getCell('K7')->getValue());
        $this->assertEquals(5, $hoja->getCell('L7')->getValue());
        $this->assertSame('TOTAL GENERAL', $hoja->getCell('B9')->getValue());
        $this->assertEquals(2, $hoja->getCell('F9')->getCalculatedValue());
    }

    public function test_vista_y_dashboard_soportan_filtro_por_turno(): void
    {
        $admin  = $this->crearUsuario('Admin KPI', 'Matutino');
        $ana    = $this->crearUsuario('Ana López', 'Matutino');
        $carlos = $this->crearUsuario('Carlos Pérez', 'Vespertino');

        DB::table('turnos')->insert([
            ['nombre' => 'Matutino', 'estatus' => 1, 'created_at' => now(), 'updated_at' => now()],
            ['nombre' => 'Vespertino', 'estatus' => 1, 'created_at' => now(), 'updated_at' => now()],
        ]);

        $this->insertarAuditoria(['user_id' => $ana->id, 'turno' => 'Matutino', 'fecha_hora' => '2026-11-30 10:00:00', 'accion' => 'validado', 'paginas' => 10]);
        $this->insertarAuditoria(['user_id' => $carlos->id, 'turno' => 'Vespertino', 'fecha_hora' => '2026-11-30 16:00:00', 'accion' => 'validado', 'paginas' => 20]);

        $vista = $this->actingAs($admin)->get(route('admin.analytics_sellos.reportes.index'));
        $vista->assertOk();
        $vista->assertSee('id="filtroTurno"', false);
        $vista->assertSee('id="excelDiasTurno"', false);

        $dash = $this->actingAs($admin)->postJson(route('admin.analytics_sellos.reportes.dashboard_sellos'), [
            'inicio' => '2026-11-30',
            'fin'    => '2026-11-30',
            'turno'  => 'Vespertino',
        ]);
        $dash->assertOk();
        $dash->assertJsonPath('por_turno.0.turno', 'Vespertino');
        $dash->assertJsonPath('por_turno.0.total', 1);
        $this->assertCount(1, $dash->json('por_turno'));
    }
}
