# Manual de Funciones del Rol: Calidad (`Calidad`)

Este documento explica de manera sencilla y clara todo lo que puede hacer el usuario con rol de **Calidad** dentro del sistema.

---

## Resumen General

El usuario de **Calidad** tiene acceso únicamente a **3 funciones específicas**:
1. **Gestión de Muestreo**: Generar los muestreos de calidad sobre los turnos ya trabajados por los capturistas y consultar sus resultados.
2. **Estación en Modo Muestreo**: Revisar y recapturar los documentos seleccionados en la muestra para verificar que los capturistas los hayan nombrado bien.
3. **Inconsistencias**: Ver y dar seguimiento a los documentos reportados con inconsistencias.

---

## 1. Gestión de Muestreo (Generar y Supervisar Muestreos)

Al iniciar sesión, el usuario de Calidad entra a la pantalla de **Gestión de Muestreo**, la cual se divide en dos partes:

### A) Muestreos Por Hacer
- Muestra la lista de los días laborales y turnos que ya fueron trabajados por los capturistas y que aún no han pasado por control de calidad.
- Indica cuántos PDFs en total se capturaron en ese turno y qué capturistas participaron.
- **Elegir la Regla de Muestreo**:
  - **Estándar: 96% de Confianza (5% de margen de error)**
  - **Muestreo del 30% (20% de margen de error)**
  - **Muestreo del 50% (10% de margen de error)**
- Al seleccionar la regla, el sistema calcula automáticamente **cuántos archivos se van a revisar (Muestra)** y **cuántos errores como máximo se permiten**.
- **Botón `Generar Muestreo`**: Toma al azar esa cantidad de archivos del turno y crea el lote de revisión para empezar a trabajarlo.

### B) Muestreos Generados (En Proceso y Terminados)
- Muestra todos los muestreos que ya se crearon, su barra de avance (`archivos revisados / total de la muestra`) y cuántos errores se han encontrado.
- Indica el dictamen automático del lote:
  - **EN PROCESO**: Todavía faltan archivos de la muestra por revisar.
  - **APROBADO**: Se terminó de revisar la muestra y los errores no rebasaron el límite permitido.
  - **RECHAZADO**: Los errores detectados superaron el máximo permitido para ese turno.
- **Botón `Detalle`**: Permite abrir una ventana para ver la lista de archivos revisados en ese muestreo, comparando el nombre que puso el Capturista contra el nombre que puso Calidad.
- **Botón `Ir a Estación en Modo Muestreo`**: Abre directamente la pantalla para empezar a evaluar los PDFs de la muestra.

---

## 2. Trabajar en el Módulo de Muestreo (Estación en Modo Muestreo)

Cuando el usuario de Calidad entra a la estación de trabajo, aparece una etiqueta morada que dice **`MODO MUESTREO (CALIDAD)`**:
- El sistema le presenta uno por uno los PDFs que salieron sorteados en el muestreo activo.
- **Cómo se evalúa cada PDF**:
  - El usuario de Calidad ve el documento PDF (pudiendo usar los filtros visuales de brillo/contraste o rotar la página si viene volteada) y captura los 9 datos del sello:
    - **Si el nombre que captura Calidad coincide con el que había puesto el Capturista**, el archivo se califica automáticamente como **Correcto (Validado)**.
    - **Si el nombre que captura Calidad es diferente al que había puesto el Capturista**, el sistema cuenta ese archivo como un **Error detectado en el muestreo** y además lo envía automáticamente al apartado de **Archivos por revisar** para que se corrija el nombre definitivo.
- En la barra superior de la estación puede ver en todo momento cuántos archivos lleva revisados de la muestra y cuántos errores se han detectado en ese lote.

---

## 3. Ver Inconsistencias

El usuario de Calidad también puede entrar a la opción **Inconsistencias** del menú para:
- Ver todos los documentos PDF que fueron reportados con algún problema del catálogo (`R01` a `R09`, como hojas ilegibles, incompletas o dañadas).
- Filtrar los casos por tipo de motivo o por estado (**Pendiente**, **En Revisión**, **Reescaneo Solicitado** o **Resuelta**) y actualizar su estado de revisión.
