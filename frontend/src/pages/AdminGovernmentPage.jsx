import { useEffect, useMemo, useState } from 'react';
import { Link } from 'react-router-dom';
import {
  getAdminGovernment, createGovernmentProposal, updateGovernmentProposal, deleteGovernmentProposal,
  createGovernmentCommitment, updateGovernmentCommitment, deleteGovernmentCommitment,
} from '../api/endpoints';
import Loader from '../components/common/Loader';
import SectionEnableToggle from '../components/admin/SectionEnableToggle';
import {
  KIND_LABELS, KIND_STYLES, STATUS_LABELS, STATUS_STYLES, SOURCE_TYPE_LABELS, computeTotals, formatDate, timing,
} from '../components/government/labels';

/** Mensaje legible de un error de la API (validación: { error, details: { campo: [msg] } }). */
function apiError(err) {
  const d = err.response?.data;
  if (d?.details) return Object.values(d.details).flat().join(' ');
  return d?.error || d?.message || 'No se pudo guardar.';
}

const blankToNull = (v) => (typeof v === 'string' && v.trim() === '' ? null : v);

const SOURCE_FIELDS = [
  ['speaker', 'Quién lo dijo'], ['role', 'Rol / cargo'], ['outlet', 'Medio'], ['date', 'Fecha', 'date'],
  ['title', 'Resumen'], ['url', 'Link a la fuente', 'url'], ['url_label', 'Texto del link'],
  ['archive_url', 'Copia archivada', 'url'], ['ref_url', 'Ficha en eleccionesrojo', 'url'], ['image', 'Imagen (ruta o URL)'],
];

function move(list, i, j) {
  const next = [...list];
  [next[i], next[j]] = [next[j], next[i]];
  return next;
}

// ─── Fuentes ─────────────────────────────────────────────────────────────────

function SourcesEditor({ sources, onChange }) {
  const set = (i, key, value) => onChange(sources.map((s, j) => (j === i ? { ...s, [key]: value } : s)));
  return (
    <div className="space-y-2">
      {sources.map((s, i) => (
        <details key={i} className="border border-gray-200 rounded-lg bg-gray-50">
          <summary className="cursor-pointer px-3 py-2 text-sm flex items-center gap-2">
            <span className="font-semibold">{SOURCE_TYPE_LABELS[s.type] || 'Fuente'}</span>
            <span className="text-gray-500 truncate">{[s.speaker, s.outlet, s.date && formatDate(s.date)].filter(Boolean).join(' · ')}</span>
            <span className="ml-auto flex gap-1" onClick={(e) => e.preventDefault()}>
              <button type="button" disabled={i === 0} onClick={() => onChange(move(sources, i, i - 1))} className="px-1.5 text-gray-500 disabled:opacity-30" aria-label="Subir fuente">↑</button>
              <button type="button" disabled={i === sources.length - 1} onClick={() => onChange(move(sources, i, i + 1))} className="px-1.5 text-gray-500 disabled:opacity-30" aria-label="Bajar fuente">↓</button>
              <button type="button" onClick={() => onChange(sources.filter((_, j) => j !== i))} className="px-1.5 text-gray-400 hover:text-rojo" aria-label="Quitar fuente">✕</button>
            </span>
          </summary>
          <div className="p-3 grid grid-cols-1 md:grid-cols-2 gap-2">
            <label className="text-xs text-gray-600">Tipo
              <select value={s.type} onChange={(e) => set(i, 'type', e.target.value)} className="input-field text-sm mt-0.5">
                {Object.entries(SOURCE_TYPE_LABELS).map(([v, l]) => <option key={v} value={v}>{l}</option>)}
              </select>
            </label>
            {SOURCE_FIELDS.map(([key, label, type]) => (
              <label key={key} className="text-xs text-gray-600">{label}
                <input type={type || 'text'} value={s[key] || ''} onChange={(e) => set(i, key, e.target.value)} className="input-field text-sm mt-0.5" />
              </label>
            ))}
            <label className="text-xs text-gray-600 md:col-span-2">Cita textual
              <textarea value={s.quote || ''} onChange={(e) => set(i, 'quote', e.target.value)} rows={3} className="input-field text-sm mt-0.5" />
            </label>
            <label className="text-xs text-gray-600 md:col-span-2">Descripción (para diapositivas, en vez de cita)
              <textarea value={s.note || ''} onChange={(e) => set(i, 'note', e.target.value)} rows={2} className="input-field text-sm mt-0.5" />
            </label>
            <label className="text-xs text-gray-600 inline-flex items-center gap-1.5">
              <input type="checkbox" checked={!!s.comment} onChange={(e) => set(i, 'comment', e.target.checked)} />
              Puede ser un comentario y no una propuesta
            </label>
          </div>
        </details>
      ))}
      <button type="button" onClick={() => onChange([...sources, { type: 'interview' }])} className="text-xs text-rojo hover:underline">+ Fuente</button>
    </div>
  );
}

// ─── Promesa ─────────────────────────────────────────────────────────────────

function ProposalForm({ proposal, areas, onSave, onCancel }) {
  const [form, setForm] = useState({
    area: proposal?.area || '',
    title: proposal?.title || '',
    no_commitments_reason: proposal?.no_commitments_reason || '',
    sources: proposal?.sources ? proposal.sources.map((s) => ({ ...s })) : [],
  });
  const [saving, setSaving] = useState(false);
  const [error, setError] = useState(null);
  const set = (k, v) => setForm((f) => ({ ...f, [k]: v }));

  const submit = async (e) => {
    e.preventDefault();
    setSaving(true);
    setError(null);
    try {
      await onSave({
        ...form,
        no_commitments_reason: blankToNull(form.no_commitments_reason),
        sources: form.sources.map((s) => Object.fromEntries(Object.entries(s).map(([k, v]) => [k, blankToNull(v)]))),
      });
    } catch (err) {
      setError(apiError(err));
      setSaving(false);
    }
  };

  return (
    <form onSubmit={submit} className="space-y-3">
      <div className="grid grid-cols-1 md:grid-cols-[16rem_1fr] gap-2">
        <label className="text-xs text-gray-600">Área
          <input list="gov-areas" required value={form.area} onChange={(e) => set('area', e.target.value)} className="input-field text-sm mt-0.5" />
          <datalist id="gov-areas">{areas.map((a) => <option key={a} value={a} />)}</datalist>
        </label>
        <label className="text-xs text-gray-600">Promesa (título)
          <input required value={form.title} onChange={(e) => set('title', e.target.value)} className="input-field text-sm mt-0.5" />
        </label>
      </div>
      <label className="block text-xs text-gray-600">Por qué no es verificable (solo si no tiene compromisos ni objetivos)
        <textarea value={form.no_commitments_reason} onChange={(e) => set('no_commitments_reason', e.target.value)} rows={2} className="input-field text-sm mt-0.5" />
      </label>
      <div>
        <p className="text-xs font-semibold text-gray-700 mb-1">Fuentes ({form.sources.length})</p>
        <SourcesEditor sources={form.sources} onChange={(v) => set('sources', v)} />
      </div>
      <div className="flex items-center gap-3">
        <button type="submit" disabled={saving} className="btn-primary text-sm px-4 py-1.5">{saving ? 'Guardando…' : 'Guardar promesa'}</button>
        <button type="button" onClick={onCancel} className="text-sm text-gray-500 hover:underline">Cancelar</button>
        {error && <span className="text-xs text-rojo">{error}</span>}
      </div>
    </form>
  );
}

// ─── Compromiso / objetivo ───────────────────────────────────────────────────

const commitmentForm = (c) => ({
  kind: c?.kind || 'commitment',
  description: c?.description || '',
  metric_value: c?.metric_value ?? '',
  metric_unit: c?.metric_unit || '',
  deadline: c?.deadline || '',
  due_date: c?.due_date || '',
  status: c?.status || 'pending',
  status_date: c?.status_date || '',
  status_note: c?.status_note || '',
  evidence_links: (c?.evidence_links || []).map((l) => ({ url: l.url, label: l.label || '' })),
});

function CommitmentEditor({ commitment, onSave, onDelete, onCancel, onUp, onDown }) {
  const isNew = !commitment;
  const [form, setForm] = useState(() => commitmentForm(commitment));
  const [saving, setSaving] = useState(false);
  const [error, setError] = useState(null);
  const [saved, setSaved] = useState(false);
  const set = (k, v) => { setForm((f) => ({ ...f, [k]: v })); setSaved(false); };
  const setLink = (i, k, v) => set('evidence_links', form.evidence_links.map((l, j) => (j === i ? { ...l, [k]: v } : l)));
  const t = timing({ ...form, status_date: form.status_date || null, due_date: form.due_date || null });

  const save = async () => {
    setSaving(true);
    setError(null);
    try {
      await onSave({
        kind: form.kind,
        description: form.description,
        metric_value: form.metric_value === '' ? null : Number(form.metric_value),
        metric_unit: blankToNull(form.metric_unit),
        deadline: blankToNull(form.deadline),
        due_date: form.due_date || null,
        status: form.status,
        status_date: form.status === 'pending' ? null : form.status_date || null,
        status_note: blankToNull(form.status_note),
        evidence_links: form.evidence_links.filter((l) => l.url.trim()).map((l) => ({ url: l.url.trim(), label: blankToNull(l.label) })),
      });
      if (!isNew) setSaved(true);
    } catch (err) {
      setError(apiError(err));
    } finally {
      setSaving(false);
    }
  };

  return (
    <li className="py-3">
      <div className="grid grid-cols-1 md:grid-cols-[9rem_1fr] gap-2">
        <select value={form.kind} onChange={(e) => set('kind', e.target.value)} className={`input-field text-sm ${KIND_STYLES[form.kind]}`} aria-label="Tipo">
          {Object.entries(KIND_LABELS).map(([v, l]) => <option key={v} value={v}>{l}</option>)}
        </select>
        <textarea value={form.description} onChange={(e) => set('description', e.target.value)} rows={2} placeholder="Qué se comprometió" className="input-field text-sm" aria-label="Descripción" />
      </div>
      <div className="mt-2 grid grid-cols-2 md:grid-cols-4 gap-2">
        <label className="text-xs text-gray-600">Cifra
          <input type="number" step="any" value={form.metric_value} onChange={(e) => set('metric_value', e.target.value)} className="input-field text-sm mt-0.5" />
        </label>
        <label className="text-xs text-gray-600">Unidad
          <input value={form.metric_unit} onChange={(e) => set('metric_unit', e.target.value)} className="input-field text-sm mt-0.5" />
        </label>
        <label className="text-xs text-gray-600">Plazo (texto)
          <input value={form.deadline} onChange={(e) => set('deadline', e.target.value)} placeholder="Ej.: fin del mandato" className="input-field text-sm mt-0.5" />
        </label>
        <label className="text-xs text-gray-600">Fecha límite
          <input type="date" value={form.due_date} onChange={(e) => set('due_date', e.target.value)} className="input-field text-sm mt-0.5" />
        </label>
      </div>
      <div className="mt-2 grid grid-cols-1 md:grid-cols-[10rem_11rem_1fr] gap-2">
        <label className="text-xs text-gray-600">Estado
          <select value={form.status} onChange={(e) => set('status', e.target.value)} className={`input-field text-sm mt-0.5 ${STATUS_STYLES[form.status]}`}>
            {Object.entries(STATUS_LABELS).map(([v, l]) => <option key={v} value={v}>{l}</option>)}
          </select>
        </label>
        <label className="text-xs text-gray-600">{form.status === 'unfulfilled' ? 'Fecha en que se incumplió' : 'Fecha en que se cumplió'}
          <input type="date" value={form.status_date} disabled={form.status === 'pending'} required={form.status !== 'pending'}
            onChange={(e) => set('status_date', e.target.value)} className="input-field text-sm mt-0.5 disabled:opacity-40" />
        </label>
        <label className="text-xs text-gray-600">Comentario
          <textarea value={form.status_note} onChange={(e) => set('status_note', e.target.value)} rows={1} className="input-field text-sm mt-0.5" />
        </label>
      </div>
      {t && <p className={`mt-1 text-xs font-semibold ${t.tone === 'late' ? 'text-egreso-dark' : 'text-ingreso-dark'}`}>{t.text}</p>}
      <div className="mt-2 space-y-1.5">
        {form.evidence_links.map((l, i) => (
          <div key={i} className="flex gap-2">
            <input type="url" value={l.url} onChange={(e) => setLink(i, 'url', e.target.value)} placeholder="https://…" className="input-field text-sm flex-1" aria-label="URL de la evidencia" />
            <input value={l.label} onChange={(e) => setLink(i, 'label', e.target.value)} placeholder="Texto del link" className="input-field text-sm w-48" aria-label="Texto del link" />
            <button type="button" onClick={() => set('evidence_links', form.evidence_links.filter((_, j) => j !== i))} className="text-gray-400 hover:text-rojo px-2" aria-label="Quitar link">✕</button>
          </div>
        ))}
      </div>
      <div className="mt-2 flex flex-wrap items-center gap-3">
        <button type="button" onClick={() => set('evidence_links', [...form.evidence_links, { url: '', label: '' }])} className="text-xs text-rojo hover:underline">+ Evidencia</button>
        <button type="button" onClick={save} disabled={saving || !form.description.trim()} className="btn-primary text-xs px-3 py-1.5">
          {saving ? 'Guardando…' : isNew ? 'Agregar' : 'Guardar'}
        </button>
        {isNew ? (
          <button type="button" onClick={onCancel} className="text-xs text-gray-500 hover:underline">Cancelar</button>
        ) : (
          <>
            <button type="button" onClick={onUp} disabled={!onUp} className="text-xs text-gray-500 disabled:opacity-30" aria-label="Subir">↑</button>
            <button type="button" onClick={onDown} disabled={!onDown} className="text-xs text-gray-500 disabled:opacity-30" aria-label="Bajar">↓</button>
            <button type="button" onClick={onDelete} className="text-xs text-gray-400 hover:text-rojo ml-auto">Eliminar</button>
          </>
        )}
        {saved && <span className="text-xs text-ingreso-dark">Guardado</span>}
        {error && <span className="text-xs text-rojo">{error}</span>}
      </div>
    </li>
  );
}

// ─── Página ──────────────────────────────────────────────────────────────────

function ProposalBlock({ proposal: p, areas, onUpdated, onDeleted, onUp, onDown }) {
  const [editing, setEditing] = useState(false);
  const [adding, setAdding] = useState(false);
  const missingReason = p.commitments.length === 0 && !p.no_commitments_reason;

  const replaceCommitments = (commitments) => onUpdated({ ...p, commitments });

  const swapCommitments = async (i, j) => {
    const a = p.commitments[i];
    const b = p.commitments[j];
    let [oa, ob] = [a.order, b.order];
    if (oa === ob) { oa = i + 1; ob = j + 1; }
    const [ra, rb] = await Promise.all([
      updateGovernmentCommitment(a.id, { order: ob }),
      updateGovernmentCommitment(b.id, { order: oa }),
    ]);
    const next = [...p.commitments];
    next[i] = rb.data.data;
    next[j] = ra.data.data;
    replaceCommitments(next);
  };

  const removeProposal = async () => {
    if (!window.confirm(`¿Eliminar la promesa "${p.title}" con sus ${p.commitments.length} compromisos? No se puede deshacer.`)) return;
    await deleteGovernmentProposal(p.id);
    onDeleted(p.id);
  };

  return (
    <div className="card">
      {editing ? (
        <ProposalForm
          proposal={p}
          areas={areas}
          onCancel={() => setEditing(false)}
          onSave={async (data) => {
            const res = await updateGovernmentProposal(p.id, data);
            onUpdated(res.data.data);
            setEditing(false);
          }}
        />
      ) : (
        <div className="flex items-start gap-3">
          <div className="flex-1 min-w-0">
            <p className="text-xs text-gray-400">{p.area} · {p.sources.length} fuentes</p>
            <h2 className="font-bold">{p.title}</h2>
            {p.commitments.length === 0 && p.no_commitments_reason && (
              <p className="text-sm text-gray-500 mt-1">No verificable: {p.no_commitments_reason}</p>
            )}
            {missingReason && <p className="text-xs text-rojo mt-1">Sin compromisos y sin motivo de "no verificable".</p>}
          </div>
          <div className="flex items-center gap-2 shrink-0 text-sm">
            <button type="button" onClick={onUp} disabled={!onUp} className="text-gray-500 disabled:opacity-30" aria-label="Subir promesa">↑</button>
            <button type="button" onClick={onDown} disabled={!onDown} className="text-gray-500 disabled:opacity-30" aria-label="Bajar promesa">↓</button>
            <button type="button" onClick={() => setEditing(true)} className="text-rojo hover:underline">Editar</button>
            <button type="button" onClick={removeProposal} className="text-gray-400 hover:text-rojo">Eliminar</button>
          </div>
        </div>
      )}

      <ul className="divide-y divide-gray-100 mt-1">
        {p.commitments.map((c, i) => (
          <CommitmentEditor
            key={c.id}
            commitment={c}
            onSave={async (data) => {
              const res = await updateGovernmentCommitment(c.id, data);
              replaceCommitments(p.commitments.map((x) => (x.id === c.id ? res.data.data : x)));
            }}
            onDelete={async () => {
              if (!window.confirm('¿Eliminar este compromiso? No se puede deshacer.')) return;
              await deleteGovernmentCommitment(c.id);
              replaceCommitments(p.commitments.filter((x) => x.id !== c.id));
            }}
            onUp={i > 0 ? () => swapCommitments(i, i - 1) : null}
            onDown={i < p.commitments.length - 1 ? () => swapCommitments(i, i + 1) : null}
          />
        ))}
        {adding && (
          <CommitmentEditor
            onCancel={() => setAdding(false)}
            onSave={async (data) => {
              const res = await createGovernmentCommitment(p.id, data);
              replaceCommitments([...p.commitments, res.data.data]);
              setAdding(false);
            }}
          />
        )}
      </ul>
      {!adding && (
        <button type="button" onClick={() => setAdding(true)} className="mt-2 text-xs text-rojo hover:underline">+ Compromiso u objetivo</button>
      )}
    </div>
  );
}

export default function AdminGovernmentPage() {
  const [proposals, setProposals] = useState(null);
  const [area, setArea] = useState('');
  const [search, setSearch] = useState('');
  const [hideUnverifiable, setHideUnverifiable] = useState(false);
  const [creating, setCreating] = useState(false);

  useEffect(() => {
    getAdminGovernment()
      .then((res) => setProposals(res.data.data || []))
      .catch(() => setProposals([]));
  }, []);

  const all = proposals || [];
  const areas = useMemo(() => [...new Set(all.map((p) => p.area))], [all]);
  const totals = useMemo(() => computeTotals(all), [all]);
  const q = search.toLowerCase();
  const visible = all.filter((p) =>
    (!area || p.area === area)
    && (!hideUnverifiable || p.commitments.length > 0)
    && (!q || `${p.title} ${p.commitments.map((c) => c.description).join(' ')}`.toLowerCase().includes(q))
  );

  const update = (updated) => setProposals((ps) => ps.map((p) => (p.id === updated.id ? updated : p)));

  // Reordena dentro del área: intercambia el orden con la promesa vecina de la misma área.
  const neighbor = (p, dir) => {
    const sameArea = all.filter((x) => x.area === p.area);
    const i = sameArea.findIndex((x) => x.id === p.id);
    return sameArea[i + dir] || null;
  };
  const swapProposals = async (a, b) => {
    let [oa, ob] = [a.order, b.order];
    if (oa === ob) { oa = all.indexOf(a) + 1; ob = all.indexOf(b) + 1; }
    const [ra, rb] = await Promise.all([
      updateGovernmentProposal(a.id, { order: ob }),
      updateGovernmentProposal(b.id, { order: oa }),
    ]);
    setProposals((ps) => ps
      .map((p) => (p.id === a.id ? ra.data.data : p.id === b.id ? rb.data.data : p))
      .sort((x, y) => x.order - y.order || x.id - y.id));
  };

  return (
    <div className="max-w-5xl mx-auto px-4 py-8">
      <SectionEnableToggle settingKey="section_gobierno_enabled" defaultEnabled={false} />

      <div className="flex items-start justify-between gap-4">
        <div>
          <Link to="/admin" className="text-rojo text-sm hover:underline">&larr; Admin</Link>
          <h1 className="text-2xl font-extrabold">Gobierno: promesas y seguimiento</h1>
          {proposals && (
            <p className="text-sm text-gray-500 mt-1">
              {totals.proposals} promesas · {totals.checkable} verificables ({totals.commitment} compromisos, {totals.goal} objetivos) · {totals.unverifiable} no verificables
              {' · '}{totals.fulfilled} cumplidos · {totals.unfulfilled} incumplidos · {totals.pending} pendientes
            </p>
          )}
        </div>
        <button type="button" onClick={() => setCreating(true)} className="btn-primary text-sm shrink-0">+ Nueva promesa</button>
      </div>

      {creating && (
        <div className="card mt-4 border-rojo/30">
          <ProposalForm
            areas={areas}
            onCancel={() => setCreating(false)}
            onSave={async (data) => {
              const res = await createGovernmentProposal(data);
              setProposals((ps) => [...ps, res.data.data]);
              setCreating(false);
            }}
          />
        </div>
      )}

      <div className="mt-4 flex flex-wrap gap-2 items-center">
        <input type="search" value={search} onChange={(e) => setSearch(e.target.value)} placeholder="Buscar…" className="input-field text-sm w-56" />
        <select value={area} onChange={(e) => setArea(e.target.value)} className="input-field text-sm w-auto">
          <option value="">Todas las áreas</option>
          {areas.map((a) => <option key={a} value={a}>{a}</option>)}
        </select>
        <label className="text-sm text-gray-600 inline-flex items-center gap-1.5">
          <input type="checkbox" checked={hideUnverifiable} onChange={(e) => setHideUnverifiable(e.target.checked)} />
          Ocultar no verificables
        </label>
        <span className="text-xs text-gray-400">{visible.length} de {all.length}</span>
      </div>

      {proposals === null ? (
        <div className="py-12"><Loader /></div>
      ) : (
        <div className="mt-4 space-y-3">
          {visible.map((p) => {
            const prev = neighbor(p, -1);
            const next = neighbor(p, 1);
            return (
              <ProposalBlock
                key={p.id}
                proposal={p}
                areas={areas}
                onUpdated={update}
                onDeleted={(id) => setProposals((ps) => ps.filter((x) => x.id !== id))}
                onUp={prev ? () => swapProposals(p, prev) : null}
                onDown={next ? () => swapProposals(p, next) : null}
              />
            );
          })}
        </div>
      )}
    </div>
  );
}
