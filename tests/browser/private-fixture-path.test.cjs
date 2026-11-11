'use strict';

const assert = require('node:assert/strict');
const fs = require('node:fs');
const os = require('node:os');
const path = require('node:path');
const test = require('node:test');
const { ensurePrivateEvidenceDirectory, privateFixturePathFor } = require('./private-fixture-path.cjs');

test('private browser handoff is a per-run sidecar outside the uploadable evidence tree', () => {
  const root = fs.mkdtempSync(path.join(os.tmpdir(), 'boardprep-private-handoff-contract-'));
  try {
    const evidenceA = path.join(root, 'run-a', 'evidence');
    const evidenceB = path.join(root, 'run-b', 'evidence');
    fs.mkdirSync(evidenceA, { recursive: true });
    fs.mkdirSync(evidenceB, { recursive: true });

    const privateA = privateFixturePathFor(evidenceA);
    const privateB = privateFixturePathFor(evidenceB);
    assert.equal(privateA, `${path.resolve(evidenceA)}.private.json`);
    assert.equal(path.relative(path.resolve(evidenceA), privateA).startsWith('..'), true);
    assert.notEqual(privateA, privateB, 'parallel acceptance runs need distinct private handoffs');
    assert.throws(() => privateFixturePathFor(''), /evidence directory is required/);
    assert.deepEqual(fs.readdirSync(evidenceA), [], 'the artifact directory must not contain private fixture metadata');
  } finally {
    fs.rmSync(root, { recursive: true, force: true });
  }
});

test('evidence directory creation is private and refuses permissive or symlinked existing paths', (t) => {
  const root = fs.mkdtempSync(path.join(os.tmpdir(), 'boardprep-private-evidence-directory-'));
  t.after(() => fs.rmSync(root, { recursive: true, force: true }));

  const created = ensurePrivateEvidenceDirectory(path.join(root, 'new', 'evidence'));
  assert.equal(fs.lstatSync(created).isDirectory(), true);
  if (process.platform !== 'win32') {
    assert.equal(fs.lstatSync(created).mode & 0o077, 0);

    const permissive = path.join(root, 'permissive');
    fs.mkdirSync(permissive, { mode: 0o755 });
    fs.chmodSync(permissive, 0o755);
    assert.throws(() => ensurePrivateEvidenceDirectory(permissive), { code: 'EVIDENCE_DIRECTORY_UNSAFE' });
    assert.equal(fs.lstatSync(permissive).mode & 0o077, 0o055,
      'a caller-owned directory is rejected without silently changing its permissions');

    const target = path.join(root, 'target');
    fs.mkdirSync(target, { mode: 0o700 });
    const link = path.join(root, 'link');
    fs.symlinkSync(target, link);
    assert.throws(() => ensurePrivateEvidenceDirectory(link), { code: 'EVIDENCE_DIRECTORY_UNSAFE' });
  }
});
