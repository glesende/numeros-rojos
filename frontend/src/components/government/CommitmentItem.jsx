import { KIND_LABELS, KIND_STYLES, STATUS_LABELS, STATUS_STYLES, formatDate, timing } from './labels';

/** Un compromiso u objetivo verificable con su estado de cumplimiento y la evidencia. */
export default function CommitmentItem({ commitment: c }) {
  const evidence = c.evidence_links || [];
  const t = timing(c);
  return (
    <li className="py-2.5 first:pt-0 last:pb-0">
      <div className="flex flex-col sm:flex-row sm:items-start gap-2">
        <div className="flex-1 min-w-0">
          <p className="text-sm text-gray-800 leading-snug">
            <span className={`inline-block align-middle mr-1.5 px-1.5 py-0.5 rounded text-[11px] font-semibold ${KIND_STYLES[c.kind]}`}>
              {KIND_LABELS[c.kind]}
            </span>
            {c.description}
          </p>
          {(c.due_date || c.deadline) && (
            <p className="text-xs text-gray-500 mt-1">
              {c.due_date ? <>Fecha límite: {formatDate(c.due_date)}{c.deadline && <> ({c.deadline})</>}</> : <>Plazo: {c.deadline}</>}
              {t && (
                <span className={`ml-2 font-semibold ${t.tone === 'late' ? 'text-egreso-dark' : 'text-ingreso-dark'}`}>· {t.text}</span>
              )}
            </p>
          )}
        </div>
        <span className={`self-start shrink-0 px-2 py-0.5 rounded-full text-xs font-semibold ${STATUS_STYLES[c.status]}`}>
          {STATUS_LABELS[c.status]}
          {c.status !== 'pending' && c.status_date && <span className="font-normal"> · {formatDate(c.status_date)}</span>}
        </span>
      </div>
      {(c.status_note || evidence.length > 0) && (
        <div className="mt-1.5 ml-0.5 pl-3 border-l-2 border-gray-200">
          {c.status_note && <p className="text-xs text-gray-600 whitespace-pre-line">{c.status_note}</p>}
          {evidence.length > 0 && (
            <p className="text-xs mt-1 flex flex-wrap gap-x-3 gap-y-1">
              {evidence.map((l, i) => (
                <a key={i} href={l.url} target="_blank" rel="noopener noreferrer" className="text-rojo hover:underline">
                  {l.label || 'Evidencia'} ↗
                </a>
              ))}
            </p>
          )}
        </div>
      )}
    </li>
  );
}
