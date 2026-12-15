import { SOURCE_TYPE_LABELS, formatDate } from './labels';

const ICONS = {
  video: 'M4 5h11a2 2 0 012 2v1.5l3-2v9l-3-2V17a2 2 0 01-2 2H4a2 2 0 01-2-2V7a2 2 0 012-2z',
  web: 'M12 3a9 9 0 100 18 9 9 0 000-18zm0 0c2.5 2.5 3.5 5.5 3.5 9s-1 6.5-3.5 9m0-18C9.5 5.5 8.5 8.5 8.5 12s1 6.5 3.5 9M3.5 9h17M3.5 15h17',
  interview: 'M12 15a3 3 0 003-3V6a3 3 0 10-6 0v6a3 3 0 003 3zm6-3a6 6 0 01-12 0m6 6v3',
};

function SourceLink({ href, children }) {
  return (
    <a href={href} target="_blank" rel="noopener noreferrer" className="text-rojo hover:underline">
      {children}
    </a>
  );
}

/** Fuentes de una promesa: qué se dijo, quién, dónde y cuándo, con links al original y a la copia archivada. */
export default function SourceList({ sources }) {
  return (
    <ul className="space-y-3">
      {sources.map((s, i) => (
        <li key={i} className="text-xs text-gray-600">
          <div className="flex items-start gap-2">
            <svg className="w-4 h-4 mt-0.5 shrink-0 text-gray-400" fill="none" stroke="currentColor" strokeWidth={1.8} viewBox="0 0 24 24" aria-hidden="true">
              <path strokeLinecap="round" strokeLinejoin="round" d={ICONS[s.type]} />
            </svg>
            <div className="min-w-0 flex-1">
              <p className="text-gray-500">
                <span className="font-semibold text-gray-700">{SOURCE_TYPE_LABELS[s.type]}</span>
                {' · '}
                {s.speaker}
                {s.role && <span className="text-gray-400"> ({s.role})</span>}
                {s.type === 'interview' && s.outlet && <> · {s.outlet}</>}
                {s.date && <> · {formatDate(s.date)}</>}
              </p>
              {s.type === 'video' && s.image ? (
                <div className="mt-1.5 flex gap-3 items-start">
                  <a href={s.image} target="_blank" rel="noopener noreferrer" className="shrink-0">
                    <img src={s.image} alt={s.title} loading="lazy" className="w-28 rounded border border-gray-200 hover:opacity-90" />
                  </a>
                  <p className="text-gray-600 leading-relaxed">{s.note}</p>
                </div>
              ) : s.quote ? (
                <blockquote className="mt-1 pl-2 border-l-2 border-rojo/30 italic text-gray-600 leading-relaxed whitespace-pre-line line-clamp-6 hover:line-clamp-none">
                  “{s.quote}”
                </blockquote>
              ) : (
                <p className="mt-1 text-gray-600">{s.title}</p>
              )}
              {s.comment && (
                <p className="mt-1 text-[11px] text-amber-700">eleccionesrojo.com lo marca como posible comentario, no necesariamente una propuesta.</p>
              )}
              <p className="mt-1 flex flex-wrap gap-x-3 gap-y-0.5">
                {s.url && <SourceLink href={s.url}>{s.url_label || 'Ver en la fuente'} ↗</SourceLink>}
                {s.archive_url && <SourceLink href={s.archive_url}>Copia archivada ↗</SourceLink>}
                {s.ref_url && <SourceLink href={s.ref_url}>Ficha en eleccionesrojo ↗</SourceLink>}
              </p>
            </div>
          </div>
        </li>
      ))}
    </ul>
  );
}
