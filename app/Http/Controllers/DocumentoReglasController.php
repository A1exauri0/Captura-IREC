<?php

namespace App\Http\Controllers;

use App\Models\DocumentoReglaAceptacion;
use App\Models\DocumentoReglas;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

class DocumentoReglasController extends Controller
{
    /**
     * Vista administrativa para cargar nuevas versiones del documento de reglas y consultar aceptaciones.
     */
    public function index()
    {
        $documentos = DocumentoReglas::with('subidoPor:id,name,user')
            ->withCount('aceptaciones')
            ->orderByDesc('version')
            ->get();

        $vigente = $documentos->firstWhere('activo', true);

        $capturistasActivos = User::whereHas('roles', function ($q) {
            $q->where('name', 'Captura');
        })->where('estatus', 1)->orderBy('name')->get(['id', 'name', 'user', 'turno']);

        $aceptadosVigenteMap = [];
        if ($vigente) {
            $aceptacionesVigente = DocumentoReglaAceptacion::where('documento_regla_id', $vigente->id)
                ->get(['user_id', 'aceptado_en', 'ip']);
            foreach ($aceptacionesVigente as $ac) {
                $aceptadosVigenteMap[(int) $ac->user_id] = $ac;
            }
        }

        return view('configuracion.documento_reglas', compact(
            'documentos',
            'vigente',
            'capturistasActivos',
            'aceptadosVigenteMap'
        ));
    }

    /**
     * Sube una nueva versión del documento de reglas (incremento automático de versión).
     */
    public function store(Request $request)
    {
        $data = $request->validate([
            'titulo'        => 'required|string|max:180',
            'documento'     => 'required|file|mimes:pdf|max:25600',
            'notas_version' => 'nullable|string|max:2000',
        ], [
            'documento.mimes' => 'El documento debe ser un archivo PDF.',
            'documento.max'   => 'El documento no puede superar 25 MB.',
        ]);

        $file = $request->file('documento');
        $nombreOriginal = $file->getClientOriginalName();

        $doc = DB::transaction(function () use ($data, $file, $nombreOriginal) {
            $ultimaVersion = (int) (DocumentoReglas::lockForUpdate()->max('version') ?? 0);
            $nuevaVersion = $ultimaVersion + 1;

            $nombreArchivo = sprintf('reglas_v%d_%s.pdf', $nuevaVersion, date('Ymd_His'));
            $rutaGuardada = $file->storeAs('documento_reglas', $nombreArchivo, 'local');

            DocumentoReglas::where('activo', true)->update(['activo' => false]);

            return DocumentoReglas::create([
                'titulo'          => trim($data['titulo']),
                'version'         => $nuevaVersion,
                'archivo_path'    => $rutaGuardada,
                'nombre_original' => $nombreOriginal,
                'notas_version'   => !empty($data['notas_version']) ? trim($data['notas_version']) : null,
                'subido_por'      => Auth::id(),
                'activo'          => true,
            ]);
        });

        return back()->with('success', "Documento \"{$doc->titulo}\" subido correctamente como versión v{$doc->version}. Los capturistas deberán aceptarlo al ingresar a captura.");
    }

    /**
     * Sirve el PDF del documento de reglas inline para el visor (admin y capturistas).
     */
    public function verArchivo(int $id)
    {
        $doc = DocumentoReglas::findOrFail($id);
        $rutaAbs = Storage::disk('local')->path($doc->archivo_path);

        if (!is_file($rutaAbs)) {
            abort(404, 'El archivo PDF del documento de reglas no se encontró en el servidor.');
        }

        return response()->file($rutaAbs, [
            'Content-Type'        => 'application/pdf',
            'Content-Disposition' => 'inline; filename="' . addslashes($doc->nombre_original ?: "reglas_v{$doc->version}.pdf") . '"',
            'Cache-Control'       => 'no-store, no-cache, must-revalidate, max-age=0',
            'Pragma'              => 'no-cache',
            'Expires'             => '0',
        ]);
    }

    /**
     * Devuelve metadatos del documento de reglas vigente actual (sin caché) para consulta desde captura.
     */
    public function vigenteJson()
    {
        $doc = DocumentoReglas::vigente();

        if (!$doc) {
            return response()->json([
                'ok'      => false,
                'mensaje' => 'Aún no hay un documento de reglas vigente cargado en el sistema.',
            ], 404)->header('Cache-Control', 'no-store, no-cache, must-revalidate, max-age=0');
        }

        $usuario = Auth::user();
        $yaAcepto = $usuario
            ? DocumentoReglaAceptacion::where('documento_regla_id', $doc->id)
                ->where('user_id', $usuario->id)
                ->exists()
            : true;

        return response()->json([
            'ok'                   => true,
            'pendiente_aceptacion' => !$yaAcepto,
            'documento'            => [
                'id'            => $doc->id,
                'titulo'        => $doc->titulo,
                'version'       => $doc->version,
                'notas_version' => $doc->notas_version,
                'url_pdf'       => route('admin.captura.documento_reglas.ver_vigente') . '?v=' . $doc->version . '&t=' . time(),
                'url_aceptar'   => route('admin.captura.documento_reglas.aceptar', $doc->id),
            ],
        ])->header('Cache-Control', 'no-store, no-cache, must-revalidate, max-age=0');
    }

    /**
     * Sirve siempre el PDF de la versión vigente actual (sin caché del navegador).
     */
    public function verVigente()
    {
        $doc = DocumentoReglas::vigente();

        if (!$doc) {
            abort(404, 'No hay un documento de reglas vigente.');
        }

        return $this->verArchivo($doc->id);
    }

    /**
     * Registra la aceptación de la versión del documento de reglas por el usuario en sesión.
     */
    public function aceptar(Request $request, int $id)
    {
        $usuario = Auth::user();
        if (!$usuario) {
            return response()->json(['ok' => false, 'mensaje' => 'Sesión no válida.'], 401);
        }

        $doc = DocumentoReglas::findOrFail($id);

        DocumentoReglaAceptacion::updateOrCreate(
            [
                'documento_regla_id' => $doc->id,
                'user_id'            => $usuario->id,
            ],
            [
                'version'     => $doc->version,
                'aceptado_en' => now(),
                'ip'          => $request->ip(),
            ]
        );

        return response()->json([
            'ok'      => true,
            'version' => $doc->version,
            'mensaje' => "Reglas v{$doc->version} aceptadas correctamente.",
        ]);
    }
}
