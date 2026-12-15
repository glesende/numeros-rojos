export const KIND_LABELS = { commitment: 'Compromiso', goal: 'Objetivo' };

export const STATUS_LABELS = { pending: 'Pendiente', fulfilled: 'Cumplido', unfulfilled: 'Incumplido' };

export const STATUS_STYLES = {
  pending: 'bg-gray-100 text-gray-600',
  fulfilled: 'bg-ingreso-light text-ingreso-dark',
  unfulfilled: 'bg-egreso-light text-egreso-dark',
};

export const KIND_STYLES = {
  commitment: 'bg-blue-50 text-blue-700',
  goal: 'bg-violet-50 text-violet-700',
};

export const UNVERIFIABLE_STYLE = 'bg-amber-50 text-amber-700';

export const SOURCE_TYPE_LABELS = {
  video: 'Video de la plataforma',
  web: 'Web de la lista',
  interview: 'Entrevista',
};

/** Las fuentes generales de donde sale el relevamiento. */
export const GENERAL_SOURCES = [
  {
    label: 'Video de presentación de la plataforma (Lista Roja, 09/11/2026)',
    url: 'https://www.youtube.com/watch?v=Pio6OxYONKQ',
    archive: 'https://web.archive.org/web/20261118022317/https://www.youtube.com/watch?v=Pio6OxYONKQ',
  },
  {
    label: 'Sección Propuestas de la web de Lista Roja',
    url: 'https://agrupacionlistaroja.com.ar/#propuestas',
    archive: 'https://web.archive.org/web/20260930103351/https://agrupacionlistaroja.com.ar/',
  },
  {
    label: 'Relevamiento de propuestas oficiales en entrevistas (eleccionesrojo.com)',
    url: 'https://eleccionesrojo.com/listas/nakis/',
  },
];

export function formatDate(iso) {
  if (!iso) return '';
  const [y, m, d] = iso.slice(0, 10).split('-');
  return `${d}/${m}/${y}`;
}

/** Totales para los resúmenes: promesas, no verificables, compromisos/objetivos y su estado. */
export function computeTotals(proposals) {
  const t = { proposals: proposals.length, unverifiable: 0, commitment: 0, goal: 0, pending: 0, fulfilled: 0, unfulfilled: 0 };
  proposals.forEach((p) => {
    if (p.commitments.length === 0) t.unverifiable += 1;
    p.commitments.forEach((c) => {
      t[c.kind] += 1;
      t[c.status] += 1;
    });
  });
  t.checkable = t.commitment + t.goal;
  return t;
}

/** Fecha local de hoy como 'YYYY-MM-DD'. */
export function todayIso() {
  const d = new Date();
  return `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}-${String(d.getDate()).padStart(2, '0')}`;
}

function daysBetween(fromIso, toIso) {
  return Math.round((Date.parse(`${toIso}T00:00:00Z`) - Date.parse(`${fromIso}T00:00:00Z`)) / 86400000);
}

/** 3 → "3 días"; 75 → "2 meses"; 800 → "2 años y 2 meses". */
export function humanSpan(days) {
  if (days < 60) return days === 1 ? '1 día' : `${days} días`;
  const months = Math.round(days / 30.44);
  if (months < 24) return `${months} meses`;
  const years = Math.floor(months / 12);
  const rest = months % 12;
  return `${years} años${rest ? ` y ${rest} ${rest === 1 ? 'mes' : 'meses'}` : ''}`;
}

/**
 * Situación respecto de la fecha límite: cumplido en término o con retraso, o
 * pendiente y vencido. null si no hay fecha límite o no aplica.
 */
export function timing(c, today = todayIso()) {
  if (!c.due_date) return null;
  if (c.status === 'fulfilled' && c.status_date) {
    const late = daysBetween(c.due_date, c.status_date);
    return late > 0
      ? { text: `Cumplido con ${humanSpan(late)} de retraso`, tone: 'late' }
      : { text: 'Cumplido en término', tone: 'ok' };
  }
  if (c.status === 'pending') {
    const overdue = daysBetween(c.due_date, today);
    if (overdue > 0) return { text: `Vencido hace ${humanSpan(overdue)}`, tone: 'late' };
  }
  return null;
}
