import CommitmentItem from './CommitmentItem';
import SourceList from './SourceList';
import { UNVERIFIABLE_STYLE } from './labels';

/** Una promesa unificada: sus compromisos/objetivos (o por qué no es verificable) y todas sus fuentes. */
export default function ProposalCard({ proposal: p }) {
  const isUnverifiable = p.commitments.length === 0;
  return (
    <article id={`promesa-${p.id}`} className="card scroll-mt-20">
      <div className="flex items-start justify-between gap-3">
        <h3 className="font-bold text-gray-900 leading-snug">{p.title}</h3>
        {isUnverifiable && (
          <span className={`shrink-0 px-2 py-0.5 rounded-full text-xs font-semibold ${UNVERIFIABLE_STYLE}`}>No verificable</span>
        )}
      </div>

      {isUnverifiable ? (
        <p className="mt-2 text-sm text-gray-500">
          <span className="font-medium text-gray-600">Por qué no es verificable: </span>
          {p.no_commitments_reason}
        </p>
      ) : (
        <ul className="mt-3 divide-y divide-gray-100">
          {p.commitments.map((c) => <CommitmentItem key={c.id} commitment={c} />)}
        </ul>
      )}

      <details className="group mt-3 pt-3 border-t border-gray-100">
        <summary className="cursor-pointer select-none list-none text-xs font-semibold text-rojo hover:underline inline-flex items-center gap-1">
          <svg className="w-3.5 h-3.5 transition-transform group-open:rotate-90" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true">
            <path fillRule="evenodd" d="M7.21 14.77a.75.75 0 01.02-1.06L11.168 10 7.23 6.29a.75.75 0 111.04-1.08l4.5 4.25a.75.75 0 010 1.08l-4.5 4.25a.75.75 0 01-1.06-.02z" clipRule="evenodd" />
          </svg>
          Fuentes ({p.sources.length})
        </summary>
        <div className="mt-3">
          <SourceList sources={p.sources} />
        </div>
      </details>
    </article>
  );
}
