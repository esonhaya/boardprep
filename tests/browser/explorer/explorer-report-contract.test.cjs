'use strict';

const assert = require('node:assert/strict');
const fs = require('node:fs');
const os = require('node:os');
const path = require('node:path');
const test = require('node:test');
const {
  readFixtureHandoffDiagnostic,
  readReport,
  reportPathFor,
  writeFixtureHandoffDiagnostic,
  writeMissingReport,
} = require('../../../tools/explorer-report-contract.cjs');

const COMMIT = 'a'.repeat(40);

function makeEvidenceDirectory(t) {
  const root = fs.mkdtempSync(path.join(os.tmpdir(), 'boardprep-explorer-report-test-'));
  t.after(() => fs.rmSync(root, { recursive: true, force: true }));
  const evidence = path.join(root, 'evidence');
  fs.mkdirSync(evidence, { mode: 0o700 });
  return evidence;
}

test('missing explorer report produces a private diagnostic that cannot count as acceptance', (t) => {
  const evidenceDirectory = makeEvidenceDirectory(t);
  const written = writeMissingReport({
    evidenceDirectory,
    kind: 'account',
    testedCommit: COMMIT,
    mode: 'full',
    seed: '691',
    processResult: { status: 1, signal: null },
    fixtureDiagnostic: { stage: 'OPEN', error_code: 'EEXIST' },
  });
  assert.deepEqual(written, { written: true, state: 'FALLBACK_WRITTEN' });

  const target = reportPathFor(evidenceDirectory, 'account');
  const mode = fs.lstatSync(target).mode & 0o777;
  assert.equal(mode & 0o077, 0, 'fallback evidence must be private to the test runner account');
  const report = JSON.parse(fs.readFileSync(target, 'utf8'));
  assert.equal(report.status, 'INCOMPLETE');
  assert.equal(report.diagnostic_code, 'PLAYWRIGHT_REPORT_NOT_EMITTED');
  assert.equal(report.tested_commit, COMMIT);
  assert.equal(report.process_exit_status, 1);
  assert.deepEqual(report.fixture_handoff, { stage: 'OPEN', error_code: 'EEXIST' });
  assert.match(report.reason, /diagnostic only/);
  assert.doesNotMatch(JSON.stringify(report), /password|cookie|token|fixture path/i);

  const validation = readReport({
    evidenceDirectory,
    kind: 'account',
    expectedCommit: COMMIT,
    expectedMode: 'full',
    expectedSeed: 691,
  });
  assert.equal(validation.ok, false);
  assert.equal(validation.state, 'INCOMPLETE');
});

test('private account fixture diagnostics retain only allowlisted stage and error codes', (t) => {
  const evidenceDirectory = makeEvidenceDirectory(t);
  assert.deepEqual(writeFixtureHandoffDiagnostic({
    evidenceDirectory, stage: 'CHMOD', errorCode: 'EACCES',
  }), { written: true, state: 'DIAGNOSTIC_WRITTEN' });
  assert.deepEqual(readFixtureHandoffDiagnostic(evidenceDirectory), { stage: 'CHMOD', error_code: 'EACCES' });
  const target = path.join(evidenceDirectory, 'account-fixture-handoff-diagnostic.json');
  assert.equal(fs.lstatSync(target).mode & 0o077, 0);
  assert.equal(writeFixtureHandoffDiagnostic({
    evidenceDirectory, stage: '/tmp/private', errorCode: 'EACCES',
  }).state, 'DIAGNOSTIC_INPUT_REJECTED');
  assert.deepEqual(readFixtureHandoffDiagnostic(evidenceDirectory), { stage: 'CHMOD', error_code: 'EACCES' },
    'an invalid later diagnostic must not overwrite first-failure evidence');
});

test('missing-report fallback never overwrites a partial or pre-existing report', (t) => {
  const evidenceDirectory = makeEvidenceDirectory(t);
  const target = reportPathFor(evidenceDirectory, 'site');
  fs.writeFileSync(target, '{partial evidence', { mode: 0o600 });

  const result = writeMissingReport({
    evidenceDirectory,
    kind: 'site',
    testedCommit: COMMIT,
    mode: 'smoke',
    seed: '691',
    processResult: { status: 1 },
  });
  assert.deepEqual(result, { written: false, state: 'EXISTING_REPORT_PRESERVED' });
  assert.equal(fs.readFileSync(target, 'utf8'), '{partial evidence');
});

test('site explorer accepts only exact-commit complete board coverage', (t) => {
  const evidenceDirectory = makeEvidenceDirectory(t);
  const target = reportPathFor(evidenceDirectory, 'site');
  const report = {
    schema_version: 1,
    report_type: 'BOUNDED_SITE_EXPLORER',
    status: 'PASS_WITH_REVIEW_CUES',
    tested_commit: COMMIT,
    mode: 'full',
    seed: 691,
    coverage_requirements: { required_board_count: 10 },
    routes_visited: ['/'],
    boards_covered: ['LET', 'CSE', 'CLE', 'NLE', 'PLE', 'CE', 'CPA', 'ME', 'REE', 'ARCH'],
    confirmed_defects: [],
    console_errors: [],
    page_errors: [],
    failed_internal_requests: [],
    http_errors: [],
    navigation_cancelled_requests: [],
    review_cues: [],
  };
  fs.writeFileSync(target, JSON.stringify(report), { mode: 0o600 });
  assert.equal(readReport({
    evidenceDirectory, kind: 'site', expectedCommit: COMMIT, expectedMode: 'full', expectedSeed: 691,
  }).ok, true);

  report.boards_covered.pop();
  fs.writeFileSync(target, JSON.stringify(report), { mode: 0o600 });
  const incomplete = readReport({
    evidenceDirectory, kind: 'site', expectedCommit: COMMIT, expectedMode: 'full', expectedSeed: 691,
  });
  assert.equal(incomplete.state, 'INCOMPLETE');
  assert.equal(incomplete.code, 'REQUIRED_BOARD_COVERAGE_MISSING');

  report.boards_covered.push('NOT_A_BOARD');
  assert.equal(readReport({
    evidenceDirectory, kind: 'site', expectedCommit: COMMIT, expectedMode: 'full', expectedSeed: 691,
  }).state, 'INCOMPLETE');

  report.boards_covered.pop();
  report.routes_visited = [];
  fs.writeFileSync(target, JSON.stringify(report), { mode: 0o600 });
  assert.equal(readReport({
    evidenceDirectory, kind: 'site', expectedCommit: COMMIT, expectedMode: 'full', expectedSeed: 691,
  }).code, 'REQUIRED_BOARD_COVERAGE_MISSING');

  report.routes_visited = ['/'];
  report.boards_covered.push('ARCH');
  report.failed_internal_requests = [{ path: '/assets/app.js', error: 'net::ERR_CONNECTION_RESET' }];
  fs.writeFileSync(target, JSON.stringify(report), { mode: 0o600 });
  assert.equal(readReport({
    evidenceDirectory, kind: 'site', expectedCommit: COMMIT, expectedMode: 'full', expectedSeed: 691,
  }).code, 'BROWSER_ERRORS_RECORDED', 'raw request failures must prevent a contradictory PASS report');

  report.failed_internal_requests = [];
  report.navigation_cancelled_requests = [{ path: '/assets/app.js' }];
  report.review_cues = [{ code: 'RESOURCE_CANCELLED_DURING_MAIN_FRAME_NAVIGATION' }];
  report.status = 'PASS_WITH_REVIEW_CUES';
  fs.writeFileSync(target, JSON.stringify(report), { mode: 0o600 });
  assert.equal(readReport({
    evidenceDirectory, kind: 'site', expectedCommit: COMMIT, expectedMode: 'full', expectedSeed: 691,
  }).ok, true, 'a classified navigation cancellation remains visible without becoming a failed network request');

  report.review_cues = [];
  fs.writeFileSync(target, JSON.stringify(report), { mode: 0o600 });
  assert.equal(readReport({
    evidenceDirectory, kind: 'site', expectedCommit: COMMIT, expectedMode: 'full', expectedSeed: 691,
  }).code, 'NAVIGATION_CANCELLATION_CUE_MISSING');

  delete report.page_errors;
  report.review_cues = [{ code: 'RESOURCE_CANCELLED_DURING_MAIN_FRAME_NAVIGATION' }];
  fs.writeFileSync(target, JSON.stringify(report), { mode: 0o600 });
  assert.equal(readReport({
    evidenceDirectory, kind: 'site', expectedCommit: COMMIT, expectedMode: 'full', expectedSeed: 691,
  }).code, 'BROWSER_DIAGNOSTIC_COLLECTIONS_MISSING');

  report.boards_covered.pop();
  report.boards_covered.push('ARCH');
  report.tested_commit = 'b'.repeat(40);
  fs.writeFileSync(target, JSON.stringify(report), { mode: 0o600 });
  assert.equal(readReport({
    evidenceDirectory, kind: 'site', expectedCommit: COMMIT, expectedMode: 'full', expectedSeed: 691,
  }).state, 'STALE');
});

test('account explorer acceptance requires a complete sanitized report for the current run', (t) => {
  const evidenceDirectory = makeEvidenceDirectory(t);
  const target = reportPathFor(evidenceDirectory, 'account');
  const report = {
    schema_version: 1,
    report_type: 'BOUNDED_ACCOUNT_EXPLORER',
    status: 'PASS',
    tested_commit: COMMIT,
    mode: 'smoke',
    seed: 691,
    scenarios_executed: 1,
    scenarios: [{ id: 'synthetic-scenario', route: '/account/login', result: 'PASS' }],
    diagnostics: [],
    routes_visited: ['/account/login'],
    unexpected_origins: [],
    confirmed_defects: [],
  };
  fs.writeFileSync(target, JSON.stringify(report), { mode: 0o600 });
  assert.equal(readReport({
    evidenceDirectory, kind: 'account', expectedCommit: COMMIT, expectedMode: 'smoke', expectedSeed: 691,
  }).ok, true);

  report.scenarios_executed = 0;
  fs.writeFileSync(target, JSON.stringify(report), { mode: 0o600 });
  assert.equal(readReport({
    evidenceDirectory, kind: 'account', expectedCommit: COMMIT, expectedMode: 'smoke', expectedSeed: 691,
  }).state, 'INCOMPLETE');

  report.scenarios_executed = 1;
  report.scenarios = [{ id: 'synthetic-scenario', route: '/account/login', result: 'FAIL' }];
  fs.writeFileSync(target, JSON.stringify(report), { mode: 0o600 });
  assert.equal(readReport({
    evidenceDirectory, kind: 'account', expectedCommit: COMMIT, expectedMode: 'smoke', expectedSeed: 691,
  }).code, 'ACCOUNT_REPORT_INCOMPLETE');

  report.scenarios_executed = 0;
  report.scenarios = [];
  fs.writeFileSync(target, JSON.stringify(report), { mode: 0o600 });
  assert.equal(readReport({
    evidenceDirectory, kind: 'account', expectedCommit: COMMIT, expectedMode: 'smoke', expectedSeed: 691,
  }).code, 'ACCOUNT_REPORT_INCOMPLETE');

  assert.equal(readReport({
    evidenceDirectory, kind: 'account', expectedCommit: COMMIT, expectedMode: 'unrecognized', expectedSeed: 691,
  }).code, 'RUN_MODE_INVALID');
});
