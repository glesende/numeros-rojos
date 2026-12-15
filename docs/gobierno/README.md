# Gobierno: análisis de las promesas de campaña (gestión 2026-2030)

Insumos y código del análisis que alimenta `/gobierno` (`government_proposals` / `government_commitments`).

- `analysis.py`: las 139 promesas unificadas a mano. Cada una tiene sus fuentes (`S##` = diapositiva del video, `W#` = propuesta N de la web de Lista Roja, `E###` = idea oficial N.º ### relevada por eleccionesrojo.com) y sus compromisos (`C`) u objetivos (`G`). Si no tiene ninguno, lleva el motivo por el que es no verificable. Los criterios son los de la skill `election-proposals-commitments`.
- `build.py`: arma el JSON de fuentes de cada promesa, genera el SQL de carga y achica las diapositivas a `frontend/public/gobierno/slides/`.
- `fuentes/er_oficiales.json`: las 214 ideas oficiales de https://eleccionesrojo.com/listas/nakis/ (leídas el 15/12/2026), con cita, medio, fecha, link al minuto y copia archivada.
- `fuentes/lr_props.json`: las 12 propuestas de https://agrupacionlistaroja.com.ar/ (colección `proposals` de su Firestore público).
- El video de la plataforma es https://www.youtube.com/watch?v=Pio6OxYONKQ. Las diapositivas se extrajeron con ffmpeg por cambio de escena.

Regenerar: `python3 -I build.py <dir con web/ y video/slides/> frontend/public/gobierno/slides gobierno.sql gobierno.json`. El SQL borra y recarga **todas** las promesas, incluidos los estados de cumplimiento: después de la primera carga no se vuelve a correr en producción. Desde ahí, los estados se editan en `/admin/gobierno`.

**Después de la carga inicial**, los datos de producción se apartaron de `analysis.py`:
- Por decisión del usuario se borraron las promesas no verificables que solo aparecían en entrevistas (55): son comentarios al pasar, no compromisos.
- El admin, además, borró a mano algunas promesas y compromisos.

Desde entonces, la fuente de verdad es la base de producción, que se edita en `/admin/gobierno`, y no este script.
