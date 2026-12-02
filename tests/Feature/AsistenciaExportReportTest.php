<?php

namespace Tests\Feature;

use App\Models\Asistencia;
use App\Models\Turno;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use PhpOffice\PhpSpreadsheet\IOFactory;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class AsistenciaExportReportTest extends TestCase
{
    use RefreshDatabase;

    public function test_exporta_excel_matriz_re_rs_y_csv_detallado_identicos_a_chequeo_biometrico(): void
    {
        $rolAdmin = Role::firstOrCreate(['name' => 'superadmin', 'guard_name' => 'web']);
        $admin = User::create([
            'name'     => 'Admin Asistencias',
            'user'     => 'admin_asist',
            'email'    => 'admin_asist@example.com',
            'password' => Hash::make('secret123'),
            'turno'    => 'Matutino',
            'estatus'  => true,
        ]);
        $admin->assignRole($rolAdmin);

        $turnoMat = Turno::create([
            'nombre'             => 'Matutino',
            'hora_entrada'       => '08:00:00',
            'hora_salida'        => '14:00:00',
            'tolerancia_minutos' => 15,
            'estatus'            => true,
        ]);
        $turnoVesp = Turno::create([
            'nombre'             => 'Vespertino',
            'hora_entrada'       => '14:00:00',
            'hora_salida'        => '20:00:00',
            'tolerancia_minutos' => 15,
            'estatus'            => true,
        ]);

        $ana = User::create([
            'name'     => 'ANA LOPEZ',
            'user'     => 'ana.lopez',
            'email'    => 'ana.asist@example.com',
            'password' => Hash::make('secret123'),
            'turno'    => 'Matutino',
            'estatus'  => true,
        ]);
        $carlos = User::create([
            'name'     => 'CARLOS PEREZ',
            'user'     => 'carlos.perez',
            'email'    => 'carlos.asist@example.com',
            'password' => Hash::make('secret123'),
            'turno'    => 'Vespertino',
            'estatus'  => true,
        ]);

        Asistencia::create([
            'user_id'               => $ana->id,
            'turno_id'              => $turnoMat->id,
            'turno_nombre'          => 'Matutino',
            'fecha_laboral'         => '2026-11-30',
            'hora_entrada_esperada' => '08:00:00',
            'hora_entrada'          => '2026-11-30 07:58:12',
            'hora_salida'           => '2026-11-30 14:02:05',
            'minutos_retardo'       => 0,
            'minutos_trabajados'    => 364,
            'estatus'               => 'a_tiempo',
            'dispositivo_entrada'   => 'KIOSCO-1',
            'dispositivo_salida'    => 'KIOSCO-1',
        ]);
        Asistencia::create([
            'user_id'               => $carlos->id,
            'turno_id'              => $turnoVesp->id,
            'turno_nombre'          => 'Vespertino',
            'fecha_laboral'         => '2026-12-01',
            'hora_entrada_esperada' => '14:00:00',
            'hora_entrada'          => '2026-12-01 14:20:00',
            'hora_salida'           => null,
            'minutos_retardo'       => 20,
            'minutos_trabajados'    => null,
            'estatus'               => 'retardo',
            'dispositivo_entrada'   => 'KIOSCO-2',
            'dispositivo_salida'    => null,
        ]);

        // 1) Vista principal en Administración
        $this->actingAs($admin)
            ->get(route('admin.asistencias.index', ['fecha_inicio' => '2026-11-30', 'fecha_fin' => '2026-12-01']))
            ->assertOk()
            ->assertSee('Exportar Excel (.xlsx)')
            ->assertSee('CSV Detallado')
            ->assertSee('ANA LOPEZ')
            ->assertSee('CARLOS PEREZ');

        // 2) Exportar Excel (.xlsx) idéntico a chequeo_biometrico
        $respXlsx = $this->actingAs($admin)->get(route('admin.asistencias.exportar_excel', [
            'fecha_inicio' => '2026-11-30',
            'fecha_fin'    => '2026-12-01',
        ]));
        $respXlsx->assertOk();

        $tmpPath = tempnam(sys_get_temp_dir(), 'asist_xlsx_') . '.xlsx';
        file_put_contents($tmpPath, $respXlsx->streamedContent());

        try {
            $spreadsheet = IOFactory::load($tmpPath);
            $ws = $spreadsheet->getActiveSheet();

            $this->assertSame('Asistencia por Fecha', $ws->getTitle());
            $this->assertSame('C3', $ws->getFreezePane());

            // Encabezados fila 1 y fila 2 (NOMBRE, TURNO, fechas DD-MM-YYYY con subcolumnas RE y RS)
            $this->assertSame('NOMBRE', $ws->getCell('A1')->getValue());
            $this->assertSame('TURNO', $ws->getCell('B1')->getValue());
            $this->assertSame('30-11-2026', $ws->getCell('C1')->getValue());
            $this->assertSame('RE', $ws->getCell('C2')->getValue());
            $this->assertSame('RS', $ws->getCell('D2')->getValue());
            $this->assertSame('01-12-2026', $ws->getCell('E1')->getValue());
            $this->assertSame('RE', $ws->getCell('E2')->getValue());
            $this->assertSame('RS', $ws->getCell('F2')->getValue());
            $this->assertSame('1F497D', $ws->getStyle('A1')->getFill()->getStartColor()->getRGB());
            $this->assertSame('2F5597', $ws->getStyle('C2')->getFill()->getStartColor()->getRGB());

            // Fila 3: ANA LOPEZ (MATUTINO, verde E2EFDA)
            $this->assertSame('ANA LOPEZ', $ws->getCell('A3')->getValue());
            $this->assertSame('MATUTINO', $ws->getCell('B3')->getValue());
            $this->assertSame('07:58:12', $ws->getCell('C3')->getValue());
            $this->assertSame('14:02:05', $ws->getCell('D3')->getValue());
            $this->assertNull($ws->getCell('E3')->getValue());
            $this->assertSame('E2EFDA', $ws->getStyle('A3')->getFill()->getStartColor()->getRGB());

            // Fila 4: CARLOS PEREZ (VESPERTINO, amarillo FFF2CC)
            $this->assertSame('CARLOS PEREZ', $ws->getCell('A4')->getValue());
            $this->assertSame('VESPERTINO', $ws->getCell('B4')->getValue());
            $this->assertSame('14:20:00', $ws->getCell('E4')->getValue());
            $this->assertNull($ws->getCell('F4')->getValue());
            $this->assertSame('FFF2CC', $ws->getStyle('A4')->getFill()->getStartColor()->getRGB());
        } finally {
            @unlink($tmpPath);
        }

        // 3) Exportar CSV Detallado (UTF-8 con BOM y las 13 columnas exactas)
        $respCsv = $this->actingAs($admin)->get(route('admin.asistencias.exportar_csv', [
            'fecha_inicio' => '2026-11-30',
            'fecha_fin'    => '2026-12-01',
        ]));
        $respCsv->assertOk();

        $csvContent = $respCsv->streamedContent();
        $this->assertStringStartsWith("\xEF\xBB\xBF", $csvContent);
        $lines = preg_split('/\r\n|\n|\r/', trim(substr($csvContent, 3)));
        $this->assertCount(3, $lines);

        $headerRow = str_getcsv($lines[0]);
        $this->assertSame([
            'Fecha Laboral',
            'Usuario',
            'Login',
            'Turno',
            'Entrada Esperada',
            'Hora Entrada',
            'Hora Salida',
            'Retardo (min)',
            'Tiempo Laborado',
            'Estatus',
            'Dedo',
            'Dispositivo Entrada',
            'Dispositivo Salida',
        ], $headerRow);

        $rowCarlos = str_getcsv($lines[1]);
        $this->assertSame('CARLOS PEREZ', $rowCarlos[1]);
        $this->assertSame('Pendiente', $rowCarlos[6]);
        $this->assertSame('20', $rowCarlos[7]);

        $rowAna = str_getcsv($lines[2]);
        $this->assertSame('ANA LOPEZ', $rowAna[1]);
        $this->assertSame('2026-11-30 14:02:05', $rowAna[6]);
    }
}
