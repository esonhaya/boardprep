'use strict';

const fs = require('node:fs');
const path = require('node:path');

/** Keep the account-fixture handoff beside, never inside, uploadable evidence. */
function privateFixturePathFor(evidenceDirectory) {
  if (typeof evidenceDirectory !== 'string' || evidenceDirectory.trim() === '') {
    throw new TypeError('A browser evidence directory is required for the private fixture handoff.');
  }

  const evidencePath = path.resolve(evidenceDirectory);
  const privatePath = `${evidencePath}.private.json`;
  if (privatePath === evidencePath || privatePath.startsWith(evidencePath + path.sep)) {
    throw new Error('The private browser fixture handoff must remain outside the evidence directory.');
  }

  return privatePath;
}

function ensurePrivateEvidenceDirectory(evidenceDirectory) {
  if (typeof evidenceDirectory !== 'string' || evidenceDirectory.trim() === '') {
    throw new TypeError('A browser evidence directory is required.');
  }

  const evidencePath = path.resolve(evidenceDirectory);
  fs.mkdirSync(evidencePath, { recursive: true, mode: 0o700 });
  const stat = fs.lstatSync(evidencePath);
  if (!stat.isDirectory() || stat.isSymbolicLink()
      || (typeof process.getuid === 'function' && stat.uid !== process.getuid())
      || (process.platform !== 'win32' && (stat.mode & 0o077) !== 0)) {
    const error = new Error('The browser evidence directory must be an owner-only real directory.');
    error.code = 'EVIDENCE_DIRECTORY_UNSAFE';
    throw error;
  }

  return evidencePath;
}

/** Remove only a private, current-user handoff before the next serialized browser server starts. */
function removePrivateFixtureHandoff(evidenceDirectory) {
  const evidencePath = ensurePrivateEvidenceDirectory(evidenceDirectory);
  const privatePath = privateFixturePathFor(evidencePath);
  let stat;
  try {
    stat = fs.lstatSync(privatePath);
  } catch (error) {
    if (error?.code === 'ENOENT') return false;
    throw error;
  }

  if (!stat.isFile() || stat.isSymbolicLink()
      || (typeof process.getuid === 'function' && stat.uid !== process.getuid())
      || (process.platform !== 'win32' && (stat.mode & 0o077) !== 0)) {
    const error = new Error('The private browser fixture handoff is not an owner-only regular file.');
    error.code = 'PRIVATE_FIXTURE_HANDOFF_UNSAFE';
    throw error;
  }

  fs.unlinkSync(privatePath);
  return true;
}

module.exports = { ensurePrivateEvidenceDirectory, privateFixturePathFor, removePrivateFixtureHandoff };
