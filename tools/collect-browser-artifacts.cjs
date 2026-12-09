#!/usr/bin/env node

const fs = require('node:fs');
const os = require('node:os');
const path = require('node:path');

const evidenceDirectory = path.resolve(
  process.env.BOARDPREP_BROWSER_EVIDENCE_DIR
    || path.join(os.tmpdir(), `boardprep-browser-evidence-${process.pid}`)
);
const resultsRoot = path.join(evidenceDirectory, 'test-results');

function listFiles(directory) {
  if (!fs.existsSync(directory)) return [];
  return fs.readdirSync(directory, { withFileTypes: true }).flatMap((entry) => {
    const fullPath = path.join(directory, entry.name);
    return entry.isDirectory() ? listFiles(fullPath) : [fullPath];
  });
}

function locationPath(value) {
  try {
    return new URL(value).pathname;
  } catch {
    return '';
  }
}

function safeMessage(value) {
  return String(value || 'Unknown browser error')
    .replace(/https?:\/\/[^\s)]+/g, (url) => locationPath(url) || '[external URL]')
    .replace(/(token|secret|password|api[_-]?key|cookie|session)[=: ]+[^\s&]+/gi, '$1=[redacted]')
    .replace(/\b(gh[pousr]_[A-Za-z0-9]{20,}|github_pat_[A-Za-z0-9_]{20,})\b/g, '[redacted credential]');
}

function errorKey(error) {
  return [error.message, error.type, error.pageUrl, error.location?.url, error.location?.lineNumber].join('|');
}

fs.mkdirSync(resultsRoot, { recursive: true });
for (const category of ['mobile', 'tablet', 'desktop']) {
  fs.mkdirSync(path.join(evidenceDirectory, 'screenshots', category), { recursive: true });
}

const resultFiles = listFiles(resultsRoot);
const diagnosticsFiles = resultFiles.filter((file) => path.basename(file) === 'browser-diagnostics.json');
const consoleErrors = [];

for (const file of diagnosticsFiles) {
  let report;
  try {
    report = JSON.parse(fs.readFileSync(file, 'utf8'));
  } catch {
    consoleErrors.push(`${path.relative(evidenceDirectory, file)}: diagnostics JSON could not be parsed`);
    continue;
  }
  const allowed = new Set((report.allowedConsoleErrors || []).map(errorKey));
  for (const error of report.consoleErrors || []) {
    if (!allowed.has(errorKey(error))) {
      consoleErrors.push(`${path.relative(evidenceDirectory, file)}: ${safeMessage(error.message)}`);
    }
  }
  for (const error of report.pageErrors || []) {
    consoleErrors.push(`${path.relative(evidenceDirectory, file)}: page error: ${safeMessage(error.message)}`);
  }
  for (const error of report.failedRequests || []) {
    consoleErrors.push(`${path.relative(evidenceDirectory, file)}: failed ${error.method || 'request'} ${locationPath(error.url) || '[URL omitted]'} (${safeMessage(error.error)})`);
  }
}

fs.writeFileSync(
  path.join(evidenceDirectory, 'console-errors.txt'),
  `${consoleErrors.length ? consoleErrors.join('\n') : 'No unexpected browser console errors, uncaught page errors, or failed requests were recorded.'}\n`
);

const auditFiles = resultFiles.filter((file) => path.basename(file) === 'visual-audit.md');
const screenshotFiles = listFiles(path.join(evidenceDirectory, 'screenshots'))
  .filter((file) => file.toLowerCase().endsWith('.png'))
  .map((file) => path.relative(evidenceDirectory, file))
  .sort();
const auditSections = auditFiles.map((file) => (
  `## ${path.relative(evidenceDirectory, file)}\n\n${fs.readFileSync(file, 'utf8').trim()}`
));
const runUrl = process.env.GITHUB_SERVER_URL && process.env.GITHUB_REPOSITORY && process.env.GITHUB_RUN_ID
  ? `${process.env.GITHUB_SERVER_URL}/${process.env.GITHUB_REPOSITORY}/actions/runs/${process.env.GITHUB_RUN_ID}`
  : 'Not running in GitHub Actions.';
const commitSha = process.env.GITHUB_SHA || 'Not recorded.';
const branchName = process.env.GITHUB_REF_NAME || 'Not recorded.';
const visualAudit = [
  '# BoardPrep Chromium visual audit',
  '',
  `- Workflow run: ${runUrl}`,
  `- Commit: ${commitSha}`,
  `- Branch: ${branchName}`,
  `- Curated Chromium screenshots captured transiently: ${screenshotFiles.length}`,
  '- Screenshot PNGs and Playwright traces are intentionally omitted from the retained CI artifact; compact browser results, geometry reports, and failure summaries remain available.',
  '- Automated geometry checks use a 2px horizontal overflow tolerance; CSS/DOM checks are not visual-review substitutes.',
  '- This generated report records automated browser and geometry evidence; it does not claim that a person visually reviewed every screenshot.',
  '',
  '## Screenshot retention',
  '',
  '- PNG screenshots and Playwright trace archives are omitted from the uploaded artifact to keep CI evidence bounded.',
  '',
  '## Per-project geometry audits',
  '',
  ...(auditSections.length ? auditSections : ['No visual audit report was produced by the browser tests.']),
  '',
  '## Review limitations',
  '',
  'Chromium screenshots do not establish physical Android touch usability, device-specific rendering, screen-reader behavior, or WCAG conformance.',
  '',
].join('\n');
fs.writeFileSync(path.join(evidenceDirectory, 'visual-audit.md'), visualAudit);

const defectRegister = [
  '# Current-run browser review record',
  '',
  `- Workflow run: ${runUrl}`,
  `- Commit: ${commitSha}`,
  `- Branch: ${branchName}`,
  '- Automated browser results are recorded in `browser-results.json`; console and request diagnostics are recorded in `console-errors.txt`.',
  '- Automated viewport geometry does not establish visual usability, physical-device behavior, screen-reader support, or WCAG conformance.',
  '- This CI job does not perform manual screenshot review and therefore records no human visual findings.',
  '- Historical Batch 667 findings are retained at `tests/browser/visual-defect-register.md`; they are not evidence about this run.',
  '',
].join('\n');
fs.writeFileSync(path.join(evidenceDirectory, 'defect-register.md'), defectRegister);

const browserResultsPath = path.join(resultsRoot, 'browser-results.json');
const browserResultsOutput = path.join(evidenceDirectory, 'browser-results.json');
if (fs.existsSync(browserResultsPath)) {
  fs.copyFileSync(browserResultsPath, browserResultsOutput);
} else {
  fs.writeFileSync(browserResultsOutput, `${JSON.stringify({ status: 'NOT_PRODUCED', reason: 'Playwright JSON report missing.' }, null, 2)}\n`);
}

console.log(`BROWSER_ARTIFACTS screenshots=${screenshotFiles.length} diagnostics=${diagnosticsFiles.length} console_errors=${consoleErrors.length}`);
