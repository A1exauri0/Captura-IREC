# Manual de Funciones del Rol: Capturista (`Captura`)

Este documento explica de manera sencilla y paso a paso todo lo que puede hacer el **Capturista** dentro del sistema.

---

## Resumen General

- **Acceso único**: El Capturista únicamente tiene acceso a la **Estación de Captura**. No puede entrar ni ver ningún menú administrativo, reportes ni configuraciones.
- **Horario de trabajo**: Solo puede capturar dentro del horario de su turno asignado (por ejemplo, Matutino, Vespertino o Nocturno).
  - Diez minutos antes de que termine su turno, el sistema le muestra un aviso en pantalla con cuenta regresiva.
  - Si su turno termina mientras está capturando un último PDF, el sistema le permite guardar ese último documento y después bloquea la estación.

---

## ¿Qué puede hacer en la Estación de Captura?

### 1. Visualizar y mejorar la imagen del PDF
En la barra superior del visor, el capturista puede:
- **Aplicar filtros visuales** para leer mejor sellos claros o borrosos:
  - **Normal**: Vista original del documento.
  - **Dark Reader**: Fondo oscuro suave para descansar la vista.
  - **Alto Contraste** y **Tinta Tenue**: Resaltan letras y sellos con poca tinta.
  - **B&N Nítido** y **Negativo**: Convierten o invierten los colores del documento.
- **Ajustar manualmente** las barras de **Contraste**, **Brillo** y **Sepia**.
- **Cambiar de página**: Si el PDF tiene varias hojas, puede avanzar o retroceder de página con las flechas `◄` y `►` o escribiendo el número de página.

### 2. Rotar páginas que vengan chuecas o de cabeza
Cuando una hoja del PDF viene volteada:
- Presiona el botón **Rotar página**.
- Se abre una ventana que **detecta automáticamente en qué página está** y le permite elegir hacia qué lado quiere girarla:
  - **90° a la Izquierda**
  - **90° a la Derecha**
  - **180° (de cabeza)**
- Antes de aplicar el cambio, ve en pantalla una **vista previa del antes y después** para estar seguro de cómo quedará la página.
- Al confirmar, la página se gira físicamente para ese PDF (y para todos los registros que compartan ese mismo documento) y muestra en pantalla el código identificador (hash) anterior y el nuevo.

### 3. Trabajar PDFs con varios sellos (Mismo Hash) y Agregar Sellos
- **Varios sellos en un mismo PDF**:
  - Cuando un mismo PDF contiene varios registros por capturar, aparecen botones numerados arriba de las casillas de captura (si son más de 20, aparece una barra para desplazarse hacia abajo sin tapar la pantalla).
  - El sistema marca automáticamente en qué campo se diferencian y precarga los datos para agilizar la captura.
  - Cada vez que termina de capturar uno de los sellos, ese botón se marca con una **palomita verde (✓)** pero no desaparece, por si necesita volver a darle clic para corregir algo.
  - Cuando **todos** los sellos del grupo ya tienen su palomita verde (`✓`), el sistema pasa automáticamente al siguiente PDF.
- **Botón `Agregar Sello`**:
  - Si el capturista ve que dentro del PDF físico hay un sello adicional que no venía en la lista, puede presionar **Agregar Sello** para capturar su nombre en doble captura.
- **Eliminar un registro repetido (`×`)**:
  - Cada botón del grupo tiene una **`×`**. Si un registro está duplicado por error, el capturista puede presionar la `×`; el sistema enviará una solicitud de autorización al Supervisor y, una vez autorizada, lo marcará como eliminado.

### 4. Capturar los 9 datos del Sello
En la parte inferior se encuentran las 9 casillas que forman el nombre del sello:
1. **Del. (Delegación)**: Viene llena automáticamente según la delegación del archivo. El capturista puede abrir la lista desplegable para consultar el catálogo de delegaciones sin pedir permiso; si necesita cambiar a una delegación diferente, el sistema solicita autorización al Supervisor.
2. **Secc. (Sección)**: Número de sección.
3. **Libro**: Número de libro (la casilla se ensancha sola si el número es largo, y si el nombre original solo varía por un cero a la izquierda como `01` vs `001`, el sistema lo toma como válido automáticamente).
4. **Tomo**: Permite escribir o elegir del catálogo desplegable de tomos (con la tecla `F2` o la flecha `▾`).
5. **Vol. (Volumen)**: Número de volumen.
6. **Fracc. (Fraccionamiento)**: Permite escribir o buscar dentro del catálogo desplegable de fraccionamientos y colonias.
7. **Año**: Año del registro (4 dígitos).
8. **Inscr. (Inscripción)**: Número de inscripción.
9. **Bis**: Número o clave Bis.

> **Navegación rápida con teclado**: El capturista puede moverse entre las 9 casillas con la tecla `Tab`. Al llegar al botón **Renombrar** y presionar `Tab` otra vez, el cursor regresa automáticamente a la primera casilla para no tener que usar el ratón.

### 5. Guardar, Validar o Reportar el Documento
A la derecha de las 9 casillas tiene 4 botones principales:
1. **Renombrar**:
   - **Si en la primera captura escribe exactamente el mismo nombre que ya tenía el archivo**, el sistema lo guarda como **Validado** de inmediato sin pedir segunda captura.
   - **Si el nombre es diferente al original**, el sistema limpia las casillas y pide una **Segunda captura** para confirmar:
     - Si la segunda captura coincide con la primera, se guarda como **Renombrado**.
     - Si la segunda captura coincide con el nombre original del archivo, se guarda como **Validado**.
     - Si las capturas no coinciden entre sí, muestra un aviso para volver a intentarlo con cuidado.
2. **Mover a Libros**:
   - Si el documento corresponde a un Libro y no a un sello individual, pide confirmación y lo marca para el área de Libros.
3. **Inconsistencia**:
   - Abre una ventana para reportar que el PDF no se puede trabajar (por ejemplo: hojas en blanco, documento ilegible, archivo dañado o incompleto), eligiendo el motivo del catálogo y agregando una nota opcional.
4. **Limpiar**:
   - Vacía las casillas para corregir lo escrito antes de enviar.

### 6. Botones de Utilidad (Arriba a la derecha de los controles)
- **Siguiente**: Si el capturista no puede trabajar el PDF actual en ese momento, al presionar **Siguiente** solicita autorización a su Supervisor para posponer el PDF completo (se vuelve a liberar para ese mismo capturista al día siguiente en su turno) y pasa al siguiente PDF disponible.
- **Oscuro**: Cambia la pantalla entre modo claro y modo oscuro.
- **Actualizar**: Recarga la página completa volviendo a colocar al capturista exactamente en el PDF y sello pendiente en el que iba.
- **Salir**: Muestra el resumen motivacional de cuántos archivos trabajó en el día, libera su sesión y cierra su cuenta.
