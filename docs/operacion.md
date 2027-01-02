# Operación en producción (runbook)

Sin secretos: están en `.env.prod` del VPS. Lo ejecuta el ingeniero de la compañía de forma autónoma desde la PC de la oficina (hay clave SSH sin passphrase al VPS, Docker local y `.env.local` con `SERVER=ubuntu@148.113.207.54`, `DEPLOY_PATH=/home/ubuntu/projects/numeros-rojos`). Nada de esto requiere al CEO.
Verificado el 2026-10-30. **Desde la tarea #143 producción corre blue/green** (deploy sin corte; diseño y ensayo en `docs/bluegreen.md`). El restore de DB no se ensayó.

## Estado actual
VPS único compartido. **Datos:** proyecto compose `numeros-rojos` (`docker-compose.data.yml`): `numeros-rojos-{mysql,redis}-1` (mysql 3309 y redis 16379 en 127.0.0.1; nunca se recrean en un deploy), volúmenes `numeros-rojos_mysql-data`, `storage-data`, `storage-logs`. **App, dos colores:** `nr-blue-{api,frontend}-1` (127.0.0.1:8085/3005) y `nr-green-{api,frontend}-1` (127.0.0.1:8185/3105); uno sirve y el otro queda arriba como rollback. nginx del host: `/etc/nginx/conf.d/nr-active-color.conf` (generado por `switch-color.sh`, define `upstream nr_api` / `nr_front`) y el sitio `/etc/nginx/sites-enabled/numerosrojos.net` apunta a esos upstreams (backup del original: `~/numerosrojos.net.bak-pre-bluegreen` en el VPS). Color activo: `cat ~/projects/numeros-rojos/.bluegreen/active` o `curl -s https://numerosrojos.net/api/color.txt`. Versión: ver `git describe --tags` en el VPS (Laravel 13.45, PHP 8.4.27).

## Deploy (`make deploy TAG=x.y.z`)
Precondiciones: copia limpia de `main` (no el checkout local con trabajo sin commitear: el target aborta si hay cambios trackeados sin commitear), Docker andando, `.env.local` con `SERVER` y `DEPLOY_PATH`.
1. TAG = siguiente semver: `git fetch --tags; git tag --sort=-v:refname | head -1`.
2. Mirar si trae migraciones: `git diff --stat <último-tag>..main -- backend/database/migrations`. El backup lo hace el propio deploy (paso 4); si hay una migración destructiva, revisá además que el `down()` sea reversible.
3. `make deploy TAG=x.y.z` (`make -n deploy TAG=x.y.z` muestra qué haría). Orden: mergea/actualiza `main` → **`make test-ci`** (la única puerta de calidad, ver `docs/ci.md`: audita dependencias; construye la imagen del api, levanta un MySQL efímero con `numeros_rojos_testing`, corre phpunit y exige 40 % de cobertura de líneas; luego `npm ci && npm test && npm run build` del frontend; ~1-3 min) → **si falla, no se pushea, no se taggea y no se despliega** → push de `main` y del tag anotado → en el VPS `scripts/deploy-bluegreen.sh`.
4. `scripts/deploy-bluegreen.sh <TAG>` (en el VPS, `PREV_REF` = commit anterior; detalle en `docs/bluegreen.md`): guardas → `check-migrations-compat.sh` (aborta ante migración incompatible hacia atrás) → `scripts/backup-db.sh` (dump validado; si falla, no se despliega) → **build del color inactivo** (el activo sigue sirviendo) → `up -d` → `migrate --force` → **smoke directo al color nuevo** por su puerto → `switch-color.sh` (nginx -t + reload graceful, scheduler traspasado) → verificación pública (si falla, **revierte solo** al color anterior) → `image prune` y `besoccer:warm-cache` (no bloqueante). Cualquier falla antes de conmutar deja el tráfico donde estaba: 0 cortes. **No desplegar a menos de 2 min de las 03:00, 03:10 y 04:00 de Argentina (06:00, 06:10, 07:00 UTC), todos los días** (hueco de ~3-6 s sin scheduler).
5. **Smoke test** (espera hasta `SMOKE_TIMEOUT`=120 s cada chequeo), primero directo al color nuevo y luego por la URL pública: home 200; `/api/` con `"status":"running"`; `/api/api/v1/contracts/stats` 200 (toca la base); `color.txt`; `schedule:work` en exactamente un contenedor (el activo).
6. Las migraciones **no** se revierten solas (ver Rollback B/C). El tag queda pusheado aunque el deploy falle: el siguiente intento usa un tag nuevo.
7. Verificar (abajo) y registrar en la tarea tag y resultado.

> **Migraciones:** durante un deploy ambas versiones corren contra la misma base (la vieja queda de rollback). Regla expand/contract: nada de drop/rename/change de columnas o tablas en la misma release que deja de usarlas (dos releases). Ver `docs/bluegreen.md > Migraciones`.
> **Vuelta atrás a la arquitectura anterior (stack único):** `docs/bluegreen.md > Vuelta atrás total`. `scripts/deploy-remote.sh` queda para ese caso y se niega a correr mientras `.bluegreen/active` sea blue|green.

## Verificación
- `curl -s -o /dev/null -w '%{http_code}\n' https://numerosrojos.net/` → 200
- `curl -s https://numerosrojos.net/api/` → `{"name":"Números Rojos API",…,"status":"running"}`
- `curl -s -o /dev/null -w '%{http_code}\n' https://numerosrojos.net/api/api/v1/contracts/stats` → 200
- `ssh ubuntu@148.113.207.54 'cd ~/projects/numeros-rojos && git describe --tags --exact-match && cat .bluegreen/active && docker ps --format "{{.Names}} {{.Status}}" | grep -E "numeros-rojos-|nr-"'` → tag desplegado, color activo y 6 contenedores Up (mysql y redis healthy; api+frontend de ambos colores).
- **Scheduler:** corre solo en el color activo: `C=$(cat ~/projects/numeros-rojos/.bluegreen/active); docker exec nr-$C-api-1 sh -c 'ps | grep [s]chedule:work'` (1 proceso; el otro color 0) y `docker exec nr-$C-api-1 php artisan schedule:list` (3 comandos BCRA). Lo verifica solo el deploy, pero mirarlo tras cada uno.
- Datos al día: `select max(quote_date) from usd_quotes` (normalmente ≤ ~6 días de atraso).

## Rollback
Se ejecuta en el VPS (`ssh $SERVER`, `cd $DEPLOY_PATH`) sin pedir permiso. Un deploy fallido ya se revierte solo (paso 4); esto es para volver atrás una versión que pasó el smoke pero está mal.
- **A. Solo código, instantáneo:** `scripts/switch-color.sh <color-anterior>` (el color anterior sigue arriba hasta el próximo deploy; `cat .bluegreen/active` dice cuál es el actual). Reconmuta nginx (graceful, 0 cortes) y traspasa el scheduler; no conmuta a un color que no pasa el smoke. Ensayado en producción (abajo).
- **A'. Solo código, a un tag concreto:** `scripts/rollback-remote.sh <TAG_ANTERIOR>` (solo tags ≥ 1.42.0): redespliega el tag con `deploy-bluegreen.sh` en el color inactivo y conmuta. No usar `make deploy` (crea un tag nuevo).
- **B. Código + migraciones reversibles:** `scripts/rollback-remote.sh <TAG_ANTERIOR> --migrations`: antes corre `migrate:rollback --force` (última tanda = la del último deploy) desde el color activo (que aún tiene esos archivos) y luego redespliega el tag. Ojo: entre el rollback de la migración y la conmutación el color activo corre código nuevo contra el esquema viejo; si el `down()` borra columnas/tablas con datos, usar C.
- **C. Migración irreversible o datos dañados:** parar ambos colores (`docker compose -p nr-<color> -f docker-compose.bluegreen.yml --env-file .env.prod stop api`, para el activo y el otro); `scripts/restore-db.sh --prod <dump>` (`ls -t ~/backups/numeros-rojos`; el deploy deja un dump justo antes de cada release); luego `scripts/rollback-remote.sh <TAG_ANTERIOR>`. Los datos posteriores al dump se pierden; las tablas nuevas de la release quedan huérfanas (borrarlas a mano antes de re-desplegar). Ver `docs/backups.md`.

### Ensayado (tarea #81, 2026-10-29; stack único anterior a blue/green)
En un stack aislado en la PC de la oficina (`docker-compose.prod.yml` real, proxy nginx local imitando el del host, datos vacíos migrados). **No se tocó producción en el ensayo.**
- Deploy exitoso: backup → build → up → migrate → smoke OK. Corte medido con un sondeo de `contracts/stats` cada 1 s: **~3 s de 502** (recreación del api) en vez de minutos.
- Build roto (error de composer): el build falla, **producción siguió sirviendo 200** durante todo el intento.
- Falla en runtime (`/api/` lanza excepción): el smoke detectó el fallo, el script volvió solo a la versión anterior y el smoke volvió a pasar (~30 s con `SMOKE_TIMEOUT=20`; ~6 s de 502 en total); salió con código 1.
- `rollback-remote.sh <tag>` manual: OK, verificado por el smoke.
- No ensayado: restore de DB real (ver `docs/backups.md`) ni `--migrations` (no hay migraciones reversibles pendientes que probar).

## Backup de la base
Hay cron diario (`scripts/backup-db.sh`, 03:35 en el VPS) y el deploy hace un dump antes de cada release. Dump manual adicional (las credenciales quedan en el servidor):
```
ssh ubuntu@148.113.207.54 'mkdir -p ~/backups/numeros-rojos && cd ~/projects/numeros-rojos && docker compose -f docker-compose.prod.yml --env-file .env.prod exec -T mysql sh -c "mysqldump -u root -p\$MYSQL_ROOT_PASSWORD --single-transaction --routines \$MYSQL_DATABASE" | gzip > ~/backups/numeros-rojos/pre-<TAG>-$(date +%F-%H%M).sql.gz && gzip -t ~/backups/numeros-rojos/*.gz && ls -la ~/backups/numeros-rojos'
```
Base chica: ~1,5 MB, ~5.000 filas (casi todo `usd_quotes`). Restore: con `api` parada, `gunzip -c dump.sql.gz | docker compose … exec -T mysql sh -c 'mysql -u root -p$MYSQL_ROOT_PASSWORD $MYSQL_DATABASE'`. Parkium tiene `scripts/backup-db.sh`, `restore-db.sh`, `backup-age.sh` y cron en el VPS para copiar como modelo.

## Logs
No salen por `docker logs` (casi vacío). Dentro del contenedor: `docker exec nr-$(cat ~/projects/numeros-rojos/.bluegreen/active)-api-1 tail -n 100 /var/log/php-fpm/error.log` (access log de php-fpm y errores de PHP), `/var/log/php-fpm/scheduler.log`, `/var/log/nginx/error.log` (este no persiste), `storage/logs/bcra-*.log`. Desde la tarea #82, `/var/log/php-fpm` y `storage/logs` son volúmenes y sobreviven al redeploy (`storage-logs` compartido por los dos colores; `php-logs` uno por color, `nr-<color>_php-logs`: `scheduler.log` está en el del color que corrió el scheduler); supervisor rota a 10 MB x 3. nginx del host: `/var/log/nginx/` en el VPS.

**Secretos en logs (tarea #653):** los canales de log (`backend/config/logging.php`) usan `App\Logging\RedactingLineFormatter`, que enmascara como `***` los parámetros de URL y campos con nombre de secreto (`key`, `token`, `password`, `*_api_key`…), también dentro de excepciones. Un canal nuevo tiene que declarar ese `formatter`. No cubre lo que se escriba sin pasar por Monolog (`echo`, errores fatales de PHP). No registrar secretos con otros nombres o formatos.

## Procesos automatizados y cómo saber que funcionan
Tabla en `CLAUDE.md`. Monitoreo en la oficina (`config/proyectos/numeros-rojos.toml`): contenedores (≥4 con `numeros-rojos-*`, `nr-blue-*`, `nr-green-*`; en régimen son 6), scheduler vivo (suma de `schedule:work` en `nr-blue-api-1` y `nr-green-api-1`: debe ser 1), días desde la última cotización (alerta > 12), días sin una sincronización exitosa (`bcra_sync_diaria_atraso`, alerta > 2), antigüedad de datos por sección (abajo). Las sincronizaciones dejan latido en la tabla `scheduled_job_runs` (inicio/fin/estado/exit_code de cada `bcra:sync-*`, también manuales). Consulta: `docker exec numeros-rojos-mysql-1 sh -c 'mysql -uroot -p$MYSQL_ROOT_PASSWORD $MYSQL_DATABASE -e "select command,status,started_at,finished_at from scheduled_job_runs order by id desc limit 10"'`. Métricas de la oficina: `php artisan bcra:heartbeat failed` (alerta > 0) y `stale-days` (alerta > 2; días desde el último éxito del más atrasado de los tres comandos, 0 si aún no hay ejecuciones registradas). El detalle del error de una corrida fallida está en `storage/logs/bcra-*.log`. Ejecución manual: `docker exec nr-$(cat ~/projects/numeros-rojos/.bluegreen/active)-api-1 php artisan bcra:sync-quotes` (escribe en la base: backup antes).

### Horarios y correos de las sincronizaciones BCRA
Corren **todos los días** (`backend/bootstrap/app.php`) en hora de `app.timezone` = `America/Argentina/Buenos_Aires` (UTC-3, sin horario de verano). El contenedor, la base y el host están en UTC, pero `scheduled_job_runs` guarda la hora de Argentina.

| Comando | Argentina | UTC | Mail a `ADMIN_EMAIL` |
|---|---|---|---|
| `bcra:sync-debts` | 03:00 | 06:00 | con filas nuevas o si falla |
| `bcra:sync-checks` | 03:10 | 06:10 | con filas nuevas o si falla |
| `bcra:sync-quotes` | 04:00 | 07:00 | solo si falla |

Sin novedades no llega nada: que el proceso sigue vivo se ve en `scheduled_job_runs` y en las métricas, no en el correo. En `storage/logs/bcra-*.log`:
- `bcra.sync.mail` (una por corrida): `sent` y `why`.
- `bcra.sync.new_rows`: las filas nuevas de la corrida.
- `bcra.sync.failed`: motivo resumido del fallo.
- `bcra.sync.news_not_sent`: había novedades y el mail no salió. La corrida queda `failed`; las filas ya están guardadas y la próxima no las avisa, así que hay que informarlas a mano desde `rows` de esa línea.
- `bcra.sync.mail_failed`: tampoco salió el aviso de fallo (queda la alerta `bcra_sync_fallidas`).

La alerta `bcra_sync_fallidas` mira la última corrida de cada comando: un fallo puntual se apaga solo con el éxito del día siguiente.

### Guardados de X del CEO → #proj-numeros-rojos (tarea #789)
`xbookmarks:sync` corre **cada hora al minuto 5** (hora de Argentina) y publica en Slack cada guardado nuevo de la cuenta de X del CEO (autor, texto completo, enlace, fecha, imágenes y post citado). Criterios de qué se carga después: `docs/carga-desde-x.md`. Éxito: un guardado aparece en el canal en menos de 65 min, una sola vez.

- **Cómo funciona:** API oficial `GET /2/users/{id}/bookmarks` (`max_results=20`, OAuth 2.0 PKCE, scopes `bookmark.read tweet.read users.read offline.access`). Cada guardado nuevo se persiste en `x_bookmarks` (con el mensaje armado) **antes** de enviarlo: si Slack falla queda `pending` y se reintenta cada hora sin perderlo ni duplicarlo (tras 2 fallos con un mensaje rechazado se manda una versión solo texto+enlace). La **primera corrida** recorre todo lo guardado y lo marca `baseline` sin enviarlo. Tokens en `x_bookmark_connections`, cifrados con `X_BOOKMARKS_TOKEN_KEY` (no con `APP_KEY`, que producción no define); X rota el refresh token en cada renovación y se guarda al instante.
- **Sin credenciales o sin autorización el comando sale bien sin hacer nada** ("Inactivo" en `storage/logs/xbookmarks.log`): se puede desplegar antes de tenerlas.
- **Alta (una vez):**
  1. El CEO crea una app en developer.x.com (proyecto con acceso a la API v2; tipo *Web App / confidential client*) con OAuth 2.0 activado y **Callback URI** = `https://numerosrojos.net/api/api/v1/x-bookmarks/callback`. Necesitamos de esa app `Client ID` y `Client Secret` (pasados por un canal privado, **nunca** por Slack público ni el repo).
  2. Un webhook entrante de Slack para #proj-numeros-rojos (Slack → Apps → Incoming Webhooks). Es un secreto.
  3. En el VPS, en `~/projects/numeros-rojos/.env.prod`: `X_BOOKMARKS_CLIENT_ID`, `X_BOOKMARKS_CLIENT_SECRET`, `X_BOOKMARKS_REDIRECT_URI` (mismo valor que el callback), `X_BOOKMARKS_SLACK_WEBHOOK_URL` y `X_BOOKMARKS_TOKEN_KEY=base64:$(openssl rand -base64 32)`. Redeploy (o recrear el contenedor `api`) para que las tome.
  4. `docker exec nr-$(cat ~/projects/numeros-rojos/.bluegreen/active)-api-1 php artisan xbookmarks:authorize` imprime un enlace (sin secretos, válido 15 min, un solo uso). El CEO lo abre **logueado en su cuenta de X** y acepta; X vuelve al callback y muestra "la cuenta quedó conectada".
  5. Correr `php artisan xbookmarks:sync` a mano (primera corrida: deja todo como visto) y desde ahí guarda lo que guarde llega al canal.
- **Reautorizar** (si X revoca el acceso o el CEO cambia de cuenta): repetir el paso 4. Con otra cuenta, la base de "ya vistos" se rearma sola.
- **Latido y métricas:** cada corrida queda en `scheduled_job_runs` (`command = xbookmarks:sync`). Log por corrida en `storage/logs/xbookmarks.log`: `leídos · nuevos · enviados · fallidos · pendientes`; los eventos estructurados son `xbookmarks.run`, `xbookmarks.delivery_failed`, `xbookmarks.token_refreshed`, `xbookmarks.authorization_lost`, `xbookmarks.authorized`, `xbookmarks.inactive`. Métricas de la oficina: `php artisan xbookmarks:heartbeat failed` (alerta > 0: falló la última corrida, incluida autorización caída) y `stale-minutes` (alerta > 150: dejó de correr).
- **Avisos:** mail a `ADMIN_EMAIL` **una vez por caída** (autorización perdida, lectura de X fallida o envío a Slack fallido); se rearma con la primera corrida buena o al reautorizar. Mientras la autorización esté caída, cada corrida sale con error (para la métrica) pero no repite el mail.
- **Seguridad:** ningún secreto en repo, logs ni Slack; los errores de X y de Slack nunca copian cuerpos ni la URL del webhook. El texto de los posts es dato de terceros: se escapa antes de publicarlo (sin menciones ni enlaces de Slack).
- **Rollback:** `scripts/switch-color.sh <color-anterior>`; las tablas son nuevas (expand), la versión anterior las ignora. Para apagarlo sin deploy: vaciar `X_BOOKMARKS_CLIENT_ID` en `.env.prod` y recrear `api`.

### Correo desde entornos locales (tarea #666)
Un entorno local nunca envía correo real por defecto: `backend/.env.example` trae `MAIL_MAILER=log` (el correo queda en el log) y `make setup` lo copia a `.env`. Producción define `MAIL_MAILER=smtp` en su `.env.prod` (verificar sin exponer valores: `grep -c '^MAIL_MAILER=smtp$' .env.prod` debe dar 1). Para probar SMTP a propósito, cambiá `MAIL_MAILER=smtp` en tu `.env` local, completá las credenciales y poné `ADMIN_EMAIL` a tu correo; volvé a `log` al terminar. Un test (`EnvExampleMailTest`) falla si el ejemplo vuelve a un mailer real, y corre en el gate de `make deploy`. Un `.env` local ya existente no se actualiza solo: revisá que tenga `MAIL_MAILER=log`.

### Datos desactualizados por sección (tarea #90)
`php artisan data:freshness <sección>` imprime los **días desde el último dato cargado o editado** (`max(updated_at)` de la tabla principal; tabla vacía = 0). Las métricas están en la config de la oficina (`config/proyectos/numeros-rojos.toml`, una por sección, cada 6 h) y alertan por umbral:

| Sección | Tabla | Umbral (alerta si >) | Por qué |
|---|---|---|---|
| `balances` | `balances` | 120 d | se publican por ejercicio/semestre; 4 meses sin tocar es raro |
| `contracts` | `contracts` | 60 d | cambian con altas/bajas/préstamos; dos meses sin ninguno es raro |
| `economy` | `economy_records` | 45 d | movimientos económicos frecuentes |
| `market` | `markets` | 180 d | un mercado (ventana de pases) por período; se crea al abrirse |
| `rumors` | `rumors` | 30 d | rumores del mercado; deben cargarse seguido mientras hay ventana |

Estado al 2026-10-29: balances 44 d, contracts 7 d, economy 9 d, market 152 d, rumors 58 d → **rumores ya está en alerta** (último dato 2026-09-01). Sirve de señal: hay que cargar datos (fuera del alcance de la métrica). Los umbrales son una estimación inicial; ajustarlos en el `.toml` si dan falsas alarmas (en la ventana de pases baja el de rumores). Una edición cualquiera cuenta como dato nuevo; las tablas vacías no alertan. Consulta manual: `docker exec numeros-rojos-api-1 php artisan data:freshness rumors`.

## Analítica
Única fuente: Google Analytics 4 (`VITE_GA_MEASUREMENT_ID` en `.env.prod`; `usePageTracking` envía `page_view` con `page_location` completo, así GA toma los `utm_*`). Desde la tarea #120 no hay métricas propias: se eliminaron `/admin/uso`, los endpoints `analytics/*`, los modelos y `analytics:prune`. La migración `2026_10_30_000002_drop_own_analytics_tables` borra `page_views` y `visit_origins`; su `down()` recrea solo la estructura, los datos solo se recuperan del dump que deja el deploy (Rollback C).

## Qué requiere al CEO
Nada del flujo de deploy. Sí: credenciales que solo él tenga (BeSoccer, SMTP) si hay que rotarlas, y decidir rotar el `JWT_SECRET` (cierra la sesión del admin).
