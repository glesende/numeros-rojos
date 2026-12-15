import { useEffect } from 'react';
import { PROMPT_STEPS } from './promptContent';

const POINTS = [
  {
    title: 'Qué promesas se relevan',
    body: 'Solo las oficiales de la lista ganadora: las diapositivas del video de presentación de la plataforma, la sección Propuestas de la web de Lista Roja y lo que dijeron en entrevistas el candidato y los integrantes de su equipo, según el relevamiento de eleccionesrojo.com. Las promesas repetidas en varias fuentes se unifican en una sola, con todas sus fuentes.',
  },
  {
    title: 'Compromiso, objetivo o no verificable',
    body: 'Un compromiso es una acción concreta que se puede verificar como cumplida o no. Un objetivo (en el instructivo, "meta") es igual, pero además fija una cifra o un plazo que define si se alcanzó. Una promesa es no verificable cuando no hay forma objetiva de decir si se cumplió: frases abstractas, valoraciones ("de primer nivel", "competitivo"), intenciones sin desarrollo o cosas a las que solo se les pone nombre. En cada una se explica por qué.',
  },
  {
    title: 'Fuentes',
    body: 'Cada promesa muestra de dónde sale: la diapositiva del video (con su minuto y una copia de la imagen), el texto de la web de la lista o la cita textual de la entrevista, con el link al minuto exacto y una copia archivada.',
  },
  {
    title: 'Seguimiento del cumplimiento',
    body: 'Todos los compromisos y objetivos arrancan como pendientes. Cuando hay información verificable, se marcan como cumplidos o incumplidos, con la fecha, un comentario y el link a la evidencia.',
  },
];

function renderInline(text) {
  return text.split(/(\*\*[^*]+\*\*)/g).map((part, i) =>
    part.startsWith('**') && part.endsWith('**')
      ? <strong key={i} className="font-semibold text-gray-800">{part.slice(2, -2)}</strong>
      : part
  );
}

export default function GovernmentMethodologyModal({ open, onClose }) {
  useEffect(() => {
    if (!open) return;
    document.body.style.overflow = 'hidden';
    return () => { document.body.style.overflow = ''; };
  }, [open]);

  if (!open) return null;

  return (
    <div
      className="fixed inset-0 z-50 flex items-center justify-center p-4 bg-black/50"
      onClick={onClose}
    >
      <div
        className="bg-white rounded-2xl shadow-xl w-full max-w-xl max-h-[85vh] overflow-y-auto"
        onClick={(e) => e.stopPropagation()}
      >
        <div className="flex items-center justify-between p-4 border-b sticky top-0 bg-white rounded-t-2xl z-10">
          <p className="font-bold text-base leading-tight">Metodología</p>
          <button
            onClick={onClose}
            className="p-2 rounded-lg hover:bg-gray-100 text-gray-400 hover:text-gray-600 transition-colors"
            aria-label="Cerrar"
          >
            <svg className="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
              <path strokeLinecap="round" strokeLinejoin="round" strokeWidth={2} d="M6 18L18 6M6 6l12 12" />
            </svg>
          </button>
        </div>

        <div className="p-4 space-y-4">
          <p className="text-sm text-gray-500">
            Así se arma el contenido de esta sección.
          </p>
          {POINTS.map((point) => (
            <div key={point.title}>
              <p className="text-sm font-semibold text-gray-900">{point.title}</p>
              <p className="text-sm text-gray-600 mt-0.5">{point.body}</p>
            </div>
          ))}

          <div>
            <p className="text-sm font-semibold text-gray-900">Detalle técnico</p>
            <p className="text-sm text-gray-600 mt-0.5">
              El análisis de las promesas se realizó con el modelo <strong className="font-semibold text-gray-800">Claude Opus 5.5</strong>, de Anthropic, con el mismo instructivo que se usó para las listas en las elecciones y una auditoría de segunda revisión sobre cada resultado. Abajo está el texto real de ese instructivo.
            </p>
          </div>

          <details className="group border-t pt-3">
            <summary className="cursor-pointer text-sm font-semibold text-rojo hover:underline select-none list-none flex items-center gap-1">
              <svg className="w-3.5 h-3.5 transition-transform group-open:rotate-90" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true">
                <path fillRule="evenodd" d="M7.21 14.77a.75.75 0 01.02-1.06L11.168 10 7.23 6.29a.75.75 0 111.04-1.08l4.5 4.25a.75.75 0 010 1.08l-4.5 4.25a.75.75 0 01-1.06-.02z" clipRule="evenodd" />
              </svg>
              Ver el prompt completo (instructivo real que sigue el modelo)
            </summary>
            <div className="mt-3 space-y-3 bg-gray-50 rounded-lg p-3">
              {PROMPT_STEPS.map((step) => (
                <div key={step.title}>
                  <p className="text-xs font-bold text-gray-800">{step.title}</p>
                  <div className="mt-1 space-y-1.5">
                    {step.blocks.map((block, i) =>
                      block.type === 'ul' ? (
                        <ul key={i} className="space-y-1 pl-0.5">
                          {block.items.map((item, j) => (
                            <li key={j} className="text-xs text-gray-600 leading-relaxed">{renderInline(item)}</li>
                          ))}
                        </ul>
                      ) : (
                        <p key={i} className="text-xs text-gray-600 leading-relaxed">{renderInline(block.text)}</p>
                      )
                    )}
                  </div>
                </div>
              ))}
              <p className="text-[11px] text-gray-400 pt-1 border-t">
                Se omiten acá los pasos puramente operativos de scraping y de carga a la base de datos — el texto completo, incluido el historial de ajustes, está versionado en el repositorio público del proyecto.
              </p>
            </div>
          </details>
        </div>
      </div>
    </div>
  );
}
