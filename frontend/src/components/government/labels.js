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
