/**
 * Node tests for Flow Board invite helpers.
 * Run: node tests/js/flowboard_invite_helpers.test.js
 */
const assert = require('assert');
const path = require('path');
const H = require(path.join(__dirname, '../../public/js/flowboard_invite_helpers.js'));

let passed = 0;
let failed = 0;
function test(name, fn) {
  try {
    fn();
    passed++;
    console.log('  OK  ' + name);
  } catch (e) {
    failed++;
    console.log('  FAIL ' + name + ' :: ' + e.message);
  }
}

test('detects telehealth visit text', () => {
  assert.strictEqual(H.isTelehealthVisitText('Telehealth New Patient'), true);
  assert.strictEqual(H.isTelehealthVisitText('Office Visit'), false);
});

test('row-like detection uses visitType or cells', () => {
  assert.strictEqual(H.isTelehealthRowLike({ visitType: 'Telehealth Established' }), true);
  assert.strictEqual(H.isTelehealthRowLike({ cells: ['1', 'Dogg', 'Office Visit'] }), false);
  assert.strictEqual(H.isTelehealthRowLike({ cells: ['1', 'Dogg', 'Telehealth New Patient'] }), true);
});

test('camera blue when no invite', () => {
  const s = H.cameraButtonState(null);
  assert.strictEqual(s.colorClass, 'btn-primary');
  assert.strictEqual(s.dataInvited, '0');
  assert.strictEqual(s.label, 'invite');
  assert.ok(s.title.toLowerCase().includes('click'));
});

test('camera amber when queued, green only when sent', () => {
  const q = H.cameraButtonState({
    invited: true,
    sent: false,
    datetime_queued: '2026-08-25 09:00:00',
  });
  const s = H.cameraButtonState({
    invited: true,
    sent: true,
    datetime_queued: '2026-08-25 09:00:00',
    datetime_sent: '2026-08-25 09:05:00',
  });
  const e = H.cameraButtonState({
    invited: true,
    sent: false,
    error: true,
    datetime_queued: '2026-08-25 09:00:00',
  });
  assert.strictEqual(q.colorClass, 'btn-warning');
  assert.strictEqual(q.label, 'queued');
  assert.strictEqual(s.colorClass, 'btn-success');
  assert.strictEqual(s.label, 'invited');
  assert.strictEqual(e.colorClass, 'btn-danger');
  assert.strictEqual(e.label, 'error');
  assert.ok(q.title.includes('queued'));
  assert.ok(s.title.includes('sent'));
});

test('click queues only when not invited', () => {
  assert.strictEqual(H.shouldQueueInviteOnClick(null), true);
  assert.strictEqual(H.shouldQueueInviteOnClick({ invited: false }), true);
  assert.strictEqual(H.shouldQueueInviteOnClick({ invited: true }), false);
});

test('collect only telehealth pids', () => {
  const map = H.collectTelehealthPidsFromRows([
    { pid: 1, visitType: 'Telehealth New Patient' },
    { pid: 2, visitType: 'Office Visit' },
    { pid: 3, cells: ['3', 'X', 'Telehealth Established'] },
  ]);
  assert.deepStrictEqual(Object.keys(map).sort(), ['1', '3']);
});

test('dashboard button green only when waiting', () => {
  assert.strictEqual(H.dashboardButtonClass(true), 'btn-success');
  assert.strictEqual(H.dashboardButtonClass(false), 'btn-warning');
});

test('session gate blocks until arrived and encounter', () => {
  assert.strictEqual(H.canStartSessionFromGate({ ok: true }), true);
  assert.strictEqual(H.canStartSessionFromGate({ ok: false }), false);
  assert.strictEqual(H.canStartSessionFromGate(null), false);
  const msg = H.buildSessionGateWarning({
    ok: false,
    arrived: false,
    has_active_encounter: false,
    warnings: ['Patient is not marked as arrived.', 'No active encounter.'],
  });
  assert.ok(msg.toLowerCase().includes('cannot start'));
  assert.ok(msg.includes('arrived') || msg.includes('encounter'));
});

console.log(`flowboard_invite_helpers.test.js: ${passed} passed, ${failed} failed`);
process.exit(failed === 0 ? 0 : 1);
