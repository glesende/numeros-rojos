// Puerta de `npm audit` en `make audit` (docs/ci.md): npm audit --json | node scripts/check-audit.mjs
// npm no permite ignorar un aviso, así que las excepciones van en audit-exceptions.json:
//   { "GHSA-xxxx-xxxx-xxxx": { "reason": "por qué", "review": "AAAA-MM-DD" } }
// Pasada la fecha de revisión la excepción deja de valer. Ante cualquier duda, bloquea.
import { readFileSync } from 'node:fs';
import { pathToFileURL } from 'node:url';

export function evaluate(report, exceptions, today) {
  if (!report?.metadata?.vulnerabilities || !report.vulnerabilities) {
    return { ok: false, lines: [`npm audit no devolvió un reporte: ${report?.message ?? report?.error?.summary ?? 'respuesta inesperada'}`] };
  }

  const advisories = new Map();
  for (const vulnerability of Object.values(report.vulnerabilities)) {
    for (const via of vulnerability.via) {
      if (typeof via === 'object') advisories.set(via.url?.split('/').pop() || String(via.source), via);
    }
  }

  let ok = true;
  const lines = [];
  for (const [id, advisory] of advisories) {
    const exception = exceptions[id];
    const valid = Boolean(exception?.reason) && /^\d{4}-\d{2}-\d{2}$/.test(exception.review ?? '') && exception.review >= today;
    ok &&= valid;
    const status = valid
      ? `EXCEPCIÓN hasta ${exception.review}: ${exception.reason}`
      : exception ? 'BLOQUEA (excepción vencida o incompleta)' : 'BLOQUEA';
    lines.push(`${id} ${advisory.name} (${advisory.severity}): ${status}`);
  }

  if (advisories.size === 0 && report.metadata.vulnerabilities.total > 0) {
    return { ok: false, lines: ['npm audit informa vulnerabilidades pero no se pudo leer ningún aviso'] };
  }

  return { ok, lines };
}

if (import.meta.url === pathToFileURL(process.argv[1] ?? '').href) {
  let result;
  try {
    const exceptions = JSON.parse(readFileSync(new URL('../audit-exceptions.json', import.meta.url), 'utf8'));
    result = evaluate(JSON.parse(readFileSync(0, 'utf8')), exceptions, new Date().toISOString().slice(0, 10));
  } catch (error) {
    result = { ok: false, lines: [`no se pudo evaluar la auditoría: ${error.message}`] };
  }
  result.lines.forEach((line) => console.log(line));
  console.log(result.ok ? 'npm audit OK' : 'npm audit: hay avisos que bloquean (ver docs/ci.md)');
  process.exitCode = result.ok ? 0 : 1;
}
