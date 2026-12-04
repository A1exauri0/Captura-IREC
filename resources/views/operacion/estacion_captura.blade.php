<!DOCTYPE html>
<html lang="es" class="light">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Captura Sellos</title>
    <!-- PWA Manifest & Meta -->
    <link rel="manifest" href="{{ asset('manifest.json') }}">
    <meta name="theme-color" content="#034d6d">
    <meta name="apple-mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-title" content="Captura IREC">
    <link rel="icon" type="image/png" href="{{ asset('img/favicon.png') }}">
    <link rel="apple-touch-icon" href="{{ asset('img/pwa-192.png') }}">

    <!-- FontAwesome -->
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <!-- PDF.js para renderizar vista previa en vivo de la página a rotar -->
    <script src="https://cdnjs.cloudflare.com/ajax/libs/pdf.js/3.11.174/pdf.min.js"></script>
    <!-- TailwindCSS compilado con Vite -->
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <!-- Módulos JS de captura -->
    <script>
        window.MODO_OPERACION_CAPTURA = @json($modoOperacion ?? 'captura');
        window.ES_ADMIN_CAPTURA = @json(auth()->user()?->hasAnyRole(['superadmin', 'administrador']) ?? false);
        window.REGLAS_DIGITOS_SELLOS = @json($reglasDigitosSellos ?? []);
        window.CATALOGO_FRACCIONAMIENTOS_POR_ID = @json($catalogoFraccionamientosPorId ?? []);
    </script>
    <script src="{{ asset('js/captura/capturaReglas.js') }}?v={{ filemtime(public_path('js/captura/capturaReglas.js')) }}"></script>
    <script src="{{ asset('js/captura/capturaArchivos.js') }}?v={{ filemtime(public_path('js/captura/capturaArchivos.js')) }}"></script>
    <script src="{{ asset('js/captura/capturaAuditoria.js') }}"></script>
    <script src="{{ asset('js/captura/capturaProcesos.js') }}?v={{ filemtime(public_path('js/captura/capturaProcesos.js')) }}"></script>
</head>

<body
    class="h-screen w-screen overflow-hidden bg-gray-100 dark:bg-gray-900 text-gray-900 dark:text-gray-100 font-sans selection:bg-brand selection:text-white">

    <!-- Bloqueo responsivo para celulares / pantallas pequeñas (< 768px) -->
    <div id="overlayBloqueoMovil" class="md:hidden fixed inset-0 z-[100] bg-slate-900 text-slate-100 flex items-center justify-center p-6">
        <div class="max-w-sm w-full bg-slate-800 border border-slate-700 rounded-2xl p-6 text-center shadow-2xl space-y-3">
            <div class="w-14 h-14 rounded-2xl bg-amber-500/20 text-amber-400 flex items-center justify-center mx-auto text-2xl">
                <i class="fa-solid fa-desktop"></i>
            </div>
            <h2 class="text-lg font-bold text-white">Solo disponible en computadora</h2>
            <p class="text-xs text-slate-300">
                La Estación de Captura no puede utilizarse desde celulares ni pantallas pequeñas.
            </p>
            <button type="button" onclick="document.getElementById('logout-form').submit();"
                class="w-full py-2 px-4 rounded-xl bg-rose-600 hover:bg-rose-700 text-white font-bold text-xs">
                <i class="fa-solid fa-right-from-bracket mr-1"></i> Cerrar Sesión
            </button>
        </div>
    </div>

    <!-- Bloqueo por horario laboral (controlado por servidor y frontend) -->
    <div id="overlayBloqueoHorario" class="hidden fixed inset-0 z-[90] bg-slate-950/90 backdrop-blur-sm flex items-center justify-center p-6">
        <div class="max-w-md w-full bg-white dark:bg-slate-800 border border-slate-300 dark:border-slate-700 rounded-2xl p-6 text-center shadow-2xl space-y-4">
            <div class="w-16 h-16 rounded-2xl bg-amber-100 dark:bg-amber-900/40 text-amber-600 dark:text-amber-400 flex items-center justify-center mx-auto text-3xl">
                <i class="fa-solid fa-clock"></i>
            </div>
            <h2 class="text-xl font-bold text-slate-900 dark:text-white">Horario Laboral Finalizado / Bloqueado</h2>
            <p id="lblMensajeBloqueoHorario" class="text-sm text-slate-600 dark:text-slate-300">
                Te encuentras fuera de tu horario laboral asignado.
            </p>
            <div class="inline-flex items-center gap-2 px-3 py-1.5 rounded-lg bg-slate-100 dark:bg-slate-900 border border-slate-200 dark:border-slate-700 text-xs font-mono font-bold text-sky-700 dark:text-sky-300">
                <i class="fa-regular fa-clock"></i>
                <span>Hora servidor:</span>
                <span id="relojServidorBloqueo">--:--:--</span>
            </div>
            <div class="pt-2">
                <button type="button" onclick="document.getElementById('logout-form').submit();"
                    class="w-full py-2.5 px-4 rounded-xl bg-rose-600 hover:bg-rose-700 text-white font-bold text-sm">
                    <i class="fa-solid fa-right-from-bracket mr-1"></i> Cerrar Sesión
                </button>
            </div>
        </div>
    </div>

    <div class="flex flex-col h-full w-full">
        <!-- Barra de Filtros Visuales del PDF (estilo Stellum: Normal, Dark Reader, Alto Contraste, Tinta Tenue, B&N, Negativo + Sliders) -->
        <div id="barraFiltrosPdf" class="bg-slate-800 dark:bg-slate-950 text-slate-200 px-3 py-1 border-b border-slate-700 flex items-center justify-between text-xs shrink-0 gap-2 flex-wrap select-none">
            <div class="flex items-center gap-1.5 flex-wrap">
                <span class="text-slate-400 font-semibold text-[11px]"><i class="fa-solid fa-wand-magic-sparkles text-amber-400 mr-1"></i>Filtro:</span>
                <button type="button" onclick="seleccionarPresetVisor('normal')" id="btnMainPreset-normal" class="px-2 py-0.5 rounded text-[10px] font-bold bg-sky-600 text-white transition">Normal</button>
                <button type="button" onclick="seleccionarPresetVisor('dark_reader')" id="btnMainPreset-dark_reader" class="px-2 py-0.5 rounded text-[10px] font-semibold text-slate-300 hover:bg-slate-700 hover:text-white transition flex items-center gap-1" title="Fondo oscuro cálido respetando tintas"><i class="fa-solid fa-moon text-indigo-400"></i> Dark Reader</button>
                <button type="button" onclick="seleccionarPresetVisor('alto_contraste')" id="btnMainPreset-alto_contraste" class="px-2 py-0.5 rounded text-[10px] font-semibold text-slate-300 hover:bg-slate-700 hover:text-white transition" title="Contraste 160%">Alto Contraste</button>
                <button type="button" onclick="seleccionarPresetVisor('tinta_tenue')" id="btnMainPreset-tinta_tenue" class="px-2 py-0.5 rounded text-[10px] font-semibold text-slate-300 hover:bg-slate-700 hover:text-white transition" title="Contraste 220% + B&N">Tinta Tenue</button>
                <button type="button" onclick="seleccionarPresetVisor('blanco_negro')" id="btnMainPreset-blanco_negro" class="px-2 py-0.5 rounded text-[10px] font-semibold text-slate-300 hover:bg-slate-700 hover:text-white transition" title="Blanco y negro nítido">B&amp;N Nítido</button>
                <button type="button" onclick="seleccionarPresetVisor('modo_oscuro')" id="btnMainPreset-modo_oscuro" class="px-2 py-0.5 rounded text-[10px] font-semibold text-slate-300 hover:bg-slate-700 hover:text-white transition" title="Negativo / Invertido">Negativo</button>
            </div>
            <div class="flex items-center gap-2 flex-wrap">
                <div class="flex items-center gap-1 bg-slate-900/70 px-1.5 py-0.5 rounded border border-slate-700">
                    <span class="text-slate-400 text-[10px]">Contraste:</span>
                    <input type="range" id="mainRngContraste" min="50" max="300" step="5" value="100" oninput="actualizarFiltroDesdeSlidersMain()" class="w-16 h-1 bg-slate-700 rounded cursor-pointer accent-sky-500">
                    <span id="mainLblContraste" class="font-mono text-sky-400 font-bold text-[10px] w-8 text-right">100%</span>
                </div>
                <div class="flex items-center gap-1 bg-slate-900/70 px-1.5 py-0.5 rounded border border-slate-700">
                    <span class="text-slate-400 text-[10px]">Brillo:</span>
                    <input type="range" id="mainRngBrillo" min="50" max="200" step="5" value="100" oninput="actualizarFiltroDesdeSlidersMain()" class="w-14 h-1 bg-slate-700 rounded cursor-pointer accent-amber-500">
                    <span id="mainLblBrillo" class="font-mono text-amber-400 font-bold text-[10px] w-8 text-right">100%</span>
                </div>
                <div class="flex items-center gap-1 bg-slate-900/70 px-1.5 py-0.5 rounded border border-slate-700">
                    <span class="text-slate-400 text-[10px]">Sepia:</span>
                    <input type="range" id="mainRngSepia" min="0" max="100" step="5" value="0" oninput="actualizarFiltroDesdeSlidersMain()" class="w-12 h-1 bg-slate-700 rounded cursor-pointer accent-amber-600">
                    <span id="mainLblSepia" class="font-mono text-amber-300 font-bold text-[10px] w-7 text-right">0%</span>
                </div>
                <button type="button" onclick="seleccionarPresetVisor('normal')" class="text-slate-400 hover:text-white text-[10px] px-1" title="Restablecer filtros a Normal">
                    <i class="fa-solid fa-rotate-left"></i>
                </button>

                <!-- Navegación de página actual + Botón único de Rotar Página con vista previa -->
                <div class="flex items-center gap-1.5 bg-slate-900/80 px-2 py-0.5 rounded border border-slate-700 ml-1">
                    <span class="text-slate-400 text-[10px] font-semibold">Pág:</span>
                    <button id="btnPagAnteriorVisor" type="button" title="Ir a página anterior"
                        class="w-5 h-5 flex items-center justify-center bg-slate-800 hover:bg-slate-700 text-slate-300 rounded border border-slate-600 text-[10px] transition">
                        <i class="fa-solid fa-chevron-left"></i>
                    </button>
                    <input type="number" id="nudPagina" min="1" value="1"
                        class="w-10 px-1 py-0.5 text-center text-[11px] font-mono font-bold bg-slate-800 text-white border border-slate-600 rounded focus:outline-none focus:border-sky-400">
                    <span id="lblTotalPaginasVisor" class="text-slate-400 font-mono text-[10px]">/ 1</span>
                    <button id="btnPagSiguienteVisor" type="button" title="Ir a página siguiente"
                        class="w-5 h-5 flex items-center justify-center bg-slate-800 hover:bg-slate-700 text-slate-300 rounded border border-slate-600 text-[10px] transition">
                        <i class="fa-solid fa-chevron-right"></i>
                    </button>

                    <button id="btnRotarPagina" type="button"
                        title="Marcar este PDF para que Calidad revise y rote las páginas mal orientadas"
                        class="ml-1 px-2.5 py-0.5 bg-amber-500 hover:bg-amber-400 text-slate-950 font-extrabold rounded text-[11px] shadow-sm flex items-center gap-1 transition">
                        <i class="fa-solid fa-rotate"></i> Rotar página
                    </button>

                    <button id="btnConexionVpn" type="button"
                        title="Activar o desactivar conexión directa por VPN"
                        class="ml-1 px-2.5 py-0.5 bg-slate-800 hover:bg-slate-700 text-sky-300 border border-sky-500/40 font-bold rounded text-[11px] shadow-sm flex items-center gap-1 transition">
                        <i class="fa-solid fa-network-wired"></i> <span id="lblBtnConexionVpn">VPN Directo</span>
                    </button>
                    <input type="file" id="inputCarpetaVpnFallback" webkitdirectory directory multiple class="hidden">

                    <button id="btnInformarError" type="button"
                        title="Reportar un error del sistema al administrador"
                        class="ml-1 px-2.5 py-0.5 bg-rose-600 hover:bg-rose-500 text-white font-bold rounded text-[11px] shadow-sm flex items-center gap-1 transition">
                        <i class="fa-solid fa-bug"></i> Informar error
                    </button>

                    <button id="btnVerDocumentoReglas" type="button"
                        title="Consultar documento de reglas de captura vigente"
                        class="ml-1 px-2.5 py-0.5 bg-sky-600 hover:bg-sky-500 text-white font-bold rounded text-[11px] shadow-sm flex items-center gap-1 transition">
                        <i class="fa-solid fa-eye"></i> Reglas
                    </button>
                </div>

                <!-- Reloj grande del Servidor (arriba a la derecha) -->
                <div class="flex items-center gap-1.5 bg-slate-900 px-3 py-0.5 rounded-lg border border-sky-500/50 shadow-sm ml-1" title="Hora oficial del servidor ({{ $servidorZonaHoraria ?? 'America/Mexico_City' }})">
                    <i class="fa-regular fa-clock text-sky-400 text-sm"></i>
                    <span id="relojServidor" class="font-mono font-extrabold text-base sm:text-lg tracking-wider text-white">--:--:--</span>
                </div>
            </div>
        </div>

        <!-- Banner de Aviso en Tiempo Real (10 min antes de terminar turno) -->
        <div id="alertaFinTurno" class="hidden px-4 py-1.5 bg-amber-500 text-slate-950 font-bold text-xs flex items-center justify-between gap-2 shrink-0 shadow">
            <div class="flex items-center gap-2">
                <i class="fa-solid fa-bell fa-shake"></i>
                <span id="lblAlertaFinTurno">Tu turno está por finalizar.</span>
            </div>
            <span id="lblCuentaRegresivaTurno" class="font-mono font-extrabold px-2 py-0.5 rounded bg-slate-950/15">10:00</span>
        </div>

        <!-- Visor de PDF -->
        <iframe class="grow w-full border-none bg-white dark:bg-slate-900" id="pdfViewer" src="about:blank"></iframe>

        <!-- Splitter -->
        <div
            class="h-1 bg-gray-300 dark:bg-gray-700 cursor-ns-resize hover:bg-gray-400 dark:hover:bg-gray-500 transition-colors">
        </div>

        <!-- Panel de controles inferior (Reorganizado: solo inputs segmentados + flujo rápido de teclado) -->
        <div class="relative bg-gray-100 dark:bg-gray-800 border-t border-gray-300 dark:border-gray-700 px-6 py-3 flex flex-col gap-3 transition-colors duration-200">

            <!-- Reglas ocultas (mantiene Regla 2 Sellos siempre activa) -->
            <div id="panelReglas" class="hidden">
                <input type="radio" name="regla" id="rbRegla1">
                <input type="radio" name="regla" id="rbRegla2" checked>
            </div>
            <!-- Input maestro oculto para compatibilidad con CapturaReglas / CapturaProcesos -->
            <input type="text" id="txtNombre" autocomplete="off" class="hidden">

            <!-- FILA 1: Estado y Preview a la izquierda | Utilidades (Siguiente, Oscuro, Actualizar, Salir) a la derecha arriba de los botones 2x2 -->
            <div class="flex flex-wrap items-center justify-between gap-3">
                <div class="flex flex-wrap items-center gap-2.5 min-w-0">
                    @if(($modoOperacion ?? 'captura') === 'muestreo')
                        <span id="badgeModoOperacion" class="px-2.5 py-0.5 rounded-full bg-purple-600 text-white text-xs font-extrabold tracking-wide shadow-sm flex items-center gap-1.5">
                            <i class="fa-solid fa-vial-circle-check"></i> MODO MUESTREO (CALIDAD)
                        </span>
                    @else
                        <span id="badgeModoOperacion" class="px-2.5 py-0.5 rounded-full bg-emerald-600 text-white text-xs font-extrabold tracking-wide shadow-sm flex items-center gap-1.5">
                            <i class="fa-solid fa-keyboard"></i> MODO CAPTURA
                        </span>
                    @endif
                    <span class="text-sm font-bold text-gray-900 dark:text-gray-100" id="lblTotalPdf">Cargando PDF...</span>
                    <span class="px-2 py-0.5 rounded bg-sky-100 dark:bg-sky-900/50 text-sky-800 dark:text-sky-300 text-xs font-bold" id="lblCaptura">Primera captura</span>
                    <code id="lblPreviewNombreSellos" class="px-2.5 py-0.5 rounded bg-white dark:bg-gray-900 border border-gray-300 dark:border-gray-600 text-xs font-mono font-bold text-gray-800 dark:text-gray-100">—</code>
                    <span class="text-xs font-medium text-gray-600 dark:text-gray-300" id="lblEstado">Listo para capturar</span>
                </div>

                <div class="flex items-center justify-end gap-1.5 shrink-0">
                    @if(($modoOperacion ?? 'captura') !== 'muestreo')
                        <button id="btnAdminSiguiente" type="button"
                            title="{{ auth()->user()?->hasAnyRole(['superadmin', 'administrador']) ? 'Pasar al siguiente PDF libre' : 'Solicitar autorización para posponer y pasar al siguiente PDF' }}"
                            class="h-8 px-2.5 text-xs font-bold bg-sky-600 hover:bg-sky-700 text-white rounded-md border border-sky-700 shadow-sm flex items-center gap-1.5 transition-colors">
                            <i class="fa-solid fa-forward-step"></i> Siguiente
                        </button>
                    @endif
                    @if(auth()->user()?->hasAnyRole(['superadmin', 'administrador']))
                        <button id="btnAdminBuscarHash" type="button" title="Buscar un grupo de varios PDFs con el mismo hash (solo Administrador)"
                            class="h-8 px-2.5 text-xs font-bold bg-indigo-600 hover:bg-indigo-700 text-white rounded-md border border-indigo-700 shadow-sm flex items-center gap-1.5 transition-colors">
                            <i class="fa-solid fa-layer-group"></i> Mismo Hash
                        </button>
                    @endif
                    <button id="btnModo" title="Cambiar tema"
                        class="h-8 px-2.5 text-xs font-semibold bg-[#404040] hover:bg-gray-600 text-white rounded-md border border-gray-700 flex items-center gap-1.5 transition-colors">
                        <i class="fa-solid fa-moon"></i> Oscuro
                    </button>
                    <button id="btnRefrescar" title="Refrescar visor"
                        class="w-8 h-8 flex items-center justify-center bg-[#404040] hover:bg-gray-600 text-white rounded-md border border-gray-700 text-xs transition-colors">
                        <i class="fa-solid fa-sync"></i>
                    </button>
                    <button id="btnCerrarSesion"
                        class="h-8 px-3 text-xs font-bold bg-red-600 hover:bg-red-700 text-white rounded-md border border-red-800 flex items-center gap-1.5 transition-colors">
                        <i class="fa-solid fa-power-off"></i> Salir
                    </button>
                </div>
            </div>

            <!-- FILA 2: Barra de Sellos del PDF actual (Agregar Sello visible pero bloqueado temporalmente + badges de mismo hash) -->
            @if(($modoOperacion ?? 'captura') !== 'muestreo')
                <div id="barraGrupoHash" class="flex items-start gap-2 px-3 py-1.5 rounded-lg bg-slate-200/70 dark:bg-slate-900/70 border border-gray-300 dark:border-gray-700 text-xs">
                    <button id="btnAgregarSello" type="button" disabled
                        class="px-2.5 py-1 text-xs font-bold bg-gray-400 dark:bg-gray-700 text-gray-100 dark:text-gray-400 rounded-md border border-gray-400/70 dark:border-gray-600 shadow-sm flex items-center gap-1 shrink-0 self-start opacity-70 cursor-not-allowed select-none"
                        title="Agregar Sello deshabilitado temporalmente">
                        <i class="fa-solid fa-plus-circle"></i> Agregar Sello
                    </button>
                    <div id="contenedorBotonesHash" class="flex flex-wrap items-center gap-1.5 flex-1 min-w-0"></div>
                    <div id="badgeHashesRotacion" class="hidden shrink-0 self-start px-2.5 py-1 rounded-md bg-amber-100/90 dark:bg-amber-950/70 border border-amber-400 dark:border-amber-700 text-[11px] font-mono text-amber-900 dark:text-amber-200 flex items-center gap-1.5"></div>
                </div>
            @else
                <div id="barraGrupoHash" class="hidden flex items-start gap-2 px-3 py-1.5 rounded-lg bg-slate-200/70 dark:bg-slate-900/70 border border-gray-300 dark:border-gray-700 text-xs">
                    <div id="contenedorBotonesHash" class="flex flex-wrap items-center gap-1.5 flex-1 min-w-0"></div>
                    <div id="badgeHashesRotacion" class="hidden shrink-0 self-start px-2.5 py-1 rounded-md bg-amber-100/90 dark:bg-amber-950/70 border border-amber-400 dark:border-amber-700 text-[11px] font-mono text-amber-900 dark:text-amber-200 flex items-center gap-1.5"></div>
                </div>
            @endif

            <!-- HASTA ABAJO: 9 Inputs de Captura auto-expandibles + Botones 2x2 a la derecha -->
            <div class="w-full relative z-30 flex items-stretch gap-2.5">
                <div id="contenedorSegsSellos" class="flex flex-wrap xl:flex-nowrap items-end gap-1.5 flex-1 min-w-0 bg-white dark:bg-gray-900 p-2.5 rounded-xl border border-gray-300 dark:border-gray-700 shadow-sm overflow-visible">
                    <div class="relative shrink-0 w-[76px]">
                        <div id="menuSelloDel" class="hidden absolute bottom-full mb-1.5 left-0 z-[80] min-w-[260px] max-h-60 overflow-y-auto rounded-lg border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-800 shadow-2xl py-1 text-left"></div>
                        <div class="flex items-center justify-center gap-1 mb-1">
                            <label for="selloDel" class="text-[11px] font-bold text-gray-600 dark:text-gray-300">1. Del.</label>
                            <button type="button" id="btnCambiarDelegacion" tabindex="-1"
                                title="Solicitar autorización para cambiar delegación"
                                class="text-[10px] px-1.5 py-0.5 rounded bg-amber-100 dark:bg-amber-900/60 text-amber-800 dark:text-amber-200 hover:bg-amber-200 dark:hover:bg-amber-800 transition-colors">
                                <i id="icoCandadoDel" class="fa-solid fa-lock"></i>
                            </button>
                        </div>
                        <input type="text" id="selloDel" data-idx="0" maxlength="2" value="" autocomplete="off" readonly
                            class="sello-seg w-full px-1.5 py-2 text-center font-mono font-bold text-base bg-sky-50/80 dark:bg-sky-950/40 border-2 border-sky-300 dark:border-sky-700 rounded-lg focus:border-brand focus:outline-none cursor-not-allowed">
                    </div>
                    <div class="shrink-0 w-[62px]">
                        <label for="selloSecc" class="block text-[11px] font-bold text-gray-600 dark:text-gray-300 mb-1 text-center">2. Secc.</label>
                        <input type="text" id="selloSecc" data-idx="1" maxlength="3" value="" autocomplete="off"
                            class="sello-seg w-full px-1.5 py-2 text-center font-mono font-bold text-base bg-gray-50 dark:bg-gray-800 border-2 border-gray-300 dark:border-gray-600 rounded-lg focus:border-brand focus:bg-white dark:focus:bg-gray-700 focus:outline-none">
                    </div>
                    <div class="shrink-0">
                        <label for="selloLibro" class="block text-[11px] font-bold text-gray-600 dark:text-gray-300 mb-1 text-center">3. Libro</label>
                        <input type="text" id="selloLibro" data-idx="2" maxlength="6" value="" autocomplete="off"
                            data-auto-expand="true" data-min-ch="6" data-max-ch="11"
                            style="width: 6.5ch;"
                            class="sello-seg px-2 py-2 text-center font-mono font-bold text-base bg-gray-50 dark:bg-gray-800 border-2 border-gray-300 dark:border-gray-600 rounded-lg focus:border-brand focus:bg-white dark:focus:bg-gray-700 focus:outline-none transition-[width] duration-100">
                    </div>
                    <div class="relative shrink">
                        <div id="menuSelloTomo" class="hidden absolute bottom-full mb-1.5 left-0 z-[80] min-w-[260px] max-h-60 overflow-y-auto rounded-lg border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-800 shadow-2xl py-1 text-left"></div>
                        <div class="flex items-center justify-center gap-1 mb-1">
                            <label for="selloTomo" class="text-[11px] font-bold text-gray-600 dark:text-gray-300" title="Escribe para filtrar, ↑/↓ para elegir, Tab/Enter para seleccionar o F2 para ver todo">4. Tomo</label>
                            <button type="button" id="btnToggleMenuTomo" tabindex="-1" title="Ver catálogo de Tomos (F2)" class="text-[10px] px-1 rounded bg-sky-100 dark:bg-sky-900/60 text-sky-700 dark:text-sky-300 hover:bg-sky-200">▾</button>
                        </div>
                        <input type="text" id="selloTomo" data-idx="3" maxlength="30" value="" autocomplete="off"
                            data-auto-expand="true" data-min-ch="10" data-max-ch="34"
                            style="width: 10ch;"
                            class="sello-seg max-w-full px-2 py-2 text-center font-mono font-bold text-base bg-gray-50 dark:bg-gray-800 border-2 border-gray-300 dark:border-gray-600 rounded-lg focus:border-brand focus:bg-white dark:focus:bg-gray-700 focus:outline-none transition-[width] duration-100">
                    </div>
                    <div class="shrink-0 w-[60px]">
                        <label for="selloVol" class="block text-[11px] font-bold text-gray-600 dark:text-gray-300 mb-1 text-center">5. Vol.</label>
                        <input type="text" id="selloVol" data-idx="4" maxlength="3" value="" autocomplete="off"
                            class="sello-seg w-full px-1.5 py-2 text-center font-mono font-bold text-base bg-gray-50 dark:bg-gray-800 border-2 border-gray-300 dark:border-gray-600 rounded-lg focus:border-brand focus:bg-white dark:focus:bg-gray-700 focus:outline-none">
                    </div>
                    <div class="relative shrink">
                        <div id="menuSelloFracc" class="hidden absolute bottom-full mb-1.5 left-0 z-[80] min-w-[310px] max-h-60 overflow-y-auto rounded-lg border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-800 shadow-2xl py-1 text-left"></div>
                        <div class="flex items-center justify-center gap-1 mb-1">
                            <label for="selloFracc" class="text-[11px] font-bold text-gray-600 dark:text-gray-300" title="Escribe el número o nombre para filtrar, ↑/↓ para elegir, Tab/Enter para seleccionar o F2 para ver todo">6. Fracc.</label>
                            <span id="badgeNumFracc" class="hidden text-[10px] font-mono font-extrabold px-1.5 rounded bg-emerald-100 dark:bg-emerald-900/60 text-emerald-800 dark:text-emerald-200 border border-emerald-300 dark:border-emerald-700 leading-tight" title="Número/código del fraccionamiento en el catálogo"></span>
                            <button type="button" id="btnToggleMenuFracc" tabindex="-1" title="Ver catálogo de Fraccionamiento (F2)" class="text-[10px] px-1 rounded bg-sky-100 dark:bg-sky-900/60 text-sky-700 dark:text-sky-300 hover:bg-sky-200">▾</button>
                            <label id="wrapChkFraccAuto" class="hidden inline-flex items-center gap-0.5 cursor-pointer select-none"
                                title="Usar fraccionamiento automático según el número de Libro (desmarca para escribir números manualmente)">
                                <input type="checkbox" id="chkFraccAuto" tabindex="-1" checked
                                    class="w-3 h-3 rounded border-sky-400 text-sky-600 focus:ring-0 focus:ring-offset-0 cursor-pointer accent-sky-600">
                                <span class="text-[9px] font-bold text-sky-700 dark:text-sky-300 leading-none">Auto</span>
                            </label>
                        </div>
                        <input type="text" id="selloFracc" data-idx="5" maxlength="55" value="" autocomplete="off"
                            data-auto-expand="true" data-min-ch="12" data-max-ch="44"
                            style="width: 12ch;"
                            class="sello-seg max-w-full px-2 py-2 text-center font-mono font-bold text-base bg-gray-50 dark:bg-gray-800 border-2 border-gray-300 dark:border-gray-600 rounded-lg focus:border-brand focus:bg-white dark:focus:bg-gray-700 focus:outline-none transition-[width] duration-100">
                    </div>
                    <div class="shrink-0 w-[72px]">
                        <label for="selloAnio" class="block text-[11px] font-bold text-gray-600 dark:text-gray-300 mb-1 text-center">7. Año</label>
                        <input type="text" id="selloAnio" data-idx="6" maxlength="4" value="" autocomplete="off"
                            class="sello-seg w-full px-1.5 py-2 text-center font-mono font-bold text-base bg-gray-50 dark:bg-gray-800 border-2 border-gray-300 dark:border-gray-600 rounded-lg focus:border-brand focus:bg-white dark:focus:bg-gray-700 focus:outline-none">
                    </div>
                    <div class="shrink-0 w-[74px]">
                        <label for="selloInscr" class="block text-[11px] font-bold text-gray-600 dark:text-gray-300 mb-1 text-center">8. Inscr.</label>
                        <input type="text" id="selloInscr" data-idx="7" maxlength="4" value="" autocomplete="off"
                            class="sello-seg w-full px-1.5 py-2 text-center font-mono font-bold text-base bg-gray-50 dark:bg-gray-800 border-2 border-gray-300 dark:border-gray-600 rounded-lg focus:border-brand focus:bg-white dark:focus:bg-gray-700 focus:outline-none">
                    </div>
                    <div class="shrink-0 w-[62px]">
                        <label for="selloBis" class="block text-[11px] font-bold text-gray-600 dark:text-gray-300 mb-1 text-center">9. Bis</label>
                        <input type="text" id="selloBis" data-idx="8" maxlength="3" value="" autocomplete="off"
                            class="sello-seg w-full px-1.5 py-2 text-center font-mono font-bold text-base bg-gray-50 dark:bg-gray-800 border-2 border-gray-300 dark:border-gray-600 rounded-lg focus:border-brand focus:bg-white dark:focus:bg-gray-700 focus:outline-none">
                    </div>
                </div>

                <!-- Botones Principales en Cuadrícula 2x2 a la derecha de los inputs -->
                <div class="grid grid-cols-2 gap-1.5 shrink-0 w-[290px]">
                    <button id="btnRenombrar"
                        class="px-3 py-2 text-xs font-bold bg-emerald-600 hover:bg-emerald-700 text-white disabled:opacity-40 disabled:cursor-not-allowed rounded-lg shadow transition-colors flex items-center justify-center gap-1.5">
                        <i class="fa-solid fa-check"></i> Renombrar
                    </button>
                    @if(($modoOperacion ?? 'captura') !== 'muestreo')
                        <button id="btnMoverLibros" type="button"
                            class="px-3 py-2 text-xs font-bold bg-indigo-600 hover:bg-indigo-700 text-white rounded-lg shadow transition-colors flex items-center justify-center gap-1.5"
                            title="Marcar este PDF para mover a Libros (solo registro en BD)">
                            <i class="fa-solid fa-book"></i> Mover a Libros
                        </button>
                        <button id="btnInconsistencia"
                            class="px-3 py-2 text-xs font-bold bg-amber-400 hover:bg-amber-500 text-black rounded-lg border border-amber-500 shadow transition-colors flex items-center justify-center gap-1.5">
                            <i class="fa-solid fa-triangle-exclamation"></i> Inconsistencia
                        </button>
                    @endif
                    <button id="btnLimpiar" title="Limpiar campos"
                        class="px-3 py-2 text-xs font-semibold bg-gray-200 hover:bg-gray-300 dark:bg-gray-700 dark:hover:bg-gray-600 text-gray-700 dark:text-gray-200 rounded-lg border border-gray-300 dark:border-gray-600 transition-colors flex items-center justify-center gap-1.5">
                        <i class="fa-solid fa-eraser"></i> Limpiar
                    </button>
                    @if(($modoOperacion ?? 'captura') !== 'muestreo')
                        <button id="btnCancelarInconsistenciaImagen" type="button"
                            class="hidden col-span-2 px-3 py-1.5 text-xs font-bold bg-red-600 hover:bg-red-700 text-white rounded-lg shadow transition-colors flex items-center justify-center gap-1.5"
                            title="Cancelar envío a inconsistencia de imagen y desbloquear Renombrar">
                            <i class="fa-solid fa-xmark"></i> Cancelar Inconsistencia
                        </button>
                    @endif
                </div>
            </div>
        </div>
    </div>

    <!-- Modal Espera de Autorización en Tiempo Real (envío directo sin doble paso) -->
    <div id="modalPinMaestro" class="fixed inset-0 bg-black/60 flex items-center justify-center z-50 hidden">
        <div
            class="bg-white dark:bg-gray-800 text-gray-900 dark:text-gray-100 rounded-xl shadow-2xl w-[90%] max-w-[400px] p-6 border border-gray-300 dark:border-gray-700">
            <div class="flex items-center gap-3 border-b border-gray-200 dark:border-gray-700 pb-3 mb-4">
                <i class="fa-solid fa-shield-halved text-brand text-2xl"></i>
                <div>
                    <h3 class="font-bold text-lg leading-tight">Autorización</h3>
                </div>
            </div>
            <div id="panelEsperandoResolucion" class="text-center py-4">
                <i class="fa-solid fa-satellite-dish fa-beat-fade text-3xl text-amber-500 mb-3 block"></i>
                <p class="font-bold text-base text-gray-800 dark:text-gray-100" id="lblEstadoPeticionVivo">
                    Enviando petición de autorización al supervisor...
                </p>
                <p class="text-xs text-gray-500 mt-1">
                    La acción continuará automáticamente apenas sea autorizada.
                </p>
            </div>
            <p id="lblPinError" class="text-sm text-red-500 font-semibold mb-4 text-center hidden"></p>
            <div class="flex justify-end gap-2">
                <button id="btnPinCancelar"
                    class="px-4 py-2 bg-gray-200 hover:bg-gray-300 dark:bg-gray-700 dark:hover:bg-gray-600 rounded font-semibold transition-colors">
                    Cancelar
                </button>
            </div>
        </div>
    </div>

    <!-- Modal Confirmación y Alertas Genérico -->
    <div id="modalConfirmacion" class="fixed inset-0 bg-black/60 flex items-center justify-center z-50 hidden">
        <div
            class="bg-white dark:bg-gray-800 text-gray-900 dark:text-gray-100 rounded-lg shadow-xl w-[90%] max-w-[380px] p-5 border border-gray-300 dark:border-gray-700">
            <div class="flex items-center gap-3 border-b border-gray-200 dark:border-gray-700 pb-3 mb-4">
                <i id="iconConfirmacion" class="fa-solid fa-circle-question text-brand text-2xl"></i>
                <h3 id="lblConfirmacionTitulo" class="font-bold text-lg text-gray-800 dark:text-gray-200">Confirmar</h3>
            </div>
            <p id="lblConfirmacionMensaje" class="text-sm text-gray-600 dark:text-gray-400 mb-5">
                ¿Está seguro de realizar esta acción?
            </p>
            <div class="flex justify-end gap-2">
                <button id="btnConfirmarCancelar"
                    class="px-4 py-2 bg-gray-200 hover:bg-gray-300 dark:bg-gray-700 dark:hover:bg-gray-600 rounded font-semibold text-gray-700 dark:text-gray-300 transition-colors">
                    Cancelar
                </button>
                <button id="btnConfirmarAceptar"
                    class="px-4 py-2 bg-brand text-white hover:bg-brand/90 rounded font-semibold transition-colors">
                    Aceptar
                </button>
            </div>
        </div>
    </div>

    <!-- Modal Procesando (Spinner de carga bloqueante) -->
    <div id="modalProcesando" class="fixed inset-0 bg-black/60 flex items-center justify-center z-50 hidden">
        <div
            class="bg-white dark:bg-gray-800 text-gray-900 dark:text-gray-100 rounded-lg shadow-xl w-[90%] max-w-[380px] p-5 border border-gray-300 dark:border-gray-700">
            <div class="flex items-center gap-3 border-b border-gray-200 dark:border-gray-700 pb-3 mb-4">
                <i class="fa-solid fa-spinner fa-spin text-brand text-2xl"></i>
                <h3 id="lblProcesandoTitulo" class="font-bold text-lg text-gray-800 dark:text-gray-200">Procesando...</h3>
            </div>
            <p id="lblProcesandoMensaje" class="text-sm text-gray-600 dark:text-gray-400 mb-2">
                Por favor espere un momento.
            </p>
            <div class="mt-3 pt-3 border-t border-gray-200 dark:border-gray-700 flex flex-wrap items-center justify-end gap-2">
                <button type="button" id="btnCancelarBusquedaPdfPrueba"
                    onclick="document.getElementById('modalProcesando')?.classList.add('hidden');"
                    class="px-3 py-1.5 rounded-lg bg-rose-600 hover:bg-rose-700 text-white font-bold text-xs shadow flex items-center gap-1.5 transition">
                    <i class="fa-solid fa-xmark"></i> Cancelar búsqueda de PDF
                </button>
                <div id="boxAccionVpnCargando" class="hidden">
                    <button type="button" id="btnVpnDesdeCargando"
                        class="px-3 py-1.5 rounded-lg bg-sky-600 hover:bg-sky-700 text-white font-bold text-xs shadow flex items-center gap-1.5 transition">
                        <i class="fa-solid fa-network-wired"></i> Conectar directo por VPN ahora
                    </button>
                </div>
            </div>
        </div>
    </div>

    <!-- Modal Selección de Sesión (Directorio y Delegación) -->
    <div id="modalSeleccionSesion" class="fixed inset-0 bg-black/60 flex items-center justify-center z-50 hidden">
        <div
            class="bg-white dark:bg-gray-800 text-gray-900 dark:text-gray-100 rounded-lg shadow-xl w-[90%] max-w-[700px] p-6 max-h-[90vh] flex flex-col border border-gray-300 dark:border-gray-700">
            <!-- Cabecera -->
            <div class="flex justify-between items-center border-b border-gray-200 dark:border-gray-700 pb-3 mb-4">
                <div>
                    <h3 class="font-bold text-xl flex items-center gap-2">
                        <i class="fa-solid fa-folder-tree text-amber-500"></i> Selección de Directorio de Trabajo
                    </h3>
                    <p class="text-xs text-gray-500 dark:text-gray-400 mt-1" id="lblUsuarioSesion">
                        Usuario: Administrador
                    </p>
                </div>
                <button id="btnSesionRefrescar" title="Refrescar Directorios"
                    class="p-2 hover:bg-gray-100 dark:hover:bg-gray-700 rounded transition-colors text-gray-600 dark:text-gray-300">
                    <i class="fa-solid fa-arrows-rotate text-lg"></i>
                </button>
            </div>

            <!-- Contenido dividido en tres paneles: Directorios/Entregas, Delegaciones y Filtro de Municipio/Localidad -->
            <div class="grid grid-cols-1 md:grid-cols-3 gap-4 flex-grow overflow-y-auto mb-4 min-h-[300px]">
                <!-- Panel 1: Directorios / Rutas PDF Configuradas -->
                <div
                    class="flex flex-col border border-gray-200 dark:border-gray-700 rounded p-3 bg-gray-50 dark:bg-gray-900/30">
                    <h4 class="font-bold text-xs text-gray-500 dark:text-gray-400 mb-2 uppercase tracking-wider">
                        1. Rutas y Entregas PDF (Stellum)
                    </h4>
                    <div id="lstDirectorios"
                        class="flex-grow overflow-y-auto divide-y divide-gray-200 dark:divide-gray-700 max-h-[260px]">
                        <!-- Lista de directorios inyectada por JS -->
                    </div>
                </div>

                <!-- Panel 2: Delegaciones -->
                <div
                    class="flex flex-col border border-gray-200 dark:border-gray-700 rounded p-3 bg-gray-50 dark:bg-gray-900/30">
                    <h4 class="font-bold text-xs text-gray-500 dark:text-gray-400 mb-2 uppercase tracking-wider">
                        2. Delegaciones Disponibles
                    </h4>
                    <div id="lstDelegaciones"
                        class="flex-grow overflow-y-auto divide-y divide-gray-200 dark:divide-gray-700 max-h-[260px]">
                        <!-- Lista de delegaciones inyectada por JS -->
                    </div>
                </div>

                <!-- Panel 3: Catálogo de Municipios y Localidades (Seeders) -->
                <div
                    class="flex flex-col border border-gray-200 dark:border-gray-700 rounded p-3 bg-gray-50 dark:bg-gray-900/30">
                    <h4 class="font-bold text-xs text-gray-500 dark:text-gray-400 mb-2 uppercase tracking-wider">
                        3. Catálogo Municipio / Localidad
                    </h4>
                    <select id="selMunicipioFiltro" class="w-full px-2.5 py-1.5 mb-2 text-xs rounded border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-800">
                        <option value="">-- Seleccione Municipio (001-125) --</option>
                    </select>
                    <input type="text" id="txtBuscarLocalidad" placeholder="Filtrar localidad o clave..."
                        class="w-full px-2.5 py-1.5 mb-2 text-xs rounded border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-800">
                    <div id="lstLocalidades"
                        class="flex-grow overflow-y-auto divide-y divide-gray-200 dark:divide-gray-700 max-h-[175px] text-xs">
                        <div class="text-gray-400 p-3 text-center">Seleccione un municipio para ver sus localidades.</div>
                    </div>
                </div>
            </div>

            <!-- Footer: Estado de conexión y acciones -->
            <div
                class="border-t border-gray-200 dark:border-gray-700 pt-4 flex flex-col sm:flex-row justify-between items-center gap-4">
                <div id="lblEstadoConexion" class="text-sm font-semibold text-gray-500">
                    Seleccione un directorio de trabajo.
                </div>
                <div class="flex gap-2 w-full sm:w-auto justify-end">
                    <button id="btnSesionCancelar"
                        class="px-5 py-2 bg-gray-200 hover:bg-gray-300 dark:bg-gray-700 dark:hover:bg-gray-600 rounded font-semibold transition-colors w-full sm:w-auto">
                        Cancelar
                    </button>
                    <button id="btnComenzar" disabled
                        class="px-5 py-2 bg-brand text-white hover:bg-brand/90 disabled:opacity-50 disabled:cursor-not-allowed rounded font-semibold transition-colors w-full sm:w-auto flex items-center justify-center gap-2">
                        <i class="fa-solid fa-play"></i> Comenzar
                    </button>
                </div>
            </div>
        </div>
    </div>

    <!-- Input selector de archivo oculto -->
    <input type="file" id="fileSelector" accept="application/pdf" class="hidden">

    <script>
        // ==============================
        // CATÁLOGOS INYECTADOS DESDE LARAVEL
        // ==============================
        const catalogoAnios = @json($anios).map(String);
        const catalogoDelegaciones = @json($delegaciones);
        const catalogoMunicipios = @json($municipios ?? []);
        const usuarioNombre = "{{ Auth::user()->name ?? 'Administrador' }}";
        const usuarioId = {{ Auth::id() ?? 'null' }};

        // Configuración de Directorios y Entregas de Trabajo (desde config/captura_pdf.php)
        const directoriosPorDefecto = @json($directoriosPorDefecto ?? []);

        let directoriosConfig = directoriosPorDefecto.length > 0 ? directoriosPorDefecto : (JSON.parse(localStorage.getItem('val_directorios_config')) || []);

        // Inicializar selector de Municipios y Localidades
        document.addEventListener('DOMContentLoaded', () => {
            const selMun = document.getElementById('selMunicipioFiltro');
            const txtLoc = document.getElementById('txtBuscarLocalidad');
            const lstLoc = document.getElementById('lstLocalidades');

            if (selMun && catalogoMunicipios.length > 0) {
                catalogoMunicipios.forEach(m => {
                    const opt = document.createElement('option');
                    opt.value = m.id;
                    opt.textContent = `${m.clave} - ${m.nombre}`;
                    selMun.appendChild(opt);
                });

                async function cargarLocalidades() {
                    const munId = selMun.value;
                    const q = txtLoc ? txtLoc.value.trim() : '';
                    if (!munId && !q) {
                        lstLoc.innerHTML = '<div class="text-gray-400 p-3 text-center">Seleccione un municipio para ver sus localidades.</div>';
                        return;
                    }
                    lstLoc.innerHTML = '<div class="text-blue-500 p-3 text-center"><i class="fa-solid fa-spinner fa-spin mr-1"></i> Cargando localidades...</div>';
                    try {
                        const res = await fetch(`/captura/localidades?municipio_id=${encodeURIComponent(munId)}&q=${encodeURIComponent(q)}`);
                        const data = await res.json();
                        if (!data.localidades || data.localidades.length === 0) {
                            lstLoc.innerHTML = '<div class="text-gray-400 p-3 text-center">Sin localidades encontradas.</div>';
                            return;
                        }
                        lstLoc.innerHTML = data.localidades.map(l => `
                            <div class="px-2.5 py-1.5 hover:bg-gray-100 dark:hover:bg-gray-700 flex justify-between items-center">
                                <span class="font-medium text-gray-800 dark:text-gray-200">${l.nombre}</span>
                                <span class="px-1.5 py-0.5 bg-sky-100 dark:bg-sky-900 text-sky-800 dark:text-sky-200 rounded font-mono text-[11px]">${l.clave}</span>
                            </div>
                        `).join('');
                    } catch (e) {
                        lstLoc.innerHTML = '<div class="text-red-500 p-3 text-center">Error al consultar localidades.</div>';
                    }
                }

                selMun.addEventListener('change', cargarLocalidades);
                if (txtLoc) txtLoc.addEventListener('input', cargarLocalidades);
            }
        });
        let dirSeleccionado = null;
        let delSeleccionada = null;
        let tempDirSeleccionado = null;
        let tempDelSeleccionada = null;

        // ==============================
        // ESTADO DE SESIÓN DE TRABAJO (conectado al servidor)
        // ==============================
        let loteActualId = null;       // ID en tabla lotes_captura
        let loteActualNombre = '';     // Nombre del lote (ej. "Lote 1")
        let loteRutaRelativa = '';     // Ruta relativa dentro del disco
        let listaPdfs = [];            // Lista de archivos [{ruta, nombre}]
        let indiceActual = 0;          // Índice del PDF actual en la lista
        let historialCapturas = [];    // Historial de nombres capturados para doble confirmación
        let accionEnEspera = '';       // "Renombrar" o "Duplicar" (para confirmar)
        let pdfFueRenombrado = false;  // Indica si el PDF actual fue renombrado

        // Elementos del DOM
        const btnModo = document.getElementById('btnModo');
        const htmlEl = document.documentElement;
        const btnPantallaCompleta = document.getElementById('btnPantallaCompleta');
        const rbRegla1 = document.getElementById('rbRegla1');
        const rbRegla2 = document.getElementById('rbRegla2');
        const lblEstado = document.getElementById('lblEstado');
        const txtNombre = document.getElementById('txtNombre');
        const btnConfig = document.getElementById('btnConfig');
        const btnInconsistencia = document.getElementById('btnInconsistencia');
        const lblTotalPdf = document.getElementById('lblTotalPdf');

        // Modales
        const modalPinMaestro = document.getElementById('modalPinMaestro');
        const txtPinMaestro = document.getElementById('txtPinMaestro');
        const btnPinCancelar = document.getElementById('btnPinCancelar');
        const btnPinAceptar = document.getElementById('btnPinAceptar');

        const modalSeleccionSesion = document.getElementById('modalSeleccionSesion');
        const lblUsuarioSesion = document.getElementById('lblUsuarioSesion');
        const btnSesionRefrescar = document.getElementById('btnSesionRefrescar');
        const btnSesionCancelar = document.getElementById('btnSesionCancelar');
        const btnComenzar = document.getElementById('btnComenzar');

        // ==================================================
        // LOGICA DE AUTORIZACIÓN EN TIEMPO REAL (SIN PIN)
        // ==================================================
        let pinResolve = null;
        let pollPeticionTimer = null;
        let tipoPeticionActual = 'Inconsistencia';
        let accionSolicitadaActual = 'Mover archivo a Inconsistencias';

        function limpiarTimerPeticion() {
            if (pollPeticionTimer) {
                clearInterval(pollPeticionTimer);
                pollPeticionTimer = null;
            }
        }

        function solicitarPinMaestro(tipoPeticion = 'Inconsistencia', accionSolicitada = null, motivoInicial = '') {
            return new Promise((resolve) => {
                pinResolve = resolve;
                tipoPeticionActual = tipoPeticion || 'Inconsistencia';
                accionSolicitadaActual = accionSolicitada || (
                    tipoPeticionActual === 'Cambio de delegación'
                        ? 'Autorizar cambio de delegación en captura'
                        : (tipoPeticionActual === 'Posponer PDF'
                            ? 'Autorizar posponer (skipear) PDF para revisar en el siguiente turno'
                            : (tipoPeticionActual === 'Eliminar PDF'
                                ? 'Autorizar marcar PDF duplicado como eliminar (solo en BD)'
                                : 'Mover archivo a Inconsistencias'))
                );
                limpiarTimerPeticion();
                document.getElementById('lblPinError')?.classList.add('hidden');
                const lblVivo = document.getElementById('lblEstadoPeticionVivo');
                if (lblVivo) lblVivo.innerText = 'Enviando petición de autorización al supervisor...';
                modalPinMaestro?.classList.remove('hidden');
                procesarPin(motivoInicial);
            });
        }

        async function procesarPin(motivoDirecto = '') {
            const pdfActual = (listaPdfs && listaPdfs[indiceActual]) ? listaPdfs[indiceActual] : null;
            const motivo = String(motivoDirecto || '').trim() || `${tipoPeticionActual} solicitada en estación de captura`;

            try {
                const resp = await fetch("{{ route('admin.autorizaciones.solicitar') }}", {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').getAttribute('content'),
                        'Accept': 'application/json'
                    },
                    body: JSON.stringify({
                        tipo_peticion: tipoPeticionActual,
                        accion_solicitada: accionSolicitadaActual,
                        disco: dirSeleccionado ? dirSeleccionado.id : 'irec',
                        lote: loteActualNombre || 'Lote',
                        archivo_nombre: pdfActual ? (pdfActual.nombre + '.pdf') : '-',
                        ruta_origen: pdfActual ? (pdfActual.ruta_origen || pdfActual.ruta || null) : null,
                        motivo: motivo
                    })
                });
                const data = await resp.json();
                if (!data.ok) throw new Error(data.mensaje || 'Error al enviar solicitud');

                const peticionId = data.peticion_id;
                const lblVivo = document.getElementById('lblEstadoPeticionVivo');
                if (lblVivo) lblVivo.innerText = `Petición #${peticionId} enviada. Esperando al supervisor...`;

                pollPeticionTimer = setInterval(async () => {
                    try {
                        const rEst = await fetch(`/captura/autorizaciones/${peticionId}/estado`);
                        const dEst = await rEst.json();
                        if (dEst.estado === 'autorizada') {
                            limpiarTimerPeticion();
                            modalPinMaestro?.classList.add('hidden');
                            if (pinResolve) pinResolve(true);
                        } else if (dEst.estado === 'rechazada') {
                            limpiarTimerPeticion();
                            const errEl = document.getElementById('lblPinError');
                            if (errEl) {
                                errEl.innerText = `Solicitud rechazada por ${dEst.supervisor || 'Supervisor'}: ${dEst.comentario_resolucion || ''}`;
                                errEl.classList.remove('hidden');
                            }
                            setTimeout(() => {
                                modalPinMaestro?.classList.add('hidden');
                                if (pinResolve) pinResolve(false);
                            }, 2000);
                        }
                    } catch (e) {}
                }, 2000);
            } catch (err) {
                const errEl = document.getElementById('lblPinError');
                if (errEl) {
                    errEl.innerText = err.message;
                    errEl.classList.remove('hidden');
                }
            }
        }

        function cancelarPin() {
            limpiarTimerPeticion();
            modalPinMaestro?.classList.add('hidden');
            if (pinResolve) pinResolve(false);
        }

        btnPinCancelar?.addEventListener('click', cancelarPin);

        // ==================================================
        // LOGICA CONFIRMACIÓN Y ALERTAS
        // ==================================================
        let confirmacionResolve = null;

        function solicitarConfirmacion(titulo, mensaje, icono = 'fa-circle-question', colorIcono = 'text-brand', mostrarCancelar = true) {
            return new Promise((resolve) => {
                confirmacionResolve = resolve;
                document.getElementById('lblConfirmacionTitulo').innerText = titulo;
                document.getElementById('lblConfirmacionMensaje').innerText = mensaje;

                const iconoEl = document.getElementById('iconConfirmacion');
                iconoEl.className = `fa-solid ${icono} ${colorIcono} text-2xl`;

                const btnCancelar = document.getElementById('btnConfirmarCancelar');
                if (mostrarCancelar) {
                    btnCancelar.classList.remove('hidden');
                } else {
                    btnCancelar.classList.add('hidden');
                }

                document.getElementById('modalConfirmacion').classList.remove('hidden');
            });
        }

        document.getElementById('btnConfirmarAceptar').addEventListener('click', () => {
            document.getElementById('modalConfirmacion').classList.add('hidden');
            if (confirmacionResolve) confirmacionResolve(true);
        });

        document.getElementById('btnConfirmarCancelar').addEventListener('click', () => {
            document.getElementById('modalConfirmacion').classList.add('hidden');
            if (confirmacionResolve) confirmacionResolve(false);
        });

        // ==================================================
        // SELECCIÓN DE SESIÓN
        // ==================================================
         function abrirSeleccionSesion() {
             lblUsuarioSesion.innerText = "Usuario: " + usuarioNombre;
             tempDirSeleccionado = null;
             tempDelSeleccionada = null;
             btnComenzar.disabled = true;
             document.getElementById('lblEstadoConexion').innerText = "Seleccione un directorio de trabajo.";
             document.getElementById('lblEstadoConexion').className = "text-sm font-semibold text-gray-500";
 
             renderDirectorios();
             document.getElementById('lstDelegaciones').innerHTML = '<div class="text-gray-400 text-sm p-4 text-center">Seleccione un directorio primero.</div>';
 
             modalSeleccionSesion.classList.remove('hidden');
         }

        /**
         * Renderiza dinámicamente la lista de directorios configurados en el panel izquierdo
         * del modal de selección de sesión de trabajo.
         */
        function renderDirectorios() {
            const lst = document.getElementById('lstDirectorios');
            lst.innerHTML = '';
            directoriosConfig.forEach(dir => {
                const btn = document.createElement('button');
                btn.className = "w-full text-left px-4 py-3 hover:bg-gray-100 dark:hover:bg-gray-700/50 transition-colors flex items-center justify-between group rounded border-b border-gray-100 dark:border-gray-800";
                btn.innerHTML = `
                    <div class="flex items-center gap-3">
                        <i class="fa-solid fa-folder text-amber-500 text-lg"></i>
                        <div>
                            <span class="font-bold block text-sm text-gray-800 dark:text-gray-200">${dir.nombre}</span>
                            <span class="text-xs text-gray-500 font-mono">${dir.ruta}</span>
                        </div>
                    </div>
                    <i class="fa-solid fa-chevron-right text-gray-300 group-hover:text-gray-500 transition-colors"></i>
                `;
                btn.addEventListener('click', () => selectDirectorio(dir, btn));
                lst.appendChild(btn);
            });
        }

        /**
         * Maneja la selección de un directorio de trabajo específico.
         * Restablece la delegación activa y actualiza el estado de la conexión.
         * 
         * @param {object} dir - El directorio seleccionado.
         * @param {HTMLElement} element - El botón HTML clickeado para aplicarle estilos de enfoque.
         */
        function selectDirectorio(dir, element) {
            document.querySelectorAll('#lstDirectorios button').forEach(el => el.classList.remove('bg-brand/10', 'border-l-4', 'border-brand'));
            element.classList.add('bg-brand/10', 'border-l-4', 'border-brand');

            tempDirSeleccionado = dir;
            tempDelSeleccionada = null;
            btnComenzar.disabled = true;

            const lblConexion = document.getElementById('lblEstadoConexion');
            lblConexion.innerText = "Seleccione una delegación.";
            lblConexion.className = "text-sm font-semibold text-gray-500";

            renderDelegaciones();
        }

        /**
         * Renderiza la lista de delegaciones disponibles en el panel derecho del modal
         * una vez que se ha seleccionado un directorio de trabajo principal.
         */
        function renderDelegaciones() {
            const lst = document.getElementById('lstDelegaciones');
            lst.innerHTML = '';
            catalogoDelegaciones.forEach(del => {
                const btn = document.createElement('button');
                btn.className = "w-full text-left px-4 py-2.5 hover:bg-gray-100 dark:hover:bg-gray-700/50 transition-colors flex items-center justify-between group rounded border-b border-gray-100 dark:border-gray-800";
                btn.innerHTML = `
                    <div class="flex items-center gap-3">
                        <i class="fa-solid fa-building text-sky-500"></i>
                        <div>
                            <span class="font-semibold block text-sm text-gray-800 dark:text-gray-200">${del.nombre}</span>
                            <span class="text-xs text-gray-500">Clave: ${del.clave}</span>
                        </div>
                    </div>
                    <i class="fa-solid fa-chevron-right text-gray-300 group-hover:text-gray-500 transition-colors"></i>
                `;
                btn.addEventListener('click', () => selectDelegacion(del, btn));
                lst.appendChild(btn);
            });
        }

        /**
         * Maneja el evento de selección de una delegación.
         * Confirma la conexión al directorio y habilita el botón de inicio de sesión.
         * 
         * @param {object} del - La delegación seleccionada.
         * @param {HTMLElement} element - El botón HTML seleccionado para aplicarle estilos de enfoque.
         */
        function selectDelegacion(del, element) {
            if (!tempDirSeleccionado) return;

            document.querySelectorAll('#lstDelegaciones button').forEach(el => el.classList.remove('bg-brand/10', 'border-l-4', 'border-brand'));
            element.classList.add('bg-brand/10', 'border-l-4', 'border-brand');

            tempDelSeleccionada = del;

            // Simulación de verificación de conexión del directorio
            const lblConexion = document.getElementById('lblEstadoConexion');
            lblConexion.innerText = `✔ Conexión exitosa a ${del.nombre}`;
            lblConexion.className = "text-sm font-semibold text-green-600 dark:text-green-400";

            btnComenzar.disabled = false;
        }

        btnComenzar.addEventListener('click', async () => {
            if (!tempDirSeleccionado || !tempDelSeleccionada) return;

            dirSeleccionado = tempDirSeleccionado;
            delSeleccionada = tempDelSeleccionada;

            // Guardar la configuración de sesión en localStorage
            localStorage.setItem('val_ultimo_directorio_id', dirSeleccionado.id);
            localStorage.setItem('val_ultima_delegacion_id', delSeleccionada.id);
            localStorage.setItem('val_delegacion_nombre', delSeleccionada.nombre);
            localStorage.setItem('val_delegacion_clave', delSeleccionada.clave);
            localStorage.setItem('val_directorio_nombre', dirSeleccionado.nombre);

            aplicarReglasDeDirectorio(dirSeleccionado);
            modalSeleccionSesion.classList.add('hidden');

            // Activar pantalla completa (requiere gesto de usuario)
            if (!document.fullscreenElement) {
                document.documentElement.requestFullscreen().then(() => {
                    const btnPC = document.getElementById('btnPantallaCompleta');
                    if (btnPC) btnPC.innerHTML = '<i class="fa-solid fa-compress"></i> Ventana';
                }).catch(() => {});
            }

            // Buscar lote libre en el servidor
            await cargarLoteDesdeServidor();
        });

        // ==================================================
        // CONTEXTO DE EJECUCIÓN PARA PROCESOS EXTERNOS
        // ==================================================
        const ctx = {
            get listaPdfs() { return listaPdfs; },
            set listaPdfs(v) { listaPdfs = v; },
            get indiceActual() { return indiceActual; },
            set indiceActual(v) { indiceActual = v; },
            get dirSeleccionado() { return dirSeleccionado; },
            set dirSeleccionado(v) { dirSeleccionado = v; },
            get delSeleccionada() { return delSeleccionada; },
            set delSeleccionada(v) { delSeleccionada = v; },
            get loteActualId() { return loteActualId; },
            set loteActualId(v) { loteActualId = v; },
            get loteActualNombre() { return loteActualNombre; },
            set loteActualNombre(v) { loteActualNombre = v; },
            get loteRutaRelativa() { return loteRutaRelativa; },
            set loteRutaRelativa(v) { loteRutaRelativa = v; },
            get historialCapturas() { return historialCapturas; },
            set historialCapturas(v) { historialCapturas = v; },
            get accionEnEspera() { return accionEnEspera; },
            set accionEnEspera(v) { accionEnEspera = v; },
            get pdfFueRenombrado() { return pdfFueRenombrado; },
            set pdfFueRenombrado(v) { pdfFueRenombrado = v; },

            txtNombre: txtNombre,
            lblEstado: lblEstado,
            lblTotalPdf: lblTotalPdf,
            rbRegla1: rbRegla1,
            rbRegla2: rbRegla2,
            nudPagina: document.getElementById('nudPagina'),
            catalogoAnios: catalogoAnios,

            solicitarPinMaestro: solicitarPinMaestro,
            solicitarConfirmacion: solicitarConfirmacion,
            abrirSeleccionSesion: abrirSeleccionSesion
        };

        // Redirigir la carga inicial de lote desde la sesión
        async function cargarLoteDesdeServidor() {
            await CapturaProcesos.cargarLoteDesdeServidor(ctx);
        }

        // Envoltura de validación para los listeners locales
        function validarInput() {
            return CapturaProcesos.validarInput(ctx);
        }

        btnSesionCancelar.addEventListener('click', () => {
            modalSeleccionSesion.classList.add('hidden');
        });

        btnSesionRefrescar.addEventListener('click', () => {
            tempDirSeleccionado = null;
            tempDelSeleccionada = null;
            btnComenzar.disabled = true;
            document.getElementById('lblEstadoConexion').innerText = "Seleccione un directorio de trabajo.";
            document.getElementById('lblEstadoConexion').className = "text-sm font-semibold text-gray-500";
            renderDirectorios();
            document.getElementById('lstDelegaciones').innerHTML = '<div class="text-gray-400 text-sm p-4 text-center">Seleccione un directorio primero.</div>';
        });

        function aplicarReglasDeDirectorio(dir) {
            // Un-check visual de reglas
            if (rbRegla1) rbRegla1.checked = false;
            if (rbRegla2) rbRegla2.checked = false;

            if (dir && dir.reglas) {
                if (dir.reglas.includes('Regla1')) {
                    if (rbRegla1) {
                        rbRegla1.checked = true;
                        rbRegla1.dispatchEvent(new Event('change'));
                    }
                } else if (dir.reglas.includes('Regla2')) {
                    if (rbRegla2) {
                        rbRegla2.checked = true;
                        rbRegla2.dispatchEvent(new Event('change'));
                    }
                }
            }
        }

        // Elementos del dropdown del engranaje
        const dropdownConfig = document.getElementById('dropdownConfig');
        const btnOptSesion = document.getElementById('btnOptSesion');
        const btnOptReglas = document.getElementById('btnOptReglas');
        const panelReglas = document.getElementById('panelReglas');

        // Toggle del menú flotante de configuración (eliminado para capturistas)
        btnConfig?.addEventListener('click', (e) => {
            e.stopPropagation();
            dropdownConfig?.classList.toggle('hidden');
        });

        document.addEventListener('click', () => {
            dropdownConfig?.classList.add('hidden');
        });

        btnOptSesion?.addEventListener('click', () => {
            abrirSeleccionSesion();
        });

        btnOptReglas?.addEventListener('click', () => {
            panelReglas?.classList.toggle('invisible');
            panelReglas?.classList.toggle('pointer-events-none');
        });

        // Registrar triggers de botones y acciones del flujo
        document.getElementById('btnRenombrar')?.addEventListener('click', () => CapturaProcesos.procesarRenombrar(ctx));
        document.getElementById('btnAgregarSello')?.addEventListener('click', () => CapturaProcesos.agregarSelloAlPdfActual(ctx));
        document.getElementById('btnMoverLibros')?.addEventListener('click', () => CapturaProcesos.moverLibros(ctx));
        document.getElementById('btnPosponerPdf')?.addEventListener('click', () => CapturaProcesos.posponerPdf(ctx));
        // document.getElementById('btnDuplicar')?.addEventListener('click', () => CapturaProcesos.procesarDuplicar(ctx));
        document.getElementById('btnLimpiar')?.addEventListener('click', () => CapturaProcesos.reiniciarCaptura(ctx));
        document.getElementById('btnRefrescar')?.addEventListener('click', () => {
            window.location.reload();
        });
        document.getElementById('btnCerrarSesion')?.addEventListener('click', () => CapturaProcesos.cerrarSesion(ctx));
        document.getElementById('btnConexionVpn')?.addEventListener('click', () => {
            if (typeof CapturaProcesos.toggleConexionDirectaVpn === 'function') {
                CapturaProcesos.toggleConexionDirectaVpn(ctx);
            }
        });
        document.getElementById('btnVpnDesdeCargando')?.addEventListener('click', () => {
            if (typeof CapturaProcesos.toggleConexionDirectaVpn === 'function') {
                CapturaProcesos.toggleConexionDirectaVpn(ctx, true);
            }
        });

        // Botones exclusivos de Administrador / Superadmin (Siguiente PDF y Buscar grupo por mismo Hash)
        async function ejecutarAccionAdminPdf(url, mensajeCarga) {
            const modalProc = document.getElementById('modalProcesando');
            const lblProc = document.getElementById('lblProcesandoMensaje');
            if (modalProc && lblProc) {
                lblProc.innerText = mensajeCarga;
                modalProc.classList.remove('hidden');
            }
            try {
                const resp = await fetch(url, {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'Accept': 'application/json',
                        'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content || ''
                    },
                    body: JSON.stringify({})
                });
                const data = await resp.json();
                console.log('[Captura-IREC] Respuesta acción admin:', data);
                if (!resp.ok || !data.ok) {
                    throw new Error(data.mensaje || 'No se pudo obtener el PDF.');
                }
                if (data.delegacion) {
                    ctx.delSeleccionada = data.delegacion;
                }
                if (ctx.colaPrefetch && ctx.colaPrefetch.resp && ctx.colaPrefetch.resp.lote_id === data.lote_id && ctx.colaPrefetch.blobUrl) {
                    ctx.blobPrecargadoActual = ctx.colaPrefetch.blobUrl;
                    ctx.blobPrecargadoMeta = ctx.colaPrefetch.meta || null;
                } else {
                    ctx.blobPrecargadoActual = null;
                    ctx.blobPrecargadoMeta = null;
                }
                ctx.colaPrefetch = null;
                ctx.loteActualId = data.lote_id;
                ctx.loteActualNombre = data.lote;
                ctx.eleccionDuplicadoBloqueada = false;
                ctx.listaPdfs = data.archivos || [];
                ctx.indiceActual = 0;
                ctx.lblTotalPdf.innerText = ctx.delSeleccionada ? ctx.delSeleccionada.nombre : 'Delegación';
                CapturaProcesos.reiniciarCaptura(ctx);
                CapturaProcesos.cargarPdfActual(ctx);
            } catch (err) {
                if (modalProc) modalProc.classList.add('hidden');
                ctx.lblEstado.innerHTML = `<span class="text-red-500 font-bold">${err.message}</span>`;
            }
        }

        document.getElementById('btnAdminSiguiente')?.addEventListener('click', () => {
            if (window.ES_ADMIN_CAPTURA) {
                ejecutarAccionAdminPdf("{{ route('admin.captura.adminSiguiente') }}", "Buscando siguiente PDF...");
            } else {
                CapturaProcesos.posponerPdf(ctx);
            }
        });
        document.getElementById('btnAdminBuscarHash')?.addEventListener('click', () => {
            ejecutarAccionAdminPdf("{{ route('admin.captura.adminBuscarMismoHash') }}", "Buscando grupo de PDFs con el mismo hash...");
        });

        // =========================================================================
        // ROTACIÓN FÍSICA DE PÁGINA CON DETECCIÓN DE PÁGINA, DIRECCIÓN Y VISTA PREVIA
        // =========================================================================
        (function initControlRotacionPagina() {
            if (typeof window.pdfjsLib !== 'undefined' && window.pdfjsLib.GlobalWorkerOptions) {
                window.pdfjsLib.GlobalWorkerOptions.workerSrc = 'https://cdnjs.cloudflare.com/ajax/libs/pdf.js/3.11.174/pdf.worker.min.js';
            }

            let pdfDocCache = null;
            let pdfBlobUrlCache = null;
            let paginaSeleccionadaRotar = 1;
            let totalPaginasDetectadas = 1;
            let gradosSeleccionadosRotar = 90; // +90° (derecha) por defecto

            const nudPagVisor = document.getElementById('nudPagina');
            const lblTotVisor = document.getElementById('lblTotalPaginasVisor');
            const visorIframe = document.getElementById('pdfViewer');

            function obtenerTotalPaginasActual() {
                const pdf = (ctx.listaPdfs && ctx.listaPdfs[ctx.indiceActual]) ? ctx.listaPdfs[ctx.indiceActual] : null;
                return Math.max(1, parseInt(pdf?.paginas || totalPaginasDetectadas || 1, 10) || 1);
            }

            function navegarVisorAPagina(numPag) {
                const total = obtenerTotalPaginasActual();
                const pag = Math.min(total, Math.max(1, parseInt(numPag, 10) || 1));
                if (nudPagVisor) {
                    nudPagVisor.value = String(pag);
                    nudPagVisor.max = String(total);
                }
                if (lblTotVisor) {
                    lblTotVisor.textContent = `/ ${total}`;
                }
                if (visorIframe && visorIframe.dataset.blobUrl) {
                    visorIframe.src = `${visorIframe.dataset.blobUrl}#page=${pag}`;
                }
                return pag;
            }

            document.getElementById('btnPagAnteriorVisor')?.addEventListener('click', () => {
                const actual = parseInt(nudPagVisor?.value || '1', 10) || 1;
                if (actual > 1) navegarVisorAPagina(actual - 1);
            });
            document.getElementById('btnPagSiguienteVisor')?.addEventListener('click', () => {
                const actual = parseInt(nudPagVisor?.value || '1', 10) || 1;
                const total = obtenerTotalPaginasActual();
                if (actual < total) navegarVisorAPagina(actual + 1);
            });
            nudPagVisor?.addEventListener('change', () => {
                navegarVisorAPagina(nudPagVisor.value);
            });

            // Detecta en qué página está el usuario (desde hash #page=X del visor o el control Pág)
            function detectarPaginaActualUsuario() {
                try {
                    const srcActual = visorIframe?.src || '';
                    const matchHash = srcActual.match(/[#&]page=(\d+)/i);
                    if (matchHash && matchHash[1]) {
                        return Math.max(1, parseInt(matchHash[1], 10));
                    }
                } catch (e) {}
                return Math.max(1, parseInt(nudPagVisor?.value || '1', 10) || 1);
            }

            window.mostrarResumenHashRotacion = function () {
                const badge = document.getElementById('badgeHashesRotacion');
                if (badge) {
                    badge.classList.add('hidden');
                    badge.innerHTML = '';
                }
            };

            function actualizarBotonesDireccionUI() {
                const mapa = [
                    { id: 'btnDirRotarIzq', grados: -90 },
                    { id: 'btnDirRotarDer', grados: 90 },
                    { id: 'btnDirRotar180', grados: 180 },
                ];
                mapa.forEach(item => {
                    const btn = document.getElementById(item.id);
                    if (!btn) return;
                    const activo = gradosSeleccionadosRotar === item.grados;
                    btn.className = activo
                        ? 'flex-1 py-2 px-3 rounded-xl font-extrabold text-xs bg-amber-500 text-slate-950 border-2 border-amber-400 shadow-md flex items-center justify-center gap-1.5 transition'
                        : 'flex-1 py-2 px-3 rounded-xl font-bold text-xs bg-gray-100 hover:bg-gray-200 text-gray-700 border border-gray-300 dark:bg-slate-800 dark:hover:bg-slate-700 dark:text-slate-200 dark:border-slate-600 flex items-center justify-center gap-1.5 transition';
                });

                const lblDirCentro = document.getElementById('lblIndicadorDireccionCentro');
                if (lblDirCentro) {
                    if (gradosSeleccionadosRotar === -90) {
                        lblDirCentro.innerHTML = '<i class="fa-solid fa-rotate-left text-lg text-amber-500 dark:text-amber-400"></i><span>-90° Izquierda</span>';
                    } else if (gradosSeleccionadosRotar === 180) {
                        lblDirCentro.innerHTML = '<i class="fa-solid fa-arrows-rotate text-lg text-amber-500 dark:text-amber-400"></i><span>180° Invertir</span>';
                    } else {
                        lblDirCentro.innerHTML = '<i class="fa-solid fa-rotate-right text-lg text-amber-500 dark:text-amber-400"></i><span>+90° Derecha</span>';
                    }
                }
            }

            async function renderizarVistaPreviaCanvas() {
                const canvasActual = document.getElementById('canvasRotarActual');
                const canvasPreview = document.getElementById('canvasRotarPreview');
                const fallbackActual = document.getElementById('fallbackRotarActual');
                const fallbackPreview = document.getElementById('fallbackRotarPreview');
                const cardFallbackPreview = document.getElementById('cardVectorFallbackPreview');
                const lblPagModal = document.getElementById('lblPaginaModalRotar');

                if (lblPagModal) {
                    lblPagModal.textContent = `Página ${paginaSeleccionadaRotar} de ${totalPaginasDetectadas}`;
                }

                actualizarBotonesDireccionUI();

                // Actualizar miniatura activa si hay tira de páginas
                document.querySelectorAll('.btn-thumb-pag-rotar').forEach(el => {
                    const p = parseInt(el.dataset.pagina || '1', 10);
                    if (p === paginaSeleccionadaRotar) {
                        el.className = 'btn-thumb-pag-rotar px-2.5 py-1 rounded-lg font-mono font-extrabold text-xs bg-sky-600 text-white ring-2 ring-sky-300 shadow transition';
                    } else {
                        el.className = 'btn-thumb-pag-rotar px-2.5 py-1 rounded-lg font-mono font-bold text-xs bg-white hover:bg-gray-100 text-gray-700 border border-gray-300 dark:bg-slate-800 dark:hover:bg-slate-700 dark:text-slate-300 dark:border-slate-600 transition';
                    }
                });

                if (cardFallbackPreview) {
                    cardFallbackPreview.style.transform = `rotate(${gradosSeleccionadosRotar}deg)`;
                }

                if (!pdfDocCache || !canvasActual || !canvasPreview) {
                    if (canvasActual) canvasActual.classList.add('hidden');
                    if (canvasPreview) canvasPreview.classList.add('hidden');
                    if (fallbackActual) fallbackActual.classList.remove('hidden');
                    if (fallbackPreview) fallbackPreview.classList.remove('hidden');
                    return;
                }

                try {
                    const page = await pdfDocCache.getPage(paginaSeleccionadaRotar);
                    const maxDim = 230;

                    // 1. Renderizar estado actual (0° adicionales sobre la orientación propia de la página)
                    const baseRotation = page.rotate || 0;
                    const vpActual = page.getViewport({ scale: 1, rotation: baseRotation });
                    const scaleActual = Math.min(maxDim / vpActual.width, maxDim / vpActual.height);
                    const vpScaledActual = page.getViewport({ scale: scaleActual, rotation: baseRotation });

                    canvasActual.width = vpScaledActual.width;
                    canvasActual.height = vpScaledActual.height;
                    const ctxAct = canvasActual.getContext('2d');
                    ctxAct.clearRect(0, 0, canvasActual.width, canvasActual.height);
                    await page.render({ canvasContext: ctxAct, viewport: vpScaledActual }).promise;

                    // 2. Renderizar vista previa rotada hacia el lado elegido (+90, -90 o 180)
                    const rotDestino = (baseRotation + gradosSeleccionadosRotar + 360) % 360;
                    const vpPrev = page.getViewport({ scale: 1, rotation: rotDestino });
                    const scalePrev = Math.min(maxDim / vpPrev.width, maxDim / vpPrev.height);
                    const vpScaledPrev = page.getViewport({ scale: scalePrev, rotation: rotDestino });

                    canvasPreview.width = vpScaledPrev.width;
                    canvasPreview.height = vpScaledPrev.height;
                    const ctxPrev = canvasPreview.getContext('2d');
                    ctxPrev.clearRect(0, 0, canvasPreview.width, canvasPreview.height);
                    await page.render({ canvasContext: ctxPrev, viewport: vpScaledPrev }).promise;

                    canvasActual.classList.remove('hidden');
                    canvasPreview.classList.remove('hidden');
                    if (fallbackActual) fallbackActual.classList.add('hidden');
                    if (fallbackPreview) fallbackPreview.classList.add('hidden');
                } catch (err) {
                    console.warn('Vista previa vectorial activa (PDF.js fallback):', err);
                    canvasActual.classList.add('hidden');
                    canvasPreview.classList.add('hidden');
                    if (fallbackActual) fallbackActual.classList.remove('hidden');
                    if (fallbackPreview) fallbackPreview.classList.remove('hidden');
                }
            }

            function renderizarTiraPaginasModal() {
                const contTira = document.getElementById('contenedorTiraPaginasRotar');
                if (!contTira) return;
                contTira.innerHTML = '';

                if (totalPaginasDetectadas <= 1) {
                    contTira.classList.add('hidden');
                    return;
                }
                contTira.classList.remove('hidden');

                const maxBotones = Math.min(totalPaginasDetectadas, 30);
                for (let p = 1; p <= maxBotones; p++) {
                    const btn = document.createElement('button');
                    btn.type = 'button';
                    btn.dataset.pagina = String(p);
                    btn.textContent = `Pág ${p}`;
                    btn.addEventListener('click', () => {
                        paginaSeleccionadaRotar = p;
                        navegarVisorAPagina(p);
                        renderizarVistaPreviaCanvas();
                    });
                    contTira.appendChild(btn);
                }
            }

            async function sincronizarPaginasDesdeBlob(blobUrl) {
                if (!blobUrl || typeof window.pdfjsLib === 'undefined') return;
                try {
                    if (pdfBlobUrlCache !== blobUrl || !pdfDocCache) {
                        const docNuevo = await window.pdfjsLib.getDocument(blobUrl).promise;
                        if (visorIframe && visorIframe.dataset.blobUrl && visorIframe.dataset.blobUrl !== blobUrl) {
                            return;
                        }
                        pdfDocCache = docNuevo;
                        pdfBlobUrlCache = blobUrl;
                    }
                    if (visorIframe && visorIframe.dataset.blobUrl && visorIframe.dataset.blobUrl !== blobUrl) {
                        return;
                    }
                    if (pdfDocCache && pdfDocCache.numPages) {
                        totalPaginasDetectadas = pdfDocCache.numPages;
                        const pdf = (ctx.listaPdfs && ctx.listaPdfs[ctx.indiceActual]) ? ctx.listaPdfs[ctx.indiceActual] : null;
                        if (pdf) pdf.paginas = totalPaginasDetectadas;
                        if (lblTotVisor) lblTotVisor.textContent = `/ ${totalPaginasDetectadas}`;
                        if (nudPagVisor) nudPagVisor.max = String(totalPaginasDetectadas);
                    }
                } catch (e) {
                    console.warn('No se pudo leer total de páginas con PDF.js:', e);
                }
            }
            window.sincronizarPaginasDesdeBlob = sincronizarPaginasDesdeBlob;

            async function abrirModalRotarPagina() {
                if (!ctx.listaPdfs || ctx.listaPdfs.length === 0 || ctx.indiceActual < 0) return;
                const pdf = ctx.listaPdfs[ctx.indiceActual];
                const modal = document.getElementById('modalRotarPagina');
                if (!modal) return;

                const paginaDeseada = detectarPaginaActualUsuario();
                gradosSeleccionadosRotar = 90;

                modal.classList.remove('hidden');

                // Cargar documento en PDF.js desde el Blob en memoria ANTES de recortar paginaSeleccionadaRotar
                const blobUrl = visorIframe?.dataset?.blobUrl || null;
                if (blobUrl && typeof window.pdfjsLib !== 'undefined') {
                    await sincronizarPaginasDesdeBlob(blobUrl);
                } else {
                    pdfDocCache = null;
                    totalPaginasDetectadas = obtenerTotalPaginasActual();
                }

                totalPaginasDetectadas = Math.max(1, totalPaginasDetectadas || obtenerTotalPaginasActual());
                paginaSeleccionadaRotar = Math.min(totalPaginasDetectadas, Math.max(1, paginaDeseada));

                renderizarTiraPaginasModal();
                await renderizarVistaPreviaCanvas();
            }

            // En captura: al pulsar "Rotar página", pedir confirmación simple y enviar la indicación a Calidad sin abrir vista previa
            document.getElementById('btnRotarPagina')?.addEventListener('click', async () => {
                if (!ctx.listaPdfs || ctx.listaPdfs.length === 0 || ctx.indiceActual < 0) return;
                const btn = document.getElementById('btnRotarPagina');
                if (btn && btn.disabled) return;

                const confirmado = await ctx.solicitarConfirmacion(
                    'Marcar PDF para rotación',
                    '¿Deseas indicar que se debe rotar alguna página de este PDF para que Calidad lo revise?',
                    'fa-rotate',
                    'text-amber-500'
                );
                if (!confirmado) return;

                const htmlOrig = btn ? btn.innerHTML : '';
                if (btn) {
                    btn.disabled = true;
                    btn.innerHTML = '<i class="fa-solid fa-spinner fa-spin"></i> Marcando...';
                }
                try {
                    const pagActual = detectarPaginaActualUsuario();
                    await CapturaProcesos.rotarPagina(ctx, 90, pagActual);
                } finally {
                    if (btn) {
                        btn.disabled = false;
                        btn.innerHTML = htmlOrig;
                    }
                }
            });

            // Vincular los botones del modal una vez que el DOM completo esté cargado (el modal está al final del <body>)
            window.addEventListener('DOMContentLoaded', () => {
                const cerrarModalRotar = () => {
                    document.getElementById('modalRotarPagina')?.classList.add('hidden');
                };

                document.getElementById('btnModalPagAnt')?.addEventListener('click', () => {
                    if (paginaSeleccionadaRotar > 1) {
                        paginaSeleccionadaRotar--;
                        navegarVisorAPagina(paginaSeleccionadaRotar);
                        renderizarVistaPreviaCanvas();
                    }
                });
                document.getElementById('btnModalPagSig')?.addEventListener('click', () => {
                    if (paginaSeleccionadaRotar < totalPaginasDetectadas) {
                        paginaSeleccionadaRotar++;
                        navegarVisorAPagina(paginaSeleccionadaRotar);
                        renderizarVistaPreviaCanvas();
                    }
                });

                document.getElementById('btnDirRotarIzq')?.addEventListener('click', () => {
                    gradosSeleccionadosRotar = -90;
                    renderizarVistaPreviaCanvas();
                });
                document.getElementById('btnDirRotarDer')?.addEventListener('click', () => {
                    gradosSeleccionadosRotar = 90;
                    renderizarVistaPreviaCanvas();
                });
                document.getElementById('btnDirRotar180')?.addEventListener('click', () => {
                    gradosSeleccionadosRotar = 180;
                    renderizarVistaPreviaCanvas();
                });

                document.getElementById('btnCerrarModalRotar')?.addEventListener('click', cerrarModalRotar);
                document.getElementById('btnCancelarModalRotar')?.addEventListener('click', cerrarModalRotar);
                document.getElementById('modalRotarPagina')?.addEventListener('click', (e) => {
                    if (e.target && e.target.id === 'modalRotarPagina') {
                        cerrarModalRotar();
                    }
                });
                document.addEventListener('keydown', (e) => {
                    const modalEl = document.getElementById('modalRotarPagina');
                    if (e.key === 'Escape' && modalEl && !modalEl.classList.contains('hidden')) {
                        cerrarModalRotar();
                    }
                });

                document.getElementById('btnConfirmarModalRotar')?.addEventListener('click', async () => {
                    const btnConf = document.getElementById('btnConfirmarModalRotar');
                    const htmlOriginal = btnConf ? btnConf.innerHTML : '';
                    if (btnConf) {
                        btnConf.disabled = true;
                        btnConf.innerHTML = '<i class="fa-solid fa-spinner fa-spin mr-1.5"></i> Rotando...';
                    }

                    try {
                        const resp = await CapturaProcesos.rotarPagina(ctx, gradosSeleccionadosRotar, paginaSeleccionadaRotar);
                        if (resp && resp.ok) {
                            pdfDocCache = null;
                            pdfBlobUrlCache = null;
                            cerrarModalRotar();
                        }
                    } finally {
                        if (btnConf) {
                            btnConf.disabled = false;
                            btnConf.innerHTML = htmlOriginal;
                        }
                    }
                });
            });
        })();

        // Replicación exacta del comportamiento de Form1.vb para los 9 campos de la Regla de Sellos
        (function initSegmentosSellos() {
            const ids = ['selloDel', 'selloSecc', 'selloLibro', 'selloTomo', 'selloVol', 'selloFracc', 'selloAnio', 'selloInscr', 'selloBis'];
            const campos = ids.map(id => document.getElementById(id)).filter(Boolean);
            const txtNombreEl = document.getElementById('txtNombre');
            const previewEl = document.getElementById('lblPreviewNombreSellos');
            if (!campos.length || !txtNombreEl) return;

            let isDeleting = false;

            function construirNombreSellos() {
                const valores = campos.map(c => (c.value || '').trim().toUpperCase());
                const hayAlguno = valores.some(v => v !== '');
                const nombreArmado = hayAlguno ? valores.join('_') : '';
                txtNombreEl.value = nombreArmado;
                if (previewEl) previewEl.textContent = hayAlguno ? nombreArmado : '—';
                if (typeof actualizarBadgeNumFracc === 'function') {
                    actualizarBadgeNumFracc();
                }
                txtNombreEl.dispatchEvent(new Event('input'));
            }

            const menusCatalogo = {
                3: document.getElementById('menuSelloTomo'),
                5: document.getElementById('menuSelloFracc'),
            };
            const estadoMenu = {
                3: { abierto: false, opciones: [], activo: 0 },
                5: { abierto: false, opciones: [], activo: 0 },
            };

            const badgeNumFracc = document.getElementById('badgeNumFracc');
            const mapaFraccALibro = {};
            const listaFraccCatalogoBd = [];
            Object.entries(window.CATALOGO_FRACCIONAMIENTOS_POR_ID || {})
                .map(([idLibro, nombre]) => {
                    const id = parseInt(idLibro, 10);
                    return {
                        id,
                        codigo: id > 0 ? String(id).padStart(2, '0') : '',
                        valor: String(nombre || '').trim().toUpperCase(),
                    };
                })
                .filter(item => item.id > 0 && item.valor)
                .sort((a, b) => a.id - b.id)
                .forEach((item) => {
                    if (!mapaFraccALibro[item.valor]) {
                        mapaFraccALibro[item.valor] = item.codigo;
                    }
                    listaFraccCatalogoBd.push(item);
                });

            function buscarLibroPorFraccionamiento(valor) {
                const v = String(valor || '').trim().toUpperCase().replace(/^\d+_/, '');
                return mapaFraccALibro[v] || null;
            }

            function actualizarBadgeNumFracc(codigoForzado = null) {
                if (!badgeNumFracc) return;
                const fraccActual = (campos[5]?.value || '').trim().toUpperCase();
                if (!fraccActual || /^\d+$/.test(fraccActual)) {
                    badgeNumFracc.textContent = '';
                    badgeNumFracc.classList.add('hidden');
                    if (campos[5]) delete campos[5].dataset.codigoFracc;
                    return;
                }

                let codigo = codigoForzado || null;
                if (!codigo && campos[2]) {
                    const libroVal = (campos[2].value || '').trim();
                    if (/^\d+$/.test(libroVal)) {
                        const numLib = parseInt(libroVal, 10);
                        const nomPorLib = window.CATALOGO_FRACCIONAMIENTOS_POR_ID?.[numLib];
                        if (nomPorLib && String(nomPorLib).trim().toUpperCase() === fraccActual.replace(/^\d+_/, '')) {
                            codigo = String(numLib).padStart(2, '0');
                        }
                    }
                }
                if (!codigo && campos[5]?.dataset.codigoFracc) {
                    const idGuardado = parseInt(campos[5].dataset.codigoFracc, 10);
                    const nomGuardado = window.CATALOGO_FRACCIONAMIENTOS_POR_ID?.[idGuardado];
                    if (nomGuardado && String(nomGuardado).trim().toUpperCase() === fraccActual.replace(/^\d+_/, '')) {
                        codigo = String(idGuardado).padStart(2, '0');
                    }
                }
                if (!codigo) {
                    codigo = buscarLibroPorFraccionamiento(fraccActual);
                }

                if (codigo) {
                    badgeNumFracc.textContent = '#' + codigo;
                    badgeNumFracc.classList.remove('hidden');
                    if (campos[5]) campos[5].dataset.codigoFracc = codigo;
                } else {
                    badgeNumFracc.textContent = '';
                    badgeNumFracc.classList.add('hidden');
                    if (campos[5]) delete campos[5].dataset.codigoFracc;
                }
            }

            function establecerBloqueoLibro(bloqueado) {
                window._libroBloqueadoPorFracc = !!bloqueado;
                const inputLibro = campos[2];
                if (!inputLibro) return;
                inputLibro.readOnly = !!bloqueado;
                if (bloqueado) {
                    inputLibro.classList.remove('bg-gray-50', 'dark:bg-gray-800', 'border-gray-300', 'dark:border-gray-600', 'focus:bg-white', 'dark:focus:bg-gray-700');
                    inputLibro.classList.add('bg-sky-50/80', 'dark:bg-sky-950/40', 'border-sky-300', 'dark:border-sky-700', 'cursor-not-allowed');
                    inputLibro.title = 'Número de Libro asignado automáticamente por el catálogo de Fraccionamientos (no modificable)';
                } else {
                    inputLibro.classList.remove('bg-sky-50/80', 'dark:bg-sky-950/40', 'border-sky-300', 'dark:border-sky-700', 'cursor-not-allowed');
                    inputLibro.classList.add('bg-gray-50', 'dark:bg-gray-800', 'border-gray-300', 'dark:border-gray-600', 'focus:bg-white', 'dark:focus:bg-gray-700');
                    inputLibro.title = '';
                }
            }
            window.establecerBloqueoLibro = establecerBloqueoLibro;

            function sincronizarLibroDesdeFraccionamiento(valorFracc, codigoExplicito = null) {
                const libroAuto = codigoExplicito || buscarLibroPorFraccionamiento(valorFracc);
                if (libroAuto && campos[2]) {
                    campos[2].value = libroAuto;
                    if (typeof window.ajustarAnchoInputDinamico === 'function') {
                        window.ajustarAnchoInputDinamico(campos[2]);
                    }
                    // Cuando el PDF NO trae FRACCIONAMIENTOS_Y_COLONIAS en su nombre original,
                    // bloquear el número de Libro para mantener la correspondencia del catálogo.
                    if (!window._fraccBloqueadoPorCatalogo) {
                        establecerBloqueoLibro(true);
                    }
                    actualizarBadgeNumFracc(libroAuto);
                } else {
                    if (window._libroBloqueadoPorFracc) {
                        establecerBloqueoLibro(false);
                    }
                    actualizarBadgeNumFracc(null);
                }
            }

            function obtenerListaCatalogo(idx) {
                if (idx === 3) {
                    return (CapturaReglas.CATALOGO_TOMOS || []).map(valor => ({ valor, codigo: null, id: null }));
                }
                if (idx === 5) {
                    const base = (CapturaReglas.CATALOGO_FRACCIONAMIENTO || []).map(valor => ({ valor, codigo: null, id: null }));
                    return [...base, ...listaFraccCatalogoBd];
                }
                return [];
            }

            function filtrarOpcionesCatalogo(idx, valor, mostrarTodasSiVacio = false) {
                const lista = obtenerListaCatalogo(idx);
                const v = (valor || '').trim().toUpperCase();
                if (!v) {
                    return mostrarTodasSiVacio ? lista.slice() : [];
                }
                if (/^\d+$/.test(v)) {
                    if (idx !== 5) {
                        return mostrarTodasSiVacio ? lista.slice() : [];
                    }
                    // '00' significa sin fraccionamiento (permite salto rápido a 7. Año)
                    if (/^0{2,}$/.test(v)) {
                        return [];
                    }
                    const numBuscado = parseInt(v, 10);
                    const exactos = [];
                    const empiezaCodigo = [];
                    const contieneNombre = [];
                    lista.forEach((item) => {
                        if (item.id && numBuscado > 0 && item.id === numBuscado) {
                            exactos.push(item);
                        } else if (item.id && (String(item.id).startsWith(v) || (item.codigo && item.codigo.startsWith(v)))) {
                            empiezaCodigo.push(item);
                        } else if (item.valor.includes(v)) {
                            contieneNombre.push(item);
                        }
                    });
                    return [...exactos, ...empiezaCodigo, ...contieneNombre];
                }
                const mNum = v.match(/^(\d+_)(.*)$/);
                const prefNum = mNum ? mNum[1] : '';
                const base = mNum ? mNum[2] : v;
                if (!base) {
                    return mostrarTodasSiVacio ? lista.map(p => ({ ...p, valor: prefNum + p.valor })) : [];
                }
                const empieza = lista.filter(p => p.valor.startsWith(base));
                const contiene = lista.filter(p => !p.valor.startsWith(base) && p.valor.includes(base));
                return [...empieza, ...contiene].map(p => ({ ...p, valor: prefNum + p.valor }));
            }

            function cerrarMenuCatalogo(idx) {
                const menu = menusCatalogo[idx];
                const est = estadoMenu[idx];
                if (!menu || !est) return;
                est.abierto = false;
                est.opciones = [];
                est.activo = 0;
                menu.classList.add('hidden');
                menu.innerHTML = '';
            }

            function aplicarOpcionCatalogo(idx, opcion) {
                const campo = campos[idx];
                if (!campo || !opcion) return;
                const textoOpcion = typeof opcion === 'string' ? opcion : opcion.valor;
                const codigoOpcion = (typeof opcion === 'object' && opcion) ? (opcion.codigo || null) : null;
                if (!textoOpcion) return;
                const maxLen = parseInt(campo.getAttribute('maxlength') || '55', 10);
                campo.value = textoOpcion.slice(0, maxLen);
                if (typeof window.ajustarAnchoInputDinamico === 'function') {
                    window.ajustarAnchoInputDinamico(campo);
                }
                if (idx === 3 && (textoOpcion.toUpperCase().includes('ACTOS_Y_CONTRATOS') || textoOpcion.toUpperCase().includes('CREDITO_AGRICOLA')) && campos[1]) {
                    campos[1].value = '02';
                }
                if (idx === 5) {
                    sincronizarLibroDesdeFraccionamiento(campo.value, codigoOpcion);
                }
                cerrarMenuCatalogo(idx);
                construirNombreSellos();
                campos[idx + 1]?.focus();
                campos[idx + 1]?.select();
            }

            function formatearContenidoOpcionMenu(idx, op, activo) {
                const texto = typeof op === 'string' ? op : op.valor;
                const codigo = idx === 5
                    ? ((typeof op === 'object' && op && op.codigo) ? op.codigo : buscarLibroPorFraccionamiento(texto))
                    : null;
                const etiquetaIzquierda = codigo
                    ? `<span class="truncate flex items-center gap-1.5"><span class="inline-block px-1.5 rounded text-[11px] font-mono font-extrabold shrink-0 ${activo ? 'bg-white/20 text-white' : 'bg-sky-100 dark:bg-sky-900/70 text-sky-700 dark:text-sky-300'}">${codigo}</span><span class="truncate">${texto}</span></span>`
                    : `<span class="truncate">${texto}</span>`;
                const sufijoDerecha = activo
                    ? `<span class="text-[10px] opacity-85 ml-2 shrink-0">Tab ↵</span>`
                    : '';
                return `${etiquetaIzquierda}${sufijoDerecha}`;
            }

            function renderMenuCatalogo(idx, opciones) {
                const menu = menusCatalogo[idx];
                const est = estadoMenu[idx];
                if (!menu || !est) return;
                if (!opciones || opciones.length === 0) {
                    cerrarMenuCatalogo(idx);
                    return;
                }
                est.abierto = true;
                est.opciones = opciones;
                if (est.activo >= opciones.length || est.activo < 0) est.activo = 0;

                menu.innerHTML = '';
                const header = document.createElement('div');
                header.className = 'px-2.5 py-1 text-[10px] font-semibold uppercase tracking-wider text-gray-400 dark:text-gray-500 border-b border-gray-100 dark:border-gray-700 flex justify-between';
                header.innerHTML = `<span>${idx === 3 ? 'Catálogo Tomo' : 'Catálogo Fracc. (Núm. / Nombre)'}</span><span>↑↓ · Tab/Enter</span>`;
                menu.appendChild(header);

                opciones.forEach((op, i) => {
                    const item = document.createElement('button');
                    item.type = 'button';
                    item.dataset.optIdx = String(i);
                    const activo = i === est.activo;
                    item.className = 'w-full text-left px-2.5 py-1.5 text-xs font-mono font-bold transition-colors flex items-center justify-between ' +
                        (activo
                            ? 'bg-sky-600 text-white'
                            : 'text-gray-800 dark:text-gray-100 hover:bg-sky-50 dark:hover:bg-gray-700');
                    item.innerHTML = formatearContenidoOpcionMenu(idx, op, activo);
                    item.addEventListener('mousedown', (ev) => {
                        ev.preventDefault();
                        aplicarOpcionCatalogo(idx, op);
                    });
                    item.addEventListener('mouseenter', () => {
                        est.activo = i;
                        actualizarResaltadoMenu(idx);
                    });
                    menu.appendChild(item);
                });

                menu.classList.remove('hidden');
                const btnActivo = menu.querySelector(`button[data-opt-idx="${est.activo}"]`);
                btnActivo?.scrollIntoView({ block: 'nearest' });
            }

            function actualizarResaltadoMenu(idx) {
                const menu = menusCatalogo[idx];
                const est = estadoMenu[idx];
                if (!menu || !est || !est.abierto) return;
                menu.querySelectorAll('button[data-opt-idx]').forEach((btn) => {
                    const i = parseInt(btn.dataset.optIdx, 10);
                    const activo = i === est.activo;
                    btn.className = 'w-full text-left px-2.5 py-1.5 text-xs font-mono font-bold transition-colors flex items-center justify-between ' +
                        (activo
                            ? 'bg-sky-600 text-white'
                            : 'text-gray-800 dark:text-gray-100 hover:bg-sky-50 dark:hover:bg-gray-700');
                    btn.innerHTML = formatearContenidoOpcionMenu(idx, est.opciones[i], activo);
                    if (activo) btn.scrollIntoView({ block: 'nearest' });
                });
            }

            function actualizarMenuCatalogo(idx, valor, mostrarTodasSiVacio = false) {
                if (idx !== 3 && idx !== 5) return;
                const opciones = filtrarOpcionesCatalogo(idx, valor, mostrarTodasSiVacio);
                estadoMenu[idx].activo = 0;
                renderMenuCatalogo(idx, opciones);
            }

            document.getElementById('btnToggleMenuTomo')?.addEventListener('mousedown', (e) => {
                e.preventDefault();
                if (estadoMenu[3].abierto) {
                    cerrarMenuCatalogo(3);
                } else {
                    campos[3]?.focus();
                    actualizarMenuCatalogo(3, campos[3]?.value || '', true);
                }
            });
            document.getElementById('btnToggleMenuFracc')?.addEventListener('mousedown', (e) => {
                e.preventDefault();
                if (campos[5]?.readOnly) return;
                if (estadoMenu[5].abierto) {
                    cerrarMenuCatalogo(5);
                } else {
                    campos[5]?.focus();
                    actualizarMenuCatalogo(5, campos[5]?.value || '', true);
                }
            });

            let mantenerCursorAlFinal = false;
            const esModoNumericoManualFracc = () => !!(window._esPdfFraccYColonias && !window._fraccBloqueadoPorCatalogo);

            campos.forEach((campo, idx) => {
                campo.addEventListener('focus', () => {
                    if (mantenerCursorAlFinal) {
                        mantenerCursorAlFinal = false;
                        const len = campo.value.length;
                        campo.setSelectionRange(len, len);
                    } else {
                        campo.select();
                    }
                });

                // Filtrado interactivo de teclas idéntico a Form1.vb (TextBoxDinamico_KeyPress)
                campo.addEventListener('beforeinput', (e) => {
                    if (campo.readOnly) { e.preventDefault(); return; }
                    if (!e.data || e.inputType.startsWith('delete')) return;
                    let ch = CapturaReglas.sanitizarTexto(e.data);
                    if (ch === '') { e.preventDefault(); return; }

                    const esTomoOFracc = (idx === 3 || idx === 5);
                    const esBis = (idx === 8);

                    if (esBis) {
                        const start = campo.selectionStart ?? campo.value.length;
                        const end = campo.selectionEnd ?? campo.value.length;
                        const proyectado = (campo.value.slice(0, start) + ch + campo.value.slice(end)).toUpperCase();
                        if (!'BIS'.startsWith(proyectado) && !/^\d{1,2}$/.test(proyectado)) {
                            e.preventDefault();
                        }
                    } else if (idx === 5 && esModoNumericoManualFracc()) {
                        if (!/^\d+$/.test(ch)) {
                            e.preventDefault();
                            return;
                        }
                    } else if (esTomoOFracc) {
                        const chNorm = ch.replace(/\s+/g, '_');
                        if (!/^[A-ZÑ0-9_]+$/.test(chNorm)) {
                            e.preventDefault();
                            return;
                        }
                        if (idx === 3) {
                            const start = campo.selectionStart ?? campo.value.length;
                            const end = campo.selectionEnd ?? campo.value.length;
                            const proyectado = (campo.value.slice(0, start) + chNorm + campo.value.slice(end)).toUpperCase();
                            const base = CapturaReglas.extraerTextoBaseTomo(proyectado);
                            if (base.startsWith('F')) {
                                e.preventDefault();
                                return;
                            }
                        }
                    } else if (idx === 2) {
                        // Bloque 3 (Libro): dígitos con una letra B opcional al final (ej. 11B)
                        const start = campo.selectionStart ?? campo.value.length;
                        const end = campo.selectionEnd ?? campo.value.length;
                        const proyectado = (campo.value.slice(0, start) + ch + campo.value.slice(end)).toUpperCase();
                        if (!/^\d+B?$/.test(proyectado) || /^0\d{2,}B?$/.test(proyectado)) {
                            e.preventDefault();
                            return;
                        }
                    } else {
                        // Bloques numéricos estándar (Del, Secc, Vol, Año, Inscr)
                        if (!/^\d+$/.test(ch)) {
                            e.preventDefault();
                            return;
                        }
                        // Bloquear ceros extra a la izquierda en 2. Secc. (idx 1): ej. 001, 004, 000, 010
                        if (idx === 1) {
                            const start = campo.selectionStart ?? campo.value.length;
                            const end = campo.selectionEnd ?? campo.value.length;
                            const proyectado = campo.value.slice(0, start) + ch + campo.value.slice(end);
                            if (/^0\d{2,}$/.test(proyectado)) {
                                e.preventDefault();
                                return;
                            }
                        }
                    }
                });

                campo.addEventListener('blur', () => {
                    if (idx === 3 || idx === 5) cerrarMenuCatalogo(idx);
                });

                campo.addEventListener('input', (e) => {
                    let limpio = CapturaReglas.sanitizarTexto(campo.value);
                    if (idx === 1 && /^0\d{2,}$/.test(limpio)) {
                        limpio = String(parseInt(limpio, 10)).padStart(2, '0');
                    }
                    if (idx === 2) {
                        limpio = limpio.replace(/[^0-9B]/g, '');
                        const mLibro = limpio.match(/^(\d+)(B)?/);
                        limpio = mLibro ? (mLibro[1] + (mLibro[2] || '')) : '';
                        if (/^0\d{2,}B?$/.test(limpio)) {
                            const sufB = limpio.endsWith('B') ? 'B' : '';
                            const numLibro = limpio.replace(/B$/, '');
                            limpio = String(parseInt(numLibro, 10)).padStart(2, '0') + sufB;
                        }
                    }
                    if (idx === 5 && esModoNumericoManualFracc()) {
                        limpio = limpio.replace(/\D+/g, '');
                        cerrarMenuCatalogo(idx);
                    } else if (idx === 3 || idx === 5) {
                        limpio = limpio.replace(/\s+/g, '_');
                        // Solo abrir el menú desplegable cuando el usuario escribe manualmente,
                        // NO cuando se precarga el valor al seleccionar un PDF de la barra de mismo hash
                        if (e && e.isTrusted) {
                            actualizarMenuCatalogo(idx, limpio, false);
                        } else {
                            cerrarMenuCatalogo(idx);
                        }
                    }
                    if (campo.value !== limpio) campo.value = limpio;

                    // Si en Tomo (idx 3) se escribe ACTOS_Y_CONTRATOS o CREDITO_AGRICOLA, forzar Sección = 02
                    if (idx === 3 && (limpio.includes('ACTOS_Y_CONTRATOS') || limpio.includes('CREDITO_AGRICOLA')) && campos[1]) {
                        campos[1].value = '02';
                    }

                    /*
                     * DETECCIÓN AUTOMÁTICA DE FRACCIONAMIENTOS Y COLONIAS POR LIBRO:
                     * Cuando el nombre original del PDF trae FRACCIONAMIENTOS_Y_COLONIAS en el bloque 6,
                     * al capturar el número de Libro (idx === 2) se asigna automáticamente el nombre del
                     * catálogo fraccionamientos_y_colonias y el campo 6. Fracc. permanece bloqueado.
                     */
                    if (idx === 2 && window._fraccBloqueadoPorCatalogo && typeof CapturaReglas.detectarFraccionamientoPorLibro === 'function') {
                        const fraccAuto = CapturaReglas.detectarFraccionamientoPorLibro(
                            campo.value,
                            campos[0]?.value || '',
                            campos[1]?.value || ''
                        );
                        if (campos[5]) {
                            campos[5].value = fraccAuto || '';
                            ajustarAnchoInputDinamico(campos[5]);
                        }
                    }

                    if (idx === 5 && !campo.readOnly && !window._esPdfFraccYColonias) {
                        sincronizarLibroDesdeFraccionamiento(campo.value);
                    }

                    ajustarAnchoInputDinamico(campo);
                    construirNombreSellos();

                    // Saltos automáticos idénticos a Form1.vb línea 5213
                    const val = campo.value;
                    const maxLen = parseInt(campo.getAttribute('maxlength') || '0', 10);
                    const esSaltoDosDigitos = !isDeleting && (
                        ((idx === 1 || idx === 3) && /^\d{2}$/.test(val)) ||
                        (idx === 5 && /^\d{2}$/.test(val) && (esModoNumericoManualFracc() || val === '00' || !estadoMenu[5]?.abierto)) ||
                        ((idx === 2 || idx === 4) && /^0\d$/.test(val))
                    );

                    if (((maxLen > 0 && val.length >= maxLen) || esSaltoDosDigitos) && idx < campos.length - 1) {
                        if (idx === 3 || idx === 5) cerrarMenuCatalogo(idx);
                        let siguienteIdx = idx + 1;
                        if (siguienteIdx === 2 && campos[2]?.readOnly && campos[2].value !== '' && campos[3]) {
                            siguienteIdx = 3;
                        }
                        if (siguienteIdx === 5 && campos[5]?.readOnly && campos[5].value !== '' && campos[6]) {
                            siguienteIdx = 6;
                        }
                        campos[siguienteIdx].focus();
                        campos[siguienteIdx].select();
                    }
                });

                campo.addEventListener('keydown', (e) => {
                    isDeleting = (e.key === 'Backspace' || e.key === 'Delete');

                    // Manejo interactivo del menú desplegable de catálogo en Tomo (idx 3) y Fraccionamiento (idx 5)
                    if ((idx === 3 || (idx === 5 && !esModoNumericoManualFracc())) && !campo.readOnly) {
                        const est = estadoMenu[idx];

                        if (e.key === 'F2' || e.key === 'F4') {
                            e.preventDefault();
                            e.stopPropagation();
                            if (est.abierto) cerrarMenuCatalogo(idx);
                            else actualizarMenuCatalogo(idx, campo.value, true);
                            return;
                        }

                        if (est.abierto && est.opciones.length > 0) {
                            if (e.key === 'ArrowDown') {
                                e.preventDefault();
                                e.stopPropagation();
                                est.activo = (est.activo + 1) % est.opciones.length;
                                actualizarResaltadoMenu(idx);
                                return;
                            }
                            if (e.key === 'ArrowUp') {
                                e.preventDefault();
                                e.stopPropagation();
                                est.activo = (est.activo - 1 + est.opciones.length) % est.opciones.length;
                                actualizarResaltadoMenu(idx);
                                return;
                            }
                            if ((e.key === 'Tab' && !e.shiftKey) || e.key === 'Enter') {
                                e.preventDefault();
                                e.stopPropagation();
                                aplicarOpcionCatalogo(idx, est.opciones[est.activo]);
                                return;
                            }
                            if (e.key === 'Escape') {
                                e.preventDefault();
                                e.stopPropagation();
                                cerrarMenuCatalogo(idx);
                                return;
                            }
                        } else if (e.key === 'ArrowDown') {
                            // Abrir el catálogo completo con flecha abajo en Tomo / Fracc
                            e.preventDefault();
                            e.stopPropagation();
                            actualizarMenuCatalogo(idx, campo.value, true);
                            return;
                        }
                    }

                    // Avanzar: Tab, +, Enter, ArrowDown, ArrowRight al final
                    const avanza = (e.key === 'Tab' && !e.shiftKey) || e.key === '+' || e.key === 'Enter' || e.key === 'ArrowDown' ||
                        (e.key === 'ArrowRight' && (campo.selectionStart >= campo.value.length || campo.selectionEnd - campo.selectionStart === campo.value.length));

                    // Retroceder: Shift+Tab, ArrowUp, ArrowLeft al inicio, Backspace vacío
                    const retrocede = (e.key === 'Tab' && e.shiftKey) || e.key === 'ArrowUp' ||
                        (e.key === 'ArrowLeft' && campo.selectionStart === 0) ||
                        (e.key === 'Backspace' && campo.value === '');

                    if (avanza) {
                        e.preventDefault();
                        e.stopPropagation();
                        if (idx < campos.length - 1) {
                            campos[idx + 1].focus();
                            campos[idx + 1].select();
                        } else {
                            if (window.INCONSISTENCIA_IMAGEN_EN_CAPTURA) {
                                const btnIncAct = document.getElementById('btnInconsistencia');
                                if (btnIncAct) {
                                    if (e.key === 'Enter') btnIncAct.click();
                                    else btnIncAct.focus();
                                }
                            } else {
                                const btnRen = document.getElementById('btnRenombrar');
                                if (btnRen && !btnRen.disabled) {
                                    if (e.key === 'Enter') btnRen.click();
                                    else btnRen.focus();
                                } else {
                                    campos[0].focus();
                                }
                            }
                        }
                    } else if (retrocede && idx > 0) {
                        e.preventDefault();
                        e.stopPropagation();
                        let prevIdx = idx - 1;
                        while (prevIdx > 0 && campos[prevIdx].readOnly) prevIdx--;
                        if (campos[prevIdx].readOnly) return;
                        const prev = campos[prevIdx];
                        if (e.key === 'Backspace' || e.key === 'Delete' || e.key === 'ArrowLeft') {
                            mantenerCursorAlFinal = true;
                            prev.focus();
                            const len = prev.value.length;
                            prev.setSelectionRange(len, len);
                        } else {
                            prev.focus();
                            prev.select();
                        }
                    }
                });
            });

            // =========================================================================
            // AUTO-EXPANSIÓN DE INPUTS DE TEXTO (Libro, Tomo, Fraccionamiento)
            // =========================================================================
            function ajustarAnchoInputDinamico(el) {
                if (!el || el.dataset.autoExpand !== 'true') return;
                const minCh = parseInt(el.dataset.minCh || '8', 10);
                const maxCh = parseInt(el.dataset.maxCh || '46', 10);
                const len = (el.value || '').length;
                const targetCh = Math.min(maxCh, Math.max(minCh, len + 3));
                el.style.width = targetCh + 'ch';
            }

            function ajustarTodosInputsDinamicos() {
                document.querySelectorAll('input[data-auto-expand="true"]').forEach(ajustarAnchoInputDinamico);
            }
            window.ajustarAnchoInputDinamico = ajustarAnchoInputDinamico;
            window.ajustarTodosInputsDinamicos = ajustarTodosInputsDinamicos;

            // =========================================================================
            // CATÁLOGO DE DELEGACIONES + AUTO-DETECCIÓN + AUTORIZACIÓN PARA CAMBIAR
            // =========================================================================
            const CATALOGO_DELEGACIONES = @json($delegaciones ?? []);
            const menuSelloDel = document.getElementById('menuSelloDel');
            const btnCambiarDelegacion = document.getElementById('btnCambiarDelegacion');
            const icoCandadoDel = document.getElementById('icoCandadoDel');
            const inputDel = campos[0];

            function cerrarMenuDelegaciones() {
                if (menuSelloDel) menuSelloDel.classList.add('hidden');
            }

            function establecerBloqueoDelegacion(desbloqueado) {
                if (!inputDel) return;
                ctx.delegacionDesbloqueada = !!desbloqueado;
                inputDel.readOnly = !desbloqueado;
                if (desbloqueado) {
                    inputDel.classList.remove('bg-sky-50/80', 'dark:bg-sky-950/40', 'border-sky-300', 'dark:border-sky-700', 'cursor-not-allowed');
                    inputDel.classList.add('bg-emerald-50', 'dark:bg-emerald-950/40', 'border-emerald-500');
                    if (icoCandadoDel) icoCandadoDel.className = 'fa-solid fa-lock-open text-emerald-700 dark:text-emerald-300';
                    if (btnCambiarDelegacion) btnCambiarDelegacion.title = 'Elegir delegación del catálogo (autorizado)';
                } else {
                    inputDel.classList.remove('bg-emerald-50', 'dark:bg-emerald-950/40', 'border-emerald-500');
                    inputDel.classList.add('bg-sky-50/80', 'dark:bg-sky-950/40', 'border-sky-300', 'dark:border-sky-700', 'cursor-not-allowed');
                    if (icoCandadoDel) icoCandadoDel.className = 'fa-solid fa-lock';
                    if (btnCambiarDelegacion) btnCambiarDelegacion.title = 'Solicitar autorización para cambiar delegación';
                    cerrarMenuDelegaciones();
                }
            }

            function renderMenuDelegaciones() {
                if (!menuSelloDel) return;
                const claveActual = (inputDel?.value || '').trim();
                menuSelloDel.innerHTML = '';

                const header = document.createElement('div');
                header.className = 'px-2.5 py-1 text-[10px] font-semibold uppercase tracking-wider text-gray-400 dark:text-gray-500 border-b border-gray-100 dark:border-gray-700 flex justify-between';
                header.innerHTML = `<span>Catálogo Delegaciones</span><span>${ctx.delegacionDesbloqueada ? 'Desbloqueado' : 'Cambiar requiere aut.'}</span>`;
                menuSelloDel.appendChild(header);

                CATALOGO_DELEGACIONES.forEach((d) => {
                    const clave = String(d.clave ?? d.id ?? '').padStart(2, '0');
                    const activo = clave === claveActual;
                    const btn = document.createElement('button');
                    btn.type = 'button';
                    btn.className = 'w-full text-left px-2.5 py-1.5 text-xs font-mono font-bold transition-colors flex items-center justify-between ' +
                        (activo
                            ? 'bg-sky-600 text-white'
                            : 'text-gray-800 dark:text-gray-100 hover:bg-sky-50 dark:hover:bg-gray-700');
                    btn.innerHTML = `<span>${clave} - ${d.nombre}</span>${activo ? '<i class="fa-solid fa-check text-[10px]"></i>' : ''}`;
                    btn.addEventListener('mousedown', async (e) => {
                        e.preventDefault();
                        e.stopPropagation();
                        cerrarMenuDelegaciones();

                        // Si seleccionó la misma delegación actual, no pedir autorización
                        if (clave === claveActual) {
                            campos[1]?.focus();
                            return;
                        }

                        // Si elige una delegación distinta y aún no está autorizada para este PDF, pedir autorización
                        if (!ctx.delegacionDesbloqueada) {
                            const autorizado = await solicitarPinMaestro(
                                'Cambio de delegación',
                                `Autorizar cambio de delegación (${claveActual || '--'} -> ${clave} - ${d.nombre})`
                            );
                            if (!autorizado) return;
                            establecerBloqueoDelegacion(true);
                        }

                        inputDel.value = clave;
                        ctx.delSeleccionada = { id: d.id, clave, nombre: d.nombre };
                        construirNombreSellos();
                        campos[1]?.focus();
                    });
                    menuSelloDel.appendChild(btn);
                });
                menuSelloDel.classList.remove('hidden');
            }

            window.aplicarDelegacionDetectada = function(ctxRef, mantenerDesbloqueo = false, mantenerPreferenciaFracc = false) {
                if (!inputDel) return;
                const pdf = (ctxRef && ctxRef.listaPdfs && ctxRef.indiceActual >= 0) ? ctxRef.listaPdfs[ctxRef.indiceActual] : null;
                let claveDetectada = '';
                let delEncontrada = null;

                if (pdf && (pdf.nombre || pdf.nombre_base_pdf)) {
                    const m = String(pdf.nombre || pdf.nombre_base_pdf).match(/^(\d{2})[_-]/);
                    if (m) {
                        claveDetectada = m[1];
                        delEncontrada = CATALOGO_DELEGACIONES.find(d => String(d.clave ?? d.id).padStart(2, '0') === claveDetectada) || null;
                    }
                }
                if (!claveDetectada && ctxRef && ctxRef.delSeleccionada && ctxRef.delSeleccionada.clave) {
                    claveDetectada = String(ctxRef.delSeleccionada.clave).padStart(2, '0');
                }
                if (delEncontrada && !mantenerDesbloqueo && ctxRef) {
                    ctxRef.delSeleccionada = {
                        id: delEncontrada.id,
                        clave: String(delEncontrada.clave ?? delEncontrada.id).padStart(2, '0'),
                        nombre: delEncontrada.nombre
                    };
                }

                // Si ya estaba desbloqueado (ej. pasando a segunda captura tras autorización), conservar la delegación elegida
                if (mantenerDesbloqueo && ctxRef && ctxRef.delSeleccionada && ctxRef.delSeleccionada.clave) {
                    inputDel.value = String(ctxRef.delSeleccionada.clave).padStart(2, '0');
                } else if (claveDetectada) {
                    inputDel.value = claveDetectada;
                }

                establecerBloqueoDelegacion(mantenerDesbloqueo);
                if (typeof window.aplicarReglaFraccionamientoOriginal === 'function') {
                    window.aplicarReglaFraccionamientoOriginal(ctxRef, mantenerPreferenciaFracc);
                }
                construirNombreSellos();
            };

            const inputSecc = campos[1];
            const inputFracc = campos[5];
            const btnToggleMenuFracc = document.getElementById('btnToggleMenuFracc');
            const wrapChkFraccAuto = document.getElementById('wrapChkFraccAuto');
            const chkFraccAuto = document.getElementById('chkFraccAuto');

            function establecerBloqueoSeccion02(bloqueado) {
                window._seccionBloqueada02 = !!bloqueado;
                if (!inputSecc) return;
                inputSecc.readOnly = !!bloqueado;
                if (bloqueado) {
                    inputSecc.value = '02';
                    inputSecc.classList.remove('bg-gray-50', 'dark:bg-gray-800', 'border-gray-300', 'dark:border-gray-600', 'focus:bg-white', 'dark:focus:bg-gray-700');
                    inputSecc.classList.add('bg-sky-50/80', 'dark:bg-sky-950/40', 'border-sky-300', 'dark:border-sky-700', 'cursor-not-allowed');
                    inputSecc.title = 'Sección 02 asignada automáticamente para ACTOS_Y_CONTRATOS / CREDITO_AGRICOLA (no modificable)';
                } else {
                    inputSecc.classList.remove('bg-sky-50/80', 'dark:bg-sky-950/40', 'border-sky-300', 'dark:border-sky-700', 'cursor-not-allowed');
                    inputSecc.classList.add('bg-gray-50', 'dark:bg-gray-800', 'border-gray-300', 'dark:border-gray-600', 'focus:bg-white', 'dark:focus:bg-gray-700');
                    inputSecc.title = '';
                }
            }

            function extraerSegmentosNombreSellosLocal(nombre) {
                const limpio = String(nombre || '').replace(/\.pdf$/i, '').trim().replace(/-/g, '_');
                if (!limpio) return null;
                const partes = limpio.split('_');
                if (partes.length === 9) return partes;
                if (partes.length > 9) {
                    const del = partes[0];
                    const secc = partes[1];
                    const libro = partes[2];
                    const bis = partes[partes.length - 1];
                    const inscr = partes[partes.length - 2];
                    const anio = partes[partes.length - 3];
                    let idxVol = 4;
                    for (let i = 4; i <= partes.length - 5; i++) {
                        if (/^\d{2,3}$/.test(partes[i])) {
                            idxVol = i;
                            break;
                        }
                    }
                    const tomo = partes.slice(3, idxVol).join('_');
                    const vol = partes[idxVol] || '00';
                    const fracc = partes.slice(idxVol + 1, partes.length - 3).join('_');
                    return [del, secc, libro, tomo, vol, fracc, anio, inscr, bis];
                }
                return null;
            }

            function establecerBloqueoFraccionamiento(bloqueado) {
                window._fraccBloqueadoPorCatalogo = !!bloqueado;
                if (!inputFracc) return;
                inputFracc.readOnly = !!bloqueado;
                if (bloqueado) {
                    cerrarMenuCatalogo(5);
                    inputFracc.classList.remove('bg-gray-50', 'dark:bg-gray-800', 'border-gray-300', 'dark:border-gray-600', 'focus:bg-white', 'dark:focus:bg-gray-700');
                    inputFracc.classList.add('bg-sky-50/80', 'dark:bg-sky-950/40', 'border-sky-300', 'dark:border-sky-700', 'cursor-not-allowed');
                    inputFracc.title = 'Fraccionamiento asignado automáticamente según el número de Libro (desmarca "Auto" para escribir números)';
                    btnToggleMenuFracc?.classList.add('hidden');
                } else {
                    inputFracc.classList.remove('bg-sky-50/80', 'dark:bg-sky-950/40', 'border-sky-300', 'dark:border-sky-700', 'cursor-not-allowed');
                    inputFracc.classList.add('bg-gray-50', 'dark:bg-gray-800', 'border-gray-300', 'dark:border-gray-600', 'focus:bg-white', 'dark:focus:bg-gray-700');
                    if (window._esPdfFraccYColonias) {
                        cerrarMenuCatalogo(5);
                        inputFracc.title = 'Modo manual numérico activado (marca "Auto" para usar el fraccionamiento del Libro)';
                        btnToggleMenuFracc?.classList.add('hidden');
                    } else {
                        inputFracc.title = '';
                        btnToggleMenuFracc?.classList.remove('hidden');
                    }
                }
            }

            chkFraccAuto?.addEventListener('change', () => {
                if (!window._esPdfFraccYColonias) return;
                const usarAuto = !!chkFraccAuto.checked;
                if (typeof ctx !== 'undefined' && ctx) {
                    ctx.fraccionamientoBloqueadoPorCatalogo = usarAuto;
                }
                establecerBloqueoFraccionamiento(usarAuto);
                if (inputFracc) {
                    if (usarAuto) {
                        const libroActual = (campos[2]?.value || '').trim();
                        const fraccAuto = libroActual
                            ? CapturaReglas.detectarFraccionamientoPorLibro(libroActual, campos[0]?.value || '', campos[1]?.value || '')
                            : null;
                        inputFracc.value = fraccAuto || '';
                        ajustarAnchoInputDinamico(inputFracc);
                    } else {
                        if (!/^\d*$/.test(inputFracc.value)) {
                            inputFracc.value = '';
                        }
                        ajustarAnchoInputDinamico(inputFracc);
                        inputFracc.focus();
                        inputFracc.select();
                    }
                }
                construirNombreSellos();
            });

            window.aplicarReglaFraccionamientoOriginal = function(ctxRef, mantenerPreferenciaFracc = false) {
                const pdf = (ctxRef && ctxRef.listaPdfs && ctxRef.indiceActual >= 0) ? ctxRef.listaPdfs[ctxRef.indiceActual] : null;
                const nombreOrig = pdf ? (pdf.nombre || pdf.nombre_base_pdf || '') : '';
                const nombreOrigUpper = String(nombreOrig).toUpperCase().replace(/-/g, '_');
                const segs = extraerSegmentosNombreSellosLocal(nombreOrig);

                // Regla: si el PDF dice ACTOS_Y_CONTRATOS o CREDITO_AGRICOLA, la sección SIEMPRE debe ser 02
                const esActosOCredito = nombreOrigUpper.includes('ACTOS_Y_CONTRATOS') || nombreOrigUpper.includes('CREDITO_AGRICOLA');
                if (ctxRef) {
                    ctxRef.seccionForzada02 = esActosOCredito;
                }
                establecerBloqueoSeccion02(esActosOCredito);

                const esTomoAuxiliar = !!(segs && String(segs[3] || '').toUpperCase() === 'AUXILIAR');
                const esFraccYColonias = !!(segs && (String(segs[5] || '').toUpperCase() === 'FRACCIONAMIENTOS_Y_COLONIAS' || esTomoAuxiliar));
                window._esPdfFraccYColonias = esFraccYColonias;

                establecerBloqueoLibro(false);

                let usarAutoFracc = false;
                if (esFraccYColonias) {
                    wrapChkFraccAuto?.classList.remove('hidden');
                    if (chkFraccAuto) {
                        if (!mantenerPreferenciaFracc) {
                            chkFraccAuto.checked = true;
                        }
                        usarAutoFracc = !!chkFraccAuto.checked;
                    } else {
                        usarAutoFracc = true;
                    }
                } else {
                    wrapChkFraccAuto?.classList.add('hidden');
                    if (chkFraccAuto) chkFraccAuto.checked = true;
                }

                if (ctxRef) {
                    ctxRef.fraccionamientoBloqueadoPorCatalogo = usarAutoFracc;
                }
                establecerBloqueoFraccionamiento(usarAutoFracc);

                if (esFraccYColonias && usarAutoFracc && inputFracc) {
                    const libroActual = (campos[2]?.value || '').trim();
                    const fraccAuto = libroActual
                        ? CapturaReglas.detectarFraccionamientoPorLibro(libroActual, campos[0]?.value || '', campos[1]?.value || '')
                        : null;
                    inputFracc.value = fraccAuto || '';
                    ajustarAnchoInputDinamico(inputFracc);
                }
            };

            inputDel?.addEventListener('input', () => {
                if (inputDel.readOnly) return;
                const val = inputDel.value.trim();
                if (/^\d{2}$/.test(val)) {
                    const encontrada = CATALOGO_DELEGACIONES.find(d => String(d.clave ?? d.id).padStart(2, '0') === val);
                    if (encontrada) {
                        ctx.delSeleccionada = { id: encontrada.id, clave: val, nombre: encontrada.nombre };
                    }
                }
            });

            inputDel?.addEventListener('blur', () => {
                setTimeout(cerrarMenuDelegaciones, 120);
            });

            function toggleMenuDelegaciones(e) {
                e.preventDefault();
                e.stopPropagation();
                if (menuSelloDel && !menuSelloDel.classList.contains('hidden')) {
                    cerrarMenuDelegaciones();
                } else {
                    renderMenuDelegaciones();
                }
            }

            // Permitir ver siempre el catálogo de delegaciones sin autorización (desde el botón o haciendo clic en 1. Del.)
            btnCambiarDelegacion?.addEventListener('click', toggleMenuDelegaciones);
            inputDel?.addEventListener('click', toggleMenuDelegaciones);
            document.addEventListener('click', (e) => {
                if (menuSelloDel && !menuSelloDel.contains(e.target) && e.target !== btnCambiarDelegacion && e.target !== inputDel) {
                    cerrarMenuDelegaciones();
                }
            });

            // Aplicar maxlength dinámico si fue modificado con `php artisan sellos:ajustar-digitos`
            if (window.REGLAS_DIGITOS_SELLOS) {
                const ordenClaves = ['delegacion', 'seccion', 'libro', 'tomo', 'volumen', 'fraccionamiento', 'anio', 'inscripcion', 'bis'];
                ordenClaves.forEach((k, i) => {
                    const r = window.REGLAS_DIGITOS_SELLOS[k];
                    if (r && r.max && campos[i]) {
                        campos[i].setAttribute('maxlength', String(r.max));
                    }
                });
            }

            // Al presionar Limpiar, delegar en CapturaProcesos.reiniciarCaptura (que ya repuebla la delegación detectada)
            ajustarTodosInputsDinamicos();
            construirNombreSellos();
            setTimeout(() => {
                if (campos[0] && campos[0].readOnly && campos[1]) campos[1].focus();
                else campos[0]?.focus();
            }, 250);
        })();

        // Botón Pantalla Completa eliminado por requerimiento operativo

        document.addEventListener('fullscreenchange', () => {
            const btnPC = document.getElementById('btnPantallaCompleta');
            if (btnPC) {
                if (document.fullscreenElement) {
                    btnPC.innerHTML = '<i class="fa-solid fa-compress"></i> Ventana';
                } else {
                    btnPC.innerHTML = '<i class="fa-solid fa-expand"></i> Pantalla';
                }
            }
        });

        // ==================================================
        // MODO CLARO / OSCURO (persistente) + FILTROS DE VISIÓN DEL PDF
        // ==================================================
        function aplicarTemaCaptura(tema) {
            if (tema === 'dark') {
                htmlEl.classList.remove('light');
                htmlEl.classList.add('dark');
                if (btnModo) btnModo.innerHTML = '<i class="fa-solid fa-sun"></i> Claro';
            } else {
                htmlEl.classList.remove('dark');
                htmlEl.classList.add('light');
                if (btnModo) btnModo.innerHTML = '<i class="fa-solid fa-moon"></i> Oscuro';
            }
            localStorage.setItem('val_tema_captura', tema);
        }

        aplicarTemaCaptura(localStorage.getItem('val_tema_captura') || 'light');

        btnModo?.addEventListener('click', () => {
            aplicarTemaCaptura(htmlEl.classList.contains('dark') ? 'light' : 'dark');
        });

        let filtroVisorEstado = {
            preset: 'normal',
            contraste: 100,
            brillo: 100,
            sepia: 0,
            invertir: false,
            hue_rotate: false,
            grises: false
        };

        try {
            const guardado = JSON.parse(localStorage.getItem('val_filtro_visor_pdf') || 'null');
            if (guardado && typeof guardado === 'object') {
                filtroVisorEstado = { ...filtroVisorEstado, ...guardado };
            }
        } catch (_) {}

        function aplicarFiltroVisorMain() {
            const visor = document.getElementById('pdfViewer');
            const partes = [];
            if (filtroVisorEstado.invertir) partes.push('invert(1)');
            if (filtroVisorEstado.hue_rotate) partes.push('hue-rotate(180deg)');
            if (filtroVisorEstado.grises) partes.push('grayscale(1)');
            if (filtroVisorEstado.sepia > 0) partes.push(`sepia(${filtroVisorEstado.sepia}%)`);
            partes.push(`contrast(${filtroVisorEstado.contraste}%)`);
            partes.push(`brightness(${filtroVisorEstado.brillo}%)`);

            if (visor) {
                visor.style.filter = filtroVisorEstado.preset === 'normal' ? 'none' : partes.join(' ');
            }

            const rngC = document.getElementById('mainRngContraste');
            const rngB = document.getElementById('mainRngBrillo');
            const rngS = document.getElementById('mainRngSepia');
            const lblC = document.getElementById('mainLblContraste');
            const lblB = document.getElementById('mainLblBrillo');
            const lblS = document.getElementById('mainLblSepia');
            if (rngC) rngC.value = filtroVisorEstado.contraste;
            if (rngB) rngB.value = filtroVisorEstado.brillo;
            if (rngS) rngS.value = filtroVisorEstado.sepia;
            if (lblC) lblC.textContent = filtroVisorEstado.contraste + '%';
            if (lblB) lblB.textContent = filtroVisorEstado.brillo + '%';
            if (lblS) lblS.textContent = filtroVisorEstado.sepia + '%';

            ['normal', 'dark_reader', 'alto_contraste', 'tinta_tenue', 'blanco_negro', 'modo_oscuro'].forEach(p => {
                const btn = document.getElementById('btnMainPreset-' + p);
                if (!btn) return;
                if (filtroVisorEstado.preset === p) {
                    btn.className = 'px-2 py-0.5 rounded text-[10px] font-bold bg-sky-600 text-white transition flex items-center gap-1';
                } else {
                    btn.className = 'px-2 py-0.5 rounded text-[10px] font-semibold text-slate-300 hover:bg-slate-700 hover:text-white transition flex items-center gap-1';
                }
            });

            localStorage.setItem('val_filtro_visor_pdf', JSON.stringify(filtroVisorEstado));
        }

        window.seleccionarPresetVisor = function (preset) {
            const PRESETS = {
                normal:         { contraste: 100, brillo: 100, invertir: false, hue_rotate: false, sepia: 0,  grises: false },
                dark_reader:    { contraste: 105, brillo: 92,  invertir: true,  hue_rotate: true,  sepia: 30, grises: false },
                alto_contraste: { contraste: 160, brillo: 95,  invertir: false, hue_rotate: false, sepia: 0,  grises: false },
                tinta_tenue:    { contraste: 220, brillo: 90,  invertir: false, hue_rotate: false, sepia: 0,  grises: true  },
                blanco_negro:   { contraste: 180, brillo: 100, invertir: false, hue_rotate: false, sepia: 0,  grises: true  },
                modo_oscuro:    { contraste: 120, brillo: 95,  invertir: true,  hue_rotate: false, sepia: 0,  grises: false }
            };
            const cfg = PRESETS[preset] || PRESETS.normal;
            filtroVisorEstado = { preset, ...cfg };
            aplicarFiltroVisorMain();
        };

        window.actualizarFiltroDesdeSlidersMain = function () {
            const rngC = document.getElementById('mainRngContraste');
            const rngB = document.getElementById('mainRngBrillo');
            const rngS = document.getElementById('mainRngSepia');
            if (!rngC || !rngB) return;
            filtroVisorEstado.preset = 'personalizado';
            filtroVisorEstado.contraste = parseInt(rngC.value, 10);
            filtroVisorEstado.brillo = parseInt(rngB.value, 10);
            filtroVisorEstado.sepia = rngS ? parseInt(rngS.value, 10) : 0;
            aplicarFiltroVisorMain();
        };

        aplicarFiltroVisorMain();

        if (rbRegla1) {
            rbRegla1.addEventListener('change', () => {
                if (rbRegla1.checked) {
                    lblEstado.innerHTML = "Ejemplo: 01_2024_123456 (Folio de 1 a 6 dígitos)";
                    txtNombre.maxLength = 14;
                    validarInput();
                }
            });
        }

        if (rbRegla2) {
            rbRegla2.addEventListener('change', () => {
                if (rbRegla2.checked) {
                    lblEstado.innerHTML = "Ejemplo: 01_01_01_01_00_00_2011_0090_00";
                    txtNombre.maxLength = 100;
                    validarInput();
                }
            });
        }

        txtNombre.addEventListener('paste', e => e.preventDefault());
        txtNombre.addEventListener('copy', e => e.preventDefault());
        txtNombre.addEventListener('cut', e => e.preventDefault());
        txtNombre.addEventListener('contextmenu', e => e.preventDefault());
        txtNombre.addEventListener('keypress', e => {
            if (!/[0-9_\-]/.test(e.key) && e.key !== 'Enter') {
                e.preventDefault();
            }
        });

        let valorAnterior = "";
        txtNombre.addEventListener('input', function (e) {
            let val = this.value;
            val = val.replace(/-/g, '_');

            // Auto-guiones usando el módulo externo CapturaReglas
            val = CapturaReglas.aplicarAutoGuiones(val, valorAnterior, rbRegla1 ? rbRegla1.checked : false, rbRegla2 ? rbRegla2.checked : false);

            this.value = val;
            valorAnterior = val;
            validarInput();
        });

        // Escuchar Enter en el input de captura
        txtNombre.addEventListener('keydown', (e) => {
            if (e.key === 'Enter') {
                e.preventDefault();
                if (accionEnEspera === 'Duplicar') {
                    CapturaProcesos.procesarDuplicar(ctx);
                } else {
                    CapturaProcesos.procesarRenombrar(ctx);
                }
            }
        });

        // Escuchar la tecla Tab para regresar al inicio de la captura desde el botón Renombrar
        document.addEventListener('keydown', (e) => {
            if (e.key === 'Tab') {
                if (!loteActualId) return;

                const btnRenombrar = document.getElementById('btnRenombrar');
                const selloDel = document.getElementById('selloDel');
                const selloSecc = document.getElementById('selloSecc');
                const selloBis = document.getElementById('selloBis');
                const primerInputEditable = (selloDel && !selloDel.readOnly) ? selloDel : (selloSecc || selloDel);

                if (document.activeElement === btnRenombrar) {
                    e.preventDefault();
                    e.stopPropagation();
                    if (e.shiftKey) {
                        if (selloBis) {
                            selloBis.focus();
                            selloBis.select();
                        }
                    } else if (primerInputEditable) {
                        primerInputEditable.focus();
                        primerInputEditable.select();
                    }
                }
            }
        });

        // Búsqueda completamente automática de lote al abrir la página (auto-selección de regla por asignación de usuario)
        const ASIGNACION_USUARIO = @json($asignacionUsuario ?? null);
        let CATALOGO_INCONSISTENCIAS = @json($catalogoInconsistencias ?? []);
        const ESTADO_HORARIO = @json($estadoHorario ?? ['permitido' => true, 'en_horario' => true, 'mensaje' => null]);
        const SERVIDOR_TZ = @json($servidorZonaHoraria ?? 'America/Mexico_City');
        const SERVIDOR_OFFSET_MS = {{ (int) ($servidorTimestampMs ?? (now()->timestamp * 1000)) }} - Date.now();

        // Reloj en vivo sincronizado con la hora oficial del servidor + aviso 10 min antes del fin de turno
        (function iniciarRelojServidor() {
            const fmt = new Intl.DateTimeFormat('es-MX', {
                timeZone: SERVIDOR_TZ,
                hour: '2-digit',
                minute: '2-digit',
                second: '2-digit',
                hour12: false
            });
            let avisoDiezMinMostrado = false;

            function calcularSegundosRestantesTurno(horaTexto) {
                if (!ESTADO_HORARIO || !ESTADO_HORARIO.hora_salida) return null;
                const [hA, mA, sA] = horaTexto.split(':').map(n => parseInt(n, 10) || 0);
                const [hS, mS] = String(ESTADO_HORARIO.hora_salida).split(':').map(n => parseInt(n, 10) || 0);
                const segActual = hA * 3600 + mA * 60 + sA;
                let segSalida = hS * 3600 + mS * 60;

                if (ESTADO_HORARIO.cruza_medianoche && segActual >= 12 * 3600 && segSalida < 12 * 3600) {
                    segSalida += 24 * 3600;
                }
                return segSalida - segActual;
            }

            function actualizarReloj() {
                const ahoraSrv = new Date(Date.now() + SERVIDOR_OFFSET_MS);
                const texto = fmt.format(ahoraSrv);
                const el1 = document.getElementById('relojServidor');
                const el2 = document.getElementById('relojServidorBloqueo');
                if (el1) el1.textContent = texto;
                if (el2) el2.textContent = texto;

                // Verificar si faltan <= 10 minutos para terminar el turno
                const rest = calcularSegundosRestantesTurno(texto);
                const banner = document.getElementById('alertaFinTurno');
                const lblBanner = document.getElementById('lblAlertaFinTurno');
                const lblCuenta = document.getElementById('lblCuentaRegresivaTurno');

                if (rest !== null && banner && lblBanner && lblCuenta) {
                    if (rest > 0 && rest <= 600) {
                        const mm = String(Math.floor(rest / 60)).padStart(2, '0');
                        const ss = String(rest % 60).padStart(2, '0');
                        banner.classList.remove('hidden', 'bg-rose-600', 'text-white');
                        banner.classList.add('bg-amber-500', 'text-slate-950');
                        lblBanner.textContent = `Atención: Tu turno (${ESTADO_HORARIO.turno_texto || ESTADO_HORARIO.hora_salida}) termina a las ${ESTADO_HORARIO.hora_salida}.`;
                        lblCuenta.textContent = `Faltan ${mm}:${ss}`;

                        if (!avisoDiezMinMostrado) {
                            avisoDiezMinMostrado = true;
                            if (typeof solicitarConfirmacion === 'function') {
                                solicitarConfirmacion(
                                    'Aviso de fin de turno',
                                    `Faltan menos de 10 minutos para que termine tu turno (${ESTADO_HORARIO.turno_texto || ESTADO_HORARIO.hora_salida}).`,
                                    'fa-clock',
                                    'text-amber-500',
                                    false
                                );
                            }
                        }
                    } else if (rest <= 0 && rest > -1800 && ESTADO_HORARIO.permitido) {
                        banner.classList.remove('hidden', 'bg-amber-500', 'text-slate-950');
                        banner.classList.add('bg-rose-600', 'text-white');
                        lblBanner.textContent = `Tu turno (${ESTADO_HORARIO.hora_salida}) ya terminó. Puedes guardar este último PDF; al guardarlo se bloqueará la estación.`;
                        lblCuenta.textContent = '00:00';
                    }
                }
            }
            actualizarReloj();
            setInterval(actualizarReloj, 1000);
        })();

        // Bloqueo total de la interfaz de captura por horario laboral
        window.bloquearPorHorario = function (mensaje) {
            const overlay = document.getElementById('overlayBloqueoHorario');
            const lblMsg = document.getElementById('lblMensajeBloqueoHorario');
            const visor = document.getElementById('pdfViewer');
            if (visor) visor.src = 'about:blank';
            document.querySelectorAll('.sello-seg, #btnRenombrar, #btnAgregarSello, #btnMoverLibros, #btnPosponerPdf, #btnInconsistencia, #btnLimpiar, #btnRotarPagina, #btnPagAnteriorVisor, #btnPagSiguienteVisor, #btnCambiarDelegacion').forEach(el => {
                el.disabled = true;
            });
            if (lblMsg && mensaje) lblMsg.textContent = mensaje;
            if (overlay) overlay.classList.remove('hidden');
        };

        window.addEventListener('DOMContentLoaded', () => {
            const ultimoDirId = localStorage.getItem('val_ultimo_directorio_id');
            const ultimaDelId = localStorage.getItem('val_ultima_delegacion_id');

            let dir = directoriosConfig.find(d => d.id === ultimoDirId) || directoriosConfig[0] || { id: 'irec', nombre: 'IREC', reglas: ['Regla2'] };
            let del = catalogoDelegaciones.find(d => String(d.id) === String(ultimaDelId)) || null;

            // Auto-seleccionar tipo de archivo, regla y delegación desde asignaciones_captura_usuario
            if (ASIGNACION_USUARIO) {
                const tipoAsig = String(ASIGNACION_USUARIO.tipo_documento || '').toUpperCase();
                const dirAsig = directoriosConfig.find(d => String(d.tipo || '').toUpperCase() === tipoAsig);
                if (dirAsig) {
                    dir = dirAsig;
                }
                if (ASIGNACION_USUARIO.delegacion_id) {
                    const delAsig = catalogoDelegaciones.find(d => String(d.id) === String(ASIGNACION_USUARIO.delegacion_id));
                    if (delAsig) del = delAsig;
                }
            }

            dirSeleccionado = dir;
            delSeleccionada = del;
            aplicarReglasDeDirectorio(dir);

            // Forzar selección automática de regla según tabla de asignaciones
            if (ASIGNACION_USUARIO && ASIGNACION_USUARIO.regla_automatica) {
                const rb1 = document.getElementById('rbRegla1');
                const rb2 = document.getElementById('rbRegla2');
                if (ASIGNACION_USUARIO.regla_automatica === 'Regla2' && rb2) {
                    rb2.checked = true;
                    if (rb1) rb1.checked = false;
                } else if (rb1) {
                    rb1.checked = true;
                    if (rb2) rb2.checked = false;
                }
            }

            const contChecksInc = document.getElementById('contenedorChecksInconsistencia');
            const lblConteoIncSel = document.getElementById('lblConteoIncSeleccionadas');
            const lblAccion = document.getElementById('lblAccionCorrectivaInc');
            const alertaCapturaImgInc = document.getElementById('alertaCapturaImagenInc');
            const contComentarioInc = document.getElementById('contenedorComentarioInc');
            const txtComentarioInc = document.getElementById('txtComentarioInconsistencia');
            const CODIGOS_IMG_SIN_CAPTURA = ['NL', 'AD', 'R10', 'SPCS', '1Y4', '1ERA4TA', '1RA4TA', '1A4A'];
            let ultimoPdfIdModalInc = null;

            const normalizarCodigoInc = (v) => String(v || '').trim().toUpperCase().replace(/[\s\-_]+/g, '');
            const normalizarTextoInc = (v) => String(v || '')
                .normalize('NFD')
                .replace(/[\u0300-\u036f]/g, '')
                .trim()
                .toLowerCase();

            const esCodigoOTexto1eraY4ta = (codNorm, motNorm = '') => {
                if (codNorm === 'SPCS' || codNorm.includes('1ERA') || codNorm.includes('1RA') || codNorm.includes('4TA') || codNorm.includes('1Y4')) {
                    return true;
                }
                if (motNorm.includes('primera') && motNorm.includes('cuarta')) {
                    return true;
                }
                if ((motNorm.includes('1era') || motNorm.includes('1ra') || motNorm.includes('1a') || motNorm.includes('1ª'))
                    && (motNorm.includes('4ta') || motNorm.includes('4a') || motNorm.includes('4ª'))) {
                    return true;
                }
                if (/\b1\b/.test(motNorm) && /\b4\b/.test(motNorm)) {
                    return true;
                }
                return false;
            };

            const obtenerCodigosIncSeleccionados = () => {
                if (!contChecksInc) return [];
                return Array.from(contChecksInc.querySelectorAll('input[type="checkbox"]:checked'))
                    .map(chk => String(chk.value || '').trim().toUpperCase())
                    .filter(Boolean);
            };

            const obtenerItemsIncSeleccionados = () => {
                const cods = obtenerCodigosIncSeleccionados();
                return cods.map(c => CATALOGO_INCONSISTENCIAS.find(it => String(it.codigo || '').trim().toUpperCase() === c)).filter(Boolean);
            };

            const esInconsistenciaConComentario = () => {
                const cods = obtenerCodigosIncSeleccionados();
                if (cods.some(c => normalizarCodigoInc(c) === 'R10')) return true;
                const items = obtenerItemsIncSeleccionados();
                return items.some(it => Number(it.id || 0) === 26 || normalizarCodigoInc(it.codigo) === 'R10');
            };

            const requiereCapturaBloquesParaInc = () => {
                const cods = obtenerCodigosIncSeleccionados();
                if (!cods.length) return false;
                if (cods.some(c => {
                    const cn = normalizarCodigoInc(c);
                    return CODIGOS_IMG_SIN_CAPTURA.includes(cn) || cn === 'R10' || esCodigoOTexto1eraY4ta(cn, '');
                })) {
                    return false;
                }
                const items = obtenerItemsIncSeleccionados();
                if (!items.length) return false;
                const tieneIndexacion = items.some(it => String(it.tipo || 'imagenes').trim().toLowerCase() === 'indexacion');
                if (tieneIndexacion) return false;
                const tieneSinCaptura = items.some(it => {
                    const cod = normalizarCodigoInc(it.codigo);
                    const mot = normalizarTextoInc(it.motivo_rechazo);
                    return Number(it.id || 0) === 26
                        || CODIGOS_IMG_SIN_CAPTURA.includes(cod)
                        || cod === 'R10'
                        || esCodigoOTexto1eraY4ta(cod, mot)
                        || mot.includes('r10')
                        || mot.includes('otra inconsistencia');
                });
                return !tieneSinCaptura;
            };

            const verificarBloquesSelloCompletos = () => {
                const idsBloques = ['selloDel', 'selloSecc', 'selloLibro', 'selloTomo', 'selloVol', 'selloFracc', 'selloAnio', 'selloInscr', 'selloBis'];
                const faltantes = [];
                let primerVacio = null;
                idsBloques.forEach((idB) => {
                    const el = document.getElementById(idB);
                    if (el && String(el.value || '').trim() === '') {
                        faltantes.push(idB);
                        if (!primerVacio) primerVacio = el;
                    }
                });
                const nombreArmado = (document.getElementById('txtNombre')?.value || '').trim();
                return {
                    completo: faltantes.length === 0 && nombreArmado !== '',
                    nombre: nombreArmado,
                    primerVacio,
                };
            };

            const actualizarInfoInc = () => {
                const items = obtenerItemsIncSeleccionados();
                if (lblConteoIncSel) {
                    lblConteoIncSel.textContent = `${items.length} seleccionada(s)`;
                }
                if (lblAccion) {
                    const acciones = items.map(it => it.accion_correctiva).filter(Boolean);
                    lblAccion.textContent = acciones.length ? `Acción correctiva: ${Array.from(new Set(acciones)).join(' · ')}` : '';
                }
                if (contComentarioInc) {
                    const mostrarComentario = esInconsistenciaConComentario();
                    contComentarioInc.classList.toggle('hidden', !mostrarComentario);
                    if (!mostrarComentario && txtComentarioInc) {
                        txtComentarioInc.value = '';
                    }
                }
                if (alertaCapturaImgInc) {
                    if (!items.length) {
                        alertaCapturaImgInc.className = 'mb-3 p-2.5 rounded-lg text-xs border bg-slate-50 dark:bg-gray-900 border-slate-200 dark:border-gray-700 text-slate-600 dark:text-gray-300';
                        alertaCapturaImgInc.innerHTML = '<i class="fa-solid fa-circle-info mr-1"></i> Selecciona una o más inconsistencias del catálogo.';
                    } else if (requiereCapturaBloquesParaInc()) {
                        const est = verificarBloquesSelloCompletos();
                        if (est.completo) {
                            alertaCapturaImgInc.className = 'mb-3 p-2.5 rounded-lg text-xs border bg-emerald-50 dark:bg-emerald-950/50 border-emerald-300 dark:border-emerald-700 text-emerald-800 dark:text-emerald-200';
                            alertaCapturaImgInc.innerHTML = `<i class="fa-solid fa-circle-check mr-1"></i> <strong>Inconsistencia de Imagen:</strong> se guardará con el nombre capturado <code class="font-mono font-bold">${est.nombre}</code>.`;
                        } else {
                            alertaCapturaImgInc.className = 'mb-3 p-2.5 rounded-lg text-xs border bg-amber-50 dark:bg-amber-950/50 border-amber-300 dark:border-amber-700 text-amber-800 dark:text-amber-200';
                            alertaCapturaImgInc.innerHTML = '<i class="fa-solid fa-pen-to-square mr-1"></i> <strong>Inconsistencia de Imagen:</strong> requiere capturar los <strong>9 bloques del sello</strong> antes de enviarla.';
                        }
                    } else {
                        alertaCapturaImgInc.className = 'mb-3 p-2.5 rounded-lg text-xs border bg-sky-50 dark:bg-sky-950/50 border-sky-300 dark:border-sky-700 text-sky-800 dark:text-sky-200';
                        alertaCapturaImgInc.innerHTML = '<i class="fa-solid fa-forward mr-1"></i> No requiere capturar los 9 bloques del sello.';
                    }
                }
            };

            const renderizarChecksCatalogoInc = (codigosPrevios = []) => {
                if (!contChecksInc) return;
                const setPrev = new Set((codigosPrevios || []).map(c => String(c).trim().toUpperCase()));

                const ordenadas = [...CATALOGO_INCONSISTENCIAS].sort((a, b) => {
                    const diffUsos = Number(b.usos || 0) - Number(a.usos || 0);
                    if (diffUsos !== 0) return diffUsos;
                    return String(a.codigo || '').localeCompare(String(b.codigo || ''));
                });

                const masUsadas = ordenadas.filter(c => Number(c.usos || 0) > 0).slice(0, 6);
                const setMasUsadas = new Set(masUsadas.map(c => String(c.codigo || '').trim().toUpperCase()));

                const restantes = ordenadas.filter(c => !setMasUsadas.has(String(c.codigo || '').trim().toUpperCase()));
                const imgs = restantes.filter(c => String(c.tipo || 'imagenes').toLowerCase() !== 'indexacion');
                const crits = restantes.filter(c => String(c.tipo || '').toLowerCase() === 'indexacion');

                const renderGrupo = (titulo, icono, colorClase, lista, mostrarTipoBadge = false) => {
                    if (!lista.length) return '';
                    const itemsHtml = lista.map((inc) => {
                        const codUpper = String(inc.codigo || '').trim().toUpperCase();
                        const checked = setPrev.has(codUpper) ? 'checked' : '';
                        const esCrit = String(inc.tipo || 'imagenes').toLowerCase() === 'indexacion';
                        const badgeTipo = mostrarTipoBadge
                            ? `<span class="ml-1 px-1.5 py-0.5 rounded text-[9px] font-bold uppercase ${esCrit ? 'bg-orange-100 text-orange-800 dark:bg-orange-900/50 dark:text-orange-200' : 'bg-amber-100 text-amber-800 dark:bg-amber-900/50 dark:text-amber-200'}">${esCrit ? 'Criterio' : 'Imagen'}</span>`
                            : '';
                        return `
                            <label class="flex items-start gap-2 px-2 py-1.5 rounded hover:bg-gray-100 dark:hover:bg-gray-700/60 cursor-pointer text-xs">
                                <input type="checkbox" value="${inc.codigo}" data-id="${inc.id ?? ''}" data-tipo="${inc.tipo ?? 'imagenes'}" ${checked}
                                       class="mt-0.5 rounded border-gray-300 text-amber-500 focus:ring-amber-500 cursor-pointer">
                                <span class="leading-tight">
                                    <strong class="font-mono">${inc.codigo}</strong> — ${inc.motivo_rechazo}${badgeTipo}
                                </span>
                            </label>
                        `;
                    }).join('');
                    return `
                        <div class="mb-2">
                            <div class="text-[11px] font-extrabold uppercase tracking-wider px-2 py-1 rounded ${colorClase} mb-1">
                                <i class="${icono} mr-1"></i> ${titulo}
                            </div>
                            <div class="space-y-0.5">${itemsHtml}</div>
                        </div>
                    `;
                };

                contChecksInc.innerHTML =
                    renderGrupo('Más usadas', 'fa-solid fa-fire', 'bg-sky-100 text-sky-900 dark:bg-sky-900/50 dark:text-sky-200', masUsadas, true)
                    + renderGrupo('Imágenes (requiere capturar sello, excepto NL, AD, R10, SPCS / 1era y 4ta)', 'fa-solid fa-image', 'bg-amber-100 text-amber-900 dark:bg-amber-900/50 dark:text-amber-200', imgs)
                    + renderGrupo('Criterios / Indexación', 'fa-solid fa-list-check', 'bg-orange-100 text-orange-900 dark:bg-orange-900/50 dark:text-orange-200', crits);

                contChecksInc.querySelectorAll('input[type="checkbox"]').forEach((chk) => {
                    chk.addEventListener('change', () => {
                        actualizarInfoInc();
                        if (esInconsistenciaConComentario() && txtComentarioInc) {
                            txtComentarioInc.focus();
                        }
                    });
                });
                actualizarInfoInc();
            };

            renderizarChecksCatalogoInc([]);

            const btnCancelarIncImg = document.getElementById('btnCancelarInconsistenciaImagen');
            window.INCONSISTENCIA_IMAGEN_EN_CAPTURA = false;

            window.establecerModoInconsistenciaImagen = (activo, limpiarChecks = false) => {
                window.INCONSISTENCIA_IMAGEN_EN_CAPTURA = !!activo;
                const btnRen = document.getElementById('btnRenombrar');
                const btnIncActual = document.getElementById('btnInconsistencia');

                if (window.INCONSISTENCIA_IMAGEN_EN_CAPTURA) {
                    if (btnRen) {
                        btnRen.disabled = true;
                        btnRen.title = 'Bloqueado: captura los 9 bloques y presiona Inconsistencia (o Cancelar Inconsistencia).';
                    }
                    if (btnIncActual) {
                        btnIncActual.classList.add('ring-2', 'ring-amber-600', 'ring-offset-1');
                    }
                    btnCancelarIncImg?.classList.remove('hidden');
                } else {
                    if (btnRen) {
                        btnRen.title = '';
                    }
                    if (btnIncActual) {
                        btnIncActual.classList.remove('ring-2', 'ring-amber-600', 'ring-offset-1');
                    }
                    btnCancelarIncImg?.classList.add('hidden');
                    if (limpiarChecks) {
                        ultimoPdfIdModalInc = null;
                        if (txtComentarioInc) txtComentarioInc.value = '';
                        renderizarChecksCatalogoInc([]);
                    }
                    if (typeof validarInput === 'function') {
                        validarInput();
                    }
                }
            };

            btnCancelarIncImg?.addEventListener('click', () => {
                window.establecerModoInconsistenciaImagen(false, true);
            });

            // Interceptar botón Inconsistencia para usar el catálogo con selección múltiple
            const btnInc = document.getElementById('btnInconsistencia');
            const modalInc = document.getElementById('modalInconsistenciaCatalogo');
            if (btnInc && modalInc) {
                const btnClon = btnInc.cloneNode(true);
                btnInc.parentNode.replaceChild(btnClon, btnInc);
                btnClon.addEventListener('click', () => {
                    const pdfActual = (typeof ctx !== 'undefined' && ctx.listaPdfs && ctx.listaPdfs[ctx.indiceActual]) ? ctx.listaPdfs[ctx.indiceActual] : null;
                    const idPdfActual = pdfActual ? `${pdfActual.indice_pdf_id || ''}|${pdfActual.nombre || ''}` : null;
                    // Si cambió de PDF, limpiar selección previa; si es el mismo PDF (ej. volvió a llenar los 9 bloques), conservar checks
                    if (idPdfActual !== ultimoPdfIdModalInc) {
                        ultimoPdfIdModalInc = idPdfActual;
                        if (txtComentarioInc) txtComentarioInc.value = '';
                        renderizarChecksCatalogoInc([]);
                    } else {
                        actualizarInfoInc();
                    }
                    modalInc.classList.remove('hidden');
                });
            }

            const btnActualizarCatInc = document.getElementById('btnActualizarCatalogoInc');
            const lblEstadoCatInc = document.getElementById('lblEstadoCatalogoInc');
            if (btnActualizarCatInc) {
                btnActualizarCatInc.addEventListener('click', async () => {
                    if (btnActualizarCatInc.disabled) return;
                    const seleccionadosPrevios = obtenerCodigosIncSeleccionados();
                    btnActualizarCatInc.disabled = true;
                    const ico = btnActualizarCatInc.querySelector('i');
                    if (ico) ico.classList.add('fa-spin');
                    if (lblEstadoCatInc) {
                        lblEstadoCatInc.textContent = 'Actualizando...';
                        lblEstadoCatInc.className = 'text-[11px] text-sky-600 dark:text-sky-400 font-semibold';
                    }

                    try {
                        const resp = await fetch("{{ route('admin.captura.catalogoInconsistencias') }}", {
                            credentials: 'same-origin',
                            headers: { 'Accept': 'application/json' },
                        });
                        if (!resp.ok) throw new Error(`HTTP ${resp.status}`);
                        const data = await resp.json();
                        if (!data.ok || !Array.isArray(data.items)) {
                            throw new Error('Respuesta inválida');
                        }

                        CATALOGO_INCONSISTENCIAS = data.items;
                        renderizarChecksCatalogoInc(seleccionadosPrevios);

                        if (lblEstadoCatInc) {
                            lblEstadoCatInc.textContent = `Actualizado (${CATALOGO_INCONSISTENCIAS.length}) ✓`;
                            lblEstadoCatInc.className = 'text-[11px] text-emerald-600 dark:text-emerald-400 font-semibold';
                            setTimeout(() => {
                                if (lblEstadoCatInc.textContent.includes('✓')) lblEstadoCatInc.textContent = '';
                            }, 3000);
                        }
                    } catch (err) {
                        if (lblEstadoCatInc) {
                            lblEstadoCatInc.textContent = 'Error al actualizar';
                            lblEstadoCatInc.className = 'text-[11px] text-red-600 dark:text-red-400 font-semibold';
                        }
                    } finally {
                        btnActualizarCatInc.disabled = false;
                        if (ico) ico.classList.remove('fa-spin');
                    }
                });
            }

            document.getElementById('btnCancelarIncCatalogo')?.addEventListener('click', () => {
                modalInc?.classList.add('hidden');
            });

            document.getElementById('btnConfirmarIncCatalogo')?.addEventListener('click', async () => {
                const codigosSel = obtenerCodigosIncSeleccionados();
                const itemsSel = obtenerItemsIncSeleccionados();
                if (!codigosSel.length) {
                    await ctx?.solicitarConfirmacion?.(
                        'Selecciona al menos una inconsistencia',
                        'Marca una o más casillas del catálogo antes de continuar.',
                        'fa-triangle-exclamation',
                        'text-amber-500',
                        false
                    );
                    return;
                }

                // Si todas las inconsistencias son de tipo Imagen (excepto NL y AD), exigir los 9 bloques capturados
                let archivoNuevoCapturado = '';
                const estadoBloques = verificarBloquesSelloCompletos();
                if (requiereCapturaBloquesParaInc()) {
                    if (!estadoBloques.completo) {
                        window.establecerModoInconsistenciaImagen(true);
                        modalInc?.classList.add('hidden');
                        await ctx?.solicitarConfirmacion?.(
                            'Captura requerida (Inconsistencia de Imagen)',
                            'Para inconsistencias de tipo Imagen debes llenar los 9 bloques del sello antes de enviarla. El botón Renombrar quedará bloqueado; al terminar vuelve a presionar Inconsistencia (o usa "Cancelar Inconsistencia" para abortar).',
                            'fa-pen-to-square',
                            'text-amber-500',
                            false
                        );
                        if (estadoBloques.primerVacio) {
                            estadoBloques.primerVacio.focus();
                        }
                        return;
                    }
                    archivoNuevoCapturado = estadoBloques.nombre;
                } else if (estadoBloques.completo) {
                    // Si ya los capturó opcionalmente, también conservarlos
                    archivoNuevoCapturado = estadoBloques.nombre;
                }

                const codigoPrincipal = codigosSel[0];
                const selTexto = itemsSel.map(it => `${it.codigo} (${it.motivo_rechazo})`).join(' + ') || codigosSel.join(', ');
                const autorizoEl = document.getElementById('selectAutorizoInconsistencia');
                const autorizo = (autorizoEl?.value || '').trim();
                const comentarioLibre = esInconsistenciaConComentario() && txtComentarioInc
                    ? txtComentarioInc.value.trim()
                    : '';
                const partesComentario = [];
                if (autorizo) partesComentario.push(`Autorizó: ${autorizo}`);
                if (comentarioLibre) partesComentario.push(comentarioLibre);
                const comentarioFinal = partesComentario.join(' | ');
                const pdfActual = (typeof ctx !== 'undefined' && ctx.listaPdfs && ctx.listaPdfs[ctx.indiceActual]) ? ctx.listaPdfs[ctx.indiceActual] : null;

                // Solicitar autorización obligatoria al supervisor/administrador antes de enviar a inconsistencia
                modalInc?.classList.add('hidden');
                const detalleAccion = `Enviar a Inconsistencia (${selTexto})${pdfActual?.nombre ? ' — ' + pdfActual.nombre : ''}`;
                const motivoInicial = comentarioFinal ? `${selTexto} | ${comentarioFinal}` : selTexto;
                const autorizado = await solicitarPinMaestro('Inconsistencia', detalleAccion, motivoInicial);
                if (!autorizado) {
                    return;
                }

                try {
                    const resp = await fetch("{{ route('admin.captura.inconsistencia') }}", {
                        method: 'POST',
                        headers: {
                            'Content-Type': 'application/json',
                            'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content || ''
                        },
                        body: JSON.stringify({
                            tipo_documento: ASIGNACION_USUARIO?.tipo_documento || 'sellos',
                            delegacion_id: delSeleccionada?.id || null,
                            sesion_id: pdfActual?.sesion_id || (typeof ctx !== 'undefined' ? ctx.loteActualId : null),
                            indice_pdf_id: pdfActual?.indice_pdf_id || null,
                            lote: (typeof ctx !== 'undefined' && ctx.loteActualNombre) ? ctx.loteActualNombre : 'LOTE',
                            ruta_origen: pdfActual?.ruta_origen || '',
                            archivo_original: pdfActual?.nombre || '',
                            archivo_nuevo: archivoNuevoCapturado || '',
                            paginas: pdfActual?.paginas || 1,
                            hash: pdfActual?.hash || null,
                            inconsistencia_codigo: codigoPrincipal,
                            inconsistencia_codigos: codigosSel,
                            inconsistencia_comentario: comentarioFinal,
                        })
                    });
                    const data = await resp.json();
                    if (txtComentarioInc) txtComentarioInc.value = '';
                    if (autorizoEl) autorizoEl.value = '';
                    ultimoPdfIdModalInc = null;
                    renderizarChecksCatalogoInc([]);
                    window.establecerModoInconsistenciaImagen(false);
                    if (data.ok && typeof CapturaProcesos !== 'undefined' && typeof ctx !== 'undefined') {
                        if (data.fuera_horario_despues_de_guardar) {
                            await ctx.solicitarConfirmacion(
                                'Fin de horario laboral',
                                data.aviso_horario || 'Tu turno ha finalizado. Este último registro se guardó correctamente, pero ya no podrás capturar más.',
                                'fa-clock',
                                'text-amber-500',
                                false
                            );
                            window.bloquearPorHorario(data.aviso_horario);
                            return;
                        }
                        if (data.lote_completado || (Array.isArray(data.hermanos_eliminados_criterio) && data.hermanos_eliminados_criterio.length > 0)) {
                            (ctx.listaPdfs || []).forEach(item => { item.capturado = true; });
                        }
                        CapturaProcesos.avanzarSiguiente?.(ctx);
                    }
                } catch (err) {
                    console.error('Error reportando inconsistencia:', err);
                }
            });

            // Si el usuario está fuera de su horario laboral (y no tiene un último PDF pendiente de guardar), bloquear de inmediato
            if (ESTADO_HORARIO && ESTADO_HORARIO.permitido === false) {
                window.bloquearPorHorario(ESTADO_HORARIO.mensaje);
                return;
            }

            // Al salir de la vista de captura (cerrar pestaña en primer o segundo plano, cambiar de módulo o recargar),
            // liberar de inmediato cualquier PDF en_captura del usuario sin necesidad de cerrar sesión.
            if (window.MODO_OPERACION_CAPTURA !== 'muestreo') {
                let yaLiberoEnSalida = false;
                const liberarAlSalir = () => {
                    if (yaLiberoEnSalida) return;
                    yaLiberoEnSalida = true;
                    try {
                        const csrf = document.querySelector('meta[name="csrf-token"]')?.content || '';
                        const fd = new FormData();
                        fd.append('_token', csrf);
                        navigator.sendBeacon("{{ route('admin.captura.liberarLote') }}", fd);
                    } catch (_) {}
                };
                window.addEventListener('pagehide', liberarAlSalir);
                window.addEventListener('beforeunload', liberarAlSalir);

                // Heartbeat ligero cada 3 minutos mientras la pestaña esté activa para renovar expira_en (+15 min)
                const enviarHeartbeatCaptura = () => {
                    if (yaLiberoEnSalida || document.visibilityState !== 'visible') return;
                    if (!ctx.listaPdfs || ctx.listaPdfs.length === 0) return;
                    const csrf = document.querySelector('meta[name="csrf-token"]')?.content || '';
                    fetch("{{ route('admin.captura.heartbeat') }}", {
                        method: 'POST',
                        credentials: 'same-origin',
                        headers: {
                            'X-CSRF-TOKEN': csrf,
                            'Accept': 'application/json',
                        },
                    }).catch(() => {});
                };
                setInterval(enviarHeartbeatCaptura, 180000);
                document.addEventListener('visibilitychange', () => {
                    if (document.visibilityState === 'visible') enviarHeartbeatCaptura();
                });
            }

            // Iniciar búsqueda automática de PDF inmediatamente
            lblTotalPdf.innerText = del ? `${del.nombre} - Buscando PDF...` : 'Buscando PDF libre...';
            CapturaProcesos.cargarLoteDesdeServidor(ctx);
        });
    </script>

    <!-- Modal de Vista Previa y Rotación de Página (Adaptable a Modo Claro y Oscuro) -->
    <div id="modalRotarPagina" style="z-index: 9999;" class="fixed inset-0 bg-black/60 backdrop-blur-xs flex items-center justify-center z-50 hidden p-3 sm:p-4 overflow-y-auto">
        <div class="bg-white dark:bg-slate-900 text-gray-900 dark:text-slate-100 rounded-2xl shadow-2xl w-full max-w-2xl max-h-[90vh] flex flex-col border border-gray-200 dark:border-slate-700 overflow-hidden transition-colors my-auto">
            <!-- Encabezado -->
            <div class="shrink-0 flex items-center justify-between px-5 py-3 bg-gray-50 dark:bg-slate-800/90 border-b border-gray-200 dark:border-slate-700">
                <div class="flex items-center gap-2.5">
                    <div class="w-9 h-9 rounded-xl bg-amber-100 dark:bg-amber-500/20 text-amber-600 dark:text-amber-400 flex items-center justify-center text-lg">
                        <i class="fa-solid fa-rotate"></i>
                    </div>
                    <div>
                        <h3 class="font-extrabold text-sm sm:text-base text-gray-900 dark:text-white leading-tight">Marcar Página para Rotar</h3>
                        <p class="text-[11px] text-gray-500 dark:text-slate-400">Indica qué página está mal orientada; Calidad aplicará la rotación física después.</p>
                    </div>
                </div>
                <button type="button" id="btnCerrarModalRotar" class="w-8 h-8 rounded-lg bg-gray-200/80 hover:bg-gray-300 text-gray-600 dark:bg-slate-800 dark:hover:bg-slate-700 dark:text-slate-300 flex items-center justify-center transition">
                    <i class="fa-solid fa-xmark"></i>
                </button>
            </div>

            <div class="p-4 sm:p-5 space-y-3.5 flex-1 min-h-0 overflow-y-auto">
                <!-- 1. Selección / detección de página -->
                <div class="flex flex-wrap items-center justify-between gap-2 bg-gray-50 dark:bg-slate-800/70 px-3.5 py-2.5 rounded-xl border border-gray-200 dark:border-slate-700">
                    <div class="flex items-center gap-2">
                        <span class="text-xs font-bold text-gray-700 dark:text-slate-300"><i class="fa-regular fa-file-lines text-sky-600 dark:text-sky-400 mr-1"></i>Página:</span>
                        <div class="inline-flex items-center gap-1.5">
                            <button type="button" id="btnModalPagAnt" class="w-7 h-7 rounded-lg bg-white hover:bg-gray-100 text-gray-700 border border-gray-300 dark:bg-slate-700 dark:hover:bg-slate-600 dark:text-white dark:border-slate-600 text-xs flex items-center justify-center transition">
                                <i class="fa-solid fa-chevron-left"></i>
                            </button>
                            <span id="lblPaginaModalRotar" class="px-3 py-1 rounded-lg bg-sky-50 dark:bg-slate-950 border border-sky-300 dark:border-sky-500/40 font-mono font-extrabold text-xs text-sky-700 dark:text-sky-300">Página 1 de 1</span>
                            <button type="button" id="btnModalPagSig" class="w-7 h-7 rounded-lg bg-white hover:bg-gray-100 text-gray-700 border border-gray-300 dark:bg-slate-700 dark:hover:bg-slate-600 dark:text-white dark:border-slate-600 text-xs flex items-center justify-center transition">
                                <i class="fa-solid fa-chevron-right"></i>
                            </button>
                        </div>
                    </div>
                    <div id="contenedorTiraPaginasRotar" class="hidden flex items-center gap-1.5 flex-wrap max-h-16 overflow-y-auto"></div>
                </div>

                <!-- 2. Selección de dirección hacia donde se va a rotar -->
                <div>
                    <label class="block text-[11px] font-bold uppercase tracking-wider text-gray-500 dark:text-slate-400 mb-1.5">¿Hacia qué lado deseas rotar esta página?</label>
                    <div class="flex flex-wrap items-center gap-2">
                        <button type="button" id="btnDirRotarIzq">
                            <i class="fa-solid fa-rotate-left"></i> 90° Izquierda (-90°)
                        </button>
                        <button type="button" id="btnDirRotarDer">
                            <i class="fa-solid fa-rotate-right"></i> 90° Derecha (+90°)
                        </button>
                        <button type="button" id="btnDirRotar180">
                            <i class="fa-solid fa-arrows-rotate"></i> 180° (Invertir)
                        </button>
                    </div>
                </div>

                <!-- 3. Vista Previa Visual (Antes vs Después de rotar) -->
                <div class="grid grid-cols-1 sm:grid-cols-11 gap-3 items-center bg-gray-100/80 dark:bg-slate-950/80 p-3 rounded-xl border border-gray-200 dark:border-slate-800">
                    <!-- Posición actual -->
                    <div class="sm:col-span-5 flex flex-col items-center">
                        <span class="text-[11px] font-bold text-gray-600 dark:text-slate-400 mb-1.5">Posición Actual (0°)</span>
                        <div class="w-full h-[185px] sm:h-[205px] rounded-xl bg-white dark:bg-slate-900 border border-gray-300 dark:border-slate-700 flex items-center justify-center p-2 overflow-hidden shadow-inner">
                            <canvas id="canvasRotarActual" class="max-w-full max-h-full rounded shadow bg-white"></canvas>
                            <div id="fallbackRotarActual" class="hidden flex flex-col items-center justify-center text-gray-600 dark:text-slate-300">
                                <div class="w-28 h-36 rounded-lg bg-white text-slate-900 border-2 border-slate-400 shadow flex flex-col items-center justify-between p-2.5">
                                    <span class="text-[10px] font-extrabold text-sky-700 border-b border-slate-300 w-full text-center pb-1">ARRIBA ▲</span>
                                    <i class="fa-regular fa-file-pdf text-3xl text-rose-600"></i>
                                    <span class="text-[9px] font-mono text-slate-500">ACTUAL 0°</span>
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- Flecha indicadora de dirección -->
                    <div class="sm:col-span-1 flex flex-col items-center justify-center gap-1 py-1 text-center">
                        <div id="lblIndicadorDireccionCentro" class="flex flex-col items-center gap-1 text-[11px] font-extrabold text-amber-600 dark:text-amber-300">
                            <i class="fa-solid fa-rotate-right text-lg text-amber-500 dark:text-amber-400"></i>
                            <span>+90° Derecha</span>
                        </div>
                        <i class="fa-solid fa-arrow-right text-gray-400 dark:text-slate-500 hidden sm:block mt-1"></i>
                    </div>

                    <!-- Vista previa rotada -->
                    <div class="sm:col-span-5 flex flex-col items-center">
                        <span class="text-[11px] font-bold text-amber-600 dark:text-amber-400 mb-1.5">Vista Previa del Resultado</span>
                        <div class="w-full h-[185px] sm:h-[205px] rounded-xl bg-white dark:bg-slate-900 border-2 border-amber-400 dark:border-amber-500/60 flex items-center justify-center p-2 overflow-hidden shadow-inner">
                            <canvas id="canvasRotarPreview" class="max-w-full max-h-full rounded shadow bg-white"></canvas>
                            <div id="fallbackRotarPreview" class="hidden flex flex-col items-center justify-center text-gray-600 dark:text-slate-300">
                                <div id="cardVectorFallbackPreview" class="w-28 h-36 rounded-lg bg-white text-slate-900 border-2 border-amber-500 shadow flex flex-col items-center justify-between p-2.5 transition-transform duration-300">
                                    <span class="text-[10px] font-extrabold text-amber-600 border-b border-slate-300 w-full text-center pb-1">ARRIBA ▲</span>
                                    <i class="fa-regular fa-file-pdf text-3xl text-rose-600"></i>
                                    <span class="text-[9px] font-mono text-slate-500">ROTADO</span>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Pie de acciones -->
            <div class="shrink-0 flex items-center justify-end gap-2.5 px-5 py-3 bg-gray-50 dark:bg-slate-800/90 border-t border-gray-200 dark:border-slate-700">
                <button type="button" id="btnCancelarModalRotar"
                    class="px-4 py-2 rounded-xl bg-gray-200 hover:bg-gray-300 text-gray-800 dark:bg-slate-700 dark:hover:bg-slate-600 dark:text-slate-200 font-bold text-xs transition">
                    Cancelar
                </button>
                <button type="button" id="btnConfirmarModalRotar"
                    class="px-4 py-2 rounded-xl bg-amber-500 hover:bg-amber-400 text-slate-950 font-extrabold text-xs shadow-md flex items-center gap-1.5 transition">
                    <i class="fa-solid fa-flag"></i> Marcar para Rotar
                </button>
            </div>
        </div>
    </div>

    <!-- Modal Catálogo de Inconsistencias (selección múltiple: Imágenes y Criterios) -->
    <div id="modalInconsistenciaCatalogo" class="fixed inset-0 bg-black/65 flex items-center justify-center z-[80] hidden p-3">
        <div class="bg-white dark:bg-gray-800 text-gray-900 dark:text-gray-100 rounded-xl shadow-2xl w-[94%] max-w-[540px] p-5 border border-gray-300 dark:border-gray-700 max-h-[92vh] flex flex-col">
            <div class="flex items-center justify-between gap-3 border-b border-gray-200 dark:border-gray-700 pb-3 mb-3 shrink-0">
                <div class="flex items-center gap-3">
                    <i class="fa-solid fa-triangle-exclamation text-amber-500 text-2xl"></i>
                    <div>
                        <h3 class="font-bold text-lg leading-tight">Reportar Inconsistencia(s)</h3>
                        <span id="lblConteoIncSeleccionadas" class="text-[11px] font-semibold text-amber-600 dark:text-amber-400">0 seleccionada(s)</span>
                    </div>
                </div>
                <div class="flex items-center gap-2">
                    <span id="lblEstadoCatalogoInc" class="text-[11px]"></span>
                    <button type="button" id="btnActualizarCatalogoInc"
                            title="Recargar catálogo de inconsistencias sin perder el PDF actual"
                            class="inline-flex items-center gap-1 px-2 py-1 rounded text-[11px] font-semibold bg-sky-100 hover:bg-sky-200 dark:bg-sky-900/60 dark:hover:bg-sky-800 text-sky-700 dark:text-sky-300 transition">
                        <i class="fa-solid fa-rotate text-[10px]"></i> Actualizar
                    </button>
                </div>
            </div>

            <div id="alertaCapturaImagenInc" class="mb-3 p-2.5 rounded-lg text-xs border bg-slate-50 dark:bg-gray-900 border-slate-200 dark:border-gray-700 text-slate-600 dark:text-gray-300 shrink-0">
                <i class="fa-solid fa-circle-info mr-1"></i> Selecciona una o más inconsistencias del catálogo.
            </div>

            <div class="mb-3 flex-1 min-h-0 overflow-y-auto border border-gray-200 dark:border-gray-700 rounded-lg p-2 bg-gray-50/50 dark:bg-gray-900/50" style="max-height: 280px;" id="contenedorChecksInconsistencia">
                <!-- Checkboxes agrupados por Imágenes y Criterios renderizados por JS -->
            </div>

            <p id="lblAccionCorrectivaInc" class="text-xs text-amber-600 dark:text-amber-400 font-semibold mb-3 shrink-0"></p>

            <div id="contenedorComentarioInc" class="mb-3 hidden shrink-0">
                <label for="txtComentarioInconsistencia" class="block text-xs font-bold uppercase text-gray-600 dark:text-gray-300 mb-1">Comentario</label>
                <textarea id="txtComentarioInconsistencia" rows="2" maxlength="500"
                    placeholder="Escribe libremente el detalle o comentario de la inconsistencia..."
                    class="w-full px-3 py-2 text-sm bg-white dark:bg-gray-900 text-gray-900 dark:text-gray-100 border border-gray-300 dark:border-gray-600 rounded focus:outline-none focus:ring-2 focus:ring-amber-500"></textarea>
            </div>
            <div class="mb-4 shrink-0">
                <label for="selectAutorizoInconsistencia" class="block text-xs font-bold uppercase text-gray-600 dark:text-gray-300 mb-1">Personal del IREC que autorizó (opcional)</label>
                <select id="selectAutorizoInconsistencia" class="w-full px-3 py-2 text-sm bg-white dark:bg-gray-900 text-gray-900 dark:text-gray-100 border border-gray-300 dark:border-gray-600 rounded">
                    <option value="">-- Sin especificar (opcional) --</option>
                    <option value="Jonatan Christopher Soriano Arévalo">Jonatan Christopher Soriano Arévalo (Editor)</option>
                    <option value="Isaac Eduardo Jiménez Gómez">Isaac Eduardo Jiménez Gómez (Editor)</option>
                    <option value="Rosa Ileana Constantino Durán">Rosa Ileana Constantino Durán (Editor)</option>
                    <option value="Pedro Barragán Gordillo">Pedro Barragán Gordillo (Editor)</option>
                </select>
            </div>
            <div class="flex justify-end gap-2 shrink-0">
                <button type="button" id="btnCancelarIncCatalogo" class="px-4 py-2 bg-gray-200 hover:bg-gray-300 dark:bg-gray-700 dark:text-gray-100 rounded font-semibold text-sm">Cancelar</button>
                <button type="button" id="btnConfirmarIncCatalogo" class="px-4 py-2 bg-amber-500 hover:bg-amber-600 text-black font-bold rounded text-sm">
                    <i class="fa-solid fa-shield-halved mr-1"></i> Solicitar Autorización
                </button>
            </div>
        </div>
    </div>

    <!-- Modal Informar Error del Sistema -->
    <div id="modalInformarError" class="fixed inset-0 bg-black/65 flex items-center justify-center z-[90] hidden p-3">
        <div class="bg-white dark:bg-gray-800 text-gray-900 dark:text-gray-100 rounded-xl shadow-2xl w-[94%] max-w-[500px] p-5 border border-rose-300 dark:border-rose-700">
            <div class="flex items-center justify-between border-b border-gray-200 dark:border-gray-700 pb-3 mb-4">
                <div class="flex items-center gap-2.5">
                    <i class="fa-solid fa-bug text-rose-600 text-xl"></i>
                    <h3 class="font-bold text-base leading-tight m-0">Informar Error del Sistema</h3>
                </div>
                <button type="button" id="btnCerrarModalError" class="text-gray-400 hover:text-gray-600 dark:hover:text-gray-200 text-lg leading-none">&times;</button>
            </div>
            <div class="space-y-3">
                <div>
                    <label for="selectTipoError" class="block text-xs font-bold uppercase text-gray-600 dark:text-gray-300 mb-1">Tipo de error del sistema</label>
                    <select id="selectTipoError" class="w-full px-3 py-2 text-sm bg-white dark:bg-gray-900 text-gray-900 dark:text-gray-100 border border-gray-300 dark:border-gray-600 rounded">
                        <option value="Error al guardar o renombrar">Error al guardar o renombrar</option>
                        <option value="Sistema lento o congelado">Sistema lento o congelado</option>
                        <option value="Error de conexión o servidor">Error de conexión / servidor</option>
                        <option value="Error de permisos o sesión">Error de permisos / sesión cerrada</option>
                        <option value="Botón o función no responde">Botón o función no responde</option>
                        <option value="Otro error del sistema">Otro error del sistema</option>
                    </select>
                </div>
                <div>
                    <label for="txtDescripcionError" class="block text-xs font-bold uppercase text-gray-600 dark:text-gray-300 mb-1">¿Qué error te apareció?</label>
                    <textarea id="txtDescripcionError" rows="3" class="w-full px-3 py-2 text-sm bg-white dark:bg-gray-900 text-gray-900 dark:text-gray-100 border border-gray-300 dark:border-gray-600 rounded" placeholder="Describe brevemente qué estabas haciendo y qué mensaje o falla salió..."></textarea>
                </div>
                <p id="lblFeedbackErrorModal" class="text-xs font-semibold hidden"></p>
            </div>
            <div class="flex justify-end gap-2 mt-4">
                <button type="button" id="btnCancelarReporteError" class="px-4 py-2 bg-gray-200 hover:bg-gray-300 dark:bg-gray-700 dark:text-gray-100 rounded font-semibold text-sm">Cancelar</button>
                <button type="button" id="btnEnviarReporteError" class="px-4 py-2 bg-rose-600 hover:bg-rose-700 text-white font-bold rounded text-sm flex items-center gap-1.5">
                    <i class="fa-solid fa-paper-plane"></i> Enviar Reporte
                </button>
            </div>
        </div>
    </div>

    <script>
        (function () {
            window.__ultimosErroresCaptura = window.__ultimosErroresCaptura || [];
            const registrarLogError = (origen, detalle) => {
                try {
                    const msg = `[${new Date().toLocaleTimeString()}] (${origen}) ${String(detalle || '').slice(0, 400)}`;
                    window.__ultimosErroresCaptura.push(msg);
                    if (window.__ultimosErroresCaptura.length > 6) {
                        window.__ultimosErroresCaptura.shift();
                    }
                } catch (_) {}
            };
            window.addEventListener('error', (ev) => {
                registrarLogError('JS', `${ev.message || 'Error'} @ ${ev.filename || ''}:${ev.lineno || ''}`);
            });
            window.addEventListener('unhandledrejection', (ev) => {
                const r = ev.reason;
                registrarLogError('Promise', (r && r.message) ? r.message : String(r || 'Rejection'));
            });

            document.addEventListener('DOMContentLoaded', () => {
                const btnAbrir = document.getElementById('btnInformarError');
                const modal = document.getElementById('modalInformarError');
                const btnCerrar = document.getElementById('btnCerrarModalError');
                const btnCancelar = document.getElementById('btnCancelarReporteError');
                const btnEnviar = document.getElementById('btnEnviarReporteError');
                const selTipo = document.getElementById('selectTipoError');
                const txtDesc = document.getElementById('txtDescripcionError');
                const lblFb = document.getElementById('lblFeedbackErrorModal');

                const cerrarModal = () => {
                    modal?.classList.add('hidden');
                };

                btnAbrir?.addEventListener('click', () => {
                    if (lblFb) {
                        lblFb.classList.add('hidden');
                        lblFb.textContent = '';
                    }
                    modal?.classList.remove('hidden');
                    setTimeout(() => txtDesc?.focus(), 60);
                });

                btnCerrar?.addEventListener('click', cerrarModal);
                btnCancelar?.addEventListener('click', cerrarModal);

                btnEnviar?.addEventListener('click', async () => {
                    const descripcion = (txtDesc?.value || '').trim();
                    if (!descripcion) {
                        if (lblFb) {
                            lblFb.textContent = 'Por favor escribe brevemente qué error ocurrió.';
                            lblFb.className = 'text-xs font-semibold text-rose-600';
                        }
                        txtDesc?.focus();
                        return;
                    }

                    const estadoTexto = (document.getElementById('lblEstado')?.innerText || '').trim();
                    const logsTecnicos = [
                        estadoTexto ? `Estado sistema: ${estadoTexto}` : null,
                        ...(window.__ultimosErroresCaptura || []),
                        `Navegador: ${navigator.userAgent}`,
                    ].filter(Boolean).join('\n');

                    btnEnviar.disabled = true;
                    btnEnviar.innerHTML = '<i class="fa-solid fa-spinner fa-spin"></i> Enviando...';
                    try {
                        const resp = await fetch("{{ route('admin.captura.reportarError') }}", {
                            method: 'POST',
                            headers: {
                                'Content-Type': 'application/json',
                                'Accept': 'application/json',
                                'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content || ''
                            },
                            body: JSON.stringify({
                                tipo_error: selTipo?.value || 'Otro error del sistema',
                                descripcion,
                                error_tecnico: logsTecnicos,
                                delegacion_id: (typeof delSeleccionada !== 'undefined' && delSeleccionada?.id) ? delSeleccionada.id : null,
                                url_actual: window.location.href,
                            })
                        });
                        const data = await resp.json();
                        if (!resp.ok || !data.ok) {
                            throw new Error(data.mensaje || data.message || 'No se pudo enviar el reporte.');
                        }
                        if (txtDesc) txtDesc.value = '';
                        if (lblFb) {
                            lblFb.textContent = data.mensaje || 'Reporte enviado correctamente.';
                            lblFb.className = 'text-xs font-semibold text-emerald-600';
                        }
                        setTimeout(cerrarModal, 1100);
                    } catch (err) {
                        if (lblFb) {
                            lblFb.textContent = 'Error al enviar reporte: ' + (err.message || err);
                            lblFb.className = 'text-xs font-semibold text-rose-600';
                        }
                    } finally {
                        btnEnviar.disabled = false;
                        btnEnviar.innerHTML = '<i class="fa-solid fa-paper-plane"></i> Enviar Reporte';
                    }
                });
            });
        })();
    </script>
    <script>
        if ('serviceWorker' in navigator) {
            window.addEventListener('load', () => {
                navigator.serviceWorker.register("{{ asset('sw.js') }}").catch(() => {});
            });
        }
    </script>
    @if(!empty($documentoReglasPendiente))
        <!-- Modal Bloqueante: Aceptación Obligatoria de Documento de Reglas -->
        <div id="modalDocumentoReglasObligatorio"
            class="fixed inset-0 bg-black/80 backdrop-blur-sm flex items-center justify-center p-3"
            style="z-index: 9999;">
            <div class="bg-white dark:bg-gray-900 text-gray-900 dark:text-gray-100 rounded-2xl shadow-2xl border border-sky-500/40"
                style="width: 96%; max-width: 980px; height: 90vh; max-height: 90vh; display: flex; flex-direction: column; overflow: hidden;">
                <div class="px-5 py-3.5 flex items-center justify-between gap-3 shrink-0"
                    style="background: linear-gradient(135deg, #075985, #0284c7); color: #ffffff;">
                    <div class="flex items-center gap-3 min-w-0">
                        <i class="fa-solid fa-file-contract text-2xl shrink-0" style="color: #ffffff;"></i>
                        <div class="min-w-0">
                            <div class="flex items-center gap-2 flex-wrap">
                                <h3 class="font-bold text-base leading-tight truncate" style="color: #ffffff; margin: 0;">{{ $documentoReglasPendiente->titulo }}</h3>
                                <span style="padding: 2px 10px; border-radius: 999px; font-size: 11px; font-weight: 800; background-color: #fbbf24; color: #0f172a;">
                                    Versión v{{ $documentoReglasPendiente->version }}
                                </span>
                            </div>
                            <p style="font-size: 12px; color: #e0f2fe; margin: 2px 0 0 0;">Debes leer y aceptar esta versión del documento de reglas para poder capturar.</p>
                        </div>
                    </div>
                    <a href="{{ route('admin.captura.documento_reglas.ver', $documentoReglasPendiente->id) }}" target="_blank"
                        style="padding: 6px 12px; border-radius: 8px; background-color: rgba(255,255,255,0.18); color: #ffffff; font-size: 12px; font-weight: 600; text-decoration: none; white-space: nowrap;">
                        <i class="fa-solid fa-up-right-from-square mr-1"></i>Abrir PDF aparte
                    </a>
                </div>

                @if(!empty($documentoReglasPendiente->notas_version))
                    <div class="px-5 py-2.5 bg-amber-50 dark:bg-amber-950/50 border-b border-amber-200 dark:border-amber-800 text-xs text-amber-900 dark:text-amber-200 shrink-0">
                        <strong><i class="fa-solid fa-bullhorn mr-1"></i>Cambios en v{{ $documentoReglasPendiente->version }}:</strong>
                        {{ $documentoReglasPendiente->notas_version }}
                    </div>
                @endif

                <div id="contenedorScrollDocReglas"
                    style="flex: 1 1 0%; min-height: 0; overflow-y: auto; display: flex; flex-direction: column; align-items: center; gap: 18px; background-color: #334155; padding: 18px;">
                    <div id="estadoCargaDocReglas" style="color: #f1f5f9; font-size: 0.9rem; padding: 40px 0; display: flex; align-items: center; gap: 8px;">
                        <i class="fa-solid fa-spinner fa-spin" style="color: #38bdf8;"></i>
                        Cargando documento de reglas...
                    </div>
                </div>

                <div class="px-5 py-3.5 border-t flex flex-col gap-2 shrink-0"
                    style="background-color: #f8fafc; border-color: #cbd5e1; color: #0f172a;">
                    <div id="lblProgresoLecturaReglas" style="font-size: 0.78rem; font-weight: 700; color: #b45309; display: flex; align-items: center; gap: 6px;">
                        <i class="fa-solid fa-arrow-down-long"></i>
                        Desplázate hasta el final del documento para habilitar el botón de aceptar.
                    </div>
                    <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
                        <label id="lblChkDocReglas" style="display: flex; align-items: center; gap: 10px; font-size: 0.88rem; font-weight: 600; color: #64748b; opacity: 0.6; cursor: not-allowed; user-select: none;">
                            <input type="checkbox" id="chkAceptarDocumentoReglas" disabled
                                style="width: 16px; height: 16px; cursor: not-allowed;">
                            <span>He leído y acepto las reglas de captura (Versión v{{ $documentoReglasPendiente->version }})</span>
                        </label>
                        <div class="flex items-center gap-3">
                            <span id="lblErrorAceptarReglas" class="text-xs font-semibold text-rose-600 hidden"></span>
                            <button type="button" id="btnConfirmarDocumentoReglas" disabled
                                style="padding: 10px 20px; border-radius: 8px; border: 0; background-color: #94a3b8; color: #e2e8f0; opacity: 0.65; cursor: not-allowed; font-weight: 700; font-size: 0.88rem; display: inline-flex; align-items: center; gap: 8px; transition: all 0.15s ease;">
                                <i class="fa-solid fa-lock"></i> Aceptar y Continuar
                            </button>
                        </div>
                    </div>
                </div>
            </div>
        </div>
        <script>
            (function () {
                const modal = document.getElementById('modalDocumentoReglasObligatorio');
                const scroller = document.getElementById('contenedorScrollDocReglas');
                const estadoCarga = document.getElementById('estadoCargaDocReglas');
                const lblProgreso = document.getElementById('lblProgresoLecturaReglas');
                const lblChk = document.getElementById('lblChkDocReglas');
                const chk = document.getElementById('chkAceptarDocumentoReglas');
                const btn = document.getElementById('btnConfirmarDocumentoReglas');
                const lblErr = document.getElementById('lblErrorAceptarReglas');
                if (!modal || !scroller || !chk || !btn) return;

                let llegoAlFinal = false;

                function actualizarEstiloBotonAceptar() {
                    const habilitado = !!(llegoAlFinal && chk.checked);
                    btn.disabled = !habilitado;
                    if (habilitado) {
                        btn.style.backgroundColor = '#0284c7';
                        btn.style.color = '#ffffff';
                        btn.style.opacity = '1';
                        btn.style.cursor = 'pointer';
                        btn.style.boxShadow = '0 4px 12px rgba(2, 132, 199, 0.35)';
                        btn.innerHTML = '<i class="fa-solid fa-check-double"></i> Aceptar y Continuar';
                    } else {
                        btn.style.backgroundColor = '#94a3b8';
                        btn.style.color = '#e2e8f0';
                        btn.style.opacity = '0.65';
                        btn.style.cursor = 'not-allowed';
                        btn.style.boxShadow = 'none';
                        btn.innerHTML = '<i class="fa-solid fa-lock"></i> Aceptar y Continuar';
                    }
                }

                function habilitarAceptacion() {
                    if (llegoAlFinal) return;
                    llegoAlFinal = true;
                    chk.disabled = false;
                    chk.style.cursor = 'pointer';
                    if (lblChk) {
                        lblChk.style.opacity = '1';
                        lblChk.style.color = '#0f172a';
                        lblChk.style.cursor = 'pointer';
                    }
                    if (lblProgreso) {
                        lblProgreso.style.color = '#047857';
                        lblProgreso.innerHTML = '<i class="fa-solid fa-circle-check"></i> Lectura completada — marca la casilla y presiona Aceptar y Continuar.';
                    }
                    actualizarEstiloBotonAceptar();
                }

                function verificarScrollAlFinal() {
                    if (llegoAlFinal) return;
                    if (scroller.scrollTop + scroller.clientHeight >= scroller.scrollHeight - 30) {
                        habilitarAceptacion();
                    }
                }

                scroller.addEventListener('scroll', verificarScrollAlFinal);

                async function renderizarPdfReglas() {
                    const pdfUrl = "{{ route('admin.captura.documento_reglas.ver', $documentoReglasPendiente->id) }}";
                    try {
                        if (typeof window.pdfjsLib === 'undefined') {
                            throw new Error('PDF.js no disponible');
                        }
                        if (window.pdfjsLib.GlobalWorkerOptions) {
                            window.pdfjsLib.GlobalWorkerOptions.workerSrc = 'https://cdnjs.cloudflare.com/ajax/libs/pdf.js/3.11.174/pdf.worker.min.js';
                        }
                        const pdfDoc = await window.pdfjsLib.getDocument({ url: pdfUrl, withCredentials: true }).promise;
                        if (estadoCarga) estadoCarga.remove();

                        const anchoDisp = Math.max(320, Math.min(860, scroller.clientWidth - 48));
                        for (let num = 1; num <= pdfDoc.numPages; num++) {
                            const page = await pdfDoc.getPage(num);
                            const vpBase = page.getViewport({ scale: 1 });
                            const escala = anchoDisp / vpBase.width;
                            const viewport = page.getViewport({ scale: Math.max(1, Math.min(2, escala)) });

                            const wrapper = document.createElement('div');
                            wrapper.style.display = 'flex';
                            wrapper.style.flexDirection = 'column';
                            wrapper.style.alignItems = 'center';
                            wrapper.style.width = '100%';
                            wrapper.style.flexShrink = '0';

                            const canvas = document.createElement('canvas');
                            canvas.width = viewport.width;
                            canvas.height = viewport.height;
                            canvas.style.backgroundColor = '#ffffff';
                            canvas.style.borderRadius = '6px';
                            canvas.style.boxShadow = '0 8px 24px rgba(0, 0, 0, 0.35)';
                            canvas.style.maxWidth = '100%';
                            canvas.style.height = 'auto';
                            await page.render({ canvasContext: canvas.getContext('2d'), viewport }).promise;

                            const pie = document.createElement('div');
                            pie.style.backgroundColor = '#0f172a';
                            pie.style.color = '#f8fafc';
                            pie.style.padding = '3px 12px';
                            pie.style.borderRadius = '999px';
                            pie.style.fontSize = '11px';
                            pie.style.fontWeight = '700';
                            pie.style.marginTop = '8px';
                            pie.textContent = `Página ${num} de ${pdfDoc.numPages}`;

                            wrapper.appendChild(canvas);
                            wrapper.appendChild(pie);
                            scroller.appendChild(wrapper);
                        }

                        // Si el documento cabe completo sin scroll, habilitar de inmediato
                        setTimeout(verificarScrollAlFinal, 150);
                    } catch (err) {
                        if (estadoCarga) {
                            estadoCarga.innerHTML = `<div class="text-center">
                                <p style="color: #fde68a; margin-bottom: 8px;">No se pudo renderizar vista previa interactiva (${err.message || 'error'}).</p>
                                <iframe src="${pdfUrl}" style="width: 820px; max-width: 100%; height: 60vh; border: 0; border-radius: 6px; background: #ffffff;"></iframe>
                            </div>`;
                        }
                        habilitarAceptacion();
                    }
                }

                renderizarPdfReglas();
                actualizarEstiloBotonAceptar();

                chk.addEventListener('change', () => {
                    actualizarEstiloBotonAceptar();
                    if (lblErr) lblErr.classList.add('hidden');
                });

                btn.addEventListener('click', async () => {
                    if (!llegoAlFinal || !chk.checked) return;
                    btn.disabled = true;
                    btn.style.opacity = '0.75';
                    btn.innerHTML = '<i class="fa-solid fa-spinner fa-spin"></i> Guardando...';
                    if (lblErr) lblErr.classList.add('hidden');

                    try {
                        const resp = await fetch("{{ route('admin.captura.documento_reglas.aceptar', $documentoReglasPendiente->id) }}", {
                            method: 'POST',
                            credentials: 'same-origin',
                            headers: {
                                'Content-Type': 'application/json',
                                'Accept': 'application/json',
                                'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content || ''
                            },
                            body: JSON.stringify({})
                        });
                        const data = await resp.json();
                        if (!resp.ok || !data.ok) {
                            throw new Error(data.mensaje || 'No se pudo registrar la aceptación.');
                        }
                        modal.remove();
                    } catch (err) {
                        actualizarEstiloBotonAceptar();
                        if (lblErr) {
                            lblErr.textContent = err.message || 'Error al guardar aceptación.';
                            lblErr.classList.remove('hidden');
                        }
                    }
                });
            })();
        </script>
    @endif

    <!-- Modal Consulta en Vivo del Documento de Reglas Vigente (siempre toma la última versión sin caché) -->
    <div id="modalConsultarDocumentoReglas"
        class="fixed inset-0 bg-black/75 backdrop-blur-sm hidden items-center justify-center p-3"
        style="z-index: 9998;">
        <div class="bg-white dark:bg-gray-900 text-gray-900 dark:text-gray-100 rounded-2xl shadow-2xl border border-sky-500/40"
            style="width: 96%; max-width: 980px; height: 90vh; max-height: 90vh; display: flex; flex-direction: column; overflow: hidden;">
            <div class="px-5 py-3.5 flex items-center justify-between gap-3 shrink-0"
                style="background: linear-gradient(135deg, #075985, #0284c7); color: #ffffff;">
                <div class="flex items-center gap-3 min-w-0">
                    <i class="fa-solid fa-eye text-xl shrink-0" style="color: #ffffff;"></i>
                    <div class="min-w-0">
                        <div class="flex items-center gap-2 flex-wrap">
                            <h3 id="lblTituloConsultaReglas" class="font-bold text-base leading-tight truncate" style="color: #ffffff; margin: 0;">Documento de Reglas</h3>
                            <span id="badgeVersionConsultaReglas" class="hidden" style="padding: 2px 10px; border-radius: 999px; font-size: 11px; font-weight: 800; background-color: #fbbf24; color: #0f172a;"></span>
                        </div>
                        <p style="font-size: 12px; color: #e0f2fe; margin: 2px 0 0 0;">Consulta de la versión más reciente vigente (sin perder tu PDF actual).</p>
                    </div>
                </div>
                <div class="flex items-center gap-2 shrink-0">
                    <a id="linkAbrirConsultaReglas" href="#" target="_blank" class="hidden"
                        style="padding: 6px 12px; border-radius: 8px; background-color: rgba(255,255,255,0.18); color: #ffffff; font-size: 12px; font-weight: 600; text-decoration: none; white-space: nowrap;">
                        <i class="fa-solid fa-up-right-from-square mr-1"></i>Abrir aparte
                    </a>
                    <button type="button" id="btnCerrarConsultaReglas"
                        style="width: 32px; height: 32px; border-radius: 8px; background-color: rgba(255,255,255,0.18); color: #ffffff; font-size: 16px; font-weight: 700; border: none; cursor: pointer;"
                        title="Cerrar (Esc)">
                        &times;
                    </button>
                </div>
            </div>

            <div id="boxNotasConsultaReglas" class="hidden px-5 py-2.5 bg-amber-50 dark:bg-amber-950/50 border-b border-amber-200 dark:border-amber-800 text-xs text-amber-900 dark:text-amber-200 shrink-0"></div>

            <div id="estadoConsultaReglas" class="flex-1 flex items-center justify-center bg-slate-700 text-slate-100 text-sm gap-2">
                <i class="fa-solid fa-spinner fa-spin text-sky-400"></i>
                <span>Consultando versión más reciente...</span>
            </div>

            <iframe id="iframeConsultaReglas" src="about:blank" class="hidden flex-1 w-full border-none bg-slate-800"></iframe>
        </div>
    </div>

    <script>
        (function () {
            const btnAbrir = document.getElementById('btnVerDocumentoReglas');
            const modal = document.getElementById('modalConsultarDocumentoReglas');
            const btnCerrar = document.getElementById('btnCerrarConsultaReglas');
            const lblTitulo = document.getElementById('lblTituloConsultaReglas');
            const badgeVer = document.getElementById('badgeVersionConsultaReglas');
            const boxNotas = document.getElementById('boxNotasConsultaReglas');
            const linkAbrir = document.getElementById('linkAbrirConsultaReglas');
            const estadoBox = document.getElementById('estadoConsultaReglas');
            const iframe = document.getElementById('iframeConsultaReglas');
            if (!btnAbrir || !modal) return;

            const cerrarModal = () => {
                modal.classList.add('hidden');
                modal.classList.remove('flex');
                if (iframe) {
                    iframe.src = 'about:blank';
                    iframe.classList.add('hidden');
                }
            };

            btnAbrir.addEventListener('click', async () => {
                modal.classList.remove('hidden');
                modal.classList.add('flex');
                if (lblTitulo) lblTitulo.textContent = 'Documento de Reglas';
                if (badgeVer) badgeVer.classList.add('hidden');
                if (boxNotas) {
                    boxNotas.classList.add('hidden');
                    boxNotas.textContent = '';
                }
                if (linkAbrir) linkAbrir.classList.add('hidden');
                if (iframe) {
                    iframe.src = 'about:blank';
                    iframe.classList.add('hidden');
                }
                if (estadoBox) {
                    estadoBox.classList.remove('hidden');
                    estadoBox.innerHTML = '<i class="fa-solid fa-spinner fa-spin text-sky-400"></i><span>Consultando versión más reciente...</span>';
                }

                try {
                    const urlMeta = "{{ route('admin.captura.documento_reglas.vigente') }}" + '?t=' + Date.now();
                    const resp = await fetch(urlMeta, {
                        credentials: 'same-origin',
                        cache: 'no-store',
                        headers: { 'Accept': 'application/json' },
                    });
                    const data = await resp.json();
                    if (!resp.ok || !data.ok || !data.documento) {
                        throw new Error(data.mensaje || 'No hay un documento de reglas vigente disponible.');
                    }

                    // Si existe una versión nueva sin aceptar, exigir aceptación obligatoria antes de seguir capturando
                    if (data.pendiente_aceptacion && typeof window.verificarDocumentoReglasPendiente === 'function') {
                        cerrarModal();
                        await window.verificarDocumentoReglasPendiente();
                        return;
                    }

                    const doc = data.documento;
                    const pdfUrl = doc.url_pdf + (doc.url_pdf.includes('?') ? '&' : '?') + 'r=' + Date.now();

                    if (lblTitulo) lblTitulo.textContent = doc.titulo || 'Documento de Reglas';
                    if (badgeVer) {
                        badgeVer.textContent = `Versión v${doc.version}`;
                        badgeVer.classList.remove('hidden');
                    }
                    if (boxNotas && doc.notas_version) {
                        boxNotas.innerHTML = `<strong><i class="fa-solid fa-bullhorn mr-1"></i>Cambios en v${doc.version}:</strong> ` +
                            String(doc.notas_version).replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
                        boxNotas.classList.remove('hidden');
                    }
                    if (linkAbrir) {
                        linkAbrir.href = pdfUrl;
                        linkAbrir.classList.remove('hidden');
                    }
                    if (iframe) {
                        iframe.src = pdfUrl;
                        iframe.classList.remove('hidden');
                    }
                    if (estadoBox) estadoBox.classList.add('hidden');
                } catch (err) {
                    if (estadoBox) {
                        estadoBox.classList.remove('hidden');
                        estadoBox.innerHTML = `<i class="fa-solid fa-triangle-exclamation text-amber-400"></i><span>${String(err.message || 'No se pudo cargar el documento de reglas.').replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]))}</span>`;
                    }
                }
            });

            btnCerrar?.addEventListener('click', cerrarModal);
            modal.addEventListener('click', (e) => {
                if (e.target === modal) cerrarModal();
            });
            document.addEventListener('keydown', (e) => {
                if (e.key === 'Escape' && !modal.classList.contains('hidden')) cerrarModal();
            });

            // Verificación automática al pasar al siguiente PDF: si hay nueva versión sin aceptar, exigir aceptación
            window.verificarDocumentoReglasPendiente = async function () {
                if (document.getElementById('modalDocumentoReglasObligatorio')) {
                    return;
                }
                let data;
                try {
                    const resp = await fetch("{{ route('admin.captura.documento_reglas.vigente') }}" + '?t=' + Date.now(), {
                        credentials: 'same-origin',
                        cache: 'no-store',
                        headers: { 'Accept': 'application/json' },
                    });
                    if (!resp.ok) return;
                    data = await resp.json();
                } catch (_) {
                    return;
                }

                if (!data || !data.ok || !data.pendiente_aceptacion || !data.documento) {
                    return;
                }

                const doc = data.documento;
                const esc = (s) => String(s ?? '').replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
                const pdfUrl = doc.url_pdf + (doc.url_pdf.includes('?') ? '&' : '?') + 'r=' + Date.now();

                return new Promise((resolve) => {
                    const modalOblig = document.createElement('div');
                    modalOblig.id = 'modalDocumentoReglasObligatorio';
                    modalOblig.className = 'fixed inset-0 bg-black/80 backdrop-blur-sm flex items-center justify-center p-3';
                    modalOblig.style.zIndex = '9999';
                    modalOblig.innerHTML = `
                        <div class="bg-white dark:bg-gray-900 text-gray-900 dark:text-gray-100 rounded-2xl shadow-2xl border border-sky-500/40"
                            style="width: 96%; max-width: 980px; height: 90vh; max-height: 90vh; display: flex; flex-direction: column; overflow: hidden;">
                            <div class="px-5 py-3.5 flex items-center justify-between gap-3 shrink-0"
                                style="background: linear-gradient(135deg, #075985, #0284c7); color: #ffffff;">
                                <div class="flex items-center gap-3 min-w-0">
                                    <i class="fa-solid fa-file-contract text-2xl shrink-0" style="color: #ffffff;"></i>
                                    <div class="min-w-0">
                                        <div class="flex items-center gap-2 flex-wrap">
                                            <h3 class="font-bold text-base leading-tight truncate" style="color: #ffffff; margin: 0;">${esc(doc.titulo || 'Reglas de Captura')}</h3>
                                            <span style="padding: 2px 10px; border-radius: 999px; font-size: 11px; font-weight: 800; background-color: #fbbf24; color: #0f172a;">
                                                Nueva Versión v${esc(doc.version)}
                                            </span>
                                        </div>
                                        <p style="font-size: 12px; color: #e0f2fe; margin: 2px 0 0 0;">Se publicó una actualización de las reglas. Debes leer y aceptar esta nueva versión para continuar capturando.</p>
                                    </div>
                                </div>
                                <a href="${esc(pdfUrl)}" target="_blank"
                                    style="padding: 6px 12px; border-radius: 8px; background-color: rgba(255,255,255,0.18); color: #ffffff; font-size: 12px; font-weight: 600; text-decoration: none; white-space: nowrap;">
                                    <i class="fa-solid fa-up-right-from-square mr-1"></i>Abrir PDF aparte
                                </a>
                            </div>
                            ${doc.notas_version ? `
                                <div class="px-5 py-2.5 bg-amber-50 dark:bg-amber-950/50 border-b border-amber-200 dark:border-amber-800 text-xs text-amber-900 dark:text-amber-200 shrink-0">
                                    <strong><i class="fa-solid fa-bullhorn mr-1"></i>Cambios en v${esc(doc.version)}:</strong> ${esc(doc.notas_version)}
                                </div>` : ''}
                            <div id="dynScrollDocReglas"
                                style="flex: 1 1 0%; min-height: 0; overflow-y: auto; display: flex; flex-direction: column; align-items: center; gap: 18px; background-color: #334155; padding: 18px;">
                                <div id="dynEstadoCargaDocReglas" style="color: #f1f5f9; font-size: 0.9rem; padding: 40px 0; display: flex; align-items: center; gap: 8px;">
                                    <i class="fa-solid fa-spinner fa-spin" style="color: #38bdf8;"></i>
                                    Cargando documento de reglas v${esc(doc.version)}...
                                </div>
                            </div>
                            <div class="px-5 py-3.5 border-t flex flex-col gap-2 shrink-0"
                                style="background-color: #f8fafc; border-color: #cbd5e1; color: #0f172a;">
                                <div id="dynProgresoReglas" style="font-size: 0.78rem; font-weight: 700; color: #b45309; display: flex; align-items: center; gap: 6px;">
                                    <i class="fa-solid fa-arrow-down-long"></i>
                                    Desplázate hasta el final del documento para habilitar el botón de aceptar.
                                </div>
                                <div style="display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: 12px;">
                                    <label id="dynLblChkReglas" style="display: flex; align-items: center; gap: 8px; font-size: 0.85rem; font-weight: 600; color: #64748b; opacity: 0.6; cursor: not-allowed; margin: 0;">
                                        <input type="checkbox" id="dynChkReglas" disabled style="width: 17px; height: 17px; cursor: not-allowed;">
                                        <span>He leído y acepto las reglas de captura (Versión v${esc(doc.version)})</span>
                                    </label>
                                    <div style="display: flex; align-items: center; gap: 10px;">
                                        <span id="dynErrReglas" class="hidden" style="font-size: 0.78rem; color: #dc2626; font-weight: 700;"></span>
                                        <button type="button" id="dynBtnAceptarReglas" disabled
                                            style="padding: 10px 20px; border-radius: 8px; border: 0; background-color: #94a3b8; color: #e2e8f0; opacity: 0.65; cursor: not-allowed; font-weight: 700; font-size: 0.88rem; display: inline-flex; align-items: center; gap: 8px;">
                                            <i class="fa-solid fa-lock"></i> Aceptar y Continuar
                                        </button>
                                    </div>
                                </div>
                            </div>
                        </div>
                    `;
                    document.body.appendChild(modalOblig);

                    const scroller = modalOblig.querySelector('#dynScrollDocReglas');
                    const estadoCarga = modalOblig.querySelector('#dynEstadoCargaDocReglas');
                    const lblProg = modalOblig.querySelector('#dynProgresoReglas');
                    const lblChk = modalOblig.querySelector('#dynLblChkReglas');
                    const chk = modalOblig.querySelector('#dynChkReglas');
                    const btn = modalOblig.querySelector('#dynBtnAceptarReglas');
                    const lblErr = modalOblig.querySelector('#dynErrReglas');
                    let llegoAlFinal = false;

                    const syncBtn = () => {
                        const hab = !!(llegoAlFinal && chk.checked);
                        btn.disabled = !hab;
                        btn.style.backgroundColor = hab ? '#0284c7' : '#94a3b8';
                        btn.style.color = hab ? '#ffffff' : '#e2e8f0';
                        btn.style.opacity = hab ? '1' : '0.65';
                        btn.style.cursor = hab ? 'pointer' : 'not-allowed';
                        btn.innerHTML = hab
                            ? '<i class="fa-solid fa-check-double"></i> Aceptar y Continuar'
                            : '<i class="fa-solid fa-lock"></i> Aceptar y Continuar';
                    };

                    const habilitar = () => {
                        if (llegoAlFinal) return;
                        llegoAlFinal = true;
                        chk.disabled = false;
                        chk.style.cursor = 'pointer';
                        lblChk.style.opacity = '1';
                        lblChk.style.color = '#0f172a';
                        lblChk.style.cursor = 'pointer';
                        lblProg.style.color = '#047857';
                        lblProg.innerHTML = '<i class="fa-solid fa-circle-check"></i> Lectura completada — marca la casilla y presiona Aceptar y Continuar.';
                        syncBtn();
                    };

                    const checkScroll = () => {
                        if (!llegoAlFinal && scroller.scrollTop + scroller.clientHeight >= scroller.scrollHeight - 30) {
                            habilitar();
                        }
                    };
                    scroller.addEventListener('scroll', checkScroll);
                    chk.addEventListener('change', syncBtn);

                    (async () => {
                        try {
                            if (typeof window.pdfjsLib === 'undefined') throw new Error('PDF.js no disponible');
                            if (window.pdfjsLib.GlobalWorkerOptions) {
                                window.pdfjsLib.GlobalWorkerOptions.workerSrc = 'https://cdnjs.cloudflare.com/ajax/libs/pdf.js/3.11.174/pdf.worker.min.js';
                            }
                            const pdfDoc = await window.pdfjsLib.getDocument({ url: pdfUrl, withCredentials: true }).promise;
                            if (estadoCarga) estadoCarga.remove();
                            const anchoDisp = Math.max(320, Math.min(860, scroller.clientWidth - 48));
                            for (let num = 1; num <= pdfDoc.numPages; num++) {
                                const page = await pdfDoc.getPage(num);
                                const vpBase = page.getViewport({ scale: 1 });
                                const viewport = page.getViewport({ scale: Math.max(1, Math.min(2, anchoDisp / vpBase.width)) });
                                const wrap = document.createElement('div');
                                wrap.style.cssText = 'display:flex;flex-direction:column;align-items:center;width:100%;flex-shrink:0;';
                                const canvas = document.createElement('canvas');
                                canvas.width = viewport.width;
                                canvas.height = viewport.height;
                                canvas.style.cssText = 'background:#fff;border-radius:6px;box-shadow:0 8px 24px rgba(0,0,0,0.35);max-width:100%;height:auto;';
                                await page.render({ canvasContext: canvas.getContext('2d'), viewport }).promise;
                                const pie = document.createElement('div');
                                pie.style.cssText = 'background:#0f172a;color:#f8fafc;padding:3px 12px;border-radius:999px;font-size:11px;font-weight:700;margin-top:8px;';
                                pie.textContent = `Página ${num} de ${pdfDoc.numPages}`;
                                wrap.appendChild(canvas);
                                wrap.appendChild(pie);
                                scroller.appendChild(wrap);
                            }
                            setTimeout(checkScroll, 150);
                        } catch (_) {
                            scroller.innerHTML = `<iframe src="${esc(pdfUrl)}" style="width:100%;height:100%;min-height:480px;border:0;background:#fff;border-radius:6px;"></iframe>`;
                            habilitar();
                        }
                    })();

                    btn.addEventListener('click', async () => {
                        if (!llegoAlFinal || !chk.checked) return;
                        btn.disabled = true;
                        btn.innerHTML = '<i class="fa-solid fa-spinner fa-spin"></i> Guardando aceptación...';
                        lblErr.classList.add('hidden');
                        try {
                            const rAcc = await fetch(doc.url_aceptar, {
                                method: 'POST',
                                credentials: 'same-origin',
                                headers: {
                                    'Content-Type': 'application/json',
                                    'Accept': 'application/json',
                                    'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content || '',
                                },
                                body: JSON.stringify({}),
                            });
                            const resAcc = await rAcc.json();
                            if (!rAcc.ok || !resAcc.ok) {
                                throw new Error(resAcc.mensaje || 'No se pudo registrar la aceptación.');
                            }
                            modalOblig.remove();
                            resolve();
                        } catch (e) {
                            syncBtn();
                            lblErr.textContent = e.message || 'Error al guardar aceptación.';
                            lblErr.classList.remove('hidden');
                        }
                    });
                });
            };
        })();
    </script>

    <form id="logout-form" action="{{ route('logout') }}" method="POST" class="hidden">
        @csrf
    </form>
</body>

</html>