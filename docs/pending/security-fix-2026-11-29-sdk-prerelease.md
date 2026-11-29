---
feature: none
tipo: captura-libre
subtipo: security-fix
titulo: Security-fix 2026-11 — sdk-prerelease
fecha: 2026-11-29
componente: smartmailto-lara-pkg (agavesoft/smartmailto)
branch: security/2026-11-29-SM-2026-002-sdk-prerelease
autor: seoane81@gmail.com
origen: agave-security-fix
issue-id: SM-SEC-2026-002
issue-numero: ''
issue-creado: false                  # lo crea el PE (gh issue create bloqueado en headless); resumen ejecutivo abajo
audit-reporte: docs/security/SECURITY_AUDIT_2026_11_29.md
audit-version-skill: 0.6.0
audit-id-set: [SEC-001, SEC-003, SEC-004, SEC-006, SEC-008, SEC-009, SEC-010, SEC-011]   # SEC-006 y SEC-008 parciales (ver cuerpo)
audit-id-set-excluidos: [SEC-002, SEC-005, SEC-012]
critical-incident: false
pre-check-patching-warning: false
hallazgos-rebotados-a-patching: [SEC-007]
code-review-ejecutado: true
estado: completado
hallazgos-resueltos: [SEC-001, SEC-003, SEC-004]
hallazgos-documentados: [SEC-006, SEC-008, SEC-009, SEC-010, SEC-011]
hallazgos-pausados: []
---

# Security-fix 2026-11 — sdk-prerelease (SM-SEC-2026-002)

## Resumen ejecutivo (apto para el Issue `SM-SEC-2026-002` en `agavesoft/smartmailto-conocimiento`)

Paso 3 de 4 del prerelease del SDK `agavesoft/smartmailto`, pedido por Jose el 2026-11-29: patching → security-audit → **security-fix** → suite final. Fuente: `docs/security/SECURITY_AUDIT_2026_11_29.md`, con 12 hallazgos: 0 criticos, 1 alto, 2 medios, 4 bajos y 5 informativos. Se hizo en una sola fase.

**Resueltos con codigo y pruebas:**
- **SEC-001 (Alto):** el job de cola va cifrado con `ShouldBeEncrypted`.
- **SEC-003 (Medio):** los avisos de caida del outbox ya no salen por el mailer `smartmailto`. Se agrega la opcion `alerts.mailer`.
- **SEC-004 (Bajo):** el log advierte si `SMARTMAILTO_API_URL` no usa https. Solo advierte, nunca bloquea.

**Solo documentados** en README/CHANGELOG y `.gitignore`: SEC-006, SEC-008, SEC-009, SEC-010 y SEC-011.

**Diferidos a backlog:**
- SEC-002 y SEC-005: el arreglo cambia el contrato compartido SDK-servidor, asi que se proponen como contrato v2.
- El cambio de default de SEC-006: es una decision de producto para Jose.
- SEC-012: es politica de `/agave-ci`.

**Rebota a `/patching`:** SEC-007 (cotas minimas de dependencias).

No cambia el contrato HTTP con `smartmailto-lara-manager`, la API publica ni la version. Los consumidores no necesitan cambios para seguir funcionando. Hay dos **notas de actualizacion**:
1. Los procesos que encolan y los workers deben compartir `APP_KEY`.
2. Las apps con `MAIL_MAILER=smartmailto` deben definir `SMARTMAILTO_ALERTS_MAILER` o Teams para recibir los avisos de caida.

Suite final: **206/206 en verde** (186 previas + 20 nuevas). Se corrio `/code-review` y se aplicaron 6 de sus 7 hallazgos.

## Plan aprobado

Una sola fase, aprobada por la politica del PE (decision 1). Reconciliacion (los 12 hallazgos quedaron `pendiente`, salvo SEC-007, que rebota a patching):
- Es el primer audit del repo.
- **Backlog:** grep de `audit-id: SEC-` en el clon local de `smartmailto-conocimiento/backlog/` (8 items): sin coincidencias.
- **PRs mergeados:** `gh pr list --state merged --search "SEC-"` solo devuelve el #25, que es el propio reporte del audit, no una remediacion.
- **Ramas o marcadores `security/` previos:** ninguno en `docs/pending/`.

| ID | Severidad | OWASP | Archivo | Decision | Esfuerzo |
|---|---|---|---|---|---|
| SEC-001 | Alto | A02/A04 | `src/Jobs/DeliverToSmartmailto.php:22` | Resolver | bajo |
| SEC-003 | Medio | A09 | `src/Outbox/OutboxAlerts.php:193-198` | Resolver | bajo |
| SEC-004 | Bajo | A02 | `src/SmartmailtoClient.php:74` | Resolver (solo advertencia) | bajo |
| SEC-006 | Bajo | Privacidad/A05 | `config/smartmailto.php:107` | Documentar; diferir el cambio de default | — |
| SEC-002 | Medio | A07/A08 | pull middleware/firma | Diferir (contrato v2) | medio-alto |
| SEC-005 | Bajo | A08 | webhook | Diferir (contrato v2) | medio |
| SEC-007 | Bajo | A06 | `composer.json` | Rebota a patching | bajo |
| SEC-008 | Info | A05 | `.gitignore` | Resolver (trivial) | trivial |
| SEC-009/010/011 | Info | A05/A09/uso | README | Documentar | trivial |
| SEC-012 | Info | A08 (CI) | workflow | Diferir a `/agave-ci` | bajo |

## Hallazgos ejecutados

#### SEC-001 — Job de cola sin cifrar (Alto) — resuelto

- **Commits:** `1e85d22`. Documentacion ajustada en `938f1ed`.
- **Cambio:** `DeliverToSmartmailto implements ShouldBeEncrypted, ShouldQueue`. Laravel cifra `data.command` con `APP_KEY` en `jobs`, Redis/SQS, Horizon y `failed_jobs`.
- **Compatibilidad:** `CallQueuedHandler::getCommand()` sigue deserializando los payloads en claro (`O:`). Los jobs encolados antes de actualizar se procesan, y hay prueba de eso.
- **Pruebas** (`tests/Feature/DeliveryTest.php`): el payload real de una cola `database` no contiene el correo, el secret de un solo uso ni el nombre del evento, y descifrado regresa el job intacto. El worker (`queue:work --once`) entrega tanto un job cifrado como uno legacy en claro.
- **Nota para consumidores** (README y CHANGELOG):
  - `APP_KEY` debe ser la misma en los procesos que encolan y en los workers. Para rotarla, usar `APP_PREVIOUS_KEYS`.
  - Con una llave distinta, el job va a `failed_jobs` con `DecryptException` **sin** `SmartmailtoDeliveryFailed`.
  - `failed_jobs` necesita `queue:prune-failed`.
  - El ARCO del SDK no alcanza la cola.

#### SEC-003 — Alertas del outbox por el canal caido (Medio) — resuelto

- **Commits:** `8210e9b`, mas los ajustes del code-review en `938f1ed`.
- **Cambio:** nueva opcion `alerts.mailer` (`SMARTMAILTO_ALERTS_MAILER`). Vacia usa `mail.default`, igual que antes.
  - Los avisos de caida (`unacked`: primera alerta y recordatorios; resumen de 72 h) no se mandan por un mailer con el transporte `smartmailto`. Eso incluye el transporte directo, el primario de un `failover` y cualquier miembro de un `roundrobin`.
  - El transporte se detecta por la config `mail.mailers.*.transport`, sin instanciar el mailer.
  - En ese caso se registra un error en el log que apunta a la variable nueva.
  - Con Teams, el aviso sale solo por Teams. Sin Teams, queda como "sin canales": solo log y el escalon avanza, con un error por escalon y no en cada pasada.
  - Los rechazos 422 y el "recuperado" siguen saliendo por ese mailer, porque Smartmailto esta respondiendo.
- **Compatibilidad:** las apps que no usan el mailer `smartmailto` no ven ningun cambio. Las que si lo usan dejan de recibir un aviso que antes quedaba atascado en el mismo outbox y se contaba como enviado.
  - **Cambio visible:** antes, ese aviso de caida si les llegaba, pero tarde: salia cuando Smartmailto se recuperaba y drenaba el outbox. Ahora no sale por correo; queda en el log y, con Teams, sale por Teams. Por correo reciben el "recuperado".
  - Por eso la nota de actualizacion pide `SMARTMAILTO_ALERTS_MAILER` o Teams.
- **Pruebas** (`tests/Feature/OutboxTest.php`), 4 nuevas:
  - Sin Teams, el aviso no entra al outbox y el error sale una vez por escalon; con `alerts.mailer=array`, el siguiente escalon sale por correo.
  - Con Teams, el aviso sale solo por Teams.
  - Un 422 si sale por el mailer `smartmailto`.
  - Un failover con smartmailto de primario se detecta, y uno con smartmailto solo de respaldo no.
- La suite de alertas existente (`mail.default=array`) no cambio.

#### SEC-004 — https no obligatorio (Bajo) — resuelto (advertencia)

- **Commits:** `09429b6`, mas los ajustes del code-review en `938f1ed`.
- **Cambio:** `SmartmailtoClient` escribe un `warning` en el log si la URL no es `https`, o si no tiene esquema.
  - Sale una vez por proceso y URL (flag estatico, porque el cliente es `bind` y no singleton).
  - El mensaje no incluye el token ni la ruta.
  - Se omite en los ambientes `local`/`testing` y en hosts que no salen a internet: loopback, IPs privadas o reservadas, nombres sin punto (servicios Docker/K8s), `*.test`, `*.localhost` y `*.internal`.
  - **No bloquea:** rechazar podria romper a un consumidor que use http en una red interna (regla del PE).
- **Pruebas** (`tests/Feature/ClientSecurityTest.php`, nuevo, 14 casos): http publico advierte una sola vez y sin el token, una IP publica (`8.8.8.8`, sin red por `Http::fake`) advierte, una URL sin esquema advierte, https no advierte, y los hosts y ambientes locales no advierten. En todos los casos la llamada se hace.

#### SEC-006 — `alerts.mail_to` por default a soporte de Agavesoft (Bajo) — documentado; cambio de default diferido

- **Commit:** `27bc706`. El README advierte que el default manda metadatos operativos a un tercero, que cada app que no sea de Agavesoft debe definir su destino y que las llaves no deben armarse con datos personales.
- **No se cambio el default:** pasar a `null` cambia el comportamiento de los consumidores actuales que no configuran la variable (dejarian de recibir alertas por correo). Por regla del PE, eso se difiere (ver "Para Jose").

#### Informativos

- **SEC-008** (`27bc706`): `.gitignore` excluye `.env` y `.env.*`, salvo `.env.example` y `.env.testing`. Se verifico que no hay `.env*` versionados (`git ls-files`). No se creo `.claude/claude-security-guidance.md`; eso lo templatiza `agave-nuevo` y queda en backlog.
- **SEC-009** (`27bc706`): el README dice que `fakePull()` es solo para pruebas. No se agrego guardia con `runningUnitTests()`, porque cambiaria el comportamiento en runtime para quien lo use en otros contextos de prueba (Dusk, ambientes `testing` personalizados).
- **SEC-010** (`27bc706`): el README pide no loguear completo `$response` de `SmartmailtoDeliveryFailed`/`SmartmailtoException`. No se filtra en el SDK, porque cambiaria el payload del evento publico.
- **SEC-011** (`27bc706`): el README aclara que las rutas de `send(attachments: [...])` deben ser confiables y que, para archivos subidos, se use `fromDisk()`.
- **SEC-012:** sin cambios; es politica de `/agave-ci` (pinnear actions por SHA, secret scanning/SAST).

## Hallazgos excluidos (diferidos a backlog)

| ID | Motivo | Propuesta | Esfuerzo estimado |
|---|---|---|---|
| SEC-002 (Medio) | `diferido a backlog`: cambia el contrato pull compartido SDK-servidor (no barato) | Feature de producto "contrato pull/webhook v2 con id de entrega firmado". Firmar `"{timestamp}.{request_id}.{cuerpo}"` (como ya se hace en la respuesta) y aceptar v1 y v2 durante la transicion. Espejo en `smartmailto-lara-manager` (`App\Services\Pull\PullSignature`) y en ambos `ContractTest`. Mientras tanto, documentar que los proxies o WAF no deben guardar el cuerpo ni los headers del pull | medio-alto (2 repos, ~1-2 dias + coordinacion de version) |
| SEC-005 (Bajo) | `diferido a backlog`: igual que SEC-002 (contrato del webhook) | En el mismo feature v2: id de entrega firmado en el webhook de falla y dedupe por id en `verifyWebhook`. Por ahora el README ya pide listeners idempotentes por `idempotency_key` | medio (incluido en el feature de SEC-002) |
| SEC-006 (cambio de default) | `diferido a backlog`: decision de producto, porque cambia el comportamiento de quien no configura la variable | Ver "Para Jose" | bajo (1 linea + CHANGELOG como breaking menor) |
| SEC-012 (Info) | Politica de CI, fuera del alcance de codigo | `/agave-ci`: actions por SHA, secret scanning y SAST en el gate de `main` | bajo |
| SEC-008 (parte) | `.claude/claude-security-guidance.md` no existe | Crearlo con `agave-nuevo` con las reglas del audit: no loguear cuerpos, constant-time, cola cifrada | trivial |

## Hallazgos rebotados a patching

- **SEC-007 (Bajo, A06):** cotas minimas `symfony/yaml ^7.2|^8.0` e `illuminate/* ^12.0|^13.0` en `composer.json`. Queda pendiente para la proxima ronda de `/patching`: evaluar subir a `symfony/yaml ^7.4.23|^8.1.11`, o documentar que el consumidor es dueno de su lockfile. No se remedia aqui (regla dura: no se bumpean dependencias).

## Hallazgos pausados

Ninguno.

## Para Jose (decisiones de producto pendientes)

1. **SEC-006: default de `SMARTMAILTO_ALERTS_MAIL_TO`.** Hoy apunta a `soporte@agavesoft.com.mx`.
   - Opcion (a): mantenerlo y solo documentarlo, que es lo que se hizo. FF sigue igual.
   - Opcion (b): default `null` (solo log) en el proximo minor o major, con nota de actualizacion. FF tendria que definir la variable antes de actualizar.
   - **Recomendacion:** (b) en el major que retire PHP 8.2 y Laravel 12. El paquete es publico y el default actual manda metadatos de terceros a Agavesoft.
2. **SEC-002/SEC-005:** abrir el feature "contrato pull/webhook v2" en `smartmailto-conocimiento`.

## Decisiones del PE (politica)

| # | Pregunta del skill | Opciones | Decision | Regla | Razon |
|---|---|---|---|---|---|
| 1 | Pre-check de patching (paso 2) | ejecutar /patching / continuar / cancelar | (2) continuar, `pre-check-patching-warning: false` | brief (adaptaciones headless) | El patching SM-PAT-2026-004 de hoy ya esta integrado en develop |
| 2 | Re-invocacion: rama `security/*` del mismo dia sin marcador (paso 3) | retomar / nuevo | inicio nuevo en la rama existente | brief | El PE creo la rama vacia desde `0879a6b` |
| 3 | Reporte de 0 dias (paso 4) | — | continuar | skill | ≤ 5 dias |
| 4 | Incidente critico (paso 6.1) | hotfix / continuar | no aplica | — | `critical-incident: false` |
| 5 | Plan de fases (paso 6) | 1 fase / multi-fase / excluir | 1 fase, con exclusiones | 1, 2 | 1 alto + 2 medios: muy lejos del umbral multi-fase |
| 6 | Excluir SEC-002 y SEC-005 | resolver / diferir | diferir a backlog (contrato v2) | 2 (decision ya tomada) | Cambian el contrato compartido SDK-servidor |
| 7 | SEC-006: cambiar el default a `null` | resolver / diferir | documentar en README y diferir el cambio de default | 2 (decision ya tomada) | `null` cambia el comportamiento de los consumidores que no configuran la variable |
| 8 | SEC-007 | remediar / rebotar | rebota a patching | 2, 3 | Causa raiz = cotas de dependencia (A06) |
| 9 | Informativos | documentar / arreglar | documentar en README; `.gitignore` arreglado (trivial) | 2 | Sin riesgo ni cambio de comportamiento. Guardia de `fakePull()` y filtro de `$response` descartados porque cambian el runtime o el evento publico |
| 10 | Slug, ID y rama (paso 7) | — | `sdk-prerelease`, `SM-SEC-2026-002`, sin `-fase1` | brief | Fijados por el PE. Marcador sin sufijo de fase, como pide el brief |
| 11 | Crear el Issue cross-repo (paso 7) | crear / dejar al PE | dejar al PE | brief | `gh issue create` bloqueado. El resumen ejecutivo va arriba y en el cuerpo del PR |
| 12 | Por hallazgo: como proceder (paso 8.1) | fix del audit / ajuste / pausar / falso positivo | fix del audit, con ajustes de compatibilidad | 2, 4 | SEC-004 solo advierte (no rechaza) para no romper consumidores; SEC-003 con `alerts.mailer` y fallback al default |
| 13 | SEC-003: con mailer bloqueado y sin Teams, ¿cuenta como avisado? | `false` (reintentar cada pasada) / "sin canales" (solo log) | "sin canales" | 4 | El code-review mostro que `false` inunda el log en cada pasada del worker y bloqueaba tambien los rechazos 422. "Sin canales" es la semantica ya documentada; el error explicito en el log deja claro que no se aviso por correo |
| 14 | Hallazgos del `/code-review` (paso 9b) | aplicar / descartar | aplicar 6 de 7; descartar 1 | 4 | Ver "Code review" |
| 15 | Titulo del PR (el brief llega truncado en `--title security:`) | detenerse a preguntar / componer | componer `security: remediacion SM-SEC-2026-002 del audit 2026-11-29 (SDK prerelease)` | 4 | No es una decision de producto ni es irreversible |
| 16 | Guard de version (paso 9) | — | sin cambios | reglas duras 3 | `composer.json` intacto (sin `version`, `branch-alias` sin tocar) |

## Code review (paso 9b)

Se corrio `/code-review` con esfuerzo medio sobre el diff `0879a6b..HEAD`. Dio 7 hallazgos: 3 importantes y 4 nits.

- **Aplicados (6):**
  1. Los rechazos 422 quedaban bloqueados por la guardia. Ahora la guardia solo cubre los avisos de caida.
  2. Inundacion del log en cada pasada. Ahora es "sin canales", con un error por escalon.
  3. Falso positivo de SEC-004 en IPs privadas y en hosts Docker/K8s.
  4. Mensaje vacio con una URL sin esquema.
  5. Documentar que con otra `APP_KEY` no se dispara `SmartmailtoDeliveryFailed`.
  6. Faltaba la captura en `docs/pending/` y `docs/cosecha.md`. La cubre este marcador.
- **Descartado (1):** "un failover `[ses, smartmailto]` cae a smartmailto si SES falla". Marcar cualquier failover que contenga smartmailto quitaria el correo de alerta a una configuracion que hoy funciona, y el escenario requiere que caigan SES y Smartmailto a la vez. Queda documentado en el docblock de `sendsThroughSmartmailto()`.
- Ajustes en el commit `938f1ed`.

## Guard de version

`composer.json` sin cambios en la rama: no hay campo `version` y `branch-alias` sigue igual. El CHANGELOG usa la seccion "Sin publicar"; la version la pone el ciclo de release.

## Aprendizajes

- **`Queue::fake()` no serializa:** no sirve para probar cifrado de la cola. Hay que medir el payload real (cola `database` sobre el sqlite de testbench) y correr `queue:work --once` para probar el descifrado y la compatibilidad con jobs legacy.
- **Retrocompatibilidad de `ShouldBeEncrypted`:** es seguro activarlo en un paquete publicado, porque Laravel acepta payloads `O:` en claro. El costo esta en la consistencia de `APP_KEY` entre los procesos y en que un `DecryptException` no llama `failed()` del job.
- **Alcance de las guardias de alertas:** una guardia por canal debe distinguir el tipo de aviso. Solo los avisos de caida necesitan un canal independiente; bloquear todo rompe los rechazos, que son utiles justo cuando el servidor responde.
- **El failover de Laravel arma sus propios transportes:** los mensajes de un `failover [array, ...]` no aparecen en `mailer('array')`. En pruebas se mide por estado o por log.
- **Gap del audit:** SEC-003 recomendaba "no contar como enviado". Aplicado literal, inunda el log en cada pasada del worker. Conviene que el audit considere la frecuencia del worker al recomendar semanticas de reintento.

## Suite final

`correr-pruebas.ps1` (carril L13 / PHP 8.4), 2026-11-29 09:14 (America/Mexico_City): **206 pruebas, 206 pasaron, 0 fallaron** (2605 aserciones). Linea base del patching: 186. Nuevas: 20 (DeliveryTest +2, OutboxTest +4, ClientSecurityTest +14). Ninguna prueba previa se modifico ni se borro. Salida: `.headless-logs/sm-prerelease-sdk-fix/pruebas-20261129-091443.txt`.
