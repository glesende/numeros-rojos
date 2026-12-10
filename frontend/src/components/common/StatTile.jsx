import { Link } from 'react-router-dom';

/** Tarjeta con una cifra grande, enlazada al detalle. `alert` la marca en rojo; `tag.good` pinta verde o rojo; la flecha sigue a `tag.up` (si falta, a `tag.good`). */
export default function StatTile({ label, value, tag, sub, to, alert = false }) {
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
          {(tag.up ?? tag.good) ? '▲' : '▼'} {tag.text}
        </p>
      )}
      {sub && <p className="mt-2 text-xs text-gray-500 leading-snug">{sub}</p>}
      <span className="mt-3 text-xs font-medium text-rojo opacity-80 group-hover:opacity-100">Ver detalle →</span>
    </Link>
  );
}
