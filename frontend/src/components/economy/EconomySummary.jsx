import { useState, useEffect, useMemo } from 'react';
import { Link } from 'react-router-dom';
import {
  BarChart,
  Bar,
  XAxis,
  YAxis,
  CartesianGrid,
  Tooltip,
  ReferenceLine,
  ResponsiveContainer,
} from 'recharts';
import { getEconomyRecords, getEconomyMonthlySummary } from '../../api/endpoints';
import Loader from '../common/Loader';
import { CHART_THEME } from '../../constants/chartColors';
import { financialColors } from '../../../tailwind.config.js';

const CURRENCIES = ['USD', 'EUR', 'ARS'];
const UPCOMING_LIMIT = 5;
const HORIZON_MONTHS = 12;
const COUNT_MONTHS = 6;

function isoDate(d) {
  return `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}-${String(d.getDate()).padStart(2, '0')}`;
}

const oneDecimal = new Intl.NumberFormat('es-AR', { maximumFractionDigits: 1 });
const noDecimals = new Intl.NumberFormat('es-AR', { maximumFractionDigits: 0 });

/** 4843718 → "4,8 M", 4374000000 → "4.374 M", 917000 → "917 mil". */
const compact = {
  format(n) {
    const abs = Math.abs(n);
    if (abs >= 100_000_000) return `${noDecimals.format(n / 1_000_000)} M`;
    if (abs >= 1_000_000) return `${oneDecimal.format(n / 1_000_000)} M`;
    if (abs >= 1_000) return `${noDecimals.format(n / 1_000)} mil`;
    return noDecimals.format(n);
  },
};

/** "−USD 4,8 M", "$ 782 M", "EUR 917 mil". */
function money(value, currency, { signed = false } = {}) {
  const sign = value < 0 ? '−' : signed && value > 0 ? '+' : '';
  const prefix = currency === 'ARS' ? '$' : currency;
  return `${sign}${prefix} ${compact.format(Math.abs(value))}`;
}

function formatDate(dateStr) {
  if (!dateStr) return '-';
  const d = new Date(dateStr);
  return `${String(d.getUTCDate()).padStart(2, '0')}-${String(d.getUTCMonth() + 1).padStart(2, '0')}-${d.getUTCFullYear()}`;
}

function daysUntil(dateStr) {
  const today = new Date();
  today.setHours(0, 0, 0, 0);
  const [y, m, d] = dateStr.slice(0, 10).split('-').map(Number);
  return Math.round((new Date(y, m - 1, d) - today) / 86_400_000);
}

function StatTile({ label, value, tag, sub, to, alert = false }) {
  return (
    <Link
      to={to}
      className={`group flex flex-col justify-between rounded-xl border bg-white p-4 md:p-5 transition-all hover:shadow-md ${
        alert ? 'border-rojo/30 hover:border-rojo' : 'border-gray-200 hover:border-gray-300'
      }`}
    >
      <p className="text-xs md:text-sm font-medium text-gray-500 leading-tight">
        {alert && <span className="inline-block w-2 h-2 rounded-full bg-rojo mr-1.5 align-middle" aria-hidden="true" />}
        {label}
      </p>
      <p className="mt-2 text-3xl md:text-4xl font-extrabold text-gray-900 leading-none tracking-tight">{value}</p>
      {tag && (
        <p className={`mt-1.5 text-xs font-semibold ${tag.good ? 'text-ingreso-dark' : 'text-egreso-dark'}`}>
          {tag.good ? '▲' : '▼'} {tag.text}
        </p>
      )}
      {sub && <p className="mt-2 text-xs text-gray-500 leading-snug">{sub}</p>}
      <span className="mt-3 text-xs font-medium text-rojo opacity-80 group-hover:opacity-100">Ver detalle →</span>
    </Link>
  );
}

function FlowTooltip({ active, payload, currency }) {
  if (!active || !payload?.length) return null;
  const row = payload[0].payload;
  const net = row.cobros + row.pagos;
  return (
    <div className="bg-white border border-gray-200 rounded-lg shadow-lg p-3 text-sm min-w-[180px]">
      <p className="font-bold text-gray-800 mb-2 border-b border-gray-100 pb-1">{row.label_long}</p>
      <div className="flex justify-between gap-4">
        <span className="flex items-center gap-1.5 text-gray-600">
          <span className="w-2.5 h-2.5 rounded-sm" style={{ backgroundColor: financialColors.ingreso.DEFAULT }} />
          Cobros
        </span>
        <span className="font-semibold">{money(row.cobros, currency)}</span>
      </div>
      <div className="flex justify-between gap-4">
        <span className="flex items-center gap-1.5 text-gray-600">
          <span className="w-2.5 h-2.5 rounded-sm" style={{ backgroundColor: financialColors.egreso.DEFAULT }} />
          Pagos
        </span>
        <span className="font-semibold">{money(-row.pagos, currency)}</span>
      </div>
      <div className="flex justify-between gap-4 mt-1 pt-1 border-t border-gray-100">
        <span className="text-gray-600">Neto</span>
        <span className="font-semibold">{money(net, currency, { signed: true })}</span>
      </div>
    </div>
  );
}

/** Cobros (arriba) y pagos (abajo) por mes, próximos 12 meses, una moneda a la vez. */
function UpcomingFlowChart({ months }) {
  const available = CURRENCIES.filter((c) =>
    months.some((m) => m[`ingresos_${c.toLowerCase()}`] > 0 || m[`egresos_${c.toLowerCase()}`] > 0)
  );
  const [currency, setCurrency] = useState(null);
  const active = available.includes(currency) ? currency : available[0];

  if (!active) {
    return <p className="text-sm text-gray-500 py-8 text-center">No hay pagos ni cobros registrados para los próximos meses.</p>;
  }

  const key = active.toLowerCase();
  const data = months.map((m) => ({
    label: m.month_label,
    label_long: m.label_long,
    cobros: m[`ingresos_${key}`] || 0,
    pagos: -(m[`egresos_${key}`] || 0),
  }));
  const totalCobros = data.reduce((s, d) => s + d.cobros, 0);
  const totalPagos = data.reduce((s, d) => s - d.pagos, 0);

  return (
    <div>
      <div className="flex flex-wrap items-center justify-between gap-3 mb-3">
        <div className="flex gap-4 text-xs text-gray-600">
          <span className="flex items-center gap-1.5">
            <span className="w-3 h-3 rounded-sm" style={{ backgroundColor: financialColors.ingreso.DEFAULT }} />
            Cobros <strong className="text-gray-900">{money(totalCobros, active)}</strong>
          </span>
          <span className="flex items-center gap-1.5">
            <span className="w-3 h-3 rounded-sm" style={{ backgroundColor: financialColors.egreso.DEFAULT }} />
            Pagos <strong className="text-gray-900">{money(totalPagos, active)}</strong>
          </span>
        </div>
        {available.length > 1 && (
          <div className="flex gap-1 bg-gray-100 rounded-lg p-1" role="group" aria-label="Moneda">
            {available.map((c) => (
              <button
                key={c}
                type="button"
                onClick={() => setCurrency(c)}
                aria-pressed={c === active}
                className={`px-3 py-1 rounded-md text-xs font-semibold transition-all ${
                  c === active ? 'bg-white text-gray-900 shadow-sm' : 'text-gray-500 hover:text-gray-700'
                }`}
              >
                {c}
              </button>
            ))}
          </div>
        )}
      </div>
      <div className="h-56 md:h-64" role="img" aria-label={`Cobros y pagos por mes en ${active}, próximos ${HORIZON_MONTHS} meses: cobros ${money(totalCobros, active)}, pagos ${money(totalPagos, active)}`}>
        <ResponsiveContainer width="100%" height="100%">
          <BarChart data={data} stackOffset="sign" margin={{ top: 4, right: 4, left: 0, bottom: 0 }} barCategoryGap="30%">
            <CartesianGrid vertical={false} stroke={CHART_THEME.grid} />
            <XAxis dataKey="label" tick={{ fontSize: 10, fill: CHART_THEME.axisText }} tickLine={false} axisLine={false} interval={0} />
            <YAxis
              tickFormatter={(v) => compact.format(Math.abs(v))}
              tick={{ fontSize: 10, fill: CHART_THEME.axisText }}
              tickLine={false}
              axisLine={false}
              width={58}
            />
            <Tooltip content={<FlowTooltip currency={active} />} cursor={{ fill: CHART_THEME.tooltipCursor }} />
            <ReferenceLine y={0} stroke={CHART_THEME.axisText} strokeWidth={1} />
            <Bar dataKey="cobros" stackId="flow" fill={financialColors.ingreso.DEFAULT} radius={[4, 4, 0, 0]} maxBarSize={24} />
            <Bar dataKey="pagos" stackId="flow" fill={financialColors.egreso.DEFAULT} radius={[0, 0, 4, 4]} maxBarSize={24} />
          </BarChart>
        </ResponsiveContainer>
      </div>
    </div>
  );
}

/** Resumen de la landing: cifras clave en tarjetas, el flujo de los próximos 12 meses y los próximos compromisos. */
export default function EconomySummary() {
  const [overdue, setOverdue] = useState(null);
  const [horizon, setHorizon] = useState(null);
  const [upcoming, setUpcoming] = useState(null);
  const [monthly, setMonthly] = useState(null);

  const { today, horizonEnd } = useMemo(() => {
    const now = new Date();
    const end = new Date(now.getFullYear(), now.getMonth() + COUNT_MONTHS, 0);
    return { today: isoDate(now), horizonEnd: isoDate(end) };
  }, []);

  useEffect(() => {
    getEconomyRecords({ overdue: 1, carried_out: 0, per_page: 1 })
      .then((res) => setOverdue(res.data.totals || {}))
      .catch(() => setOverdue({}));
    getEconomyRecords({ date_from: today, date_to: horizonEnd, per_page: 1 })
      .then((res) => setHorizon(res.data.meta?.total ?? 0))
      .catch(() => setHorizon(0));
    getEconomyRecords({ date_from: today, sort_by: 'record_date', sort_dir: 'asc', per_page: UPCOMING_LIMIT })
      .then((res) => setUpcoming({ items: res.data.data || [], total: res.data.meta?.total ?? 0 }))
      .catch(() => setUpcoming({ items: [], total: 0 }));
    getEconomyMonthlySummary()
      .then((res) => setMonthly(res.data.data || []))
      .catch(() => setMonthly([]));
  }, [today, horizonEnd]);

  const nextMonths = useMemo(() => {
    if (!monthly) return [];
    const now = new Date();
    const keys = Array.from({ length: HORIZON_MONTHS }, (_, i) => {
      const d = new Date(now.getFullYear(), now.getMonth() + i, 1);
      return { key: `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}`, d };
    });
    return keys.map(({ key, d }) => ({
      ...(monthly.find((m) => m.month === key) || {}),
      month: key,
      month_label: d.toLocaleDateString('es-AR', { month: 'short' }).replace('.', '').slice(0, 3),
      label_long: d.toLocaleDateString('es-AR', { month: 'long', year: 'numeric' }).replace(/^./, (c) => c.toUpperCase()),
    }));
  }, [monthly]);

  const overdueLink = '/economia?overdue=1&carried_out=0';
  const next = upcoming?.items[0];
  const nextDays = next?.record_date ? daysUntil(next.record_date) : null;
  const horizonLabel = new Date(`${horizonEnd}T00:00:00`).toLocaleDateString('es-AR', { month: 'long', year: 'numeric' });

  const tiles = [];
  if (overdue?.cantidad > 0) {
    tiles.push(
      <StatTile
        key="overdue"
        alert
        label="Vencidos sin confirmar"
        value={overdue.cantidad}
        sub="Pagos y cobros con fecha pasada sin confirmación de realizado"
        to={overdueLink}
      />
    );
    CURRENCIES.forEach((c) => {
      const k = c.toLowerCase();
      const cobros = overdue[`total_cobros_${k}`] || 0;
      const pagos = overdue[`total_pagos_${k}`] || 0;
      if (!cobros && !pagos) return;
      tiles.push(
        <StatTile
          key={`balance-${c}`}
          alert={overdue[`balance_${k}`] < 0}
          label={`Saldo vencido en ${c}`}
          value={money(overdue[`balance_${k}`] || 0, c, { signed: true })}
          tag={overdue[`balance_${k}`] ? { good: overdue[`balance_${k}`] > 0, text: overdue[`balance_${k}`] > 0 ? 'a favor del club' : 'en contra del club' } : null}
          sub={`Cobros ${money(cobros, c)} · pagos ${money(pagos, c)}`}
          to={`${overdueLink}&currency=${c}`}
        />
      );
    });
  }
  if (next) {
    tiles.push(
      <StatTile
        key="next"
        label="Próximo compromiso"
        value={nextDays === 0 ? 'Hoy' : nextDays === 1 ? 'Mañana' : `En ${nextDays} días`}
        sub={`${formatDate(next.record_date)} · ${next.type === 'cobro' ? 'Cobro' : 'Pago'} ${money(Number(next.amount), next.currency || 'ARS')} · ${next.description || ''}`}
        to={`/economia/${next.id}`}
      />
    );
  }
  if (horizon > 0) {
    tiles.push(
      <StatTile
        key="horizon"
        label={`Compromisos en los próximos ${COUNT_MONTHS} meses`}
        value={horizon}
        sub={`Pagos y cobros con fecha hasta ${horizonLabel}`}
        to={`/economia?date_from=${today}&date_to=${horizonEnd}&sort_dir=asc`}
      />
    );
  }

  const loading = overdue === null || upcoming === null || horizon === null;

  return (
    <div className="card overflow-hidden">
      <div className="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-2 mb-5">
        <div>
          <h2 className="text-xl font-bold text-gray-900">Compromisos económicos</h2>
          <p className="text-sm text-gray-500 mt-0.5">Lo que el club debe pagar y cobrar, y lo que quedó atrasado</p>
        </div>
        <Link to="/economia" className="text-sm text-rojo hover:underline font-medium">
          Ver todos →
        </Link>
      </div>

      {loading ? (
        <div className="py-12"><Loader /></div>
      ) : (
        tiles.length > 0 && <div className="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-3 md:gap-4 mb-8">{tiles}</div>
      )}

      <div className="grid lg:grid-cols-5 gap-8">
        <div className="lg:col-span-3">
          <h3 className="text-sm font-bold text-gray-700 uppercase tracking-wide mb-3">
            Próximos {HORIZON_MONTHS} meses
          </h3>
          {monthly === null ? <div className="py-12"><Loader /></div> : <UpcomingFlowChart months={nextMonths} />}
        </div>

        <div className="lg:col-span-2">
          <h3 className="text-sm font-bold text-gray-700 uppercase tracking-wide mb-3">Próximos compromisos</h3>
          {upcoming === null ? (
            <div className="py-8"><Loader /></div>
          ) : upcoming.items.length === 0 ? (
            <p className="text-sm text-gray-500 py-4">No hay compromisos próximos registrados.</p>
          ) : (
            <ul className="space-y-2.5">
              {upcoming.items.map((r) => {
                const isCobro = r.type === 'cobro';
                const days = daysUntil(r.record_date);
                return (
                  <li key={r.id}>
                    <Link
                      to={`/economia/${r.id}`}
                      className={`block rounded-xl border border-gray-200 border-l-4 bg-white p-3 transition-all hover:shadow-md hover:border-gray-300 ${
                        isCobro ? 'border-l-ingreso' : 'border-l-egreso'
                      }`}
                    >
                      <div className="flex items-center justify-between gap-2">
                        <span className={isCobro ? 'badge-cobro' : 'badge-pago'}>{r.type}</span>
                        <span className="text-xs text-gray-500">
                          {formatDate(r.record_date)}
                          {days >= 0 && days <= 30 && (
                            <span className="ml-1 font-medium text-gray-700">· {days === 0 ? 'hoy' : days === 1 ? 'mañana' : `en ${days} días`}</span>
                          )}
                        </span>
                      </div>
                      <p className="mt-2 text-sm font-semibold text-gray-900 line-clamp-2">{r.description || '-'}</p>
                      <div className="mt-1 flex items-end justify-between gap-3">
                        <p className="text-xs text-gray-500 min-w-0 truncate">{r.entity || ''}</p>
                        <p className={`text-lg font-extrabold whitespace-nowrap leading-none ${isCobro ? 'text-ingreso-dark' : 'text-egreso-dark'}`}>
                          {money(Number(r.amount), r.currency || 'ARS')}
                        </p>
                      </div>
                    </Link>
                  </li>
                );
              })}
            </ul>
          )}
          {upcoming?.total > UPCOMING_LIMIT && (
            <Link to={`/economia?date_from=${today}&sort_dir=asc`} className="inline-block mt-3 text-sm text-rojo hover:underline font-medium">
              Ver los {upcoming.total} próximos →
            </Link>
          )}
        </div>
      </div>
    </div>
  );
}
