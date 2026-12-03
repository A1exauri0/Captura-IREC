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

        return view('configuracion.biometrico_checador', [
            'horaServidorIso' => $ahora->toIso8601String(),
            'fechaHoy'        => $ahora->toDateString(),
            'timezone'        => $ahora->timezoneName,
            'huellasActivas'  => $huellasActivas,
            'usuariosActivos' => $usuariosActivos,
            'matchThreshold'  => (int) config('services.biometrico.match_threshold', 60),
            'turnos'          => Turno::where('estatus', true)->orderBy('id')->get(['id', 'nombre']),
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
