import test from 'node:test';
import assert from 'node:assert/strict';
import { FALLBACK_SECTOR_OPTIONS, normalizeSectorOptions } from './sectorOptions';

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

test('normalizeSectorOptions uses the safe fallback when API data is unavailable and honors an empty active catalogue', () => {
  assert.deepEqual(normalizeSectorOptions(null), FALLBACK_SECTOR_OPTIONS);
  assert.deepEqual(normalizeSectorOptions({ sectors: [] }), []);
  assert.ok(FALLBACK_SECTOR_OPTIONS.some((sector) => sector.name === 'Sector 73'));
  assert.ok(FALLBACK_SECTOR_OPTIONS.some((sector) => sector.name === 'Sector 81'));
});
