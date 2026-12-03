<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Api\BiometricoApiController;
use App\Models\Huella;
use App\Models\Turno;
use App\Models\User;
use App\Services\AsistenciaService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class BiometricoWebController extends Controller
{
    public function __construct(private BiometricoApiController $api)
    {
    }

    /**
     * Vista web del Checador Biométrico (Kiosko conectado directamente a ZKBIOOnline local).
     */
    public function checador()
    {
        $ahora = now()->timezone(config('app.timezone', 'America/Mexico_City'));
        $huellasActivas = Huella::where('activo', true)->count();
        $usuariosActivos = User::where('estatus', true)->count();

        $turnos = Turno::where('estatus', true)
            ->orderBy('id')
            ->get(['id', 'nombre', 'hora_entrada', 'hora_salida']);

        // Seleccionar dinámicamente el primer turno activo según la hora actual (prioridad por id ASC)
        $ahoraMin = ($ahora->hour * 60) + $ahora->minute;
        $turnoDefaultId = null;
        foreach ($turnos as $t) {
            if (empty($t->hora_entrada) || empty($t->hora_salida)) {
                continue;
            }
            [$hIni, $mIni] = array_map('intval', explode(':', substr((string) $t->hora_entrada, 0, 5)));
            [$hFin, $mFin] = array_map('intval', explode(':', substr((string) $t->hora_salida, 0, 5)));
            $iniMin = ($hIni * 60) + $mIni;
            $finMin = ($hFin * 60) + $mFin;

            $activoAhora = ($iniMin < $finMin)
                ? ($ahoraMin >= $iniMin && $ahoraMin <= $finMin)
                : ($ahoraMin >= $iniMin || $ahoraMin <= $finMin);

            if ($activoAhora) {
                $turnoDefaultId = (int) $t->id;
                break;
            }
        }

        return view('configuracion.biometrico_checador', [
            'horaServidorIso' => $ahora->toIso8601String(),
            'fechaHoy'        => $ahora->toDateString(),
            'timezone'        => $ahora->timezoneName,
            'huellasActivas'  => $huellasActivas,
            'usuariosActivos' => $usuariosActivos,
            'matchThreshold'  => (int) config('services.biometrico.match_threshold', 60),
            'turnos'          => $turnos,
            'turnoDefaultId'  => $turnoDefaultId,
        ]);
    }

    /**
     * Vista web de Registro / Enrolamiento de Huellas (3 toques por dedo).
     */
    public function enrolamiento()
    {
        return view('configuracion.biometrico_enrolamiento', [
            'dedos'           => Huella::DEDOS_VALIDOS,
            'dedoDefault'     => Huella::DEDO_DEFAULT,
            'muestrasPorDedo' => Huella::MUESTRAS_POR_DEDO,
        ]);
    }

    public function ping(): JsonResponse
    {
        return $this->api->ping();
    }

    public function usuarios(Request $request): JsonResponse
    {
        return $this->api->usuarios($request);
    }

    public function huellas(Request $request): JsonResponse
    {
        return $this->api->huellas($request);
    }

    public function storeHuella(Request $request): JsonResponse
    {
        if (!$request->filled('registrado_por') && Auth::id()) {
            $request->merge(['registrado_por' => Auth::id()]);
        }

        return $this->api->storeHuella($request);
    }

    public function destroyHuella(Request $request, int $id): JsonResponse
    {
        return $this->api->destroyHuella($request, $id);
    }

    public function checar(Request $request, AsistenciaService $asistenciaService): JsonResponse
    {
        return $this->api->checar($request, $asistenciaService);
    }

    public function hoy(Request $request): JsonResponse
    {
        return $this->api->hoy($request);
    }
}
