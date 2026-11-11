'use strict';

const assert = require('node:assert/strict');
const fs = require('node:fs');
const os = require('node:os');
const path = require('node:path');
const net = require('node:net');
const { spawn } = require('node:child_process');
const test = require('node:test');

const root = path.resolve(__dirname, '../..');

async function availableLoopbackPort() {
  const server = net.createServer();
  await new Promise((resolve, reject) => {
    server.once('error', reject);
    server.listen(0, '127.0.0.1', resolve);
  });
  const port = server.address().port;
  await new Promise((resolve, reject) => server.close((error) => error ? reject(error) : resolve()));
  return port;
}

async function waitForHealth(url, child, getErrors, timeoutMs = 30_000) {
  const deadline = Date.now() + timeoutMs;
  let lastError = null;
  while (Date.now() < deadline) {
    if (child.exitCode !== null || child.signalCode !== null) {
      throw new Error(`PHP fixture exited before becoming ready (${child.exitCode ?? child.signalCode}). ${getErrors()}`);
    }
    try {
      const response = await fetch(`${url}/health.php`, { signal: AbortSignal.timeout(1500) });
      if (response.status === 200) {
        const health = await response.json();
        if (health.status === 'PASS') return;
        lastError = new Error(`Health route returned ${JSON.stringify(health)}.`);
      } else {
        lastError = new Error(`Health route returned HTTP ${response.status}.`);
      }
    } catch (error) {
      lastError = error;
    }
    await new Promise((resolve) => setTimeout(resolve, 100));
  }
  throw new Error(`PHP fixture did not become healthy within ${timeoutMs}ms: ${lastError?.message || 'no response'}. ${getErrors()}`);
}

test('production-equivalent PHP fixture serves loopback routes and shuts down its children before cleanup', async () => {
  const fixtureParent = fs.mkdtempSync(path.join(os.tmpdir(), 'boardprep-browser-lifecycle-'));
  const evidenceDirectory = path.join(fixtureParent, 'evidence');
  const privateFixturePath = `${evidenceDirectory}.private.json`;
  const ports = await Promise.all([
    availableLoopbackPort(),
    availableLoopbackPort(),
    availableLoopbackPort(),
    availableLoopbackPort(),
  ]);
  const child = spawn(process.execPath, ['tests/browser/server.cjs'], {
    cwd: root,
    env: {
      ...process.env,
      BOARDPREP_BROWSER_PORT: String(ports[0]),
      BOARDPREP_DEVELOPER_BROWSER_PORT: String(ports[1]),
      BOARDPREP_AUTH_BROWSER_PORT: String(ports[2]),
      BOARDPREP_ACCOUNT_BROWSER_PORT: String(ports[3]),
      BOARDPREP_BROWSER_EVIDENCE_DIR: evidenceDirectory,
      BOARDPREP_BROWSER_PRIVATE_FIXTURE_PATH: privateFixturePath,
      TMPDIR: fixtureParent,
    },
    stdio: ['ignore', 'pipe', 'pipe'],
  });
  let output = '';
  let errors = '';
  child.stdout.setEncoding('utf8').on('data', (chunk) => { output += chunk; });
  child.stderr.setEncoding('utf8').on('data', (chunk) => { errors += chunk; });
  const exitPromise = new Promise((resolve) => child.once('exit', (code, signal) => resolve({ code, signal })));
  try {
    const fixtureUrl = await new Promise((resolve, reject) => {
      const timeout = setTimeout(() => reject(new Error(`PHP server did not announce its loopback URL. ${errors}`)), 120_000);
      const inspectOutput = () => {
        const match = output.match(/BROWSER_FIXTURE_URL=(http:\/\/127\.0\.0\.1:\d+)/);
        if (match) {
          clearTimeout(timeout);
          resolve(match[1]);
        }
      };
      child.stdout.on('data', inspectOutput);
      child.once('error', (error) => { clearTimeout(timeout); reject(error); });
      child.once('exit', (code, signal) => {
        clearTimeout(timeout);
        reject(new Error(`PHP fixture exited before startup (${code ?? signal}). ${errors}`));
      });
      inspectOutput();
    });
    const accountFixtureUrl = `http://127.0.0.1:${ports[3]}`;
    assert.match(fixtureUrl, /^http:\/\/127\.0\.0\.1:/, 'fixture must bind to loopback');

    await new Promise((resolve, reject) => {
      const deadline = Date.now() + 10_000;
      const inspectHandoff = () => {
        if (fs.existsSync(privateFixturePath)) return resolve();
        if (child.exitCode !== null || Date.now() >= deadline) return reject(new Error('Private browser fixture handoff was not created outside uploadable evidence.'));
        setTimeout(inspectHandoff, 25);
      };
      inspectHandoff();
    });
    const handoffStat = fs.lstatSync(privateFixturePath);
    assert.equal(handoffStat.isFile(), true);
    assert.equal(handoffStat.isSymbolicLink(), false);
    assert.equal(handoffStat.mode & 0o077, 0, 'private fixture handoff must be owner-only');
    assert.equal(fs.statSync(evidenceDirectory).mode & 0o077, 0, 'browser evidence should be owner-only on Unix hosts');
    assert.equal(fs.existsSync(path.join(evidenceDirectory, 'account-fixture-private.json')), false,
      'private handoff must not be written inside uploadable browser evidence');

    const handoff = JSON.parse(fs.readFileSync(privateFixturePath, 'utf8'));
    assert.notEqual(handoff.accountAuth?.storage, handoff.storage,
      'long account journeys must not share rate-limit storage with scoped reviewer journeys');
    assert.notEqual(handoff.accountAuth?.sessions, handoff.sessions,
      'long account journeys must use separate PHP session storage');

    const academicMatrixPath = path.join(
      path.dirname(handoff.storage),
      'BoardPrepBrowser',
      'docs/reports/batch-716-source-evidence-matrix.json',
    );
    const academicMatrix = JSON.parse(fs.readFileSync(academicMatrixPath, 'utf8'));
    const proposalRows = academicMatrix.citation_rows.filter((row) => row.question_id === '9348');
    assert.ok(proposalRows.length > 0, 'the isolated source matrix must retain proposal 9348 rows');
    assert.equal(
      proposalRows.filter((row) => row.question_version === '0'.repeat(64)).length,
      1,
      'the browser seeder must persist exactly one stale supplemental row in the disposable checkout',
    );

    await waitForHealth(fixtureUrl, child, () => errors);
    await waitForHealth(accountFixtureUrl, child, () => errors);
    assert.match(output, new RegExp(`BROWSER_ACCOUNT_AUTH_FIXTURE_URL=http://127\\.0\\.0\\.1:${ports[3]}`),
      'account journey server must announce its own loopback endpoint');
    const healthResponse = await fetch(`${fixtureUrl}/health.php`, { signal: AbortSignal.timeout(10_000) });
    assert.equal(healthResponse.status, 200, 'production health route should be available');
    const health = await healthResponse.json();
    assert.equal(health.status, 'PASS');
    const flashcardResponse = await fetch(`${fixtureUrl}/flashcards?board=let&subject=english`, { signal: AbortSignal.timeout(30_000) });
    assert.equal(flashcardResponse.status, 200, 'scoped flashcard route should not return an HTTP error');
    assert.match(await flashcardResponse.text(), /<h1>Flashcards<\/h1>/);

    child.kill('SIGTERM');
    let shutdownDeadline;
    const exit = await Promise.race([
      exitPromise,
      new Promise((_, reject) => { shutdownDeadline = setTimeout(() => reject(new Error('PHP fixture did not finish graceful shutdown within 12 seconds.')), 12_000); }),
    ]);
    clearTimeout(shutdownDeadline);
    assert.equal(exit.code, 143, 'SIGTERM should remain visible as the server exit status');
    assert.deepEqual(fs.readdirSync(fixtureParent), ['evidence'], 'server shutdown must remove its private fixture only after PHP children exit');
    assert.deepEqual(fs.readdirSync(evidenceDirectory), [], 'the evidence directory must not retain the private handoff');
    assert.equal(fs.existsSync(privateFixturePath), false, 'server shutdown must remove the private evidence sidecar');
  } finally {
    if (child.exitCode === null && child.signalCode === null) {
      child.kill('SIGTERM');
      let cleanupDeadline;
      const exited = await Promise.race([
        exitPromise.then(() => true),
        new Promise((resolve) => { cleanupDeadline = setTimeout(() => resolve(false), 6_000); }),
      ]);
      clearTimeout(cleanupDeadline);
      if (!exited) {
        child.kill('SIGKILL');
        await exitPromise;
      }
    }
    fs.rmSync(fixtureParent, { recursive: true, force: true });
  }
});

test('private browser fixture handoff fails closed when a prior path already exists', async () => {
  const fixtureParent = fs.mkdtempSync(path.join(os.tmpdir(), 'boardprep-browser-private-collision-'));
  const evidenceDirectory = path.join(fixtureParent, 'evidence');
  const privateFixturePath = `${evidenceDirectory}.private.json`;
  const sentinel = 'preserve-existing-private-fixture';
  fs.writeFileSync(privateFixturePath, sentinel, { mode: 0o600 });
  const child = spawn(process.execPath, ['tests/browser/server.cjs'], {
    cwd: root,
    env: {
      ...process.env,
      BOARDPREP_BROWSER_EVIDENCE_DIR: evidenceDirectory,
      BOARDPREP_BROWSER_PRIVATE_FIXTURE_PATH: privateFixturePath,
      TMPDIR: fixtureParent,
    },
    stdio: ['ignore', 'ignore', 'pipe'],
  });
  let errors = '';
  child.stderr.setEncoding('utf8').on('data', (chunk) => { errors += chunk; });
  try {
    const exit = await new Promise((resolve, reject) => {
      const timeout = setTimeout(() => reject(new Error(`Fixture collision did not fail closed. ${errors}`)), 60_000);
      child.once('error', (error) => { clearTimeout(timeout); reject(error); });
      child.once('exit', (code, signal) => { clearTimeout(timeout); resolve({ code, signal }); });
    });
    assert.equal(exit.code, 1, 'the server must refuse an existing private handoff instead of overwriting it');
    assert.equal(fs.readFileSync(privateFixturePath, 'utf8'), sentinel);
    assert.match(errors, /Unable to create the private browser fixture handoff securely\. stage=OPEN code=EEXIST/,
      'handoff startup diagnostics should report a safe filesystem stage and error code without exposing paths or fixture data');
    assert.doesNotMatch(errors, /password|token|cookie|csrf|[A-Za-z]:\\\\|\/home\//i,
      'handoff diagnostics must not include secrets or private filesystem paths');
    assert.deepEqual(fs.readdirSync(fixtureParent).sort(), ['evidence', 'evidence.private.json'], 'fixture setup failure must remove its private temporary tree while preserving the caller-owned evidence directory');
    assert.deepEqual(fs.readdirSync(evidenceDirectory), ['account-fixture-handoff-diagnostic.json'],
      'failed startup may write only its allowlisted, path-free diagnostic into private evidence');
    const diagnostic = JSON.parse(fs.readFileSync(path.join(evidenceDirectory, 'account-fixture-handoff-diagnostic.json'), 'utf8'));
    assert.deepEqual(diagnostic, {
      schema_version: 1,
      diagnostic_code: 'ACCOUNT_FIXTURE_HANDOFF_FAILED',
      stage: 'OPEN',
      error_code: 'EEXIST',
    });
    assert.doesNotMatch(JSON.stringify(diagnostic), /password|token|cookie|csrf|private-fixture|\/home\//i);
  } finally {
    if (child.exitCode === null && child.signalCode === null) {
      child.kill('SIGTERM');
      let cleanupDeadline;
      const exited = await Promise.race([
        new Promise((resolve) => child.once('exit', () => resolve(true))),
        new Promise((resolve) => { cleanupDeadline = setTimeout(() => resolve(false), 6_000); }),
      ]);
      clearTimeout(cleanupDeadline);
      if (!exited) {
        child.kill('SIGKILL');
        await new Promise((resolve) => child.once('exit', resolve));
      }
    }
    fs.rmSync(fixtureParent, { recursive: true, force: true });
  }
});
