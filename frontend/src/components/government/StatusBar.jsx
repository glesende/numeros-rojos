/** Barra apilada cumplidos / incumplidos / pendientes sobre el total de compromisos y objetivos. */
export default function StatusBar({ totals }) {
  const total = totals.checkable || 1;
  const pct = (n) => `${(n / total) * 100}%`;
  return (
    <div>
      <div className="flex h-2.5 rounded-full overflow-hidden bg-gray-100" role="img"
        aria-label={`${totals.fulfilled} cumplidos, ${totals.unfulfilled} incumplidos y ${totals.pending} pendientes de ${totals.checkable}`}>
        <div className="bg-ingreso" style={{ width: pct(totals.fulfilled) }} />
        <div className="bg-egreso" style={{ width: pct(totals.unfulfilled) }} />
      </div>
      <p className="mt-1.5 text-xs text-gray-500 flex flex-wrap gap-x-4">
        <span><span className="inline-block w-2 h-2 rounded-full bg-ingreso mr-1" />{totals.fulfilled} cumplidos</span>
        <span><span className="inline-block w-2 h-2 rounded-full bg-egreso mr-1" />{totals.unfulfilled} incumplidos</span>
        <span><span className="inline-block w-2 h-2 rounded-full bg-gray-300 mr-1" />{totals.pending} pendientes</span>
      </p>
    </div>
  );
}
