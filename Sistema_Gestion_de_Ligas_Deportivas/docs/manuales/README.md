# Manuales de usuario por rol (HU-076, RNF-40)

Un manual corto por cada rol del sistema, para que cada integrante de la Liga use el SGLD sin depender del equipo de desarrollo. Empieza siempre por **00 · Primeros pasos**.

| # | Manual | Para quién |
|---|---|---|
| 00 | [Primeros pasos](00-primeros-pasos.md) | Todas las cuentas: entrar, contraseña, segundo factor y menú |
| 01 | [Administrador General](01-administrador-general.md) | Cuentas, roles y validación de resultados |
| 02 | [Presidente](02-presidente.md) | Temporadas, reglas, acuerdos y segunda instancia |
| 03 | [Secretario](03-secretario.md) | Asambleas, comunicados, padrón, documentación de jugadores y difusión |
| 04 | [Tesorero](04-tesorero.md) | Cuotas, pagos, adeudos y reportes |
| 05 | [Comisión de la Rama Infantil](05-comision-rama-infantil.md) | Consulta de la rama infantil y avisos de edad |
| 06 | [Programador de Partidos](06-programador-de-partidos.md) | Rol de juegos, canchas, horarios y publicación |
| 07 | [Capturista](07-capturista.md) | Cédulas en papel |
| 08 | [Árbitro en Campo](08-arbitro-en-campo.md) | Cédula desde el celular (con el [instructivo](../arbitros/instructivo-cedula.md)) |
| 09 | [Comisión Arbitral](09-comision-arbitral.md) | Colegio arbitral y asignaciones |
| 10 | [Tribunal de Penas](10-tribunal-de-penas.md) | Expedientes, sanciones, boletín e inconformidades |
| 11 | [Presidente del Club](11-presidente-del-club.md) | «Mi club» |
| 12 | [Delegado del Club](12-delegado-del-club.md) | Jugadores, transferencias e inconformidades |
| 13 | [Jugador](13-jugador.md) | Vincular la cuenta y «Mi club» |
| 14 | [Público y aficionados](14-publico-y-aficionados.md) | Portal público sin cuenta |

## Redacción y revisión (criterios de aceptación de HU-076)

- **CA1, quién redacta:** los redactó el Product Owner (Medina), que no usa a diario ninguno de estos módulos: los usan los integrantes de la Liga.
- **CA2, quién revisa:** cada manual lo revisa un integrante del equipo que **no participó en su redacción**. Lee el manual sin ayuda, sigue los pasos en el sistema y confirma que se entiende (RNF-40). Si algo no se entiende, lo marca para corregirlo.

| Revisor | Manuales |
|---|---|
| Daniel | 00, 01, 02, 03 y 14 |
| Rafa | 04, 05, 07, 08 y 09 |
| Gael | 06, 10, 11, 12 y 13 |

La confirmación de cada revisor queda en el PR de HU-076.

## Cómo mantenerlos
- **Pantallas cambiadas:** cuando una HU cambie una pantalla o un botón, actualiza el manual del rol en el mismo PR.
- **Nombres de botones:** escríbelos tal como aparecen en pantalla, en **negritas**.
- **Extensión:** un manual cabe en dos o tres pantallas del celular. Si crece, es señal de que la pantalla necesita mejorar.
