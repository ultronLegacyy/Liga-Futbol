# Instructivo rápido: Programación semanal de una jornada

Guía de una página para armar, ajustar, validar y publicar la programación de una jornada completa (grupo de 10 equipos) en el sistema SGLD. Meta operativa: completar el proceso en **15 minutos o menos** (HU-035 / RNF-17).

## 1. Ingresar al grupo
1. Inicia sesión con tu usuario de **Programador de Partidos**.
2. En el menú lateral abre **Temporadas**.
3. Haz clic en **Ver** en la temporada activa -> **Categorías y grupos** -> **Ver** en la categoría -> **Jornadas y partidos** del grupo correspondiente (por ejemplo, `Grupo Prueba 10 Equipos`).

## 2. Generar el rol y auto-asignar canchas y horarios
1. Haz clic en **Generar rol automático**.
2. Captura los parámetros del formulario:
   - **Fecha de Inicio del Torneo**: fecha en que inicia la Jornada 1 (dentro del rango de la temporada).
   - **Intervalo entre Jornadas (días)**: `7` (una semana entre jornadas).
   - **Duración por Jornada (días)**: `2` (por defecto, fin de semana sábado a domingo).
   - **Formato de Competencia**: `1 Vuelta (Solo ida)` o `2 Vueltas (Ida y vuelta / Revanchas)`.
   - Verifica que esté marcada la casilla **Asignar automáticamente cancha, fecha y hora a los enfrentamientos generados** (viene marcada por defecto).
   - En **Franjas horarias candidatas (HH:MM separadas por coma)** deja o ajusta los horarios (`09:00, 11:00, 13:00, 15:00`) y, si aplica, marca las **Canchas operativas permitidas (opcional)**.
3. Haz clic en **Calcular y Previsualizar Rol**.
4. Revisa los enfrentamientos generados (con 10 equipos habrá **5 partidos por jornada** y **0 descansos**).
5. Haz clic en **Confirmar y Programar Rol**. El sistema guardará todas las jornadas en `borrador` con cancha, fecha y hora ya asignadas.

## 3. Ajuste manual rápido (si un club pide cambio)
1. Abre la **Jornada 1** recién creada (`Ver`).
2. Si deseas cambiar un solo partido manualmente, usa **Editar** en la tabla **Partidos programados**.
3. Si necesitas intercambiar horarios/canchas entre dos partidos en borrador sin rehacer todo el rol, baja a la sección **Ajuste manual del borrador entre partidos (HU-034 / RF-07.4)**:
   - En **Tipo de ajuste**, elige **Intercambiar cancha / fecha / hora entre partidos**.
   - Selecciona **Partido origen** y **Partido destino**.
   - Escribe el **Motivo del ajuste manual (Obligatorio, mínimo 10 caracteres)** y pulsa **Aplicar ajuste manual al borrador**.
4. Si aplica, puedes asignar árbitros desde **Árbitros** o editar cada partido.

## 4. Verificar conflictos y publicar
1. Verifica que no existan alertas rojas de conflicto bloqueante en la cabecera de la Jornada 1.
2. Haz clic en **Enviar a Revisión**.
3. Una vez que el **Administrador General** o responsable autorizado pulse **Aprobar Programación**, haz clic en **Publicar Programación** para que la jornada quede visible en el portal público (`/programacion`).

## Referencia rápida de estados de la jornada
| Estado en pantalla | Significado | Qué puedes hacer |
| :--- | :--- | :--- |
| `Borrador` | En armado interno | Editar partidos, aplicar ajustes manuales, asignar árbitros y pulsar **Enviar a Revisión** |
| `En Revisión` | Lista para visto bueno | Esperar a que la administración pulse **Aprobar Programación** |
| `Aprobada` | Aprobada oficialmente | Pulsar **Publicar Programación** |
| `Publicada Oficial` | Visible en el portal público | Consultar programación o usar **Reprogramar** en casos excepcionales |
