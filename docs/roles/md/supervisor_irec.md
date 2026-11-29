# Manual de Funciones del Rol: Supervisor (`Supervisor - IREC` y `Supervisor - CIS`)

Este documento explica de manera sencilla y clara todo lo que pueden hacer los roles **`Supervisor - IREC`** y **`Supervisor - CIS`** dentro del sistema.

---

## Resumen General

Ambos supervisores (**Supervisor - IREC** y **Supervisor - CIS**) cuentan con las mismas herramientas de supervisión operativa, monitoreo en vivo, consulta de reportes y administración de catálogos del sistema:
1. Ver el **Dashboard de Avance**.
2. Conceder o rechazar **Autorizaciones** en tiempo real a los capturistas.
3. Monitorear y liberar **Sesiones Activas**.
4. Buscar documentos en el **Explorador PDF**.
5. Consultar y dar seguimiento a **Inconsistencias**.
6. Consultar las vistas de **Indicadores KPI (Avance)**, **Productividad** y **Bitácoras** (incluyendo descargas en Excel, ver PDFs y editar renombres).
7. Administrar los **CRUDs del sistema** (Usuarios, Turnos, Asignación de Captura, Equipos y Números de PC, y Catálogos).

---

## 1. Sección: Operación

### 1.1. Dashboard de Avance
Al iniciar sesión, el Supervisor entra al tablero principal donde puede ver en vivo:
- **Tarjetas de resumen**: Meta total de PDFs y páginas, total de documentos ya trabajados, cuántos faltan por capturar y cuántos se han capturado en el día (junto con cuántos están en captura activa en ese instante y el tiempo promedio por PDF).
- **Barra de progreso global**: Porcentaje de avance general y conteo de documentos validados, renombrados, con inconsistencia y aplicados.
- **Gráficas**: Producción diaria de los últimos 14 días y proporción de acciones realizadas.
- **Avance por Delegación**: Tabla con el avance y faltantes de cada una de las 18 delegaciones.
- **Top 10 Capturistas**: Lista de los 10 operadores con mayor producción.

### 1.2. Estación de Captura
- Puede entrar a la Estación de Captura para revisar cómo se visualiza un documento, probar la captura o apoyar operativamente en cualquier horario.

---

## 2. Sección: Tiempo Real

### 2.1. Sesiones Activas
Permite supervisar en vivo qué está haciendo cada capturista en ese momento:
- Ver qué usuario tiene abierto qué archivo PDF, de qué delegación es, en qué computadora está trabajando y a qué hora lo tomó.
- Filtrar por tipo de documento, estado (`En Proceso` o `Completados`), delegación o usuario.
- **Liberar sesión activa**: Si un capturista tuvo un problema con su equipo o dejó un archivo bloqueado, el Supervisor puede liberar esa sesión con un clic.

### 2.2. Autorizaciones
Es la bandeja donde el Supervisor recibe al instante las solicitudes que envían los capturistas desde su pantalla:
- **Solicitudes que puede autorizar o rechazar**:
  1. **Cambio de delegación** cuando un PDF viene con clave de otra delegación.
  2. **Posponer / saltar un PDF** para revisarlo en el turno del día siguiente.
  3. **Eliminar un registro duplicado** dentro de un grupo de PDFs con el mismo documento físico.
  4. **Movimientos especiales o liberación de lote**.
- Al presionar **Autorizar** o **Rechazar**, la respuesta llega de inmediato a la pantalla del capturista sin que tenga que recargar la página.

### 2.3. Explorador PDF
Buscador general para localizar cualquier documento:
- Permite buscar archivos por nombre original, nombre nuevo, lote o delegación, y filtrar si ya fueron **Trabajados**, si están **En Captura** o si siguen **Pendientes**.
- Muestra toda la información del archivo: quién lo trabajó, cuántas páginas tiene, su ubicación y su estado.

### 2.4. Supervisión — Inconsistencias
- Permite consultar todos los documentos que los capturistas reportaron con problemas (códigos `R01` a `R09`: ilegibles, cortados, dañados, etc.).
- Permite filtrar por motivo o por estado, y actualizar el seguimiento de cada documento a: **Pendiente**, **En Revisión**, **Reescaneo Solicitado** o **Resuelta**.

---

## 3. Sección: Analíticas & Bitácora

### 3.1. Indicadores KPI (Avance)
- Consultar las gráficas de desempeño por rango de fechas y tipo de sello (producción por día, páginas por día, por turno y por delegación).
- Descargar los reportes en Excel: **Excel Detallado**, **Excel por Delegaciones** y **Excel por Día**.

### 3.2. Productividad
- Consultar el rendimiento de cada capturista por turno, fecha laboral y computadora, viendo cuántos documentos validó, cuántos renombró y cuántas páginas procesó.
- Descargar los reportes en Excel: **Excel Detalle**, **Excel Resumen** y **Excel General**.

### 3.3. Bitácoras
- Consultar el historial detallado de capturas agrupado por Día Laboral, Turno y Usuario, o buscar un archivo específico.
- Descargar la bitácora en **Excel**.
- **Ver PDF**: Abrir en pantalla cualquier documento capturado para verificarlo.
- **Editar Renombre**: Abrir la ventana de corrección con el PDF a un lado y las casillas del nombre al otro para corregir cualquier error de captura.
- **Regresar PDF a su origen**: Revertir un documento individual o varios documentos seleccionados en grupo.

---

## 4. Sección: Administración (CRUDs del Sistema)

El Supervisor puede administrar los catálogos y registros operativos del sistema:
1. **Control de Acceso (Usuarios, Roles y Permisos)**:
   - Dar de alta nuevos usuarios, editar sus nombres, contraseñas, turnos y roles, o activar/desactivar cuentas.
2. **Turnos**:
   - Crear, editar o eliminar turnos de trabajo (horarios de entrada y salida) y asignar capturistas a cada turno.
3. **Asignación de Captura**:
   - Asignar a cada capturista qué tipo de documento, delegación y tipo de sello trabajará.
4. **Equipos y Números de PC**:
   - Ver las computadoras y laptops entregadas, asignarles su **Número de PC** (`1`, `2`, `3`...), vincular qué usuarios ocupan cada equipo por turno y exportar el inventario a **Excel**.
5. **Catálogos**:
   - **Rutas PDF**: Consultar las rutas de carpetas configuradas.
   - **Delegaciones**: Crear, editar o eliminar delegaciones y sus claves (`01`, `02`, etc.).
   - **Municipios y Localidades**: Crear, editar o eliminar municipios y sus localidades.
   - **Catálogo de Inconsistencias**: Crear, editar o actualizar los motivos de rechazo (`R01` a `R09`) y sus acciones correctivas.
