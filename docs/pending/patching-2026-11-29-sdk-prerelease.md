---
feature: none
tipo: captura-libre
subtipo: patching
titulo: Patching 2026-11 — sdk-prerelease
fecha: 2026-11-29
componente: smartmailto-lara-pkg (agavesoft/smartmailto)
branch: patching/2026-11-29-SM-PAT-2026-004-sdk-prerelease
autor: seoane@josesalomon.com
origen: agave-patching
modo: scan
proveedor: github
id: SM-PAT-2026-004
issue-id: SM-PAT-2026-004
issue-numero: ''
issue-creado: false                 # lo crea el PE (gh issue create bloqueado en headless)
dependabot-alertas: 0               # NO consultado: gh api del repo no estaba en el allowlist de la sesion
managers-detectados: [composer]
total-deps: 133                     # paquetes instalados (carril L13); 4 directas + 10 illuminate/* (via laravel/framework)
verdes: 2
amarillos: 0
naranjas: 2
rojos: 0
plan-aprobado: 2026-11-29 08:39 (politica del PE, America/Mexico_City)
grupos-aprobados: []
grupos-aplazados: [php-8.2-eol, laravel-12-eol, transitivas-pest]
estado: completado
---

# Patching 2026-11 — sdk-prerelease (SM-PAT-2026-004)

## Resumen ejecutivo

Primera ronda de patching del SDK (`agavesoft/smartmailto`), paso 1 de 4 del prerelease pedido por Jose el 2026-11-29. **Nada que aplicar**: las restricciones de `composer.json` ya admiten las ultimas versiones de todas las dependencias directas (Laravel 13.44.1, testbench 11.3.0, Pest 5.3.7, symfony/yaml 8.2.0, pint 1.32.3) y `composer audit` sale limpio en los dos carriles (Laravel 13 / PHP 8.4 y Laravel 12 / PHP 8.2). Las dos unicas versiones nuevas (phpunit 13.4.8, paratest 7.30.0) son transitivas y estan bloqueadas por Pest 5.3.7, que fija `phpunit <= 13.4.7`. El repo no versiona `composer.lock`, asi que no hay commit de dependencias. Pendiente para Jose: PHP 8.2 llega a EOL en 2026-12 y Laravel 12 sale de soporte de seguridad en 2027-02; retirarlos es breaking para consumidores (FF), asi que solo se documenta. Suite: 186/186 verde.

## Distribucion

| Categoria | N | Detalle |
|---|---|---|
| Verde | 2 | `phpunit/phpunit` 13.4.7 → 13.4.8, `brianium/paratest` 7.29.0 → 7.30.0 (transitivas, bloqueadas por Pest; ver abajo) |
| Amarillo | 0 | Ninguna dependencia directa tiene un major fuera de la restriccion |
| Naranja | 2 | PHP 8.2 (EOL 2026-12), Laravel 12 (seguridad hasta 2027-02) — carriles soportados del paquete |
| Rojo | 0 | Sin advisories (composer audit) |

Fuente EOL: tabla cacheada `agave-patching/references/eol-runtimes.md` (actualizada 2026-05-21). Las consultas en vivo a `endoflife.date` quedaron bloqueadas por permisos de la sesion, asi que no se verificaron en vivo. Laravel 13 no esta en la tabla cacheada (no clasificado contra tabla; lanzado en 2026-03, en soporte activo).

## Estado del manifiesto (escaneo)

| Paquete | Restriccion | Instalado L13/PHP 8.4 | Instalado L12/PHP 8.2 | Ultima |
|---|---|---|---|---|
| php | ^8.2 | 8.4.24 (local) | platform 8.2.0 | — |
| illuminate/* (laravel/framework) | ^12.0\|^13.0 | 13.44.1 | 12.74.0 | al dia |
| symfony/yaml | ^7.2\|^8.0 | 8.2.0 | 7.4.25 | al dia |
| orchestra/testbench (dev) | ^10.0\|^11.0 | 11.3.0 | 10.12.0 | al dia |
| pestphp/pest (dev) | ^3.0\|^4.0\|^5.0 | 5.3.7 | 3.8.7 | al dia |
| laravel/pint (dev) | ^1.18 | 1.32.3 | 1.32.3 | al dia |

`composer outdated -D`: vacio. `composer outdated` (arbol completo): solo phpunit y paratest.

## Plan aprobado

| Grupo | Libs incluidas | Decision | Razon |
|---|---|---|---|
| verdes-composer | phpunit 13.4.8, paratest 7.30.0 | no aplicable | `pestphp/pest v5.3.7 conflicts phpunit/phpunit (>13.4.7)`; paratest 7.30.0 requiere phpunit ^13.4.8. Pest ya esta en su ultima version. Sin lock versionado no hay nada que commitear |
| seguridad | — | no aplica | `composer audit` sin advisories en ambos carriles |
| majors | — | no aplica | Sin majors fuera de restriccion |
| php-8.2-eol | runtime | documentar (no aplicar) | Politica regla 4: no cambiar `require.php` |
| laravel-12-eol | illuminate ^12 | documentar (no aplicar) | Politica regla 4: no quitar versiones de Laravel soportadas |

## Grupos ejecutados

Ninguno con cambios de dependencias. Verificaciones ejecutadas:

#### Linea base L13 / PHP 8.4 (2026-11-29 08:36)

- `composer update` (sin lock versionado) → laravel/framework 13.44.1, pest 5.3.7, testbench 11.3.0.
- `composer audit`: sin advisories.
- Suite: 186 pruebas, 186 pasaron, 0 fallaron (2545 aserciones).

#### Carril consumidor L12 / PHP 8.2 (2026-11-29 08:37, temporal)

- `composer config platform.php 8.2.0` + `composer require laravel/framework:12.* orchestra/testbench:10.* --dev --no-update` + `composer update -W` → laravel/framework 12.74.0, pest 3.8.7, phpunit 11.5.56, symfony/yaml 7.4.25.
- `composer audit`: sin advisories.
- Suite: 186/186 verde.
- Limite: resuelto con `platform.php 8.2.0` pero ejecutado con el binario PHP 8.4. Prueba que las dependencias resuelven y la suite pasa, no que el codigo corre en un runtime 8.2 real (eso lo cubre la matriz de CI en el PR a main).
- `composer.json` restaurado con `git restore`; vendor regresado al carril L13.

## Grupos con problemas

Ninguno.

## Vulnerabilidades (composer audit)

| Momento | Carril | Advisories | Abandonados |
|---|---|---|---|
| Antes | L13 / PHP 8.4 | 0 | 0 |
| Antes | L12 / PHP 8.2 | 0 | 0 |
| Despues (sin cambios) | L13 / PHP 8.4 | 0 | 0 |

## Alertas Dependabot

**No consultadas.** `gh api repos/agavesoft/smartmailto-lara-pkg/dependabot/alerts` no estaba permitido en el allowlist de la sesion headless (el lanzador habilita `gh api` solo para el repo por defecto `smartmailto-lara-manager`). No se verifico si estan deshabilitadas en Settings. Fallback: `composer audit` limpio en ambos carriles. Pendiente para Jose/PE: consultar las alertas (o revisar si estan habilitadas) antes del security-audit.

## Alertas descartadas

Ninguna.

## Para proxima ronda

- **PHP 8.2 EOL (2026-12)** — Naranja. Recomendacion para Jose: planear el retiro de PHP 8.2 (`require.php` → `^8.3`) en un **major** del SDK coordinado con los consumidores (FF), porque es breaking. Esfuerzo en el SDK: bajo (cambiar restriccion + matriz CI); el costo esta en los consumidores. Pest 4+ y Laravel 13 ya requieren 8.3.
- **Laravel 12 seguridad hasta 2027-02** — Naranja limite. Recomendacion: retirar `^12.0` en ese mismo major cuando los consumidores esten en Laravel 13. Breaking; no se aplica.
- **PHP 8.5 en la matriz de CI** — recomendacion: agregar un carril PHP 8.5 / Laravel 13 a `.github/workflows/tests.yml` para detectar incompatibilidades temprano. No aplicado (politica regla 4).
- **phpunit 13.4.8 / paratest 7.30.0** — llegan solos cuando Pest publique una version que libere la restriccion; no requieren accion en `composer.json`.
- **Verificacion EOL en vivo** — la tabla cacheada del skill es de 2026-05-21; confirmar fechas en endoflife.date en la proxima ronda (recomendado: antes del release del SDK).
- Proxima ronda sugerida: 2027-02-27 (+90 dias), o antes si se decide el major de retiro de PHP 8.2.

## Decisiones del PE (politica)

| # | Pregunta del skill | Opciones | Decision aplicada | Regla | Razon |
|---|---|---|---|---|---|
| 1 | Re-invocacion: rama `patching/*` del mismo dia | retomar / nueva | inicio nuevo en la rama existente | brief (adaptaciones headless) | El PE creo la rama vacia; no habia marcador |
| 2 | Slug del patching | dependencias / near-eol-php / otro | `sdk-prerelease` | brief | Fijado por la rama del PE |
| 3 | Crear rama desde develop (fetch/checkout/pull) | ejecutar / saltar | saltar | brief | Ya en la rama correcta desde `8c5903c` |
| 4 | Como ejecutar (sub-grupos) | verdes / +naranjas / +amarillos / solo plan / personalizado | verdes + seguridad; nada aplicable | 1, 2, 8 | Las unicas verdes son transitivas bloqueadas por Pest; sin lock versionado no hay commit |
| 5 | PHP 8.2 Naranja: subir minimo | subir a ^8.3 / mantener y documentar | mantener y documentar | 4 | Subir el minimo es breaking para consumidores (FF) |
| 6 | Laravel 12 Naranja: quitar soporte | quitar / mantener y documentar | mantener y documentar | 4 | Quitar L12 es breaking |
| 7 | Verdes phpunit/paratest | forzar restriccion en require-dev / no tocar | no tocar | 2, 7 | Conflicto con Pest 5.3.7 (ultima); forzarlo romperia la resolucion. Subir cotas minimas seria scope creep |
| 8 | Dependabot no consultable | pedir permiso / fallback composer audit | fallback composer audit | 9 (resuelto con el brief) | El brief preve el fallback; se documenta como pendiente |
| 9 | Crear Issue retroactivo | crear / dejar al PE | dejar al PE | brief | `gh issue create` bloqueado; resumen apto para issue arriba |
| 10 | Transicionar alertas Dependabot | resolve / dismiss / nada | nada | brief | No hay alertas conocidas |
| 11 | Captura final (aprendizajes, backlog, hotfix, descartes) | — | ver Aprendizajes y Para proxima ronda; sin hotfix ni descartes | 1 | Sin CVE ni descartes |
| 12 | Desajuste `branch-alias` `2.5.x-dev` vs brief "develop = 2.2.x-dev" | corregir / no tocar | no tocar | reglas duras 4 | Guard de version (D-080/D-091): no se toca la version del componente; Jose decide |

## Guard de version

`composer.json` sin cambios en la rama (no hay campo `version`; `branch-alias` intacto en `2.5.x-dev`).

## Aprendizajes

- En una biblioteca sin `composer.lock` versionado, el patching se reduce a verificar que las restricciones admiten lo vigente y que cada carril soportado resuelve sin advisories; las transitivas no generan commit.
- Verificar el carril minimo (L12 + `platform.php 8.2.0`) en local es barato y detecta conflictos de resolucion que la matriz de CI solo veria en el PR a main (develop no tiene CI).
- Pest fija `phpunit` de forma exacta por version; las verdes de phpunit/paratest siempre van a depender de un release de Pest.
- El lanzador headless solo permite `gh api` para el repo por defecto; para paquetes hay que pasar `-Repo` o agregar el repo al allowlist si se quiere consultar Dependabot.

## Suite final

`correr-pruebas.ps1` (carril L13 / PHP 8.4), 2026-11-29 08:39: **186 pruebas, 186 pasaron, 0 fallaron** (2545 aserciones). Fallas nuevas: 0. Salida: `.headless-logs/sm-prerelease-sdk-patching/pruebas-20261129-083913.txt`.
