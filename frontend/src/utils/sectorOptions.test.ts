import test from 'node:test';
import assert from 'node:assert/strict';
import { normalizePhase, normalizeSectorOptions, phaseLabel, sectorsForPhase } from './sectorOptions';

test('normalizeSectorOptions maps active API sectors and retains phase labels', () => {
  const result = normalizeSectorOptions({
    success: true,
    sectors: [
      { id: 'sec-1', name: 'Sector 73', phase: 'Phase 1' },
      { id: 'sec-2', name: 'Sector 80', phase: 'Phase 2' },
    ],
  });

  assert.deepEqual(result, [
    { name: 'Sector 73', phase: 'Phase 1' },
    { name: 'Sector 80', phase: 'Phase 2' },
  ]);
});

test('normalizeSectorOptions ignores invalid rows and duplicate names', () => {
  const result = normalizeSectorOptions({
    sectors: [
      null,
      { name: '' },
      { name: ' Sector 74 ', phase: ' Phase 1 ' },
      { name: 'sector 74', phase: 'Phase 2' },
    ],
  });

  assert.deepEqual(result, [{ name: 'Sector 74', phase: 'Phase 1' }]);
});

test('normalizeSectorOptions returns empty for unavailable/malformed payloads and empty active catalogue', () => {
  assert.deepEqual(normalizeSectorOptions(null), []);
  assert.deepEqual(normalizeSectorOptions({ sectors: [] }), []);
  assert.deepEqual(normalizeSectorOptions({}), []);
});

test('normalizePhase maps Phase 3 and New Balloting variants', () => {
  assert.equal(normalizePhase('Phase 3'), 'Phase 3');
  assert.equal(normalizePhase('New Balloting'), 'Phase 3');
  assert.equal(normalizePhase('Phase 3 / New Balloting'), 'Phase 3');
  assert.equal(normalizePhase(' phase 3/new balloting '), 'Phase 3');
  assert.equal(phaseLabel('Phase 3'), 'Phase 3 / New Balloting');
});

test('sectorsForPhase filters by selected phase; unknown phase yields no options (phase must be selected first)', () => {
  const sectors = [
    { name: 'Sector 70-D', phase: 'Phase 1' },
    { name: 'Sector 63', phase: 'Phase 2' },
    { name: 'Sector 85', phase: 'Phase 3' },
  ];
  assert.deepEqual(sectorsForPhase(sectors, 'Phase 1').map((s) => s.name), ['Sector 70-D']);
  assert.deepEqual(sectorsForPhase(sectors, 'Phase 2').map((s) => s.name), ['Sector 63']);
  assert.deepEqual(sectorsForPhase(sectors, 'Phase 3').map((s) => s.name), ['Sector 85']);
  assert.deepEqual(sectorsForPhase(sectors, 'New Balloting').map((s) => s.name), ['Sector 85']);
  assert.deepEqual(sectorsForPhase(sectors, 'All'), []);
  assert.deepEqual(sectorsForPhase(sectors, ''), []);
});
