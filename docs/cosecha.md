# Manifiesto de Cosecha

Registro de conocimiento pendiente de sincronizar al repo de conocimiento.

## Pendiente de cosechar

<!-- Entradas ligadas a features: F-XXX -->

<!-- Sin pendientes: F-003, F-006 y F-008 se cosecharon el 2026-10-07 (agave-sync, segunda pasada). -->

### F-009 — Catalogo de variables por proyecto y control de usos

- `docs/pending/F009-decisiones.md` (2026-10-08) — formato `variables/`, validacion solo estructural, paquete unico, metodos, excepcion, `symfony/yaml`
- `docs/pending/F009-edge-cases.md` (2026-10-08) — fechas YAML, orden de bloques, servidor sin F-009, `validate` 200 invalido, `?event=`
- `docs/pending/F009-cierre.md` (2026-10-08) — marcador de cierre del componente SDK (absorbe el progreso)

### F-011 — Sincronizacion de datos desde el proyecto (pull, carga inicial y resincronizacion)

- `docs/pending/F011-decisiones.md` (2026-10-08) — registro de la ruta, firma y anti-replay, cursor, orden, zona horaria, filtro por catalogo, historia, limite de respuesta, `identify(updatedAt)`, v2.4.0
- `docs/pending/F011-edge-cases.md` (2026-10-08) — route:cache, rotacion con corrida fallida, empates, cache del catalogo, store `array`
- `docs/pending/F011-cierre.md` (2026-10-08) — marcador de cierre del componente SDK (absorbe el progreso)

### F-010 — Eventos garantizados, identificadores de contacto y workflows con caducidad

- `docs/pending/F010-decisiones.md` (2026-10-08) — contrato del servidor sobre el analisis (heartbeat POST, acuse por tipo, consulta por segmentos), clasificacion de respuestas, outbox (insertOrIgnore, llave de identify, UPDATE condicionado, send_before obligatorio), alertas agrupadas, adjuntos por URL, `Identity::external`, v2.5.0
- `docs/pending/F010-edge-cases.md` (2026-10-08) — APP_KEY rotada, conexion equivocada, servidor sin F-010, fila en vuelo, worker muerto, `link` antes del contacto, `fromDisk` local
- `docs/pending/F010-cierre.md` (2026-10-08) — marcador de cierre del componente SDK (absorbe el progreso)

## Hallazgos sin feature

<!-- Entradas creadas por /agave-capturar (sin F-XXX asociado) -->

### SM-PAT-2026-004 — Patching del SDK (prerelease)

- `docs/pending/patching-2026-11-29-sdk-prerelease.md` (2026-11-29) — scan completo composer: sin cambios aplicables (directas al dia, audit limpio en L12/PHP 8.2 y L13/PHP 8.4), phpunit/paratest bloqueadas por Pest, PHP 8.2 y Laravel 12 Naranja documentados para Jose, Dependabot no consultado

### SM-SEC-2026-002 — Security-fix del SDK (prerelease)

- `docs/pending/security-fix-2026-11-29-sdk-prerelease.md` (2026-11-29) — remediacion del audit 2026-11-29: SEC-001 job de cola cifrado (`ShouldBeEncrypted`, APP_KEY consistente), SEC-003 `alerts.mailer` y avisos de caida fuera del mailer `smartmailto`, SEC-004 advertencia por http; SEC-006/008-011 documentados; SEC-002/005 diferidos (contrato v2), SEC-006 default para Jose, SEC-007 rebota a patching; suite 206/206

## Historial de cosechas

| Fecha | Commit | Tema | Origen | Procesado por |
|-------|--------|------|--------|---------------|
| 2026-10-07 | 0e933f6 | F-003 cierre del SDK + decisiones S1-S11 → ADR-008; revision de la definicion (Laravel 12-13) → F-003 Terminada | F-003 | agave-sync |
| 2026-10-07 | 0e933f6 | F-006 cierre del SDK → F-006 Terminada | F-006 | agave-sync |
| 2026-10-07 | 0e933f6 | F-008 cierre del SDK (PR #3 + follow-up B3) + decisiones + edge-cases → ADR-010/ADR-011 → F-008 Terminada | F-008 | agave-sync |
