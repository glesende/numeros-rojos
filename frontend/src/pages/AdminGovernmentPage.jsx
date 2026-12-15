import { useEffect, useMemo, useState } from 'react';
import { Link } from 'react-router-dom';
import { getAdminGovernment, updateGovernmentCommitment } from '../api/endpoints';
import Loader from '../components/common/Loader';
import SectionEnableToggle from '../components/admin/SectionEnableToggle';
import { KIND_LABELS, KIND_STYLES, STATUS_LABELS, STATUS_STYLES, computeTotals } from '../components/government/labels';

const emptyLink = () => ({ url: '', label: '' });

function CommitmentEditor({ commitment, onSaved }) {
  const [form, setForm] = useState({
    status: commitment.status,
    status_date: commitment.status_date || '',
    status_note: commitment.status_note || '',
    evidence_links: commitment.evidence_links?.length ? commitment.evidence_links.map((l) => ({ url: l.url, label: l.label || '' })) : [],
  });
  const [saving, setSaving] = useState(false);
  const [error, setError] = useState(null);
  const [saved, setSaved] = useState(false);

  const set = (key, value) => { setForm((f) => ({ ...f, [key]: value })); setSaved(false); };
  const setLink = (i, key, value) => set('evidence_links', form.evidence_links.map((l, j) => (j === i ? { ...l, [key]: value } : l)));

  const save = async () => {
    setSaving(true);
    setError(null);
    try {
      const res = await updateGovernmentCommitment(commitment.id, {
        status: form.status,
        status_date: form.status_date || null,
        status_note: form.status_note.trim() || null,
        evidence_links: form.evidence_links.filter((l) => l.url.trim()).map((l) => ({ url: l.url.trim(), label: l.label.trim() || null })),
      });
      onSaved(res.data.data);
      setSaved(true);
    } catch (err) {
      const errors = err.response?.data?.errors;
      setError(errors ? Object.values(errors).flat().join(' ') : 'No se pudo guardar.');
    } finally {
      setSaving(false);
    }
  };

  return (
    <li className="py-3">
      <p className="text-sm text-gray-800">
        <span className={`inline-block mr-1.5 px-1.5 py-0.5 rounded text-[11px] font-semibold ${KIND_STYLES[commitment.kind]}`}>{KIND_LABELS[commitment.kind]}</span>
        {commitment.description}
        {commitment.deadline && <span className="text-xs text-gray-500"> · Plazo: {commitment.deadline}</span>}
      </p>
      <div className="mt-2 grid grid-cols-1 md:grid-cols-[10rem_10rem_1fr] gap-2">
        <select value={form.status} onChange={(e) => set('status', e.target.value)} className={`input-field text-sm ${STATUS_STYLES[form.status]}`} aria-label="Estado">
          {Object.entries(STATUS_LABELS).map(([v, l]) => <option key={v} value={v}>{l}</option>)}
        </select>
        <input type="date" value={form.status_date} onChange={(e) => set('status_date', e.target.value)} className="input-field text-sm" aria-label="Fecha del estado" />
        <textarea value={form.status_note} onChange={(e) => set('status_note', e.target.value)} rows={1} placeholder="Comentario" className="input-field text-sm" aria-label="Comentario" />
      </div>
      <div className="mt-2 space-y-1.5">
        {form.evidence_links.map((l, i) => (
          <div key={i} className="flex gap-2">
            <input type="url" value={l.url} onChange={(e) => setLink(i, 'url', e.target.value)} placeholder="https://…" className="input-field text-sm flex-1" aria-label="URL de la evidencia" />
            <input type="text" value={l.label} onChange={(e) => setLink(i, 'label', e.target.value)} placeholder="Texto del link" className="input-field text-sm w-48" aria-label="Texto del link" />
            <button type="button" onClick={() => set('evidence_links', form.evidence_links.filter((_, j) => j !== i))} className="text-gray-400 hover:text-rojo px-2" aria-label="Quitar link">✕</button>
          </div>
        ))}
      </div>
      <div className="mt-2 flex items-center gap-3">
        <button type="button" onClick={() => set('evidence_links', [...form.evidence_links, emptyLink()])} className="text-xs text-rojo hover:underline">+ Evidencia</button>
        <button type="button" onClick={save} disabled={saving} className="btn-primary text-xs px-3 py-1.5">{saving ? 'Guardando…' : 'Guardar'}</button>
        {saved && <span className="text-xs text-ingreso-dark">Guardado</span>}
        {error && <span className="text-xs text-rojo">{error}</span>}
      </div>
    </li>
  );
}

export default function AdminGovernmentPage() {
  const [proposals, setProposals] = useState(null);
  const [area, setArea] = useState('');
  const [search, setSearch] = useState('');
  const [onlyCheckable, setOnlyCheckable] = useState(true);

  useEffect(() => {
    getAdminGovernment()
      .then((res) => setProposals(res.data.data || []))
      .catch(() => setProposals([]));
  }, []);

  const onSaved = (updated) =>
    setProposals((ps) => ps.map((p) => ({ ...p, commitments: p.commitments.map((c) => (c.id === updated.id ? updated : c)) })));

  const all = proposals || [];
  const areas = useMemo(() => [...new Set(all.map((p) => p.area))], [all]);
  const totals = useMemo(() => computeTotals(all), [all]);
  const filtered = all.filter((p) =>
    (!area || p.area === area)
    && (!onlyCheckable || p.commitments.length > 0)
    && (!search || `${p.title} ${p.commitments.map((c) => c.description).join(' ')}`.toLowerCase().includes(search.toLowerCase()))
  );

  return (
    <div className="max-w-5xl mx-auto px-4 py-8">
      <SectionEnableToggle settingKey="section_gobierno_enabled" defaultEnabled={false} />

      <Link to="/admin" className="text-rojo text-sm hover:underline">&larr; Admin</Link>
      <h1 className="text-2xl font-extrabold">Gobierno: seguimiento de promesas</h1>
      {proposals && (
        <p className="text-sm text-gray-500 mt-1">
          {totals.proposals} promesas · {totals.checkable} verificables · {totals.fulfilled} cumplidos · {totals.unfulfilled} incumplidos · {totals.pending} pendientes
        </p>
      )}

      <div className="mt-4 flex flex-wrap gap-2 items-center">
        <input type="search" value={search} onChange={(e) => setSearch(e.target.value)} placeholder="Buscar…" className="input-field text-sm w-56" />
        <select value={area} onChange={(e) => setArea(e.target.value)} className="input-field text-sm w-auto">
          <option value="">Todas las áreas</option>
          {areas.map((a) => <option key={a} value={a}>{a}</option>)}
        </select>
        <label className="text-sm text-gray-600 inline-flex items-center gap-1.5">
          <input type="checkbox" checked={onlyCheckable} onChange={(e) => setOnlyCheckable(e.target.checked)} />
          Ocultar no verificables
        </label>
      </div>

      {proposals === null ? (
        <div className="py-12"><Loader /></div>
      ) : (
        <div className="mt-4 space-y-3">
          {filtered.map((p) => (
            <div key={p.id} className="card">
              <p className="text-xs text-gray-400">{p.area}</p>
              <h2 className="font-bold">{p.title}</h2>
              {p.commitments.length === 0 ? (
                <p className="text-sm text-gray-500 mt-1">No verificable: {p.no_commitments_reason}</p>
              ) : (
                <ul className="divide-y divide-gray-100">
                  {p.commitments.map((c) => <CommitmentEditor key={c.id} commitment={c} onSaved={onSaved} />)}
                </ul>
              )}
            </div>
          ))}
        </div>
      )}
    </div>
  );
}
