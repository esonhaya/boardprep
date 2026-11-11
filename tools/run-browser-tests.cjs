#!/usr/bin/env node

const fs = require('node:fs');
const os = require('node:os');
const path = require('node:path');
const { spawnSync } = require('node:child_process');
const { ensurePrivateEvidenceDirectory, privateFixturePathFor } = require('../tests/browser/private-fixture-path.cjs');
const { classifySkippedTests } = require('../tests/browser/expected-project-skips.cjs');

const repositoryRoot = path.resolve(__dirname, '..');
const executionStartedAt = new Date().toISOString();
const executionStartedMonotonic = process.hrtime.bigint();
const startingCommit = spawnSync('git', ['rev-parse', 'HEAD'], {
  cwd: repositoryRoot,
  encoding: 'utf8',
}).stdout.trim();

if (process.platform === 'android') {
  console.log('BROWSER_ACCEPTANCE=BROWSER_BLOCKED');
  console.log('REASON=Playwright Chromium does not support the Android/Termux Node runtime.');
  process.exit(process.env.CI ? 1 : 2);
}

let cli;
try {
  const packageRoot = path.dirname(require.resolve('@playwright/test/package.json'));
  const { chromium } = require('@playwright/test');
  if (!fs.existsSync(chromium.executablePath())) {
    console.log('BROWSER_ACCEPTANCE=BROWSER_BLOCKED');
    console.log('REASON=The lockfile-pinned Playwright Chromium executable is not installed.');
    console.log('NEXT=On a supported desktop host, run npm ci && npm run test:browser:install.');
    process.exit(process.env.CI ? 1 : 2);
  }
  cli = path.join(packageRoot, 'cli.js');
} catch (error) {
  console.log('BROWSER_ACCEPTANCE=BROWSER_BLOCKED');
  console.log('REASON=The lockfile-pinned Playwright dependency is unavailable.');
  console.log(String(error && error.message ? error.message : error));
  process.exit(process.env.CI ? 1 : 2);
}

const configuredEvidenceDirectory = process.env.BOARDPREP_BROWSER_EVIDENCE_DIR;
const evidenceDirectory = configuredEvidenceDirectory
  ? path.resolve(configuredEvidenceDirectory)
  : fs.mkdtempSync(path.join(os.tmpdir(), 'boardprep-browser-evidence-'));
const removeEvidenceDirectory = !configuredEvidenceDirectory;
try {
  ensurePrivateEvidenceDirectory(evidenceDirectory);
} catch (error) {
  console.error(`BROWSER_EVIDENCE_DIRECTORY=${error?.code === 'EVIDENCE_DIRECTORY_UNSAFE' ? error.code : 'UNAVAILABLE'}`);
  process.exit(1);
}
const result = spawnSync(process.execPath, [
  cli,
  'test',
  '--config=tests/browser/playwright.config.cjs',
  ...process.argv.slice(2),
], {
  cwd: path.resolve(__dirname, '..'),
  env: {
    ...process.env,
    BOARDPREP_BROWSER_EVIDENCE_DIR: evidenceDirectory,
    ...(process.argv.includes('--update-snapshots') || process.env.VISUAL_REGRESSION === '1'
      ? { VISUAL_REGRESSION: '1' }
      : {}),
  },
  stdio: 'inherit',
});

try {
  fs.rmSync(privateFixturePathFor(evidenceDirectory), { force: true });
} catch {}

const evidencePath = (name) => path.join(evidenceDirectory, `${name}.json`);
const readEvidence = (name) => JSON.parse(fs.readFileSync(evidencePath(name), 'utf8'));
let exitStatus = result.status ?? 1;

if (exitStatus === 0) {
  try {
    const browserReportPath = path.join(evidenceDirectory, 'test-results', 'browser-results.json');
    const browserReport = JSON.parse(fs.readFileSync(browserReportPath, 'utf8'));
    const runtime = readEvidence('runtime');
    const keyboard = readEvidence('keyboard');
    const accessibility = readEvidence('accessibility');
    const privacy = readEvidence('privacy');
    const productionBoundary = readEvidence('production-boundary');
    const tenBoard = readEvidence('ten-board');
    const viewports = readEvidence('viewports');
    const complexContent = readEvidence('complex-content');
    const accountExplorer = readEvidence('account-explorer');
    const skippedTests = classifySkippedTests(browserReport);
    const reportedSkipped = browserReport.stats?.skipped ?? null;
    const skipCountsMatch = reportedSkipped === skippedTests.expected.length + skippedTests.unexpected.length;
    const accountScenarioIds = [
      'mobile-login-layout-320',
      'mobile-login-layout-360',
      'mobile-login-layout-390',
      'mobile-login-layout-430',
      'mobile-login-layout-768',
      'production-route-exclusion',
      'anonymous-access-and-account-authorization',
      'anonymous-data-linking-disabled',
      'csrf-registration-rejection',
      'rotated-csrf-replay-rejection',
      'registration-recovery-code-generation',
      'duplicate-registration-enumeration',
      'wrong-password-generic-response',
      'login-and-session-rotation',
      'authenticated-profile-update',
      'authenticated-exam-recovery-session-loss',
      'account-practice-history-and-flashcard-progress',
      'account-export-step-up',
      'encrypted-backup-restore-fixture-integrity',
      'logout-authorization',
      'account-profile-isolation',
      'account-b-export-isolation',
      'independent-session-profile-persistence',
      'single-use-recovery-code',
      'recovery-replay-rejection',
      'password-change-revokes-other-session',
      'anonymous-learner-c-remains-separate',
      'deletion-removes-owned-records-and-revokes-credentials',
      'reauthenticated-deletion-request',
      'account-a-b-and-anonymous-c-survive-d-deletion',
      'expired-and-tampered-account-requests-rejected',
      'login-rate-limit',
      'qa-artifact-secret-exclusion',
    ];
    const commit = spawnSync('git', ['rev-parse', 'HEAD'], {
      cwd: repositoryRoot,
      encoding: 'utf8',
    }).stdout.trim();
    const responsiveStates = readEvidence('responsive-states');
    const requiredViewportSizes = ['320x568', '360x800', '390x844', '430x932', '768x1024'];
    const requiredDesktopViewport = { width: 1366, height: 768 };
    const selectedProjects = process.argv.includes('--project=mobile')
      ? ['mobile']
      : process.argv.includes('--project=desktop')
        ? ['desktop']
        : ['desktop', 'mobile'];
    const actualProjectEvidence = selectedProjects.every((project) => (
      runtime.projects.includes(project)
      && runtime.results[project]?.engine === 'chromium'
      && runtime.results[project]?.version
    ))
      && runtime.results.desktop?.viewport?.width === requiredDesktopViewport.width
      && runtime.results.desktop?.viewport?.height === requiredDesktopViewport.height
      && runtime.results.mobile?.viewport?.width === 390
      && runtime.results.mobile?.viewport?.height === 844;
    const completeBrowserEvidence = selectedProjects.length === 2
      && actualProjectEvidence
      && ['desktop', 'mobile'].every((project) => keyboard.projects.includes(project))
      && ['desktop', 'mobile'].every((project) => accessibility.projects.includes(project))
      && ['desktop', 'mobile'].every((project) => privacy.projects.includes(project))
      && ['desktop', 'mobile'].every((project) => productionBoundary.projects.includes(project))
      && tenBoard.projects.includes('mobile')
      && tenBoard.results.mobile?.boards?.length === 10
      && viewports.projects.includes('mobile')
      && requiredViewportSizes.every((size) => viewports.results.mobile?.sizes?.includes(size))
      && responsiveStates.projects.includes('mobile')
      && [
        'activePractice',
        'practiceResultReview',
        'simulatorReview',
        'flashcardReview',
        'privacyControls',
        'errorRecovery',
        'quizValidationError',
        'structured_figure',
        'structured_table',
      ].every((journey) => requiredViewportSizes.every((size) => responsiveStates.results.mobile?.[journey]?.includes(size)))
      && complexContent.projects.includes('mobile')
      && requiredViewportSizes.every((size) => complexContent.results.mobile?.math?.includes(size))
      && requiredViewportSizes.every((size) => complexContent.results.mobile?.tables?.includes(size))
      && accountExplorer.status === 'PASS'
      && accountExplorer.tested_commit === commit
      && commit === startingCommit
      && accountScenarioIds.every((id) => accountExplorer.scenarios?.some((item) => item.id === id && item.result === 'PASS'))
      && browserReport.stats?.unexpected === 0
      && browserReport.stats?.flaky === 0
      && skipCountsMatch
      && skippedTests.unexpected.length === 0
      && browserReport.stats?.expected > 0
      && !process.argv.includes('--update-snapshots')
      && process.env.VISUAL_REGRESSION !== '1';
    const workingTree = spawnSync('git', ['status', '--porcelain'], {
      cwd: repositoryRoot,
      encoding: 'utf8',
    }).stdout.trim();
    const execution = {
      format_version: 1,
      status: completeBrowserEvidence && workingTree === ''
        ? 'BROWSER_EXECUTED_PASS'
        : 'BROWSER_EXECUTED_PARTIAL',
      started_at: executionStartedAt,
      executed_at: new Date().toISOString(),
      elapsed_ms: Number((process.hrtime.bigint() - executionStartedMonotonic) / 1_000_000n),
      exit_code: result.status ?? 1,
      commit,
      starting_commit: startingCommit,
      working_tree_clean: workingTree === '',
      command: `npm run test:browser${process.argv.slice(2).length ? ` -- ${process.argv.slice(2).join(' ')}` : ''}`,
      fixture_identity: 'isolated_git_archive_synthetic_storage_loopback',
      limitations: [
        'Automated Chromium projects use desktop and mobile emulation; they do not establish physical Android behavior, human visual review, screen-reader acceptance, or WCAG conformance.',
      ],
      engine: 'chromium',
      engine_versions: Object.fromEntries(Object.entries(runtime.results).map(([project, item]) => [project, item.version])),
      projects: selectedProjects,
      desktop_viewport_executed: runtime.results.desktop?.viewport || null,
      viewports_executed: viewports.results.mobile?.sizes || [],
      journey_evidence: {
        keyboard_navigation: keyboard.projects.length > 0,
        accessibility_semantics: accessibility.projects.length > 0,
        privacy_export_and_deletion: privacy.projects.length > 0,
        production_boundary: productionBoundary.projects.length > 0,
        ten_board_journeys: tenBoard.results.mobile?.boards?.length === 10,
        responsive_viewport_sweep: requiredViewportSizes.every((size) => viewports.results.mobile?.sizes?.includes(size)),
        responsive_active_practice_results_simulator_flashcards_privacy_and_errors: responsiveStates.projects.includes('mobile')
          && [
            'activePractice',
            'practiceResultReview',
            'simulatorReview',
            'flashcardReview',
            'privacyControls',
            'errorRecovery',
            'quizValidationError',
            'structured_figure',
            'structured_table',
          ].every((journey) => requiredViewportSizes.every((size) => responsiveStates.results.mobile?.[journey]?.includes(size))),
        math_and_table_viewports: complexContent.projects.includes('mobile'),
        authenticated_account_journeys: accountExplorer.status === 'PASS'
          && accountExplorer.tested_commit === commit
          && accountScenarioIds.every((id) => accountExplorer.scenarios?.some((item) => item.id === id && item.result === 'PASS')),
      },
      results: {
        passed: browserReport.stats?.expected ?? null,
        failed: browserReport.stats?.unexpected ?? null,
        skipped: reportedSkipped,
        expected_skipped: skippedTests.expected.length,
        unexpected_skipped: skippedTests.unexpected.length,
        flaky: browserReport.stats?.flaky ?? null,
      },
      skipped_tests: {
        expected: skippedTests.expected.map(({ file, title, projectName }) => ({ file, title, project: projectName })),
        unexpected: skippedTests.unexpected.map(({ file, title, projectName }) => ({ file, title, project: projectName })),
      },
      report: 'test-results/browser-results.json',
      authentication_report: 'account-explorer.json',
    };
    fs.mkdirSync(path.join(evidenceDirectory, 'test-results'), { recursive: true });
    fs.writeFileSync(
      path.join(evidenceDirectory, 'test-results', 'browser-execution.json'),
      `${JSON.stringify(execution, null, 2)}\n`
    );
    console.log(`BROWSER_EXECUTION=${execution.status}`);
    if (execution.status !== 'BROWSER_EXECUTED_PASS') {
      console.error('::error title=Browser certification evidence incomplete::Required projects, journeys, viewports, or clean-checkout evidence were not all present, or at least one required test was skipped.');
      exitStatus = 1;
    }
  } catch (error) {
    console.error(`BROWSER_EXECUTION=EVIDENCE_INCOMPLETE (${error.message})`);
    exitStatus = 1;
  }
}

const browserExecutionPath = path.join(evidenceDirectory, 'test-results', 'browser-execution.json');
if (!fs.existsSync(browserExecutionPath)) {
  const commitAfterExecution = spawnSync('git', ['rev-parse', 'HEAD'], {
    cwd: repositoryRoot,
    encoding: 'utf8',
  }).stdout.trim();
  const workingTree = spawnSync('git', ['status', '--porcelain'], {
    cwd: repositoryRoot,
    encoding: 'utf8',
  }).stdout.trim();
  const failureExecution = {
    format_version: 1,
    status: result.status === 0 ? 'BROWSER_EXECUTED_PARTIAL' : 'BROWSER_EXECUTED_FAIL',
    started_at: executionStartedAt,
    executed_at: new Date().toISOString(),
    elapsed_ms: Number((process.hrtime.bigint() - executionStartedMonotonic) / 1_000_000n),
    exit_code: result.status ?? 1,
    commit: commitAfterExecution,
    starting_commit: startingCommit,
    working_tree_clean: workingTree === '',
    command: `npm run test:browser${process.argv.slice(2).length ? ` -- ${process.argv.slice(2).join(' ')}` : ''}`,
    fixture_identity: 'isolated_git_archive_synthetic_storage_loopback',
    limitations: [
      'Automated Chromium projects use desktop and mobile emulation; they do not establish physical Android behavior, human visual review, screen-reader acceptance, or WCAG conformance.',
    ],
    engine: 'chromium',
    failure_reason: result.status === 0
      ? 'Playwright exited successfully but the required acceptance evidence was incomplete.'
      : 'Playwright exited unsuccessfully; inspect the retained result and diagnostic artifacts.',
  };
  try {
    const browserReportPath = path.join(evidenceDirectory, 'test-results', 'browser-results.json');
    if (fs.existsSync(browserReportPath)) {
      const browserReport = JSON.parse(fs.readFileSync(browserReportPath, 'utf8'));
      const skippedTests = classifySkippedTests(browserReport);
      failureExecution.results = {
        passed: browserReport.stats?.expected ?? null,
        failed: browserReport.stats?.unexpected ?? null,
        skipped: browserReport.stats?.skipped ?? null,
        expected_skipped: skippedTests.expected.length,
        unexpected_skipped: skippedTests.unexpected.length,
        flaky: browserReport.stats?.flaky ?? null,
      };
      failureExecution.skipped_tests = {
        expected: skippedTests.expected.map(({ file, title, projectName }) => ({ file, title, project: projectName })),
        unexpected: skippedTests.unexpected.map(({ file, title, projectName }) => ({ file, title, project: projectName })),
      };
    }
  } catch {
    failureExecution.results = null;
  }
  fs.mkdirSync(path.dirname(browserExecutionPath), { recursive: true });
  fs.writeFileSync(browserExecutionPath, `${JSON.stringify(failureExecution, null, 2)}\n`);
}

if (removeEvidenceDirectory && exitStatus === 0) {
  fs.rmSync(evidenceDirectory, { recursive: true, force: true });
} else if (removeEvidenceDirectory) {
  console.error(`BROWSER_EVIDENCE_DIR=${evidenceDirectory}`);
}
process.exit(exitStatus);
