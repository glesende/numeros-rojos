"""Arma el dataset de /gobierno (fuentes + compromisos) y genera el SQL de carga.

Uso: python3 -I build.py <dir_promesas> <dir_public_slides> <out.sql> <out.json>
"""
import json
import re
import sys
from pathlib import Path

sys.path.insert(0, str(Path(__file__).parent))
from analysis import PROPOSALS, GOB, ECO, FUT, JUV, INF, SOC, COM  # noqa: E402

base, slides_out, out_sql, out_json = map(Path, sys.argv[1:5])

YT = 'https://www.youtube.com/watch?v=Pio6OxYONKQ'
YT_ARCHIVE = 'https://web.archive.org/web/20261118022317/https://www.youtube.com/watch?v=Pio6OxYONKQ'
LR = 'https://agrupacionlistaroja.com.ar/'
LR_ARCHIVE = 'https://web.archive.org/web/20260930103351/https://agrupacionlistaroja.com.ar/'
ER = 'https://eleccionesrojo.com/listas/nakis/'

# Diapositivas del video de la plataforma: segundo de inicio y texto (transcripción de la imagen).
SLIDES = {
    'S04': (65, 'El cambio de modelo', 'ORDEN: "Sin conflictos de interés, ningun dirigente pone dinero de su bolsillo para luego recuperarlo". PROFESIONALISMO: "Equipos especializados en cada área de gestión del Club". PLANIFICACIÓN: "Objetivos de corto, mediano y largo plazo, sin improvisación".'),
    'S05': (92, 'Cuatro medidas', '01 AUDITORÍA GENERAL: "Diagnóstico financiero, patrimonial y contractual integral al inicio de la gestión". 02 NUEVO MODELO DE GESTIÓN: "Dirigentes y profesionales especializados, con software de gestión y KPIs". 05 PROGRAMA DE TRANSPARENCIA: "Portal público en Rojo Play con ingresos, egresos, rendición periódica y reglamento de contrataciones". 11 MODIFICACIÓN DEL ESTATUTO: "Reforma integral, participativa, con mayor responsabilidad dirigencial".'),
    'S06': (146, 'Estructura profesional de inferiores a Primera', '"Proyecto de Fútbol Integral con una línea de 9na a 1ra, contemplando una inyección económica inicial para el armado del plantel profesional en la inmediatez". Director Deportivo (máxima autoridad futbolística), Secretario Técnico (análisis de plantel y metodología común), Depto. de Scouting (observación, estadística e informes), Depto. de Análisis de Rendimiento (análisis técnico y táctico), Depto. de High Performance (monitoreo, análisis e indicadores).'),
    'S07': (190, 'Director Deportivo: Damián Albil', 'Presenta a Damián Albil como Director Deportivo, con sus responsabilidades y trayectoria.'),
    'S08': (227, 'Secretario Técnico: Jorge "El Profe" Fleitas', 'Presenta a Jorge "El Profe" Fleitas como Secretario Técnico.'),
    'S09': (263, 'Director General de Divisiones Inferiores: Hermes Desio', 'Presenta a Hermes Desio como Director General de Divisiones Inferiores (metodología, coordinación y evaluación).'),
    'S10': (294, 'Formar jugadores, formar personas', 'Técnica, táctica, física, educativa, emocional y entorno: "Desarrollo integral... con neurociencia, psicopedagogía y seguimiento individual".'),
    'S11': (338, 'Rojo Play App', 'App oficial del club: Trámites (pagos, turnos, actividades), Beneficios, Comunicación y Transparencia ("Portal público de ingresos, egresos y obras").'),
    'S12': (368, 'Independiente Yo Te Sigo', '"Sistema organizado de viajes y una red federal de peñas, con beneficios exclusivos para socios en todo el país y el exterior".'),
    'S13': (385, 'Semana Roja y Moneda Roja', 'SEMANA ROJA: "evento institucional anual" (historia, cultura, comunidad). MONEDA ROJA: "sistema de créditos y beneficios que premia la participación activa": asistencia a eventos, antigüedad como socio y acompañamiento al equipo.'),
    'S14': (421, 'Plan de Becas Educativas', '"Becas parciales o totales para estudios secundarios, terciarios y universitarios". "Acompañamiento pedagógico junto con la ayuda económica". "Convenios con colegios, universidades e institutos para deportistas".'),
    'S15': (441, 'Plan Integral de Infraestructura', '"+55.000 espectadores proyectados". ESTADIO: "Recuperación de tribunas Pavoni y Santoro". ARENA: "Recinto multipropósito para 12.000 a 15.000 personas". CIUDAD DEPORTIVA: "Infraestructura de formación para el futuro del Club". SEDES: "Modernización de los espacios institucionales". "Plan por etapas a corto, medio y largo plazo".'),
    'S16': (472, 'Más participación', 'ELECCIONES Y ASAMBLEAS EN EL ESTADIO: "Actos institucionales trasladados al Libertadores de América". REUNIONES TRIMESTRALES: "Encuentros periódicos y abiertos con los socios durante toda la gestión". RENDICIÓN DE CUENTAS: "Informes por área sobre la situación económica y los avances de gestión". PARTICIPACIÓN PERMANENTE: "Espacios de preguntas, propuestas y seguimiento de compromisos".'),
}
SLIDE_FILES = {p.name.split('_')[0].upper(): p for p in (base / 'video/slides').glob('s*.jpg')}

web = {int(r['order']): r for r in json.load(open(base / 'web/lr_props.json'))}
ideas = json.load(open(base / 'web/er_oficiales.json'))


def mmss(sec):
    return f'{sec // 60}:{sec % 60:02d}'


def speaker_of(marks):
    m = marks[1]
    if m == 'Lo dijo el candidato':
        return 'Luciano Nakis', 'Candidato a presidente'
    if m == 'Lo publicó la lista':
        return 'Lista Roja', None
    mm = re.match(r'Lo planteó el conductor · (.+) lo confirmó', m)
    if mm:
        return mm.group(1), 'Lo planteó el conductor y lo confirmó'
    mm = re.match(r'Lo dijo ([^,]+), (.+)', m)
    return mm.group(1), mm.group(2)


def source_for(ref):
    if ref.startswith('S'):
        sec, title, text = SLIDES[ref]
        n = int(ref[1:])
        return dict(type='video', title=f'Video de la plataforma · {title}', speaker='Lista Roja',
                    note=text, date='2026-11-09', outlet='Presentación de la plataforma (video)',
                    url=f'{YT}&t={sec}s', url_label=f'Ver en el video, minuto {mmss(sec)}',
                    archive_url=YT_ARCHIVE, image=f'/gobierno/slides/s{n:02d}.jpg')
    if ref.startswith('W'):
        r = web[int(ref[1:])]
        q = r['description'].strip()
        if r.get('quote'):
            q += f'\n\n«{r["quote"].strip()}»' + (f' — {r["quote_author"].strip().rstrip(".")}' if r.get('quote_author') else '')
        return dict(type='web', title=f'Web de Lista Roja · {r["title"].strip()}', speaker='Lista Roja',
                    quote=q, outlet='agrupacionlistaroja.com.ar', url=LR + '#propuestas',
                    url_label='Ver en la web de la lista', archive_url=LR_ARCHIVE)
    x = ideas[int(ref[1:])]
    who, role = speaker_of(x['marks'])
    url, label = x['links'][0]
    archive = next((u for u, l in x['links'][1:] if 'archiv' in l.lower()), None)
    origin = x['origin']
    m = re.search(r'(\d\d)/(\d\d)/(\d{4})', origin)
    date = f'{m.group(3)}-{m.group(2)}-{m.group(1)}' if m else None
    outlet = origin.split(',')[0].replace(' (YouTube)', '').strip()
    kind = 'video' if 'Pio6OxYONKQ' in url else 'web' if 'listaroja' in url else 'interview'
    return dict(type=kind, title=x['summary'], speaker=who, role=role,
                quote=(x['quote'] or '').strip('“”" ') or None, outlet=outlet, date=date,
                url=url, url_label=label.replace('Ver en la fuente', 'Ver en la fuente'),
                archive_url=archive, ref_url=f'{ER}#{x["id"]}' if x.get('id') else ER,
                comment=('Puede ser un comentario y no una propuesta' in x['marks']) or None)


AREA_ORDER = [GOB, ECO, FUT, JUV, INF, SOC, COM]
rows = sorted(enumerate(PROPOSALS), key=lambda t: (AREA_ORDER.index(t[1]['area']), t[0]))

dataset = []
for order, (_, p) in enumerate(rows, start=1):
    refs = p['srcs']
    has_w = any(r.startswith('W') for r in refs)
    sources = []
    for r in refs:
        s = source_for(r)
        # Las ideas de eleccionesrojo sacadas de la web ya están cubiertas por el texto completo W#.
        if r.startswith('E') and s['type'] == 'web' and has_w:
            continue
        sources.append({k: v for k, v in s.items() if v is not None})
    # Orden: material oficial de la lista primero (video, web), después entrevistas por fecha.
    rank = {'video': 0, 'web': 1, 'interview': 2}
    sources.sort(key=lambda s: (rank[s['type']], s.get('date') or ''))
    dataset.append(dict(order=order, area=p['area'], title=p['title'], reason=p['reason'],
                        sources=sources, commitments=p['commitments']))


def q(v):
    if v is None:
        return 'NULL'
    if isinstance(v, (int, float)):
        return repr(v)
    return "'" + str(v).replace('\\', '\\\\').replace("'", "''") + "'"


lines = ['SET NAMES utf8mb4;', 'START TRANSACTION;', 'DELETE FROM government_proposals;']
for d in dataset:
    src = json.dumps(d['sources'], ensure_ascii=False)
    lines.append(
        'INSERT INTO government_proposals (area, title, no_commitments_reason, sources, `order`, created_at, updated_at) '
        f"VALUES ({q(d['area'])}, {q(d['title'])}, {q(d['reason'])}, {q(src)}, {d['order']}, NOW(), NOW());")
    lines.append('SET @pid = LAST_INSERT_ID();')
    for i, c in enumerate(d['commitments'], start=1):
        lines.append(
            'INSERT INTO government_commitments (government_proposal_id, kind, description, metric_value, metric_unit, deadline, due_date, status, `order`, created_at, updated_at) '
            f"VALUES (@pid, {q(c['kind'])}, {q(c['description'])}, {q(c['metric_value'])}, {q(c['metric_unit'])}, {q(c['deadline'])}, {q(c.get('due_date'))}, 'pending', {i}, NOW(), NOW());")
lines.append('COMMIT;')
out_sql.write_text('\n'.join(lines) + '\n')
out_json.write_text(json.dumps(dataset, ensure_ascii=False, indent=1))

# Diapositivas referenciadas, achicadas para servirlas desde el sitio.
from PIL import Image  # noqa: E402
slides_out.mkdir(parents=True, exist_ok=True)
used = sorted({r for p in PROPOSALS for r in p['srcs'] if r.startswith('S')})
for ref in used:
    im = Image.open(SLIDE_FILES[ref]).convert('RGB')
    im.thumbnail((1280, 720))
    im.save(slides_out / f's{int(ref[1:]):02d}.jpg', quality=78, optimize=True, progressive=True)

n_c = sum(len(d['commitments']) for d in dataset)
print(f"{len(dataset)} promesas · {sum(1 for d in dataset if d['reason'])} no verificables · {n_c} compromisos/objetivos "
      f"({sum(1 for d in dataset for c in d['commitments'] if c['kind'] == 'goal')} objetivos) · "
      f"{sum(len(d['sources']) for d in dataset)} fuentes · {len(used)} diapositivas")
