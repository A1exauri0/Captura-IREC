# Captura-IREC — Sistema de Captura, Validación, Muestreo y Auditoría Documental

Plataforma web desarrollada en **Laravel 12** + **TailwindCSS v4** + **Laravel Reverb (WebSockets)** para la captura, validación en doble captura, rotación física controlada, muestreo de calidad, supervisión en tiempo real y trazabilidad de acervos documentales (**Sellos**, **Registros**, **Notarías** y **Catastro**), integrada mediante puente HTTP seguro con **Stellum 3.0** (`indice_archivos_pdfs`).

---

## Arquitectura y Características Principales

1. **Integración con Stellum (`StellumBridgeService` + `PdfCacheService`)**:
   - Consulta de archivos entregables mediante paginación por cursor sobre millones de registros en `indice_archivos_pdfs`.
   - Caché local en SSD (`storage/app/pdf-cache`) con soporte para `X-Accel-Redirect` (Nginx) y precarga automática en segundo plano del 2.º PDF en sesión (`prefetch`).
   - Agrupación automática por **`hash_pdf` (SHA-256)** para trabajar todos los sellos/registros asociados a un mismo documento físico en una sola sesión bloqueada para el operador.

2. **Estación de Captura y Muestreo (`/captura`)**:
   - **Modo Captura (`Captura`)**:
     - Validación flexible en doble captura sobre los 9 segmentos de la Regla de Sellos (`1. Del.`, `2. Secc.`, `3. Libro`, `4. Tomo`, `5. Vol.`, `6. Fracc.`, `7. Año`, `8. Inscr.`, `9. Bis`).
     - Tolerancia automática de ceros a la izquierda en el campo **Libro** (`01` vs `001` o `00` vs `000`), registrando la validación con observación en auditoría.
     - Catálogos interactivos desplegables para **Delegaciones** (visible sin autorización; requiere autorización del supervisor para seleccionar una delegación distinta), **Tomos** y **Fraccionamientos y Colonias**.
     - **Agregar Sello** sobre el mismo PDF con verificación de colisiones en `indice_archivos_pdfs`.
     - **Mover a Libros**, **Reportar Inconsistencia** (`R01`–`R09`), **Eliminar registro de grupo de mismo hash** (con autorización) y **Posponer / Siguiente PDF** (salta el PDF físico completo).
     - **Rotación física de páginas con vista previa**: Botón único **Rotar página** que detecta la página actual, muestra vista previa en vivo (`-90°`, `+90°`, `180°`), rota físicamente todos los PDFs que comparten el mismo hash (en caché local y en Stellum) y registra `hash_anterior` y `hash_nuevo` en `auditoria_sellos`.
   - **Modo Muestreo (`Calidad`)**:
     - Evaluación a ciegas sobre lotes muestreados por Fecha Laboral y Turno aplicando las reglas estadísticas oficiales (**96% Confianza**, **30% Muestra** o **50% Muestra**).
     - Si la captura de Calidad difiere de la del Capturista, marca automáticamente el registro con `revisar = 1` en `auditoria_sellos`.

3. **Tiempo Real y Supervisión (`/admin/*`)**:
   - **Dashboard Ejecutivo de Avance** (`/admin/dashboard-avance`).
   - **Sesiones Activas en Vivo** (`/admin/sellos/sesiones-activas`).
   - **Centro de Autorizaciones en Tiempo Real** (`/admin/autorizaciones`) vía WebSockets / PIN Maestro.
   - **Explorador Global de Archivos PDF** (`/admin/sellos/buscar-archivos`).
   - **Supervisión**:
     - Gestión de Muestreo (`/admin/muestreo`).
     - Revisión de Inconsistencias (`/admin/inconsistencias`).
     - Archivos por Revisar / Colisiones (`/admin/colisiones`).
     - Aprobación Masiva de Renombres hacia Stellum (`/admin/aprobacion-renombres`).

4. **Analíticas, Productividad y Bitácoras**:
   - Indicadores KPI (`/admin/sellos/avance`).
   - Productividad por Usuario y Turno (`/admin/sellos/productividad`).
   - Bitácora / Historial de Renombres con visor PDF integrado y edición por bloques (`/admin/sellos/bitacora`).

---

## Roles del Sistema

El control de acceso cuenta con los siguientes perfiles (se eliminaron los roles obsoletos de `Digitalizador` y `Soporte`):

| Rol | Descripción General | Manual del Rol (Markdown y Word) |
|---|---|---|
| `superadmin` | Control total del sistema. | [docs/roles/md/administrador.md](docs/roles/md/administrador.md) |
| `administrador` | Administración general de todos los módulos, supervisión, reportes, catálogos y configuración. | [docs/roles/md/administrador.md](docs/roles/md/administrador.md) · [Manual_Rol_Administrador.docx](docs/roles/docx/Manual_Rol_Administrador.docx) |
| `Supervisor - IREC` | Ver Dashboard de Avance, conceder autorizaciones, ver sesiones activas, buscar PDFs, gestionar inconsistencias, ver avance, productividad y bitácoras, y administrar los CRUDs del sistema. | [docs/roles/md/supervisor_irec.md](docs/roles/md/supervisor_irec.md) · [Manual_Rol_Supervisor_IREC.docx](docs/roles/docx/Manual_Rol_Supervisor_IREC.docx) |
| `Supervisor - CIS` | Ver Dashboard de Avance, conceder autorizaciones, ver sesiones activas, buscar PDFs, gestionar inconsistencias, ver avance, productividad y bitácoras, y administrar los CRUDs del sistema. | [docs/roles/md/supervisor_cis.md](docs/roles/md/supervisor_cis.md) · [Manual_Rol_Supervisor_CIS.docx](docs/roles/docx/Manual_Rol_Supervisor_CIS.docx) |
| `Calidad` | Generar muestreos, trabajar en el módulo de muestreo de calidad y revisar inconsistencias. | [docs/roles/md/calidad.md](docs/roles/md/calidad.md) · [Manual_Rol_Calidad.docx](docs/roles/docx/Manual_Rol_Calidad.docx) |
| `Captura` | Acceso exclusivo a la Estación de Captura para validar y renombrar documentos PDF dentro de su turno. | [docs/roles/md/captura.md](docs/roles/md/captura.md) · [Manual_Rol_Capturista.docx](docs/roles/docx/Manual_Rol_Capturista.docx) |
| `Auditor` | Pendiente de definir alcance con el usuario. | *(Pendiente)* |

---

## Requisitos e Instalación Local

1. **Dependencias**:
   - PHP `>= 8.2` (con extensiones `pdo_mysql`, `mbstring`, `gd`, `zip`)
   - MySQL `8.0+`
   - Node.js `>= 20` & NPM
   - Composer `2.x`

2. **Variables de Entorno (`.env`)**:
   Configurar la conexión a base de datos local y las variables del puente con Stellum:
   ```env
   STELLUM_BRIDGE_URL=http://stellum3.0.test/api/captura-bridge
   STELLUM_BRIDGE_TOKEN=tu_token_seguro
   PDF_CACHE_DIR=storage/app/pdf-cache
   PDF_CACHE_MAX_MB=20480
   PDF_CACHE_TTL_H=12
   PDF_CACHE_XACCEL=false
   ```

3. **Migraciones, Seeders y Compilación de Assets**:
   ```bash
   composer install
   php artisan migrate
   php artisan db:seed --class=RolesSeeder
   npm install
   npm run build
   ```

4. **Comandos Artisan de Utilidad**:
   - Ajustar regla de cantidad de dígitos de un segmento de Sellos y normalizar registros en `auditoria_sellos`:
     ```bash
     php artisan sellos:ajustar-digitos libro 2
     ```
