---
tipo: security-audit
version-skill: 0.6.0
componente: smartmailto-lara-pkg (agavesoft/smartmailto)
repo: agavesoft/smartmailto-lara-pkg
fecha: 2026-11-29
contexto: agave
critical-incident: false
hallazgos:
  critico: 0
  alto: 1
  medio: 2
  bajo: 4
  informativo: 5
datos-sensibles:
  critico: 5
  alto: 7
  medio: 5
  bajo: 2
regulaciones: [LFPDPPP]
dependabot-alertas: 0
---

# Auditoria de Seguridad — smartmailto-lara-pkg (SDK `agavesoft/smartmailto`)

> Generado por `agave-security-audit` v0.6.0 el 2026-11-29 (America/Mexico_City)
> Contexto: agave (proyecto Smartmailto; conocimiento `agavesoft/smartmailto-conocimiento`) | Stack: biblioteca Laravel 12/13, PHP ^8.2, `illuminate/*`, `symfony/yaml`
> Base auditada: `origin/develop` `5d396e5` (incluye el patching SM-PAT-2026-004). Auditoria **estatica**: no se llamo a ningun servidor de Smartmailto.
> Primer audit de este repositorio (no hay reportes previos en `docs/security/`).

## 4.1 Resumen Ejecutivo

Este reporte se genero con `agave-security-audit` v0.6.0 y es la primera auditoria del SDK de Laravel de Smartmailto, el paquete que las apps cliente (por ejemplo FF) instalan para mandar eventos, contactos y correos a Smartmailto. **No hay incidente activo**: el historial de git no tiene secretos commiteados. **Estado general: requiere atencion.** Los controles criptograficos centrales estan bien hechos: firmas HMAC comparadas en tiempo constante, ventanas de tiempo, cursor firmado, outbox cifrado y filtrado de atributos por catalogo. Hay **12 hallazgos: 0 criticos, 1 alto, 2 medios, 4 bajos y 5 informativos**. La preocupacion principal (alto) es que, en la configuracion por default (cola activa, outbox apagado), los datos personales y las ligas de un solo uso (activacion o pago) quedan **en claro** en la cola de la app cliente y en `failed_jobs`, sin limite de retencion y fuera del alcance del borrado ARCO. Los dos medios:
- El anti-replay del pull se puede saltar con un id nuevo, porque ese id no esta firmado.
- Las alertas de caida del outbox pueden no llegar a nadie si la app usa el propio mailer `smartmailto`.

Alertas de Dependabot: habilitadas y **0 abiertas** (verificado por el PE el 2026-11-29). Una resolucion fresca de dependencias sale sin advisories; lo unico pendiente es subir las cotas minimas, y eso le toca a `/patching`.

## 4.2 Hallazgos de Seguridad — Tabla de Riesgos

| ID | Categoria OWASP | Descripcion | Archivo / Componente | Riesgo | Accion |
|---|---|---|---|---|---|
| SEC-001 | A02 / A04 (privacidad) | El job de cola `DeliverToSmartmailto` no esta cifrado: PII, `secrets` (ligas de un solo uso), cuerpos HTML, adjuntos y headers quedan en claro en la cola y en `failed_jobs` | `src/Jobs/DeliverToSmartmailto.php:22` | Alto | Corregir urgente |
| SEC-002 | A07 / A08 | El anti-replay del pull se salta con un `X-Smartmailto-Request` nuevo: el id no entra en la firma de la peticion | `src/Http/Middleware/VerifySmartmailtoPull.php:35-43`, `src/Smartmailto.php:745`, `src/Pull/PullSignature.php:18-21` | Medio | Planificar (cambio de contrato) |
| SEC-003 | A09 | Las alertas de caida del outbox salen por el mailer default; con `MAIL_MAILER=smartmailto` dan vuelta por Smartmailto (el sistema caido) y el escalon avanza como "avisado" | `src/Outbox/OutboxAlerts.php:193-198` | Medio | Planificar |
| SEC-004 | A02 | No se exige `https://` en `SMARTMAILTO_API_URL`: el bearer token puede viajar en claro si se configura `http://` | `src/SmartmailtoClient.php:74-78` | Bajo | Planificar |
| SEC-005 | A08 | El webhook de falla no tiene anti-replay por id dentro de la ventana de 300 s (el pull si) | `src/Smartmailto.php:731-748`, `src/Http/Middleware/VerifySmartmailtoWebhook.php:37` | Bajo | Monitorear / documentar |
| SEC-006 | Privacidad / A05 | Por default `alerts.mail_to` apunta a `soporte@agavesoft.com.mx`: un paquete publico manda a un tercero, sin pedirlo, metadatos operativos de la app consumidora | `config/smartmailto.php:107` | Bajo | Planificar |
| SEC-007 | A06 | Las cotas minimas (`symfony/yaml ^7.2\|^8.0`, `illuminate/* ^12.0\|^13.0`) admiten versiones con advisories en el lockfile del consumidor | `composer.json:9-19` | Bajo | → `/patching` |
| SEC-008 | A05 | `.gitignore` no excluye `.env*`; el repo no tiene `.claude/claude-security-guidance.md` (threat model) | `.gitignore` | Informativo | Monitorear |
| SEC-009 | A05 | `Smartmailto::fakePull()` es API publica de runtime: prende el pull, fija el secreto conocido `pullsec_fake` si no hay uno y registra la ruta | `src/Testing/PullTester.php:29-59` | Informativo | Monitorear / documentar |
| SEC-010 | A09 | `SmartmailtoDeliveryFailed` y `SmartmailtoException::$response` llevan el cuerpo completo del rechazo del servidor a listeners y logs de la app | `src/Jobs/DeliverToSmartmailto.php:111-117`, `src/Exceptions/SmartmailtoException.php:22` | Informativo | Monitorear |
| SEC-011 | Path Traversal (uso) | `Attachment::from(string)` trata cualquier string como ruta local del servidor; con input de usuario permitiria mandar por correo archivos `.pdf/.xml/.csv/.txt/...` del servidor | `src/Attachment.php:146-153`, `:111-119` | Informativo | Documentar |
| SEC-012 | A08 (CI) | El CI solo corre en PR a `main`: las actions van por tag (no por SHA) y no hay secret scanning/SAST | `.github/workflows/tests.yml:36-38` | Informativo | Monitorear |

### Detalle de hallazgos

#### SEC-001 — Job de cola sin cifrar con PII y secretos de un solo uso (Alto)

`src/Jobs/DeliverToSmartmailto.php:22`:

```php
class DeliverToSmartmailto implements ShouldQueue
{
    use InteractsWithQueue, Queueable;
    ...
    public function __construct(
        public string $endpoint,
        public array $body,      // identidad, attributes, properties, secrets, html, attachments (base64), to/cc/bcc
        public array $headers = [],
        public ?string $key = null,
        public array $meta = [], // headers del mensaje original (sendRaw / mailer)
    ) {}
```

- **Que pasa:** el job no implementa `Illuminate\Contracts\Queue\ShouldBeEncrypted`. Con la configuracion por default (`queue: true`, `outbox.enabled: false`), el cuerpo completo se serializa en claro en el backend de cola de la app (tabla `jobs`, Redis o SQS). Cuando el job falla (rechazo 4xx o se agota `retry_hours`), Laravel copia el payload completo a `failed_jobs`, que no tiene retencion. El outbox, en cambio, cifra el payload con `APP_KEY` (`src/Outbox/Outbox.php:90`), asi que el camino default protege menos que el opcional.
- **Por que es Alto y no Medio:**
  - Es el camino **por default**.
  - Entre los datos estan los `secrets`: ligas de activacion o pago que, si el envio fallo, **nunca se consumieron** y pueden seguir vigentes. Eso es exposicion de credenciales, no solo de PII.
  - El dato puede quedar expuesto sin acceso directo a la BD: dashboards de cola como Horizon muestran payloads de jobs fallidos, y tambien hay respaldos, replicas y volcados de Redis.
  - `smartmailto:outbox:prune --contact` (ARCO) solo barre el outbox; nada borra a la persona de `jobs`/`failed_jobs`. Eso es un hueco de cancelacion LFPDPPP.
- **Ya conocido:** el conocimiento ya registra que "los adjuntos del SDK viajan sin cifrar en el almacen de la cola de la app cliente" (`smartmailto-conocimiento/docs/seguridad.md`, riesgos de F-008). **Lo nuevo de este audit** es que tambien viajan en claro los `secrets` de un solo uso, la PII de contacto, los cuerpos HTML y los headers, que `failed_jobs` no tiene retencion y que ARCO no cubre la cola.
- **Recomendacion:** implementar `ShouldBeEncrypted` en `DeliverToSmartmailto` (un cambio de una linea, compatible con jobs ya encolados en claro). Documentar en el README que `APP_KEY` cifra tambien la cola y que `failed_jobs` necesita `queue:prune-failed`. Agregar una prueba de que el payload serializado no contiene el correo ni el secreto.

#### SEC-002 — El anti-replay del pull se salta con un id nuevo (Medio)

`src/Http/Middleware/VerifySmartmailtoPull.php:35-43`:

```php
$requestId = (string) $request->header('X-Smartmailto-Request', '');
if (preg_match('/^[A-Za-z0-9-]{1,100}$/', $requestId) !== 1 || ! $this->smartmailto->verifyWebhook($request, $secret, $tolerance)) {
    return new JsonResponse(['error' => 'invalid_signature'], 401);
}
$fresh = app('cache')->store(...)->add('smartmailto:pull:request:'.hash('sha256', $requestId), true, $tolerance * 2);
```

y la firma de la peticion (`src/Smartmailto.php:745`, `src/Pull/PullSignature.php:20`):

```php
$expected = 'sha256='.hash_hmac('sha256', $timestamp.'.'.$request->getContent(), $secret);
```

- **Que pasa:** la firma cubre solo `"{timestamp}.{cuerpo}"`, y el middleware toma el id **solo del header**: nunca lo compara con nada firmado. Esto vale sin importar que mande el servidor en el cuerpo; segun `PullTester::request()` (`src/Testing/PullTester.php:146`), el cuerpo lleva `version`, `op`, `identity`/`cursor` y `project_id`, sin el id. Quien capture una peticion de pull valida puede repetirla dentro de ±300 s con otro `X-Smartmailto-Request` inventado: la firma sigue siendo valida y el id es "nuevo" para la cache. La respuesta firmada se liga al id falso, pero el atacante no necesita verificarla: se queda con los contactos, atributos e historial de eventos en el cuerpo.
- **El control prometido no se cumple:** el docblock del middleware dice que "un repetido solo puede ser una peticion grabada". Eso solo es cierto si se repite el mismo id.
- **Que hace falta para explotarlo:** capturar una peticion firmada (que va por TLS), por ejemplo desde logs de un proxy o WAF que guarden headers y cuerpo, o desde un servidor intermedio comprometido. Por eso es Medio y no Alto.
- **Recomendacion:** incluir el id en la cadena firmada (`"{timestamp}.{request_id}.{cuerpo}"`, igual que ya se hace en la respuesta) o exigir que el cuerpo traiga `request_id` igual al header. Es un **cambio de contrato pull v1 → v2**, espejo en `smartmailto-lara-manager` (`App\Services\Pull\PullSignature`) y en `tests/Feature/ContractTest.php` de ambos repos. Debe ir como feature de producto, no como fix local.

#### SEC-003 — Alertas del outbox por el mismo canal caido (Medio)

`src/Outbox/OutboxAlerts.php:193-198`:

```php
if ($mailTo) {
    try {
        ...
        $this->app->make('mail.manager')->mailer()->raw($text, fn ($message) => $message->to($mailTo)->subject($subject));
        $sent = true;
```

- **Que pasa:** el README recomienda `MAIL_MAILER=smartmailto` (Fase 0) y dice que las alertas salen "con el mailer de tu app" (README:354), sin advertir nada. Si la app consumidora usa el mailer `smartmailto`, la alerta de "Smartmailto no responde" se manda **por Smartmailto**. Las alertas solo las evalua el worker del outbox, asi que el outbox esta prendido: `sendRaw()` escribe la alerta como otra fila del mismo outbox atascado y no lanza excepcion, asi que `$sent = true` y el escalon de alerta avanza como si alguien hubiera sido avisado. Solo Teams (si esta configurado) llega de verdad.
- **Impacto:** el monitoreo falla justo cuando hace falta (caida prolongada), y se pierde la ventana para decidir el envio de emergencia.
- **Recomendacion:** agregar la opcion `alerts.mailer` (mailer explicito, por ejemplo `ses` o `smtp`) y, si el mailer resuelto usa `SmartmailtoTransport`, no contar el correo como enviado y advertirlo en el log (o exigir Teams). Documentarlo en el README.

#### SEC-004 — `https` no obligatorio para la API (Bajo)

`src/SmartmailtoClient.php:74-78`: `$url = rtrim($this->apiUrl, '/').'/api/'...; $this->http->withToken($this->apiToken)`. No se valida el esquema. Un `SMARTMAILTO_API_URL=http://...` por error manda el bearer token y la PII en claro. Contrasta con `Attachment::fromUrl()`, que si exige `https://` (`src/Attachment.php:52`). La verificacion TLS **no** se desactiva en ningun lado (no hay `withoutVerifying`/`verify => false`). **Recomendacion:** rechazar esquemas distintos de `https` salvo hosts locales (`localhost`, `*.test`) o una bandera explicita para desarrollo.

#### SEC-005 — Webhook de falla sin anti-replay por id (Bajo)

`src/Smartmailto.php:731-748` verifica la firma y la ventana de ±300 s, pero no recuerda lo ya visto. Un webhook `send_expired` capturado se puede repetir dentro de la ventana y disparar otra vez el envio de emergencia de la app. El riesgo es bajo porque la emergencia deberia ser idempotente por `idempotency_key` y `reportExternalSend()` la deduplica en el servidor. **Recomendacion:** documentar que el listener debe ser idempotente o, en una version del contrato, agregar un id de entrega firmado, como en el pull.

#### SEC-006 — Destino de alertas por default hacia Agavesoft (Bajo)

`config/smartmailto.php:107`: `'mail_to' => env('SMARTMAILTO_ALERTS_MAIL_TO', 'soporte@agavesoft.com.mx')`. El paquete es publico (MIT, Packagist). Una app de terceros que active el outbox sin configurar este valor manda a Agavesoft, por default, `app.name`, conteos, llaves de idempotencia, event ids y link ids (definidos por la app; en el mailer `smartmailto` son Message-IDs) y codigos de error. Por contrato no son datos personales, pero las llaves las arma la app y pueden contener identificadores. Para FF (interno) es intencional. **Recomendacion:** default `null` (solo log) y que cada app declare su destino; o documentar el default como transferencia a un tercero.

#### SEC-007 — Cotas minimas de dependencias (Bajo → `/patching`)

`composer.json` admite `symfony/yaml ^7.2|^8.0` e `illuminate/* ^12.0|^13.0`. Por eso un consumidor con un lockfile viejo puede quedarse en versiones con advisories. Ejemplo: CVE-2026-123792, tiempos de parseo exponenciales en `symfony/yaml` <7.4.23 / <8.1.11, parser que el SDK usa en `smartmailto:provision` (`src/Console/ProvisionCommand.php:245`) sobre archivos del propio proyecto, asi que la explotabilidad es baja. Detalle de la verificacion:

- **Resolucion fresca:** el patching SM-PAT-2026-004 resolvio Laravel 13.44.1 / symfony 8.2.0 y Laravel 12.74.0 / symfony/yaml 7.4.25 y `composer audit` salio limpio en ambos carriles.
- **`vendor/` de este worktree:** esta desactualizado (laravel/framework 13.34.0, symfony 8.1.x) y `composer audit` sobre el reporta 15 advisories en 7 paquetes: laravel/framework, symfony/http-foundation, http-kernel, mailer, mime, routing y yaml. **No son vulnerabilidades del paquete publicado**: son del entorno local, y el repo no versiona `composer.lock`.

**Recomendacion:** evaluarlo en `/patching`: subir cotas minimas (p. ej. `symfony/yaml ^7.4.23|^8.1.11`) o documentar que el consumidor es dueno de su lockfile. La resolucion de dependencias no la hace este audit.

#### SEC-008 a SEC-012 — Informativos

- **SEC-008:** `.gitignore` (`/vendor/`, `composer.lock`, caches de phpunit) no excluye `.env`/`.env.*`. Hoy no hay ninguno commiteado (verificado en todo el historial). Es preventivo. Tampoco existe `.claude/claude-security-guidance.md`. Se sugiere crearlo (`agave-nuevo` lo templatiza) con las reglas de este reporte: no loguear cuerpos, comparaciones constant-time, cifrado de cola.
- **SEC-009:** `PullTester::install()` es alcanzable desde el facade (`Smartmailto::fakePull()`). Si se llamara fuera de pruebas, prende `pull.enabled`, fija el secreto `pullsec_fake` si no hay uno y registra la ruta para ese proceso. En produccion sin `phpunit` falla con un `Error` de clase inexistente, pero solo despues de cambiar la configuracion. Se sugiere protegerlo con `app()->runningUnitTests()` o documentarlo como solo-pruebas.
- **SEC-010:** `SmartmailtoDeliveryFailed::$response` y `SmartmailtoException::$response` llevan el cuerpo completo del rechazo, que puede repetir campos o correos en los mensajes de validacion. `MessageEvents::safe()` (`src/Mail/MessageEvents.php:71-74`) si filtra, pero `SmartmailtoDeliveryFailed` no. Un listener que haga `Log::error($event->response)` filtraria PII. Se sugiere documentarlo o aplicar el mismo filtro.
- **SEC-011:** `send(attachments: ['ruta'])` lee del disco del servidor (`fromPath`). Las mitigaciones parciales son la extension permitida en el nombre, la revision de firma por tipo y los nombres que empiezan con `.` rechazados. Aun asi, si la app pasa input de usuario como string, podria mandarse por correo cualquier `.pdf/.xml/.csv/.txt/.zip/.png/.jpg` legible. Hay que documentar que el string es siempre una ruta confiable.
- **SEC-012:** `.github/workflows/tests.yml` tiene `permissions: contents: read` (bien) y actions por tag (`actions/checkout@v4`, `shivammathur/setup-php@v2`). `develop` no tiene CI (D-537) y no hay secret scanning ni SAST. Es politica de `/agave-ci`.

### Controles verificados (sin hallazgo)

- Firmas HMAC-SHA256 comparadas con `hash_equals` en webhook (`Smartmailto.php:747`), pull (`PullSignature.php:38`) y cursor (`PullCursor.php:40`). Ventana de tiempo en ambos sentidos.
- Webhook o pull sin secreto configurado: falla cerrado (500/503 y `report()`), nunca acepta.
- El pull se apaga por default. La ruta solo existe con `enabled` y un resolver, y aun con la ruta cacheada el controlador devuelve 404 si se apaga. Tiene `throttle:120,1` **antes** de la firma.
- Respuesta del pull firmada y ligada al `X-Smartmailto-Request`. Cursor opaco firmado con dominio propio (`smartmailto-pull-cursor.`).
- Atributos del pull filtrados por el catalogo del proyecto. Si no se puede leer el catalogo, devuelve 503 y nunca manda atributos sin filtrar (`PullCatalog.php:36-45`).
- Outbox cifrado con `APP_KEY`. `last_error`, `ack` y `context` guardan solo estado y codigo de error, nunca cuerpos (`OutboxWorker.php:310-315`). Hay purga ARCO por persona que reporta filas en vuelo e ilegibles (`OutboxPruneCommand.php:28-35`).
- La verificacion TLS nunca se desactiva. `Attachment::fromUrl()` exige `https` y `sha256`. Los nombres de adjunto se validan contra rutas y caracteres de control.
- `Yaml::parse` sin `PARSE_OBJECT` (no deserializa objetos PHP) y con `PARSE_EXCEPTION_ON_INVALID_TYPE`.
- No hay `unserialize`, `eval`, `exec` ni SQL crudo con input: el SQL usa el query builder parametrizado.
- Historial de git: sin `.env`, llaves ni tokens commiteados. Solo placeholders (`sm_pro_...`, `whsec_...`, `pullsec_...`) y secretos de prueba (`pullsec_fake`, `pullsec_vector`).

### Alertas de Dependabot

Habilitadas, **0 abiertas** (verificado por el PE el 2026-11-29). Esta sesion no pudo consultarlas (`gh api .../dependabot/alerts` no estaba permitido en la sesion headless), asi que se usa el dato del PE. No hay alertas sin decision ni descartadas sin justificar.

| # | Severidad | Paquete | CVE | Estado | Accion |
|---|---|---|---|---|---|
| — | — | — | — | Sin alertas abiertas | — |

## 4.3 Clasificacion de Datos — Mapa de Calor

Regulacion aplicable: **LFPDPPP** (correos y nombres de destinatarios y contactos en Mexico). Supuestos: GDPR solo si un consumidor tiene usuarios en la UE (no se pudo determinar); no aplica PCI-DSS (el SDK no maneja tarjetas; las ligas de pago son URLs, no PAN) ni HIPAA.

| Campo / Dato | Sensibilidad | Donde vive en el SDK | Cifrado reposo | Cifrado transito | Ofuscacion | Auditoria | Recomendacion |
|---|---|---|---|---|---|---|---|
| `SMARTMAILTO_API_TOKEN` | CRITICO | config/env; header `Authorization` | n/a (env de la app) | Si con https; **no obligatorio** (SEC-004) | No se loguea | Rotacion via `rotateKey()` | Exigir https |
| `SMARTMAILTO_WEBHOOK_SECRET` (`whsec_`) | CRITICO | config/env | n/a | n/a (no viaja) | No se loguea | — | — |
| `SMARTMAILTO_PULL_SECRET` (`pullsec_`) | CRITICO | config/env | n/a | n/a | No se loguea | — | Firmar tambien el request id (SEC-002) |
| `secrets` de `track`/`send` (ligas de un solo uso) | CRITICO | cuerpo del job / outbox | Outbox: si (APP_KEY). **Cola/failed_jobs: no** | Si con https | No | No | `ShouldBeEncrypted` (SEC-001) |
| `APP_KEY` (dependencia del outbox) | CRITICO | app | n/a | n/a | — | — | Vaciar el outbox antes de rotar (ya documentado) |
| `alerts.teams_webhook_url` (URL con firma de Power Automate) | ALTO | config/env | n/a | https | No se loguea | — | Tratar como secreto |
| Correo de contacto / destinatario (`email`, `to/cc/bcc`, `reply_to`, externo) | ALTO | job, outbox, eventos, pull | Outbox si; cola no | Si con https | No | ARCO en outbox; **no en cola** | SEC-001; extender ARCO |
| Nombre (`from.name`, `reply_to.name`, atributos) | ALTO | job, outbox, pull | Igual | Igual | No | Igual | Igual |
| Atributos de contacto (libres, definidos por la app) | ALTO | `identify`, pull | Igual | Igual | Pull: filtrado por catalogo | — | Mantener el catalogo como lista de permitidos |
| Adjuntos (CFDI XML/PDF con RFC y montos) | ALTO | job (base64), outbox (<=1 MB) o URL firmada | Outbox si; cola no | https (URL firmada temporal) | No | — | SEC-001 |
| Contenido del correo (`subject`, `html`, `text`) | ALTO | job, outbox | Igual | Igual | No | — | SEC-001 |
| Correo renderizado / `listSends(content: true)` (lectura) | ALTO | respuesta en memoria de la app | n/a | https | Ligas de un solo uso ocultas por el servidor | Bitacora de acceso en el servidor (`contact()`) | — |
| `user_id` | MEDIO | job, outbox, pull | Igual | Igual | No | — | — |
| `properties` de eventos | MEDIO | job, outbox | Igual | Igual | No | — | El contrato prohibe datos fiscales en `properties` |
| Historial de eventos (pull, comportamiento) | MEDIO | respuesta del pull | n/a | https + firma | Limitado por `history_months` | — | — |
| `consent` / reactivacion tras ARCO | MEDIO | `identify` | Igual | Igual | No | Fecha `consented_at` en el servidor | Enviar solo con consentimiento explicito (documentado) |
| Headers del mensaje original (meta de `sendRaw`) | MEDIO | job / outbox (no viaja a Smartmailto) | Outbox si; cola no | n/a | No | — | SEC-001 |
| Llaves de idempotencia, event ids, link ids | BAJO | outbox (`key` en claro), alertas, logs | **No** (columna `key`) | — | No | — | Documentar que no deben contener PII (SEC-006) |
| `last_error`, `ack`, `context` de alertas | BAJO | outbox | No | — | Solo codigos, sin cuerpos | — | — |

**Conteo:** 19 datos catalogados: 5 criticos, 7 altos, 5 medios y 2 bajos.

**Puntos LFPDPPP:**
- La cancelacion ARCO no es completa del lado del SDK: `smartmailto:outbox:prune --contact` no alcanza `jobs`/`failed_jobs` (SEC-001), y la columna `key` del outbox queda en claro. Si una app arma llaves con el correo, ese dato sobrevive al cifrado.
- Por default se transfieren metadatos a un tercero (Agavesoft) en las alertas (SEC-006).

## 4.4 Top 5 Acciones Inmediatas

1. **Cifrar el job de cola (SEC-001).** *Que:* `DeliverToSmartmailto implements ShouldQueue, ShouldBeEncrypted`, mas una prueba y una nota en el README sobre `failed_jobs`/`queue:prune-failed`. *Por que:* es el camino por default y deja en claro PII y ligas de un solo uso posiblemente vigentes. *Donde:* `src/Jobs/DeliverToSmartmailto.php:22`.
2. **Separar el canal de alertas del outbox (SEC-003).** *Que:* opcion `alerts.mailer` y deteccion de `SmartmailtoTransport` para no contar ese correo como enviado. *Por que:* sin esto, una caida de Smartmailto puede no avisarle a nadie. *Donde:* `src/Outbox/OutboxAlerts.php:193-198`, `config/smartmailto.php:106-109`.
3. **Exigir https en `api_url` (SEC-004).** *Que:* validar el esquema al construir la URL, con excepcion para hosts locales. *Por que:* protege el token ante un error de configuracion. *Donde:* `src/SmartmailtoClient.php:74`.
4. **Quitar el default de `alerts.mail_to` (SEC-006).** *Que:* default `null` (solo log) o documentarlo como transferencia. *Por que:* el paquete es publico y manda metadatos a un tercero sin que el consumidor lo pida. *Donde:* `config/smartmailto.php:107`.
5. **Planear el contrato pull v2 con el id firmado (SEC-002).** *Que:* feature de producto (SDK + servidor, pruebas de contrato espejo). *Por que:* hoy el anti-replay documentado no protege contra un replay con id nuevo. *Donde:* `src/Http/Middleware/VerifySmartmailtoPull.php`, `src/Pull/PullSignature.php` y el espejo en `smartmailto-lara-manager`.

## 4.5 Roadmap de Seguridad

- **Inmediato (antes del release del SDK):**
  - SEC-001 (cifrar el job).
  - SEC-003 (canal de alertas).
  - SEC-004 (https).
  - SEC-006 (default de `mail_to`).

  Todos son cambios de codigo acotados dentro del SDK y van a `/agave-security-fix`.
- **Corto plazo (30 dias):**
  - SEC-007: revisar en `/patching` las cotas minimas de `symfony/yaml` e `illuminate/*`.
  - SEC-009/SEC-010/SEC-011: documentar en el README (fakePull solo en pruebas, listeners que no logueen `response`, rutas de adjuntos confiables) y proteger `fakePull()` con `runningUnitTests()`.
  - SEC-008: agregar `.env*` a `.gitignore` y crear `.claude/claude-security-guidance.md`.
  - Extender ARCO: documentar el borrado de `failed_jobs` de una persona o dar un comando.
- **Mediano plazo (90 dias):**
  - SEC-002 y SEC-005: contrato v2 de pull y webhook con id de entrega firmado (feature de producto con el servidor).
  - SEC-012: con `/agave-ci`, pinnear actions por SHA y agregar secret scanning/SAST al gate de `main`.
  - Retiro de PHP 8.2 y Laravel 12 en un major (ya documentado por SM-PAT-2026-004).

## 4.6 Conversion a features o backlog sugerida

El ingeniero de producto decide. Comandos listos para pegar (este audit **no** los ejecuta):

1. SEC-001 (Alto, A02) — Cifrar el job de cola del SDK y cerrar el hueco ARCO en la cola
   Opcion A (feature): `/agave-feature "Cifrado del job de cola del SDK y ARCO en failed_jobs"`
   Opcion B (backlog):  `/agave-backlog sdk-cifrar-job-cola`
   Ubicacion: `src/Jobs/DeliverToSmartmailto.php:22`
   Impacto: PII y ligas de un solo uso en claro en `jobs`/`failed_jobs`/Horizon

2. SEC-003 (Medio, A09) — Canal de alertas del outbox independiente de Smartmailto
   Opcion A (feature): `/agave-feature "Mailer dedicado para alertas del outbox del SDK"`
   Opcion B (backlog):  `/agave-backlog sdk-alertas-outbox-mailer-dedicado`
   Ubicacion: `src/Outbox/OutboxAlerts.php:193-198`, `config/smartmailto.php:106-109`
   Impacto: una caida no se le avisa a nadie si la app usa `MAIL_MAILER=smartmailto`

3. SEC-002 + SEC-005 (Medio/Bajo, A07/A08) — Contrato v2: id de entrega firmado en pull y webhook
   Opcion A (feature): `/agave-feature "Contrato pull/webhook v2 con id de entrega firmado"`
   Opcion B (backlog):  `/agave-backlog contrato-pull-webhook-id-firmado`
   Ubicacion: `src/Http/Middleware/VerifySmartmailtoPull.php:35-43`, `src/Pull/PullSignature.php:18-21`, `src/Smartmailto.php:731-748` (+ espejo en `smartmailto-lara-manager`)
   Impacto: replay de una peticion de pull capturada devuelve PII de contactos dentro de la ventana

4. SEC-004 + SEC-006 (Bajo) — Defaults seguros de configuracion (https obligatorio, `mail_to` sin default externo)
   Opcion A (feature): `/agave-feature "Defaults seguros de configuracion del SDK"`
   Opcion B (backlog):  `/agave-backlog sdk-defaults-seguros-config`
   Ubicacion: `src/SmartmailtoClient.php:74`, `config/smartmailto.php:107`
   Impacto: token en claro por error de configuracion; metadatos a un tercero por default

5. SEC-007 (Bajo, A06) — Cotas minimas de dependencias → **`/patching`** (no es remediacion de codigo)
   Comando: `/patching`
   Ubicacion: `composer.json:9-19`

6. SEC-008 a SEC-011 (Informativos) — Endurecimiento y documentacion del SDK
   Opcion B (backlog):  `/agave-backlog sdk-hardening-documentacion-seguridad`
   Ubicacion: `.gitignore`, `src/Testing/PullTester.php`, `src/Jobs/DeliverToSmartmailto.php:111-117`, `src/Attachment.php:146`

7. SEC-012 (Informativo) — Politica de CI → `/agave-ci`

### Importar todos al backlog (un solo comando)

Si prefieres triagar despues, importa todos los hallazgos al backlog del proyecto-conocimiento:

`/agave-backlog import-audit`

Crea un item por hallazgo en `smartmailto-conocimiento/backlog/` con `tipo-issue: vulnerabilidad` o `parche-de-seguridad`, `origen: agave-security-audit`, `componente-origen: smartmailto-lara-pkg` y prioridad derivada de la severidad.

## Retencion

`docs/security/` no existia; este es el primer reporte. Retencion: 1 audit, todos conservados. No se archivo nada.

## Decisiones del PE (politica)

Puntos donde el skill habria preguntado y como se resolvieron con la politica del brief:

| # | Punto del skill | Decision aplicada | Fuente |
|---|---|---|---|
| 1 | Confirmacion al cerrar Fase 1, Fase 2 y Fase 3 | Continuar sin pausa (modo headless) | Brief: "no te detengas por preguntas que cubre" |
| 2 | Formato de salida (Markdown / +PDF) | Solo Markdown | Decision 1 del PE |
| 3 | Retencion: archivar reportes viejos | No hay reportes previos; nada que mover | Decision 2 del PE |
| 4 | Pedir contexto adicional (arquitectura, flujos) | No se pregunto; se uso CLAUDE.md, README, `docs/pending/` y `smartmailto-conocimiento/docs/seguridad.md` | Decision 3 del PE |
| 5 | Alertas Dependabot (`gh api`) | La sesion no pudo consultarlas; se usa el dato del PE: habilitadas y 0 abiertas (2026-11-29) | Brief (contexto) |
| 6 | `composer audit` con 15 advisories en el `vendor/` local | Se reporta como entorno desactualizado del worktree, no como vulnerabilidad del paquete; la resolucion fresca del patching SM-PAT-2026-004 salio limpia. Hallazgo real: cotas minimas (SEC-007) → `/patching`. No se corrio `composer update` (no se modifica el entorno en un audit estatico) | Reglas duras 1 y 3 |
| 7 | Conversion a backlog/feature | Solo se dejan los comandos (seccion 4.6); no se ejecutan | Decision 4 del PE |
| 8 | Secreto en historial | No se encontro: `critical-incident: false` | Decision 5 del PE |
| 9 | Severidad de SEC-001 (Medio vs Alto) | Alto: es el camino por default, incluye ligas de un solo uso posiblemente vigentes y queda fuera del ARCO | Decision 6 del PE (escala del skill) |
| 10 | Fila en `docs/cosecha.md` | No se agrego: el formato del repo no registra audits (agave-sync indexa `docs/security/` directo) | Regla dura 3 |
| 11 | Suite de pruebas | No se corrio: no hubo supuestos que requirieran validarse en ejecucion (todos los hallazgos salen de la lectura del codigo) y no hay cambios de codigo | Regla dura 2 (opcional) |

## Supuestos

- Que las ligas de `secrets` sigan vigentes despues de un envio fallido depende de la app que las genera; no se puede determinar desde el SDK.
- Exposicion via Horizon: aplica solo si la app consumidora lo usa.
- GDPR no se evaluo: no se sabe si algun consumidor tiene usuarios en la UE.
- SEC-002 no depende del servidor: aunque el cuerpo real trajera un id, el middleware del SDK no lo compara con el header. No se leyo el codigo del servidor; el arreglo si toca el contrato espejo.
