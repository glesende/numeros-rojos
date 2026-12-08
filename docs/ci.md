# Calidad: la puerta del deploy

No hay pipelines de GitHub (ley de la organización; el workflow de la tarea #84 se quitó en la #650). **La única puerta es `make test-ci`**, que `make deploy` corre antes de pushear o taggear. Si falla, no se despliega. No corre sola en PR ni en push: correla antes de mergear.

## Qué controla `make test-ci`

| Paso | Qué hace | Bloquea |
|---|---|---|
| `make audit` | `composer audit --locked` y `npm audit` (los dos incluyen dependencias de desarrollo) | cualquier aviso, o si no se puede consultar a Packagist o npm |
| Backend | `phpunit` sobre un MySQL 8 efímero, con la imagen de producción más pcov (`docker/php/Dockerfile.ci`; pcov no va a producción) | tests que fallan |
| Cobertura | `backend/tests/check-coverage.php` sobre el reporte clover | **menos de 40 % de líneas** de `backend/app`, o reporte ilegible |
| Frontend | `npm ci && npm test && npm run build` en Node 20 | tests o build que fallan |

El resultado de la cobertura sale en la consola del deploy: `COBERTURA OK: líneas X% (cubiertas/total), mínimo 40%`. El umbral es `COVERAGE_MIN` en el `Makefile`: subirlo cuando la cobertura real lo permita; no bajarlo.

El rollback (`switch-color.sh`, `rollback-remote.sh`) no pasa por la puerta.

## Si la auditoría bloquea

Primero actualizar. Backend: `composer update <paquete> --with-all-dependencies --minimal-changes`, quedándose en parches si se puede (`--with <paquete>:~x.y.0`). Frontend: `npm audit fix` o subir la versión.

### Excepciones (sin parche disponible, o el aviso no aplica)

Siempre explícitas, con motivo, en un commit propio.

- **Composer:** `backend/composer.json` → `config.audit.ignore`: `{"<id del aviso>": "motivo; revisar AAAA-MM-DD"}`. No vence sola: hay que revisarla en la fecha anotada.
- **npm** (no permite ignorar por sí mismo): `frontend/audit-exceptions.json`:
  ```json
  { "GHSA-xxxx-xxxx-xxxx": { "reason": "sin parche; solo afecta al servidor de desarrollo", "review": "2027-01-15" } }
  ```
  Vale hasta la fecha de `review` inclusive; después vuelve a bloquear. La evalúa `frontend/scripts/check-audit.mjs`, que imprime cada excepción en la consola del deploy.

Hoy no hay ninguna excepción.

## Entre deploys

La métrica `avisos_composer` de la oficina mira a diario el contenedor activo de producción (alerta > 0). Los avisos de npm se ven en el siguiente `make test-ci`.

## Cobertura (medida el 2026-12-08, tarea #650)

- Backend: líneas **57,95 % (1775/3063)**.
- Frontend: tests con `node --test` (`frontend/tests/`), sin umbral de cobertura.

## Probado (2026-12-08, tarea #650)

`make deploy` en un clon desechable con un `origin` local. Salió con error y sin crear el tag en los cuatro casos: paquete de composer con avisos, dependencia npm de producción vulnerable, dependencia npm de desarrollo vulnerable y cobertura al 1,6 % (borrando tests). Con la excepción de composer o de npm cargada, `make audit` pasa.
