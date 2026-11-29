# Manual de Funciones del Rol: Administrador

Este documento explica de manera sencilla y clara todo lo que puede hacer el **Administrador** en cada una de las opciones del menú del sistema.

---

## Resumen General

- **Acceso completo**: El Administrador puede entrar a todas las opciones del menú lateral sin restricciones.
- **Sin límite de horario**: Puede entrar al sistema y a la Estación de Captura a cualquier hora del día, sin bloqueo por turno.
- **Pantalla de inicio**: Al iniciar sesión, entra directamente al **Dashboard de Avance**.

---

## 1. Sección: Operación

### 1.1. Dashboard de Avance
Es la pantalla principal para ver cómo va todo el proyecto en tiempo real:
- **Resumen general**: Muestra la meta total de documentos PDF y páginas, cuántos ya se trabajaron, cuántos faltan y cuántos se han capturado hoy.
- **Barra de avance en vivo**: Muestra el porcentaje total completado y el conteo de documentos validados, renombrados, con inconsistencia y aplicados.
- **Gráficas**: Muestra una gráfica con lo capturado en los últimos 14 días y otra con el tipo de acciones realizadas.
- **Avance por Delegación**: Tabla con las 18 delegaciones para ver cuántos documentos lleva cada una y cuántos le faltan.
- **Top 10 Capturistas**: Lista de los 10 operadores con mayor cantidad de documentos trabajados y su velocidad promedio.

### 1.2. Estación de Captura
Es la pantalla donde se visualizan los PDFs y se capturan los datos de los sellos:
- **Filtros visuales del PDF**: Permite cambiar cómo se ve el documento (Normal, Fondo Oscuro, Alto Contraste, Tinta Tenue, Blanco y Negro o Negativo) y ajustar brillo, contraste y sepia para leer mejor sellos borrosos.
- **Rotar página con vista previa**:
  - Tiene un botón **Rotar página** que detecta en qué página está el usuario.
  - Permite elegir hacia qué lado girar la hoja (90° a la izquierda, 90° a la derecha o 180°).
  - Muestra una **vista previa del antes y después** antes de guardar.
  - Si varios registros comparten el mismo PDF físico, rota la página para todos ellos al mismo tiempo y muestra el código identificador (hash) anterior y el nuevo.
- **Botones especiales de Administrador**:
  - **Siguiente**: Pasa inmediatamente al siguiente PDF completo sin necesidad de pedir autorización.
  - **Mismo Hash**: Busca directamente un PDF que tenga varios sellos o registros asociados para revisarlo.
  - **Modo Oscuro, Actualizar y Salir**: Cambia el color de la pantalla, recarga la página sin perder el avance o cierra la sesión.
- **Barra de sellos del PDF**:
  - Cuando un PDF tiene varios sellos por capturar, muestra un botón por cada uno. Si son más de 20, muestra una barra de desplazamiento (scroll) para no tapar la pantalla.
  - Conforme se van capturando, se marcan con una **palomita verde (✓)** sin desaparecer, permitiendo volver a seleccionarlos si se desea corregir alguno antes de terminar el PDF.
  - Cuenta con el botón **Agregar Sello** para registrar un sello adicional que venga dentro del mismo PDF, y un botón **×** en cada sello para marcarlo para eliminar.
- **Captura de los 9 datos del sello**:
  - Campos para capturar: **1. Delegación**, **2. Sección**, **3. Libro**, **4. Tomo**, **5. Volumen**, **6. Fraccionamiento**, **7. Año**, **8. Inscripción** y **9. Bis**.
  - Incluye listas desplegables de apoyo en Delegación, Tomo y Fraccionamiento.
  - Al llegar al botón **Renombrar** y presionar la tecla `Tab`, el cursor regresa automáticamente al primer campo para capturar más rápido con el teclado.
- **Botones de acción**:
  - **Renombrar**: Valida el nombre en primera captura si ya estaba bien escrito, o pide una segunda captura de confirmación cuando el nombre cambia.
  - **Mover a Libros**: Marca el documento cuando corresponde al área de Libros.
  - **Inconsistencia**: Permite reportar un documento con problemas (ilegible, incompleto, dañado, etc.) eligiendo el motivo del catálogo.
  - **Limpiar**: Borra lo escrito en las casillas para volver a empezar.

---

## 2. Sección: Tiempo Real

### 2.1. Sesiones Activas
Permite ver quién está conectado trabajando en ese momento:
- Muestra qué usuario tiene abierto qué archivo PDF, de qué delegación es, en qué computadora está y desde qué hora lo tomó.
- Permite filtrar por tipo de documento, estado, delegación o usuario.
- **Liberar sesión**: Si un capturista dejó una computadora bloqueada o se retiró sin cerrar sesión, el Administrador puede liberar ese archivo para que no se quede atorado.

### 2.2. Autorizaciones
Es la bandeja donde llegan al instante los permisos que solicitan los capturistas:
- Recibe solicitudes cuando un capturista necesita **cambiar de delegación**, **posponer un PDF para el día siguiente** o **eliminar un registro duplicado**.
- Permite filtrar solicitudes pendientes, autorizadas o rechazadas.
- Cuenta con los botones **Autorizar** y **Rechazar** para responderle al capturista en tiempo real y desbloquear su pantalla.

### 2.3. Explorador PDF
Es un buscador general de documentos:
- Permite buscar cualquier PDF por nombre, lote, delegación o estado (trabajados, en captura o pendientes).
- Muestra quién lo trabajó, qué nombre tenía, qué nombre nuevo se le puso, cuántas páginas tiene y su ubicación.

### 2.4. Supervisión

1. **Gestión de Muestreo**:
   - Muestra los turnos ya trabajados por los capturistas que están listos para revisión de calidad.
   - Permite elegir la regla de revisión (**96% de Confianza**, **30% de Muestra** o **50% de Muestra**) y presionar **Generar Muestreo**.
   - Muestra el avance de cada muestreo, cuántos errores se han detectado, si el lote fue **Aprobado** o **Rechazado**, el botón **Detalle** para ver cada archivo revisado y la opción de eliminar un muestreo para volver a generarlo.
2. **Inconsistencias**:
   - Muestra la lista de todos los PDFs que los capturistas reportaron con algún problema.
   - Permite filtrar por motivo o estado, y cambiar el estatus de cada caso (**Pendiente**, **En Revisión**, **Reescaneo Solicitado** o **Resuelta**).
3. **Archivos por revisar**:
   - Muestra los documentos donde el nombre capturado ya existía previamente o donde se detectó alguna diferencia que requiere revisión.
   - Permite decidir qué hacer en cada caso: **Conservar el archivo nuevo**, **Conservar el archivo existente** o **Conservar ambos**.
4. **Aprobación de Renombres**:
   - Muestra el resumen de documentos ya validados y listos por delegación.
   - Con el botón **Aprobar y Enviar**, autoriza que los cambios de nombre se apliquen de forma masiva en el servidor central y permite consultar el progreso de cada envío.

---

## 3. Sección: Analíticas & Bitácora

### 3.1. Indicadores KPI
Muestra gráficas y estadísticas generales de producción:
- Permite filtrar por rango de fechas y tipo de sello.
- Muestra gráficas de documentos trabajados por día, páginas por día, por turno y por delegación.
- Permite descargar **3 reportes en Excel**: **Excel Detallado**, **Excel por Delegaciones** y **Excel por Día**.

### 3.2. Productividad
Muestra el rendimiento individual de cada trabajador:
- Permite filtrar por fechas y tipo de sello.
- Muestra tarjetas de producción por turno y una tabla completa con cuántos documentos validó, renombró o procesó cada usuario, junto con el total de páginas.
- Permite descargar **3 reportes en Excel**: **Excel Detalle**, **Excel Resumen** y **Excel General**.

### 3.3. Bitácoras
Es el historial detallado día por día y usuario por usuario de todos los documentos trabajados:
- Permite buscar por fecha, tipo de sello, usuario o nombre de archivo, y descargar el listado en **Excel**.
- Al abrir el listado de un usuario, permite:
  - **Ver el PDF**: Abrir el documento en pantalla para revisarlo.
  - **Editar el renombre**: Abrir una ventana con el PDF a la izquierda y las casillas del nombre a la derecha para corregir cualquier dato mal capturado.
  - **Regresar PDF a su estado original**: Deshacer la captura de un documento individual o seleccionar varios documentos al mismo tiempo para regresarlos en grupo.

---

## 4. Sección: Administración

### 4.1. Control de Acceso
- **Usuarios**: Dar de alta nuevos usuarios, editar sus datos, cambiar su contraseña, asignarles turno y rol, o desactivar/eliminar cuentas.
- **Roles**: Consultar y administrar los perfiles del sistema (`superadmin`, `administrador`, `Supervisor - IREC`, `Supervisor - CIS`, `Calidad`, `Auditor`, `Captura`) y sus permisos.
- **Permisos**: Crear, editar o eliminar permisos del sistema.

### 4.2. Turnos
- Crear, editar o eliminar turnos de trabajo (Matutino, Vespertino, Nocturno, Mixto) definiendo su hora de entrada y hora de salida.
- Asignar un turno a varios usuarios al mismo tiempo.

### 4.3. Asignación de Captura
- Indicar qué tipo de documento, delegación o tipo de sello trabajará cada capturista para que su pantalla se configure sola al entrar.

### 4.4. Equipos y Números de PC
- Ver la lista de computadoras y laptops entregadas.
- Asignar el **Número de PC** (`1`, `2`, `3`...) a cada equipo de forma manual o automática con un solo botón.
- Asignar qué usuarios trabajan en cada computadora (incluyendo rotación por turnos) y descargar el inventario en **Excel**.

### 4.5. Catálogos
- **Rutas PDF**: Consultar las carpetas configuradas para los documentos.
- **Delegaciones**: Agregar, editar o eliminar delegaciones y sus claves numéricas (`01`, `02`, etc.).
- **Municipios y Localidades**: Agregar, editar o eliminar municipios y sus localidades.
- **Catálogo Inconsistencias**: Agregar, editar o desactivar los motivos de rechazo (`R01` a `R09`) y sus indicaciones de corrección.
