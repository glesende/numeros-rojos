import { useState, useEffect } from 'react';
import { Link } from 'react-router-dom';
import { BarChart, Bar, XAxis, YAxis, CartesianGrid, Tooltip, ResponsiveContainer } from 'recharts';
import { getBcraDebts, getBcraRejectedChecks } from '../../api/endpoints';
import Loader from '../common/Loader';
import StatTile from '../common/StatTile';
import { CHART_THEME, LINE_COLORS } from '../../constants/chartColors';
import { compact, money } from '../../utils/compactMoney';
import { formatPeriodLabel, translateSituation } from '../../utils/bcra';

const CHART_PERIODS = 12;
const MONTHS = ['ene', 'feb', 'mar', 'abr', 'may', 'jun', 'jul', 'ago', 'sep', 'oct', 'nov', 'dic'];
const MONTHS_LONG = ['enero', 'febrero', 'marzo', 'abril', 'mayo', 'junio', 'julio', 'agosto', 'septiembre', 'octubre', 'noviembre', 'diciembre'];
const LOWERCASE_WORDS = new Set(['de', 'la', 'del', 'y']);
const LEGAL_SUFFIXES = /\s+(S\.?A\.?U?\.?|S\.?R\.?L\.?|COOPERATIVO LIMITADO|LIMITADA|LTDA\.?)$/i;

/** "BANCO DE LA PROVINCIA DE BUENOS AIRES" → "Banco de la Provincia de Buenos Aires"; sin "S.A.", "S.R.L.", etc. */
function prettyEntity(name) {
  return name
    .replace(LEGAL_SUFFIXES, '')
    .toLowerCase()
    .split(/\s+/)
    .map((w, i) => (i > 0 && LOWERCASE_WORDS.has(w) ? w : w.charAt(0).toUpperCase() + w.slice(1)))
    .join(' ')
    .replace(/\bNacion\b/, 'Nación');
}

/** "202610" → "octubre de 2026". */
function periodLong(period) {
  return `${MONTHS_LONG[Number(period.slice(4, 6)) - 1]} de ${period.slice(0, 4)}`;
}

function formatDate(dateStr) {
  const [y, m, d] = dateStr.slice(0, 10).split('-');
  return `${d}-${m}-${y}`;
}

function DebtTooltip({ active, payload }) {
  if (!active || !payload?.length) return null;
  const row = payload[0].payload;
  return (
    <div className="bg-white border border-gray-200 rounded-lg shadow-lg p-3 text-sm">
      <p className="font-bold text-gray-800 mb-1">{formatPeriodLabel(row.period)}</p>
      <p className="font-semibold text-gray-900">{money(row.total_usd, 'USD')}</p>
    </div>
  );
}

/** Resumen de la landing: deuda total y cheques rechazados sin cubrir; evolución de 12 meses y deuda por entidad. */
export default function BcraSummary() {
  const [debts, setDebts] = useState(null);
  const [checks, setChecks] = useState(null);

  useEffect(() => {
    getBcraDebts()
      .then((res) => setDebts(res.data || { data: [] }))
      .catch(() => setDebts({ data: [] }));
    getBcraRejectedChecks()
      .then((res) => setChecks(res.data || { rows: [] }))
      .catch(() => setChecks({ rows: [] }));
  }, []);

  const header = (
    <div className="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-2 mb-5">
      <div>
        <h2 className="text-xl font-bold text-gray-900">Deudas bancarias</h2>
        <p className="text-sm text-gray-500 mt-0.5">Lo que el club le debe a bancos y financieras, según el BCRA</p>
      </div>
      <Link to="/deudas-bancarias" className="text-sm text-rojo hover:underline font-medium">
        Ver todos →
      </Link>
    </div>
  );

  if (debts === null || checks === null) {
    return <div className="card">{header}<div className="py-12"><Loader /></div></div>;
  }

  const series = debts.data || [];
  const latest = debts.latest;
  if (!series.length || !latest) {
    return (
      <div className="card">
        {header}
        <p className="text-sm text-gray-500 py-8 text-center">No hay datos de deuda bancaria disponibles todavía.</p>
      </div>
    );
  }

  const last = series[series.length - 1];
  const yearAgoPeriod = `${Number(last.period.slice(0, 4)) - 1}${last.period.slice(4)}`;
  const yearAgo = series.find((d) => d.period === yearAgoPeriod);
  const change = yearAgo?.total_usd ? last.total_usd / yearAgo.total_usd - 1 : null;

  const rows = [...latest.rows].sort((a, b) => b.amount_usd - a.amount_usd);

  const pending = (checks.rows || []).filter((r) => r.pending);
  const pendingTotal = pending.reduce((s, r) => s + Number(r.amount_ars), 0);
  const lastRejection = pending.map((r) => r.rejection_date).sort().at(-1);

  const periodLink = `/deudas-bancarias?period=${latest.period}`;

  const tiles = [
    <StatTile
      key="total"
      alert={change !== null && change > 0}
      label={`Deuda con bancos a ${periodLong(latest.period)}`}
      value={money(last.total_usd, 'USD')}
      tag={change !== null ? {
        good: change < 0,
        up: change > 0,
        text: `${change > 0 ? '+' : '−'}${Math.round(Math.abs(change) * 100)}% en un año`,
      } : null}
      sub={`Con ${rows.length} ${rows.length === 1 ? 'entidad' : 'entidades'}, en dólares al tipo de cambio de cada mes`}
      to={periodLink}
    />,
  ];
  if (pending.length > 0) {
    tiles.push(
      <StatTile
        key="checks"
        alert
        label="Cheques rechazados sin cubrir"
        value={pending.length}
        sub={`Suman ${money(pendingTotal, 'ARS')} · el último, del ${formatDate(lastRejection)}`}
        to="/deudas-bancarias#cheques"
      />
    );
  }

  const chartData = series.slice(-CHART_PERIODS).map((d) => ({
    ...d,
    label: MONTHS[Number(d.period.slice(4, 6)) - 1],
  }));
  const first = chartData[0];

  return (
    <div className="card overflow-hidden">
      {header}

      <div className="grid grid-cols-1 sm:grid-cols-2 gap-3 md:gap-4 mb-8">{tiles}</div>

      <div className="grid lg:grid-cols-5 gap-8">
        <div className="lg:col-span-3">
          <h3 className="text-sm font-bold text-gray-700 uppercase tracking-wide mb-3">
            Últimos {CHART_PERIODS} meses
            <span className="ml-2 normal-case font-normal text-gray-500 tracking-normal">
              {formatPeriodLabel(first.period)} a {formatPeriodLabel(last.period)}, en USD
            </span>
          </h3>
          <div
            className="h-56 md:h-64"
            role="img"
            aria-label={`Deuda bancaria mensual en dólares, de ${formatPeriodLabel(first.period)} a ${formatPeriodLabel(last.period)}: de ${money(first.total_usd, 'USD')} a ${money(last.total_usd, 'USD')}`}
          >
            <ResponsiveContainer width="100%" height="100%">
              <BarChart data={chartData} margin={{ top: 4, right: 4, left: 0, bottom: 0 }} barCategoryGap="30%">
                <CartesianGrid vertical={false} stroke={CHART_THEME.grid} />
                <XAxis dataKey="label" tick={{ fontSize: 10, fill: CHART_THEME.axisText }} tickLine={false} axisLine={{ stroke: CHART_THEME.axisLine }} interval={0} />
                <YAxis
                  tickFormatter={(v) => compact.format(v)}
                  tick={{ fontSize: 10, fill: CHART_THEME.axisText }}
                  tickLine={false}
                  axisLine={false}
                  width={52}
                />
                <Tooltip content={<DebtTooltip />} cursor={{ fill: CHART_THEME.tooltipCursor }} />
                <Bar dataKey="total_usd" fill={LINE_COLORS[0]} radius={[4, 4, 0, 0]} maxBarSize={24} />
              </BarChart>
            </ResponsiveContainer>
          </div>
        </div>

        <div className="lg:col-span-2">
          <h3 className="text-sm font-bold text-gray-700 uppercase tracking-wide mb-3">A quién le debe</h3>
          <ul className="space-y-2.5">
            {rows.map((r) => {
              const share = r.amount_usd / last.total_usd;
              return (
                <li key={r.entity}>
                  <Link
                    to={`${periodLink}&entity=${encodeURIComponent(r.entity)}`}
                    className="block rounded-xl border border-gray-200 bg-white p-3 transition-all hover:shadow-md hover:border-gray-300"
                  >
                    <div className="flex items-baseline justify-between gap-3">
                      <p className="text-sm font-semibold text-gray-900 min-w-0">{prettyEntity(r.entity)}</p>
                      <p className="text-base font-extrabold text-gray-900 whitespace-nowrap">{money(r.amount_usd, 'USD')}</p>
                    </div>
                    <div className="mt-2 h-1.5 rounded-full bg-gray-100 overflow-hidden">
                      <div
                        className="h-full rounded-full"
                        style={{ width: `${Math.max(share * 100, 1)}%`, backgroundColor: LINE_COLORS[0] }}
                      />
                    </div>
                    <div className="mt-1.5 flex flex-wrap gap-x-2 text-xs text-gray-500">
                      <span>{share < 0.01 ? 'menos del 1%' : `${Math.round(share * 100)}%`}</span>
                      {r.situation > 1 && <span className="text-egreso-dark font-medium">· {translateSituation(r.situation)}</span>}
                      {r.under_review && <span className="text-amber-700 font-medium">· En revisión</span>}
                      {r.legal_proceeding && <span className="text-egreso-dark font-medium">· Proceso judicial</span>}
                    </div>
                  </Link>
                </li>
              );
            })}
          </ul>
        </div>
      </div>
    </div>
  );
}
