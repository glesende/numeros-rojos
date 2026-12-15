import { useEffect, useMemo, useState } from 'react';
import { useSearchParams } from 'react-router-dom';
import { getGovernment } from '../api/endpoints';
import { usePageMeta } from '../hooks/usePageMeta';
import Loader from '../components/common/Loader';
import ErrorMessage from '../components/common/ErrorMessage';
import ProposalCard from '../components/government/ProposalCard';
import StatusBar from '../components/government/StatusBar';
import GovernmentMethodologyModal from '../components/government/GovernmentMethodologyModal';
import { GENERAL_SOURCES, computeTotals } from '../components/government/labels';

const TYPE_OPTIONS = [
  { value: '', label: 'Todas las promesas' },
  { value: 'checkable', label: 'Con compromisos u objetivos' },
  { value: 'goal', label: 'Con objetivos (cifra o plazo)' },
  { value: 'no-verificable', label: 'No verificables' },
];

const STATUS_OPTIONS = [
  { value: '', label: 'Cualquier estado' },
  { value: 'pending', label: 'Con pendientes' },
  { value: 'fulfilled', label: 'Con cumplidos' },
  { value: 'unfulfilled', label: 'Con incumplidos' },
];

const normalize = (s) => s.normalize('NFD').replace(/[̀-ͯ]/g, '').toLowerCase();

function Tile({ label, value, sub }) {
  return (
    <div className="rounded-xl border border-gray-200 bg-white p-4">
      <p className="text-xs md:text-sm font-medium text-gray-500 leading-tight">{label}</p>
      <p className="mt-2 text-3xl font-extrabold text-gray-900 leading-none tracking-tight">{value}</p>
      {sub && <p className="mt-2 text-xs text-gray-500 leading-snug">{sub}</p>}
    </div>
  );
}

export default function GovernmentPage() {
  const [proposals, setProposals] = useState(null);
  const [error, setError] = useState(null);
  const [showMethodology, setShowMethodology] = useState(false);
  const [searchParams, setSearchParams] = useSearchParams();
  const area = searchParams.get('area') || '';
  const type = searchParams.get('tipo') || '';
  const status = searchParams.get('estado') || '';
  const [search, setSearch] = useState(searchParams.get('q') || '');

  usePageMeta({
    title: 'Gobierno de Independiente: las promesas y su cumplimiento | Números Rojos',
    description: 'Las promesas de campaña de Luciano Nakis y Lista Roja, clasificadas en compromisos, objetivos y promesas no verificables, con sus fuentes y el seguimiento de su cumplimiento.',
    path: '/gobierno',
  });

  const load = () => {
    setError(null);
    getGovernment()
      .then((res) => setProposals(res.data.data || []))
      .catch((err) => {
        setProposals([]);
        setError(err.response?.status === 404 ? 'La sección no está disponible.' : 'No se pudieron cargar las promesas.');
      });
  };
  useEffect(load, []);

  const setParam = (key, value) => {
    const next = new URLSearchParams(searchParams);
    if (value) next.set(key, value); else next.delete(key);
    setSearchParams(next, { replace: true });
  };

  useEffect(() => {
    const t = setTimeout(() => setParam('q', search.trim()), 300);
    return () => clearTimeout(t);
  }, [search]);

  const all = proposals || [];
  const totals = useMemo(() => computeTotals(all), [all]);
  const areas = useMemo(() => [...new Set(all.map((p) => p.area))], [all]);

  const filtered = useMemo(() => {
    const q = normalize(searchParams.get('q') || '');
    return all.filter((p) => {
      if (area && p.area !== area) return false;
      if (type === 'no-verificable' && p.commitments.length > 0) return false;
      if (type === 'checkable' && p.commitments.length === 0) return false;
      if (type === 'goal' && !p.commitments.some((c) => c.kind === 'goal')) return false;
      if (status && !p.commitments.some((c) => c.status === status)) return false;
      if (q) {
        const text = [p.title, p.no_commitments_reason || '', ...p.commitments.map((c) => c.description),
          ...p.sources.map((s) => `${s.speaker} ${s.quote || ''} ${s.note || ''}`)].join(' ');
        if (!normalize(text).includes(q)) return false;
      }
      return true;
    });
  }, [all, area, type, status, searchParams]);

  const grouped = useMemo(
    () => areas.map((a) => ({ area: a, items: filtered.filter((p) => p.area === a) })).filter((g) => g.items.length > 0),
    [areas, filtered]
  );

  const hasFilters = area || type || status || search;

  return (
    <div className="max-w-4xl mx-auto px-4 py-8">
      <GovernmentMethodologyModal open={showMethodology} onClose={() => setShowMethodology(false)} />

      <h1 className="text-2xl md:text-3xl font-extrabold">Gobierno</h1>
      <p className="text-gray-600 mt-1">
        Las promesas de campaña de Luciano Nakis y Lista Roja, que gobiernan el club desde el 14 de diciembre de 2026,
        y su cumplimiento.
      </p>
      <button
        type="button"
        onClick={() => setShowMethodology(true)}
        className="mt-2 text-xs text-rojo hover:underline font-medium inline-flex items-center gap-1"
      >
        <svg className="w-3.5 h-3.5" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true">
          <path fillRule="evenodd" d="M18 10A8 8 0 112 10a8 8 0 0116 0zM9 9a1 1 0 000 2v3a1 1 0 001 1h1a1 1 0 100-2v-3a1 1 0 00-1-1H9zm1-4a1 1 0 100 2 1 1 0 000-2z" clipRule="evenodd" />
        </svg>
        Metodología: cómo se clasifican las promesas
      </button>

      {proposals === null ? (
        <div className="py-16"><Loader /></div>
      ) : error ? (
        <div className="mt-6"><ErrorMessage message={error} onRetry={load} /></div>
      ) : (
        <>
          <div className="grid grid-cols-2 md:grid-cols-4 gap-3 mt-6">
            <Tile label="Promesas analizadas" value={totals.proposals} sub="Unificadas entre todas las fuentes" />
            <Tile label="Compromisos" value={totals.commitment} sub="Acciones verificables" />
            <Tile label="Objetivos" value={totals.goal} sub="Con una cifra o un plazo" />
            <Tile label="No verificables" value={totals.unverifiable} sub={`${Math.round((totals.unverifiable / (totals.proposals || 1)) * 100)}% de las promesas no se puede verificar`} />
          </div>

          <div className="card mt-3">
            <p className="text-sm font-semibold text-gray-800 mb-2">
              Cumplimiento de los {totals.checkable} compromisos y objetivos
            </p>
            <StatusBar totals={totals} />
          </div>

          <div className="mt-6 grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-2">
            <input
              type="search"
              value={search}
              onChange={(e) => setSearch(e.target.value)}
              placeholder="Buscar…"
              className="input-field"
              aria-label="Buscar promesas"
            />
            <select value={area} onChange={(e) => setParam('area', e.target.value)} className="input-field" aria-label="Área">
              <option value="">Todas las áreas</option>
              {areas.map((a) => <option key={a} value={a}>{a}</option>)}
            </select>
            <select value={type} onChange={(e) => setParam('tipo', e.target.value)} className="input-field" aria-label="Tipo">
              {TYPE_OPTIONS.map((o) => <option key={o.value} value={o.value}>{o.label}</option>)}
            </select>
            <select value={status} onChange={(e) => setParam('estado', e.target.value)} className="input-field" aria-label="Estado">
              {STATUS_OPTIONS.map((o) => <option key={o.value} value={o.value}>{o.label}</option>)}
            </select>
          </div>
          <p className="mt-2 text-xs text-gray-500">
            {filtered.length} de {all.length} promesas
            {hasFilters && (
              <button
                type="button"
                className="ml-2 text-rojo hover:underline"
                onClick={() => { setSearch(''); setSearchParams({}, { replace: true }); }}
              >
                Limpiar filtros
              </button>
            )}
          </p>

          {grouped.length === 0 ? (
            <p className="text-center text-gray-500 py-12">No hay promesas que coincidan con los filtros.</p>
          ) : (
            grouped.map((g) => (
              <section key={g.area} className="mt-8">
                <h2 className="text-lg font-bold text-gray-900 mb-3">
                  {g.area} <span className="text-sm font-normal text-gray-400">({g.items.length})</span>
                </h2>
                <div className="space-y-3">
                  {g.items.map((p) => <ProposalCard key={p.id} proposal={p} />)}
                </div>
              </section>
            ))
          )}

          <section className="mt-10 card">
            <h2 className="text-sm font-bold text-gray-900">Fuentes del relevamiento</h2>
            <ul className="mt-2 space-y-1.5 text-sm">
              {GENERAL_SOURCES.map((s) => (
                <li key={s.url} className="text-gray-600">
                  <a href={s.url} target="_blank" rel="noopener noreferrer" className="text-rojo hover:underline">{s.label} ↗</a>
                  {s.archive && (
                    <> · <a href={s.archive} target="_blank" rel="noopener noreferrer" className="text-gray-500 hover:underline">copia archivada</a></>
                  )}
                </li>
              ))}
            </ul>
          </section>
        </>
      )}
    </div>
  );
}
