<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use PhpOffice\PhpSpreadsheet\IOFactory;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class ExcelResumenFechasTest extends TestCase
{
    use RefreshDatabase;

    public function test_genera_excel_resumen_simplificado_por_fecha_con_todas_las_personas_y_totales(): void
    {
        $rolAdmin = Role::firstOrCreate(['name' => 'superadmin', 'guard_name' => 'web']);
        $rolCaptura = Role::firstOrCreate(['name' => 'Captura', 'guard_name' => 'web']);
        $rolCalidad = Role::firstOrCreate(['name' => 'Calidad', 'guard_name' => 'web']);

        $admin = User::create([
            'name'     => 'Admin Reportes',
            'user'     => 'admin_rep',
            'email'    => 'admin_rep@example.com',
            'password' => Hash::make('secret123'),
            'turno'    => 'Matutino',
            'estatus'  => true,
        ]);
        $admin->assignRole($rolAdmin);

        $ana = User::create([
            'name'     => 'ANA LOPEZ',
            'user'     => 'ana.lopez',
            'email'    => 'ana@example.com',
            'password' => Hash::make('secret123'),
            'turno'    => 'Matutino',
            'estatus'  => true,
        ]);
        $ana->assignRole($rolCaptura);

        $bruno = User::create([
            'name'     => 'BRUNO PEREZ',
            'user'     => 'bruno.perez',
            'email'    => 'bruno@example.com',
            'password' => Hash::make('secret123'),
            'turno'    => 'Matutino',
            'estatus'  => true,
        ]);
        $bruno->assignRole($rolCaptura); // 0 capturas en el rango -> debe aparecer igual

        $carla = User::create([
            'name'     => 'CARLA DIAZ',
            'user'     => 'carla.diaz',
            'email'    => 'carla@example.com',
            'password' => Hash::make('secret123'),
            'turno'    => 'Vespertino',
            'estatus'  => true,
        ]);
        $carla->assignRole($rolCaptura);

        $diana = User::create([
            'name'     => 'DIANA CALIDAD',
            'user'     => 'diana.calidad',
            'email'    => 'diana@example.com',
            'password' => Hash::make('secret123'),
            'turno'    => 'Vespertino',
            'estatus'  => true,
        ]);
        $diana->assignRole($rolCalidad); // Otro rol pero capturó -> debe incluirse

        // Capturas de ANA el 2026-11-30: 1 validado + 1 renombrado + 1 eliminar + 1 inconsistencia + 1 rotar_pagina (excluida) = 4
        // Capturas de ANA el 2026-12-01: 1 mover_libros = 1
        // Capturas de CARLA el 2026-12-01: 2 validado = 2
        // Capturas de DIANA el 2026-12-03: 1 renombrado = 1 (2026-12-02, 04 y 05 sin actividad -> NO deben aparecer)
        DB::table('auditoria_sellos')->insert([
            $this->filaAuditoria($ana->id, 'Matutino', 'validado', '2026-11-30 09:00:00'),
            $this->filaAuditoria($ana->id, 'Matutino', 'renombrado', '2026-11-30 09:05:00'),
            $this->filaAuditoria($ana->id, 'Matutino', 'eliminar', '2026-11-30 09:10:00'),
            $this->filaAuditoria($ana->id, 'Matutino', 'inconsistencia', '2026-11-30 09:15:00'),
            $this->filaAuditoria($ana->id, 'Matutino', 'rotar_pagina', '2026-11-30 09:16:00'),
            $this->filaAuditoria($ana->id, 'Matutino', 'mover_libros', '2026-12-01 10:00:00'),
            $this->filaAuditoria($carla->id, 'Vespertino', 'validado', '2026-12-01 15:00:00'),
            $this->filaAuditoria($carla->id, 'Vespertino', 'validado', '2026-12-01 15:10:00'),
            $this->filaAuditoria($diana->id, 'Vespertino', 'renombrado', '2026-12-03 16:00:00'),
        ]);

        $resp = $this->actingAs($admin)->post(
            route('admin.analytics_sellos.reportes.descargar_excel_resumen_fechas'),
            [
                'inicio' => '2026-11-30',
                'fin'    => '2026-12-05',
            ]
        );

        $resp->assertOk();
        $tmpPath = tempnam(sys_get_temp_dir(), 'resumen_fechas_') . '.xlsx';
        file_put_contents($tmpPath, $resp->streamedContent());

        try {
            $spreadsheet = IOFactory::load($tmpPath);
            $sheet = $spreadsheet->getActiveSheet();

            $this->assertSame('Resumen por Fecha', $sheet->getTitle());

            // Encabezados: solo fechas con al menos una captura (omite 02-12, 04-12 y 05-12)
            $this->assertSame('NOMBRE', $sheet->getCell('A1')->getValue());
            $this->assertSame('TURNO', $sheet->getCell('B1')->getValue());
            $this->assertSame('30-11-2026', $sheet->getCell('C1')->getValue());
            $this->assertSame('01-12-2026', $sheet->getCell('D1')->getValue());
            $this->assertSame('03-12-2026', $sheet->getCell('E1')->getValue());
            $this->assertSame('TOTAL', $sheet->getCell('F1')->getValue());
            $this->assertSame('1F497D', $sheet->getStyle('A1')->getFill()->getStartColor()->getRGB());

            // Localizar filas por nombre y validar orden por Turno (Matutino antes de Vespertino)
            $highestRow = $sheet->getHighestRow();
            $filaPorNombre = [];
            for ($r = 2; $r < $highestRow; $r++) {
                $filaPorNombre[(string) $sheet->getCell("A{$r}")->getValue()] = $r;
            }

            $this->assertArrayHasKey('ANA LOPEZ', $filaPorNombre);
            $this->assertArrayHasKey('BRUNO PEREZ', $filaPorNombre);
            $this->assertArrayHasKey('CARLA DIAZ', $filaPorNombre);
            $this->assertArrayHasKey('DIANA CALIDAD', $filaPorNombre);
            $this->assertLessThan($filaPorNombre['CARLA DIAZ'], $filaPorNombre['ANA LOPEZ']);
            $this->assertLessThan($filaPorNombre['CARLA DIAZ'], $filaPorNombre['BRUNO PEREZ']);

            // ANA LOPEZ (Matutino) -> 4, 1, '', Total = 5
            $rAna = $filaPorNombre['ANA LOPEZ'];
            $this->assertSame('MATUTINO', $sheet->getCell("B{$rAna}")->getValue());
            $this->assertSame(4, (int) $sheet->getCell("C{$rAna}")->getValue());
            $this->assertSame(1, (int) $sheet->getCell("D{$rAna}")->getValue());
            $this->assertSame('', (string) $sheet->getCell("E{$rAna}")->getValue());
            $this->assertSame("=SUM(C{$rAna}:E{$rAna})", $sheet->getCell("F{$rAna}")->getValue());
            $this->assertSame(5, (int) $sheet->getCell("F{$rAna}")->getCalculatedValue());
            $this->assertSame('E2EFDA', $sheet->getStyle("A{$rAna}")->getFill()->getStartColor()->getRGB());

            // BRUNO PEREZ (Matutino, 0 capturas)
            $rBruno = $filaPorNombre['BRUNO PEREZ'];
            $this->assertSame('MATUTINO', $sheet->getCell("B{$rBruno}")->getValue());
            $this->assertSame(0, (int) $sheet->getCell("F{$rBruno}")->getCalculatedValue());

            // CARLA DIAZ (Vespertino) -> '', 2, '', Total = 2
            $rCarla = $filaPorNombre['CARLA DIAZ'];
            $this->assertSame('VESPERTINO', $sheet->getCell("B{$rCarla}")->getValue());
            $this->assertSame(2, (int) $sheet->getCell("D{$rCarla}")->getValue());
            $this->assertSame(2, (int) $sheet->getCell("F{$rCarla}")->getCalculatedValue());
            $this->assertSame('FFF2CC', $sheet->getStyle("A{$rCarla}")->getFill()->getStartColor()->getRGB());

            // DIANA CALIDAD (Vespertino) -> '', '', 1, Total = 1
            $rDiana = $filaPorNombre['DIANA CALIDAD'];
            $this->assertSame('VESPERTINO', $sheet->getCell("B{$rDiana}")->getValue());
            $this->assertSame(1, (int) $sheet->getCell("E{$rDiana}")->getValue());
            $this->assertSame(1, (int) $sheet->getCell("F{$rDiana}")->getCalculatedValue());

            // Última fila: TOTAL GENERAL -> 4, 3, 1, Total = 8
            $this->assertSame('TOTAL GENERAL', $sheet->getCell("A{$highestRow}")->getValue());
            $this->assertSame(4, (int) $sheet->getCell("C{$highestRow}")->getCalculatedValue());
            $this->assertSame(3, (int) $sheet->getCell("D{$highestRow}")->getCalculatedValue());
            $this->assertSame(1, (int) $sheet->getCell("E{$highestRow}")->getCalculatedValue());
            $this->assertSame(8, (int) $sheet->getCell("F{$highestRow}")->getCalculatedValue());
            $this->assertSame('1F497D', $sheet->getStyle("A{$highestRow}")->getFill()->getStartColor()->getRGB());
        } finally {
            @unlink($tmpPath);
        }
    }

    private function filaAuditoria(int $userId, string $turno, string $accion, string $fechaHora): array
    {
        return [
            'fecha_hora'       => $fechaHora,
            'turno'            => $turno,
            'user_id'          => $userId,
            'categoria'        => 'Captura',
            'pc'               => 'PC-TEST',
            'directorio'       => 'Tuxtla Gutiérrez',
            'lote'             => 'LOTE-1',
            'accion'           => $accion,
            'archivo_original' => '01_01_01_00_00_00_2010_0001_00',
            'archivo_nuevo'    => '01_01_01_00_00_00_2010_0001_00',
            'tipo_sello'       => 'Sellos',
            'paginas'          => 2,
            'created_at'       => $fechaHora,
            'updated_at'       => $fechaHora,
        ];
    }
}
