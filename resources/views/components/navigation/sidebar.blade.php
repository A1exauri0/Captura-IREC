@php
    // Definición dinámica del menú en JSON directamente dentro del código del sidebar
    $sidebarMenuJson = <<<'JSON'
                        [
                            {
                                "section": "Operación",
                                "items": [
                                    {
                                        "label": "Dashboard de Avance",
                                        "icon": "fa-solid fa-gauge-high",
                                        "route": "admin.dashboard.avance",
                                        "active_routes": ["admin.dashboard.avance"]
                                    },
                                    {
                                        "label": "Estación de Captura",
                                        "icon": "fa-solid fa-desktop",
                                        "route": "admin.captura.index",
                                        "active_routes": ["admin.captura.*"]
                                    }
                                ]
                            },
                            {
                                "section": "Tiempo Real",
                                "items": [
                                    {
                                        "label": "Sesiones Activas",
                                        "icon": "fa-solid fa-satellite-dish",
                                        "route": "admin.analytics_sellos.reportes.lotes_trabajando",
                                        "active_routes": ["admin.analytics_sellos.reportes.lotes_trabajando"],
                                        "badge": "LIVE"
                                    },
                                    {
                                        "label": "Autorizaciones",
                                        "icon": "fa-solid fa-shield-halved",
                                        "route": "admin.autorizaciones.index",
                                        "active_routes": ["admin.autorizaciones.index"]
                                    },
                                    {
                                        "label": "Explorador PDF",
                                        "icon": "fa-solid fa-magnifying-glass",
                                        "route": "admin.analytics_sellos.reportes.buscar_archivos",
                                        "active_routes": ["admin.analytics_sellos.reportes.buscar_archivos"]
                                    },
                                    {
                                        "label": "Búsqueda de Sellos",
                                        "icon": "fa-solid fa-magnifying-glass",
                                        "route": "admin.indice_pdfs.buscar",
                                        "active_routes": ["admin.indice_pdfs.*"]
                                    },
                                    {
                                        "id": "submenu-supervision",
                                        "label": "Supervisión",
                                        "icon": "fa-solid fa-list-check",
                                        "children": [
                                            { "label": "Rotaciones de Páginas", "icon": "fa-solid fa-rotate", "route": "admin.rotaciones.index" },
                                            { "label": "Revisión Hojas Dobladas", "icon": "fa-solid fa-file-pen", "route": "admin.hojas_dobladas.index" },
                                            { "label": "Inconsistencias", "icon": "fa-solid fa-triangle-exclamation", "route": "admin.inconsistencias.index" },
                                            { "label": "Libros", "icon": "fa-solid fa-book", "route": "admin.libros.index" },
                                            { "label": "Archivos por revisar", "icon": "fa-solid fa-code-compare", "route": "admin.colisiones.index" },
                                            { "label": "Aprobación de Renombres", "icon": "fa-solid fa-check-double", "route": "admin.aprobacion.index" }
                                        ]
                                    },
                                    {
                                        "id": "submenu-muestreo",
                                        "label": "Muestreo",
                                        "icon": "fa-solid fa-vial-circle-check",
                                        "children": [
                                            { "label": "Gestión muestreo", "icon": "fa-solid fa-clipboard-list", "route": "admin.muestreo.index" },
                                            { "label": "Trabajar muestreo", "icon": "fa-solid fa-check-to-slot", "route": "validador.muestreo.index" }
                                        ]
                                    }
                                ]
                            },
                            {
                                "section": "Analíticas & Bitácora",
                                "items": [
                                    /* Submenús con 1 sola opción comentados para dejarlos como botones directos:
                                    {
                                        "id": "submenu-indicadores",
                                        "label": "Indicadores KPI",
                                        "icon": "fa-solid fa-chart-pie",
                                        "children": [
                                            { "label": "Sellos", "icon": "fa-solid fa-stamp", "route": "admin.analytics_sellos.reportes.index" }
                                        ]
                                    },
                                    {
                                        "id": "submenu-productividad",
                                        "label": "Productividad",
                                        "icon": "fa-solid fa-users-line",
                                        "children": [
                                            { "label": "Sellos", "icon": "fa-solid fa-stamp", "route": "admin.analytics_sellos.reportes.usuarios" }
                                        ]
                                    },
                                    {
                                        "id": "submenu-bitacoras",
                                        "label": "Bitácoras",
                                        "icon": "fa-solid fa-clock-rotate-left",
                                        "children": [
                                            { "label": "Sellos", "icon": "fa-solid fa-stamp", "route": "admin.analytics_sellos.reportes.detalles_renombre" }
                                        ]
                                    }
                                    */
                                    {
                                        "label": "Indicadores KPI",
                                        "icon": "fa-solid fa-chart-pie",
                                        "route": "admin.analytics_sellos.reportes.index",
                                        "active_routes": ["admin.analytics_sellos.reportes.index"]
                                    },
                                    {
                                        "label": "Productividad",
                                        "icon": "fa-solid fa-users-line",
                                        "route": "admin.analytics_sellos.reportes.usuarios",
                                        "active_routes": ["admin.analytics_sellos.reportes.usuarios"]
                                    },
                                    {
                                        "label": "Bitácoras",
                                        "icon": "fa-solid fa-clock-rotate-left",
                                        "route": "admin.analytics_sellos.reportes.detalles_renombre",
                                        "active_routes": ["admin.analytics_sellos.reportes.detalles_renombre"]
                                    }
                                ]
                            },
                            {
                                "section": "Administración",
                                "items": [
                                    {
                                        "id": "submenu-acceso",
                                        "label": "Control de Acceso",
                                        "icon": "fa-solid fa-users-gear",
                                        "children": [
                                            { "label": "Usuarios", "icon": "fa-solid fa-users", "route": "admin.usuarios.index" },
                                            { "label": "Roles", "icon": "fa-solid fa-user-shield", "route": "admin.roles.index" },
                                            { "label": "Permisos", "icon": "fa-solid fa-key", "route": "admin.permisos.index" }
                                        ]
                                    },
                                    {
                                        "label": "Historial de Autorizaciones",
                                        "icon": "fa-solid fa-clock-rotate-left",
                                        "route": "admin.autorizaciones.historial",
                                        "active_routes": ["admin.autorizaciones.historial"]
                                    },
                                    {
                                        "label": "Turnos",
                                        "icon": "fa-solid fa-user-clock",
                                        "route": "admin.turnos.index",
                                        "active_routes": ["admin.turnos.*"]
                                    },
                                    {
                                        "id": "submenu-asistencias",
                                        "label": "Asistencias",
                                        "icon": "fa-solid fa-fingerprint",
                                        "children": [
                                            { "label": "Checador Biométrico", "icon": "fa-solid fa-id-badge", "route": "admin.asistencias.checador" },
                                            { "label": "Registro de Huellas", "icon": "fa-solid fa-fingerprint", "route": "admin.asistencias.enrolamiento" },
                                            { "label": "Reportes de Asistencia", "icon": "fa-solid fa-file-excel", "route": "admin.asistencias.index" }
                                        ]
                                    },
                                    {
                                        "label": "Asignación de Captura",
                                        "icon": "fa-solid fa-user-tag",
                                        "route": "admin.asignaciones.index",
                                        "active_routes": ["admin.asignaciones.*"]
                                    },
                                    {
                                        "label": "Documento de Reglas",
                                        "icon": "fa-solid fa-file-contract",
                                        "route": "admin.documento_reglas.index",
                                        "active_routes": ["admin.documento_reglas.*"]
                                    },
                                    {
                                        "label": "Equipos y Números de PC",
                                        "icon": "fa-solid fa-laptop",
                                        "route": "admin.equipos.index",
                                        "active_routes": ["admin.equipos.*", "admin.pcs.*"]
                                    },
                                    {
                                        "id": "submenu-catalogos",
                                        "label": "Catálogos",
                                        "icon": "fa-solid fa-folder-tree",
                                        "children": [
                                            { "label": "Rutas PDF", "icon": "fa-solid fa-network-wired", "route": "admin.catalogos.index" },
                                            { "label": "Delegaciones", "icon": "fa-solid fa-building-flag", "route": "admin.delegaciones.index" },
                                            { "label": "Municipios y Localidades", "icon": "fa-solid fa-map-location-dot", "route": "admin.municipios.index" },
                                            { "label": "Catálogo Inconsistencias", "icon": "fa-solid fa-triangle-exclamation", "route": "admin.catalogo_inconsistencias.index" }
                                        ]
                                    },
                                    {
                                        "id": "submenu-desarrollo",
                                        "label": "Desarrollo",
                                        "icon": "fa-solid fa-code",
                                        "only_admin": true,
                                        "children": [
                                            { "label": "Caché de PDFs (SSD)", "icon": "fa-solid fa-hard-drive", "route": "admin.cache_pdfs.index" },
                                            { "label": "Errores Reportados", "icon": "fa-solid fa-bug", "route": "admin.reportes_errores.index" }
                                        ]
                                    }
                                ]
                            }
                        ]
                        JSON;

    $sidebarMenuJsonLimpio = preg_replace('/\/\*.*?\*\//s', '', $sidebarMenuJson);
    $menuSections = json_decode($sidebarMenuJsonLimpio, true) ?: [];

    // Filtrado de menú por rol:
    // - superadmin / administrador: acceso completo a todo el menú
    // - Supervisor - IREC / Supervisor - CIS: Dashboard, Estación, Sesiones Activas, Autorizaciones, Explorador PDF, Inconsistencias, Avance, Productividad, Bitácoras y CRUDs de Administración
    // - Calidad: únicamente Estación (Modo Muestreo), Gestión de Muestreo e Inconsistencias
    // - Captura: únicamente Estación de Captura
    $usrSidebar = auth()->user();
    $esAdminGlobal = $usrSidebar && $usrSidebar->hasAnyRole(['superadmin', 'administrador']);
    $esSupervisor = $usrSidebar && $usrSidebar->hasAnyRole(['Supervisor - IREC', 'Supervisor - CIS']);
    $esEstadisticas = $usrSidebar && $usrSidebar->hasRole('Estadísticas') && !$esAdminGlobal && !$esSupervisor;
    $esValidadorIrec = $usrSidebar && $usrSidebar->hasRole('Validador - IREC') && !$esAdminGlobal && !$esSupervisor && !$esEstadisticas;
    $esCalidad = $usrSidebar && $usrSidebar->hasRole('Calidad') && !$esAdminGlobal && !$esSupervisor && !$esEstadisticas && !$esValidadorIrec;
    $esCaptura = $usrSidebar && $usrSidebar->hasRole('Captura') && !$esAdminGlobal && !$esSupervisor && !$esEstadisticas && !$esValidadorIrec && !$esCalidad;

    if ($esCaptura) {
        $menuSections = [
            [
                'section' => 'Operación',
                'items' => [
                    [
                        'label' => 'Estación de Captura',
                        'icon' => 'fa-solid fa-desktop',
                        'route' => 'admin.captura.index',
                        'active_routes' => ['admin.captura.*'],
                    ],
                ],
            ],
        ];
    } elseif ($esEstadisticas) {
        $menuSections = [
            [
                'section' => 'Estadísticas y Consulta',
                'items' => [
                    [
                        'label' => 'Dashboard Avance Global',
                        'icon' => 'fa-solid fa-gauge-high',
                        'route' => 'admin.dashboard.avance',
                        'active_routes' => ['admin.dashboard.avance*'],
                    ],
                    [
                        'label' => 'Indicadores KPI',
                        'icon' => 'fa-solid fa-chart-pie',
                        'route' => 'admin.analytics_sellos.reportes.index',
                        'active_routes' => ['admin.analytics_sellos.reportes.index'],
                    ],
                    [
                        'label' => 'Productividad',
                        'icon' => 'fa-solid fa-users-line',
                        'route' => 'admin.analytics_sellos.reportes.usuarios',
                        'active_routes' => ['admin.analytics_sellos.reportes.usuarios'],
                    ],
                    [
                        'label' => 'Gestión de Muestreo',
                        'icon' => 'fa-solid fa-vial-circle-check',
                        'route' => 'admin.muestreo.index',
                        'active_routes' => ['admin.muestreo.*'],
                    ],
                ],
            ],
        ];
    } elseif ($esValidadorIrec) {
        $menuSections = [
            [
                'section' => 'Muestreo',
                'items' => [
                    [
                        'label' => 'Gestión muestreo',
                        'icon' => 'fa-solid fa-vial-circle-check',
                        'route' => 'admin.muestreo.index',
                        'active_routes' => ['admin.muestreo.*'],
                    ],
                    [
                        'label' => 'Trabajar muestreo',
                        'icon' => 'fa-solid fa-check-to-slot',
                        'route' => 'validador.muestreo.index',
                        'active_routes' => ['validador.muestreo.*'],
                    ],
                    [
                        'label' => 'Búsqueda de sellos',
                        'icon' => 'fa-solid fa-magnifying-glass',
                        'route' => 'admin.indice_pdfs.buscar',
                        'active_routes' => ['admin.indice_pdfs.*'],
                    ],
                ],
            ],
        ];
    } elseif ($esCalidad) {
        $menuSections = [
            [
                'section' => 'Muestreo',
                'items' => [
                    [
                        'label' => 'Gestión muestreo',
                        'icon' => 'fa-solid fa-vial-circle-check',
                        'route' => 'admin.muestreo.index',
                        'active_routes' => ['admin.muestreo.*'],
                    ],
                    [
                        'label' => 'Trabajar muestreo',
                        'icon' => 'fa-solid fa-check-to-slot',
                        'route' => 'validador.muestreo.index',
                        'active_routes' => ['validador.muestreo.*'],
                    ],
                    [
                        'label' => 'Rotaciones de Páginas',
                        'icon' => 'fa-solid fa-rotate',
                        'route' => 'admin.rotaciones.index',
                        'active_routes' => ['admin.rotaciones.*'],
                    ],
                    [
                        'label' => 'Revisión Hojas Dobladas',
                        'icon' => 'fa-solid fa-file-pen',
                        'route' => 'admin.hojas_dobladas.index',
                        'active_routes' => ['admin.hojas_dobladas.*'],
                    ],
                    [
                        'label' => 'Inconsistencias',
                        'icon' => 'fa-solid fa-triangle-exclamation',
                        'route' => 'admin.inconsistencias.index',
                        'active_routes' => ['admin.inconsistencias.*'],
                    ],
                    [
                        'label' => 'Búsqueda de sellos',
                        'icon' => 'fa-solid fa-magnifying-glass',
                        'route' => 'admin.indice_pdfs.buscar',
                        'active_routes' => ['admin.indice_pdfs.*'],
                    ],
                ],
            ],
        ];
    } elseif ($esSupervisor && !$esAdminGlobal) {
        foreach ($menuSections as &$sec) {
            if (!empty($sec['items'])) {
                $sec['items'] = array_values(array_filter(
                    $sec['items'],
                    fn($it) => empty($it['only_admin'])
                ));
            }
            if (($sec['section'] ?? '') === 'Tiempo Real' && !empty($sec['items'])) {
                foreach ($sec['items'] as &$it) {
                    if (($it['id'] ?? '') === 'submenu-supervision' && !empty($it['children'])) {
                        $it['children'] = array_values(array_filter(
                            $it['children'],
                            fn($ch) => in_array($ch['route'] ?? '', ['admin.inconsistencias.index', 'admin.rotaciones.index', 'admin.hojas_dobladas.index'], true)
                        ));
                    }
                }
                unset($it);
            }
        }
        unset($sec);
    } elseif (!$esAdminGlobal) {
        foreach ($menuSections as &$sec) {
            if (!empty($sec['items'])) {
                $sec['items'] = array_values(array_filter(
                    $sec['items'],
                    fn($it) => ($it['route'] ?? '') !== 'admin.dashboard.avance' && empty($it['only_admin'])
                ));
            }
        }
        unset($sec);
    }
@endphp

<aside id="app-sidebar">
    <!-- Brand Header -->
    <div
        class="px-4 py-3.5 border-b border-slate-800/80 d-flex align-items-center justify-content-between flex-shrink-0">
        <a href="{{ url('/') }}" class="d-flex align-items-center text-white text-decoration-none" style="gap: 11px;">
            <div
                class="w-9 h-9 rounded-xl bg-white p-1 d-flex align-items-center justify-content-center shadow-sm flex-shrink-0">
                <img src="{{ asset('img/favicon.png') }}" alt="Logo" class="w-full h-full" style="object-fit: contain;">
            </div>
            <div>
                <span class="font-weight-bold d-block tracking-tight text-white"
                    style="font-size: 0.9rem; line-height: 1.15;">Digitalización Chiapas 2026</span>
                <span class="text-slate-400 font-medium" style="font-size: 0.7rem;">Auditoría Documental</span>
            </div>
        </a>
    </div>

    <!-- Navigation Links pintados dinámicamente desde JSON + Scroll Personalizado -->
    <div class="sidebar-scroll-wrapper flex-1 min-h-0">
        <nav id="sidebar-scroll-area" class="custom-scroll h-full overflow-y-auto px-3 py-4">
            @foreach($menuSections as $section)
                <div class="px-2.5 mb-1.5 text-slate-400 font-weight-bold text-uppercase"
                    style="font-size: 0.65rem; letter-spacing: 0.08em;">
                    {{ $section['section'] ?? '' }}
                </div>
                <ul class="list-unstyled mb-4">
                    @foreach(($section['items'] ?? []) as $idx => $item)
                        @php
                            $hasChildren = !empty($item['children']) && is_array($item['children']);
                            $isActive = false;
                            if ($hasChildren) {
                                foreach ($item['children'] as $child) {
                                    if (!empty($child['route']) && request()->routeIs($child['route'])) {
                                        $isActive = true;
                                        break;
                                    }
                                }
                            } else {
                                $patterns = $item['active_routes'] ?? (!empty($item['route']) ? [$item['route']] : []);
                                foreach ($patterns as $pat) {
                                    if (request()->routeIs($pat)) {
                                        $isActive = true;
                                        break;
                                    }
                                }
                            }
                            $submenuId = $item['id'] ?? ('submenu-' . $loop->parent->index . '-' . $idx);
                        @endphp

                        @if($hasChildren)
                            <li class="mb-1">
                                <button type="button" data-submenu-toggle="{{ $submenuId }}"
                                    aria-expanded="{{ $isActive ? 'true' : 'false' }}"
                                    class="w-100 border-0 bg-transparent d-flex align-items-center px-3 py-2 rounded-lg font-medium transition-colors text-left {{ $isActive ? 'bg-slate-800 text-white' : 'text-slate-200 hover:bg-slate-800/80 hover:text-white' }}"
                                    style="font-size: 0.875rem; color: {{ $isActive ? '#ffffff' : '#e2e8f0' }}; cursor: pointer; outline: none;">
                                    <i class="{{ $item['icon'] ?? 'fa-solid fa-circle' }} w-5 text-center mr-2.5"
                                        style="color: {{ $isActive ? '#38bdf8' : '#cbd5e1' }};"></i>
                                    <span class="flex-1">{{ $item['label'] }}</span>
                                    <i class="fa-solid fa-chevron-down text-xs transition-transform duration-200 submenu-arrow"
                                        style="color: #94a3b8; transform: rotate({{ $isActive ? '180deg' : '0deg' }});"></i>
                                </button>
                                <ul id="{{ $submenuId }}"
                                    class="list-unstyled mt-1 mb-1 pl-3 ml-3 border-l border-slate-700/70 {{ $isActive ? '' : 'd-none' }}">
                                    @foreach($item['children'] as $child)
                                        @php
                                            $childRoute = $child['route'] ?? null;
                                            $childActive = $childRoute && request()->routeIs($childRoute);
                                            $childHref = ($childRoute && Route::has($childRoute)) ? route($childRoute) : '#';
                                        @endphp
                                        <li class="mb-0.5">
                                            <a href="{{ $childHref }}"
                                                class="d-flex align-items-center px-2.5 py-1.5 rounded-md font-medium text-decoration-none transition-colors {{ $childActive ? 'bg-sky-600 text-white shadow-sm' : 'hover:bg-slate-800/70' }}"
                                                style="font-size: 0.78rem; color: {{ $childActive ? '#ffffff' : '#cbd5e1' }};">
                                                <i class="{{ $child['icon'] ?? 'fa-solid fa-angle-right' }} w-4 text-center mr-2"
                                                    style="color: {{ $childActive ? '#ffffff' : '#94a3b8' }};"></i>
                                                <span>{{ $child['label'] }}</span>
                                            </a>
                                        </li>
                                    @endforeach
                                </ul>
                            </li>
                        @else
                            @php
                                $itemRoute = $item['route'] ?? null;
                                $itemHref = ($itemRoute && Route::has($itemRoute)) ? route($itemRoute) : '#';
                            @endphp
                            <li class="mb-1">
                                <a href="{{ $itemHref }}"
                                    class="d-flex align-items-center px-3 py-2 rounded-lg font-medium text-decoration-none transition-colors {{ $isActive ? 'bg-sky-600 text-white shadow-sm' : 'text-slate-200 hover:bg-slate-800/80 hover:text-white' }}"
                                    style="font-size: 0.875rem; color: {{ $isActive ? '#ffffff' : '#e2e8f0' }};">
                                    <i class="{{ $item['icon'] ?? 'fa-solid fa-circle' }} w-5 text-center mr-2.5"
                                        style="color: {{ $isActive ? '#ffffff' : '#cbd5e1' }};"></i>
                                    <span>{{ $item['label'] }}</span>
                                    @if(!empty($item['badge']))
                                        <span
                                            class="ml-auto d-inline-flex align-items-center px-1.5 py-0.5 rounded bg-emerald-500/20 text-emerald-300"
                                            style="font-size: 0.6rem;">
                                            {{ $item['badge'] }}
                                        </span>
                                    @endif
                                </a>
                            </li>
                        @endif
                    @endforeach
                </ul>
            @endforeach
        </nav>

        <!-- Barra de scroll personalizada tipo overlay -->
        <div id="sidebar-scroll-thumb" class="sidebar-scroll-thumb"></div>
    </div>
</aside>

<script>
    document.addEventListener('DOMContentLoaded', function () {
        const area = document.getElementById('sidebar-scroll-area');
        const thumb = document.getElementById('sidebar-scroll-thumb');

        // Submenús desplegables del sidebar
        document.querySelectorAll('[data-submenu-toggle]').forEach(function (btn) {
            btn.addEventListener('click', function () {
                const targetId = this.getAttribute('data-submenu-toggle');
                const submenu = document.getElementById(targetId);
                const arrow = this.querySelector('.submenu-arrow');
                if (!submenu) return;

                const isHidden = submenu.classList.contains('d-none');
                submenu.classList.toggle('d-none', !isHidden);
                this.setAttribute('aria-expanded', isHidden ? 'true' : 'false');
                if (arrow) {
                    arrow.style.transform = isHidden ? 'rotate(180deg)' : 'rotate(0deg)';
                }
                if (typeof window.__updateSidebarThumb === 'function') {
                    window.__updateSidebarThumb();
                }
            });
        });

        // Scroll personalizado (sin barra nativa del navegador)
        if (!area || !thumb) return;

        let hideTimer = null;
        function updateThumb() {
            const scrollHeight = area.scrollHeight;
            const clientHeight = area.clientHeight;
            if (scrollHeight <= clientHeight + 2) {
                thumb.style.opacity = '0';
                return;
            }
            const ratio = clientHeight / scrollHeight;
            const thumbHeight = Math.max(28, clientHeight * ratio);
            const maxTop = clientHeight - thumbHeight;
            const scrollRatio = area.scrollTop / (scrollHeight - clientHeight);
            thumb.style.height = thumbHeight + 'px';
            thumb.style.transform = 'translateY(' + (scrollRatio * maxTop) + 'px)';
        }
        window.__updateSidebarThumb = updateThumb;

        function showThumb() {
            updateThumb();
            if (area.scrollHeight > area.clientHeight + 2) {
                thumb.classList.add('is-visible');
                clearTimeout(hideTimer);
                hideTimer = setTimeout(() => thumb.classList.remove('is-visible'), 900);
            }
        }

        area.addEventListener('scroll', showThumb, { passive: true });
        area.addEventListener('mouseenter', updateThumb);
        window.addEventListener('resize', updateThumb);
        updateThumb();
    });
</script>