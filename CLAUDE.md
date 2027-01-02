# Números Rojos — contexto para agentes

Punto de entrada. Detalle de operación en `docs/operacion.md`; backlog de la admisión en `docs/backlog-inicial.md`; cómo cargar datos a partir de posts de X en `docs/carga-desde-x.md`.
Última verificación: 2026-10-29 (Admisión). Lo que no se pudo verificar está marcado **[sin verificar]**.

## Producto
Portal de transparencia del Club Atlético Independiente (Argentina): economía (cobros/pagos, deudas bancarias, cheques rechazados, balances), contratos de jugadores, derechos, rumores/mercado, gobierno (promesas de campaña de la gestión y su cumplimiento, `/gobierno`; reemplazó a "Elecciones", cuyas tablas y API quedan hasta un release posterior), cotizaciones USD. Público: socios e hinchas (lectura abierta); un admin carga y edita datos. Está **en producción y activo** en https://numerosrojos.net (tag `1.38.0`, 2026-10-22). Open source (MIT), pensado para replicarse en otros clubes.

## Arquitectura
- **Backend** `backend/`: Laravel 13.45 / PHP 8.4 (migrado desde Lumen en 1.38.0; la estructura de `routes/api.php` y `bootstrap/app.php` aún es estilo Lumen). Auth admin con JWT (`tymon/jwt-auth`). MySQL 8, Redis 7. API pública bajo `/api/v1` (rutas en `backend/routes/api.php`).
- **Frontend** `frontend/`: React 18 + Vite 5 + Tailwind 3.4 + Recharts. `src/pages`, `components`, `api/endpoints.js`, `context/AuthContext`.
- **Contenedores** (`docker-compose.prod.yml`): `api` (nginx + php-fpm + **scheduler** bajo supervisord), `frontend` (nginx con el build), `mysql`, `redis`.
- **Integraciones externas:** API del BCRA (deudas, cheques rechazados, cotizaciones USD), BeSoccer (stats; opcional, caché en Redis), SMTP (contacto), Google Analytics (`VITE_GA_MEASUREMENT_ID`), monitor de cuentas de X (`MonitorXAccountsCommand`, hoy deshabilitado en el scheduler).
- **Procesos automatizados** (`backend/bootstrap/app.php`, los dispara `php artisan schedule:work` dentro del contenedor `api`, sin cron del host):
  | Comando | Cuándo | Qué hace |
  |---|---|---|
  | `bcra:sync-debts` | diario, 03:00 | deudas bancarias del club |
  | `bcra:sync-checks` | diario, 03:10 | cheques rechazados |
  | `bcra:sync-quotes` | diario, 04:00 | cotizaciones USD (`usd_quotes`) |
  | `xbookmarks:sync` | cada hora, minuto 5 | guardados de X del CEO → Slack #proj-numeros-rojos; inactivo sin credenciales (`docs/operacion.md`) |

  Horas de Argentina (`app.timezone` = `America/Argentina/Buenos_Aires`; en UTC, 06:00 / 06:10 / 07:00).
  **Correo a `ADMIN_EMAIL`** (pedido del CEO, 2026-12-08): deudas y cheques solo si hay filas nuevas; los tres si fallan; cotizaciones nunca por datos nuevos.
  Los logs de cada uno van a `storage/logs/bcra-*.log` (volumen `storage-logs`, persiste entre deploys; los de php-fpm y del scheduler, en el volumen `php-logs` → `/var/log/php-fpm/`).
  **Latido:** cada ejecución de un `bcra:sync-*` (programada o manual) queda en la tabla `scheduled_job_runs` (inicio, fin, `status` running/success/failed, `exit_code`; listener `App\Support\RecordScheduledJobRun`). `php artisan bcra:heartbeat failed|stale-days` imprime la métrica que lee el monitoreo de la oficina.
- Tarjetas para compartir (og:tags + imagen por balance/contrato/lista): ver `docs/compartir.md`.
- Hay además comandos `voto:*` y `docker/belenios` (prototipo de voto remoto, rama `voto-remoto`, **no está en `main` ni en producción**).

## Desarrollo local
- `make setup && make build && make up && make migrate && make seed` (Docker). Frontend http://localhost:5173, API http://localhost:8080. Admin de dev: `admin@numerosrojos.ar` / `password` (solo local; en producción **no** rige: verificado).
- Tests: `make test` (PHPUnit 12 en el contenedor `api`; 3 archivos en `backend/tests/Feature`: Auth, AdminCrud, PublicEndpoints; usan la BD `numeros_rojos_testing`, que crea `docker/mysql/init.sql`). **[sin verificar: no se corrieron en la admisión]**
- Frontend: `npm run build` (en `frontend/`). No hay linter ni tests de frontend.
- **El checkout local `/home/glesende/development/numeros-rojos` puede estar en una rama de trabajo con cambios sin commitear (al 2026-10-29: `voto-remoto`, 9 archivos modificados, del CEO). No lo toques ni lo descartes; trabajá en un `git worktree` de `origin/main`.**

## Producción
Resumen; paso a paso en `docs/operacion.md`.
- VPS `ubuntu@148.113.207.54` (compartido con otros proyectos), código en `/home/ubuntu/projects/numeros-rojos` (checkout del tag, HEAD detached), secretos en `.env.prod` (sin versionar). nginx del host + certbot: `numerosrojos.net` → `/api` y resto van a los upstreams `nr_api` / `nr_front` (`/etc/nginx/conf.d/nr-active-color.conf`, generado por `scripts/switch-color.sh`) que apuntan al color activo (blue 8085/3005 o green 8185/3105). Contenedores: `nr-{blue,green}-{api,frontend}-1` y `numeros-rojos-{mysql,redis}-1`.
- Deploy: `make deploy TAG=x.y.z` (usa `.env.local`: `SERVER`, `DEPLOY_PATH`). Corre `make test-ci` (aborta si falla), hace backup, construye y prueba el color inactivo, y conmuta nginx sin corte (`scripts/deploy-bluegreen.sh`; revierte solo si falla). Rollback instantáneo: `scripts/switch-color.sh <color-anterior>`. Detalle en `docs/operacion.md`.
- Deploy blue/green sin caída: **adoptado en producción** (tarea #143, 2026-10-30); diseño, medición y vuelta atrás en `docs/bluegreen.md`. Regla de migraciones expand/contract (no drop/rename en la misma release).
- Verificación: `https://numerosrojos.net/` → 200; `https://numerosrojos.net/api/` → JSON `{"status":"running"}`; `https://numerosrojos.net/api/api/v1/contracts/stats` → 200.
- Logs: `docker logs nr-<color-activo>-api-1` casi no muestra nada útil; los reales están en el contenedor (`/var/log/php-fpm/{access,error,scheduler}.log` y `storage/logs/`, ambos en volúmenes persistentes desde 2026-10-29; `/var/log/nginx/` no).
- Backup de la base: cron diario 03:35 y dump antes de cada deploy (`scripts/backup-db.sh`, `docs/backups.md`).
- Monitoreo: `config/proyectos/numeros-rojos.toml` en la oficina (sitio, API, contenedores, scheduler vivo, antigüedad de cotizaciones).

## Convenciones
- Ramas por tarea `task-NNNN-slug`; el historial es de commits en español, tags semver anotados por release. Trabajo directo a `main` solo para documentación.
- Colores y estilos: tokens centralizados en `tailwind.config.js` / clases `badge-*`; no hardcodear colores (hubo varias tareas de migración a tokens).
- Textos de UI en español rioplatense.

## Salud del proyecto
- Calidad: **sin pipelines de GitHub**; la única puerta es `make test-ci`, que corre en `make deploy` (auditoría composer y npm, tests de backend con cobertura mínima de 40 % de líneas, tests y build del frontend). Detalle y excepciones en `docs/ci.md`.
- Backups diarios en el VPS (`docs/backups.md`); monitoreo de procesos y datos en `docs/operacion.md`.
- Deuda: `docker-compose.yml` de dev expone credenciales por defecto.
