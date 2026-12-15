import { useEffect, useState } from 'react';
import { Link } from 'react-router-dom';
import { getGovernment } from '../../api/endpoints';
import Loader from '../common/Loader';
import StatTile from '../common/StatTile';
import StatusBar from './StatusBar';
import { computeTotals } from './labels';

/** Resumen de la landing: cuánto de lo prometido es verificable y cuánto se cumplió. */
export default function GovernmentSummary() {
  const [proposals, setProposals] = useState(null);

  useEffect(() => {
    getGovernment()
      .then((res) => setProposals(res.data.data || []))
      .catch(() => setProposals([]));
  }, []);

  const header = (
    <div className="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-2 mb-5">
      <div>
        <h2 className="text-xl font-bold text-gray-900">Gobierno</h2>
        <p className="text-sm text-gray-500 mt-0.5">Lo que prometió la gestión de Luciano Nakis y lo que va cumpliendo</p>
      </div>
      <Link to="/gobierno" className="text-sm text-rojo hover:underline font-medium">
        Ver todas →
      </Link>
    </div>
  );

  if (proposals === null) {
    return <div className="card">{header}<div className="py-12"><Loader /></div></div>;
  }
  if (proposals.length === 0) {
    return <div className="card">{header}<p className="text-center py-8 text-gray-500">Todavía no hay promesas cargadas.</p></div>;
  }

  const t = computeTotals(proposals);
  return (
    <div className="card">
      {header}
      <div className="grid grid-cols-2 md:grid-cols-4 gap-3">
        <StatTile label="Promesas" value={t.proposals} sub="Unificadas entre video, web y entrevistas" to="/gobierno" />
        <StatTile label="Verificables" value={t.checkable} sub={`${t.commitment} compromisos y ${t.goal} objetivos`} to="/gobierno?tipo=checkable" />
        <StatTile label="No verificables" value={t.unverifiable} sub="Promesas sin forma objetiva de evaluarlas" to="/gobierno?tipo=no-verificable" />
        <StatTile label="Cumplidos" value={`${t.fulfilled}/${t.checkable}`} sub={`${t.unfulfilled} incumplidos`} to="/gobierno?estado=fulfilled" alert={t.unfulfilled > 0} />
      </div>
      <div className="mt-4">
        <StatusBar totals={t} />
      </div>
    </div>
  );
}
