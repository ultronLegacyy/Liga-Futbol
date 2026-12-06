# Prueba de usabilidad: Programación semanal en grupo de 10 equipos (HU-035 / RNF-17)

Guion para validar en vivo que un **Programador de Partidos** sin entrenamiento previo arma, ajusta y publica la jornada de un grupo de **10 equipos** en **≤ 15 minutos** (**CA1 de HU-035 / RNF-17**), frente a las horas que tomaba el proceso manual anterior.

## 1. Preparación del entorno antes de empezar

1. En un **entorno exclusivo de pruebas** (⚠️ advertencia: `migrate:fresh --seed` borra toda la base de datos actual), restaura la base de pruebas y carga los datos de usabilidad de programación:
   ```bash
   php artisan migrate:fresh --seed
   php artisan db:seed --class=PruebaUsabilidadProgramacionSeeder
   ```
   > `PruebaUsabilidadProgramacionSeeder` es idempotente y crea la temporada activa `Temporada Prueba Usabilidad Programación 2026`, la categoría `Primera Fuerza Usabilidad`, el grupo `Grupo Prueba 10 Equipos` con **10 equipos activos** y **3 canchas disponibles** con capacidad de 4 partidos consecutivos. (Por seguridad, está bloqueado en entorno `production`).
2. Abre la aplicación en el navegador (por ejemplo `http://127.0.0.1:8000/login`).
3. Entrega al participante **solo** el instructivo de una página: `docs/programacion/instructivo-programacion-semanal.md` (sin explicaciones verbales previas).
4. Ten listas las dos cuentas sembradas de la prueba (quien conduce la sesión entrega la contraseña en persona al participante, sin dejarla escrita en este guion):
   - **Programador de Partidos:** `programador@ligafutbol.com`
   - **Administrador General** (para ejecutar el paso de aprobación cuando la jornada quede en revisión): `admin@ligafutbol.com`

## 2. Reglas de la sesión

- Mide el tiempo con cronómetro desde el instante en que el participante abre **Grupo Prueba 10 Equipos -> Jornadas y partidos** hasta que la **Jornada 1** queda en estado **`Publicada Oficial`** (visible en el portal público `/programacion`).
  - *Nota operativa:* Dado que la aprobación formal requiere una cuenta separada (`Administrador General`), se registra el tiempo neto del programador (pausando únicamente durante el clic de aprobación del observador/admin, o sumando el ciclo completo si el evaluador aprueba al instante).
- **No des pistas ni señales verbales** mientras trabaja. Si el participante se atora más de **2 minutos** en un mismo paso, apóyalo brevemente y registra esa ayuda en la columna de observaciones.

## 3. Tareas que debe ejecutar el participante

| Paso | Actividad solicitada | Resultado esperado en pantalla |
| :--- | :--- | :--- |
| 1 | Ingresar con `programador@ligafutbol.com` e ir a **Temporadas** -> **Ver** en `Temporada Prueba Usabilidad Programación 2026` -> **Categorías y grupos** -> **Ver** en `Primera Fuerza Usabilidad` -> **Jornadas y partidos** en `Grupo Prueba 10 Equipos`. | Visualiza `Equipos en el grupo: 10`, etiqueta `Número par` y 0 jornadas programadas. |
| 2 | Entrar a **Generar rol automático**, verificar **Fecha de Inicio del Torneo** dentro de la temporada, **Intervalo entre Jornadas (días)** `7`, **Duración por Jornada (días)** `2`, **Formato de Competencia** `1 Vuelta (Solo ida)`, casilla **Asignar automáticamente cancha, fecha y hora a los enfrentamientos generados** marcada, franjas `09:00, 11:00, 13:00, 15:00` y seleccionar las 3 canchas (`Campo Usabilidad Norte`, `Centro`, `Sur`); pulsar **Calcular y Previsualizar Rol**. | Previsualización de 9 jornadas de 5 partidos cada una (0 descansos) con cancha y horario preasignados. |
| 3 | Pulsar **Confirmar y Programar Rol**. | Mensaje de éxito con 9 jornadas y 45 partidos creados; la Jornada 1 muestra 5 partidos asignados sin conflictos bloqueantes. |
| 4 | Simular una petición de último minuto: entrar a **Ver** en la **Jornada 1** y, en **Ajuste manual del borrador entre partidos (HU-034 / RF-07.4)**, elegir **Intercambiar cancha / fecha / hora entre partidos** entre dos partidos con motivo válido (`Cambio solicitado por logística regional del club.`) y pulsar **Aplicar ajuste manual al borrador**. | Se guarda el intercambio con registro en **Historial de ajustes manuales del borrador (HU-034)** y sin conflictos. |
| 5 | Verificar que no existan alertas de conflicto bloqueante y pulsar **Enviar a Revisión**. | Insignia de Jornada 1 cambia a `En Revisión`. |
| 6 | (Observador con `admin@ligafutbol.com`) Pulsar **Aprobar Programación** -> (Participante) Pulsar **Publicar Programación** y verificar en `/programacion`. | Insignia cambia a `Publicada Oficial` y los 5 partidos de la Jornada 1 son visibles en `/programacion`. |

## 4. Formato de registro y criterio de aprobación

- **Criterio de aceptación (`CA1`):** Tiempo **≤ 15:00 minutos** sin conflictos bloqueantes y con la Jornada 1 publicada en `/programacion`.
- **Recomendación para cierre en Jira:** ejecutar con **3 a 5 participantes** (programadores o personal administrativo de liga sin capacitación previa).

| # | Participante | Perfil / experiencia | Tiempo total (mm:ss) | ¿Completó en ≤ 15 min? | Ayudas requeridas (>2 min) | Observaciones de UI / fricción |
| :---: | :--- | :--- | :---: | :---: | :---: | :--- |
| 1 | | | | | | |
| 2 | | | | | | |
| 3 | | | | | | |
| 4 | | | | | | |
| 5 | | | | | | |

## 5. Verificación automatizada de respaldo

El flujo completo de este guion (siembra idempotente de 10 equipos, previsualización, confirmación con auto-asignación sin conflictos, ajuste manual HU-034, envío a revisión, aprobación, publicación y visibilidad en el portal público) está cubierto y cronometrado también de forma automatizada en:

- `tests/Feature/ProgramacionUsabilidadTest.php`
