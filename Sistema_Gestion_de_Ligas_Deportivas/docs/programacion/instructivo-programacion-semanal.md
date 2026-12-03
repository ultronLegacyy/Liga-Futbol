# Instructivo rápido: Programación semanal de una jornada

Guía de una página para armar, ajustar, validar y publicar la programación de una jornada completa (grupo de 10 equipos) en el sistema SGLD. Meta operativa: completar el proceso en **15 minutos o menos** (HU-035 / RNF-17).

## 1. Ingresar al grupo
1. Inicia sesión con tu usuario de **Programador de Partidos**.
2. En el menú lateral abre **Temporadas**.
3. Entra a la temporada activa y abre **Categorías** -> selecciona la categoría y haz clic en **Jornadas y partidos** del grupo correspondiente (por ejemplo, `Grupo Prueba 10 Equipos`).

## 2. Generar el rol y auto-asignar canchas y horarios
1. Haz clic en **Generar rol**.
2. Captura los parámetros de la programación:
   - **Fecha de inicio**: fecha de la Jornada 1 (dentro del rango de la temporada).
   - **Intervalo de días**: `7` (una semana entre jornadas).
   - **Duración de cada jornada**: `1` (fin de semana, sábado y domingo) o `0` (un solo día).
   - **Vueltas**: `1` (solo ida) o `2` (ida y vuelta).
   - Marca la casilla **Auto-asignar canchas y horarios**.
   - Selecciona las **canchas disponibles** y los **horarios** (ej. `09:00`, `11:00`, `13:00`, `15:00`).
3. Haz clic en **Calcular y Previsualizar Rol**.
4. Revisa la tabla de enfrentamientos (con 10 equipos habrá **5 partidos por jornada** y **0 equipos en descanso**).
5. Haz clic en **Confirmar y Programar Rol**. El sistema guardará las jornadas en borrador con fechas, horas y canchas ya asignadas.

## 3. Ajuste manual rápido (si un club pide cambio)
1. Abre la **Jornada 1** recién creada.
2. Si necesitas corregir fecha, hora o cancha de un partido específico, usa **Editar** / **Programar Partido**.
3. Si necesitas intercambiar horarios entre dos partidos en borrador sin rehacer todo el rol, usa la sección **Ajuste manual en borrador**, elige **Intercambiar horarios**, selecciona el partido origen y destino, escribe el **motivo** (mínimo 10 caracteres) y guarda.
4. Si aplica, asigna la terna desde **Árbitros** -> **Asignar árbitro**.

## 4. Verificar conflictos y publicar
1. Revisa el panel de conflictos de la Jornada 1; debe aparecer sin choques de cancha, horario ni equipo.
2. Haz clic en **Enviar a Revisión**.
3. Una vez que el **Administrador General** o responsable autorizado haga clic en **Aprobar Programación**, haz clic en **Publicar Programación** para que la jornada aparezca en el portal público (`/programacion`).

## Referencia rápida de estados de la jornada
| Estado | Significado | Qué puedes hacer |
| :--- | :--- | :--- |
| `borrador` | En armado interno | Editar partidos, intercambiar horarios/equipos, asignar árbitros y enviar a revisión |
| `en_revision` | Lista para visto bueno | Esperar aprobación de la administración |
| `aprobada` | Aprobada oficialmente | Hacer clic en **Publicar Programación** |
| `publicada` | Visible en el portal público | Consultar o reprogramar partidos puntuales |
