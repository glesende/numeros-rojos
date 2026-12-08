import test from 'node:test';
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { evaluate } from '../scripts/check-audit.mjs';

const advisory = { source: 1, name: 'paquete', severity: 'low', url: 'https://github.com/advisories/GHSA-aaaa-bbbb-cccc' };
const report = (vulnerabilities) => ({
  vulnerabilities,
  metadata: { vulnerabilities: { total: Object.keys(vulnerabilities).length } },
});
const vulnerable = report({ paquete: { via: [advisory] }, padre: { via: ['paquete'] } });
const except = (review, reason = 'sin parche') => ({ 'GHSA-aaaa-bbbb-cccc': { reason, review } });

test('sin avisos pasa', () => {
  assert.equal(evaluate(report({}), {}, '2026-12-08').ok, true);
});

test('cualquier aviso bloquea, aunque sea de severidad baja', () => {
  assert.equal(evaluate(vulnerable, {}, '2026-12-08').ok, false);
});

test('una excepción vigente y justificada deja pasar', () => {
  assert.equal(evaluate(vulnerable, except('2026-12-08'), '2026-12-08').ok, true);
});

test('una excepción vencida, sin motivo o sin fecha bloquea', () => {
  for (const exceptions of [except('2026-12-07'), except('2027-01-01', ''), except('pronto')]) {
    assert.equal(evaluate(vulnerable, exceptions, '2026-12-08').ok, false);
  }
});

test('si npm no responde con un reporte, bloquea', () => {
  assert.equal(evaluate({ message: 'ENOTFOUND registry.npmjs.org', error: {} }, {}, '2026-12-08').ok, false);
  assert.equal(evaluate(report({ paquete: { via: ['otro'] } }), {}, '2026-12-08').ok, false);
});

test('las excepciones versionadas tienen motivo y fecha de revisión', () => {
  const exceptions = JSON.parse(readFileSync(new URL('../audit-exceptions.json', import.meta.url), 'utf8'));
  for (const [id, { reason, review }] of Object.entries(exceptions)) {
    assert.ok(reason, `${id} sin motivo`);
    assert.match(review, /^\d{4}-\d{2}-\d{2}$/, `${id} sin fecha de revisión`);
  }
});
