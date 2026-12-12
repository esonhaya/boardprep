'use strict';

const fs = require('node:fs');
const path = require('node:path');
const { test, expect, recordBrowserEvidence } = require('../fixtures/test.cjs');
const { privateFixturePathFor } = require('../private-fixture-path.cjs');
const axe = require('axe-core');

// Credentials are read only from the browser runner's owner-only synthetic
// fixture handoff. Disable traces and screenshots for these authenticated
// reviewer checks.
test.use({ trace: 'off', screenshot: 'off' });

const PUBLIC = process.env.BOARDPREP_BROWSER_URL || 'http://127.0.0.1:4173';
const DEVELOPER = process.env.BOARDPREP_DEVELOPER_BROWSER_URL || 'http://127.0.0.1:4174';
const AUTH = process.env.BOARDPREP_AUTH_BROWSER_URL || 'http://127.0.0.1:4175';

const viewports = [
  { width: 320, height: 568 },
  { width: 360, height: 800 },
  { width: 390, height: 844 },
  { width: 412, height: 915 },
  { width: 768, height: 1024 },
  { width: 1366, height: 768 },
  { width: 1920, height: 1080 },
];

function syntheticReviewerCredentials() {
  const evidenceDirectory = path.resolve(process.env.BOARDPREP_BROWSER_EVIDENCE_DIR || '');
  const privatePath = privateFixturePathFor(evidenceDirectory);
  if (!process.env.BOARDPREP_BROWSER_PRIVATE_FIXTURE_PATH
    || path.resolve(process.env.BOARDPREP_BROWSER_PRIVATE_FIXTURE_PATH) !== privatePath) {
    throw new Error('The isolated reviewer credential handoff is unavailable.');
  }
  const stat = fs.lstatSync(privatePath);
  if (!stat.isFile() || stat.isSymbolicLink() || (stat.mode & 0o077) !== 0) {
    throw new Error('The isolated reviewer credential handoff is not a private regular file.');
  }
  const fixture = JSON.parse(fs.readFileSync(privatePath, 'utf8'));
  const credentials = fixture.academicAccessibilityReviewer;
  if (typeof credentials?.username !== 'string'
    || typeof credentials?.password !== 'string'
    || credentials.password.length < 32) {
    throw new Error('The isolated reviewer credential handoff is incomplete.');
  }
  return credentials;
}

async function signInSyntheticReviewer(page) {
  const credentials = syntheticReviewerCredentials();
  await page.goto(`${AUTH}/account/login`);
  await page.locator('#account-username').fill(credentials.username);
  await page.locator('#account-password').fill(credentials.password);
  await page.getByRole('button', { name: 'Sign in' }).click();
  await expect(page).not.toHaveURL(/\/account\/login(?:\?|$)/);
}

async function inspectResponsiveSurface(page, label) {
  return page.evaluate((surfaceLabel) => {
    const viewportWidth = document.documentElement.clientWidth;
    const visible = (element) => {
      const rect = element.getBoundingClientRect();
      const style = getComputedStyle(element);
      return rect.width > 0 && rect.height > 0
        && style.display !== 'none'
        && style.visibility !== 'hidden'
        && Number(style.opacity) !== 0;
    };
    const controls = [...document.querySelectorAll(
      'a[href], button, input:not([type="hidden"]), select, textarea, [role="button"]'
    )].filter(visible);
    const targetRect = (element) => {
      const rect = element.getBoundingClientRect();
      const labels = element instanceof HTMLInputElement ? [...(element.labels || [])].filter(visible) : [];
      if (labels.length === 0) return rect;
      const labelRects = labels.map((label) => label.getBoundingClientRect());
      const left = Math.min(rect.left, ...labelRects.map((labelRect) => labelRect.left));
      const right = Math.max(rect.right, ...labelRects.map((labelRect) => labelRect.right));
      const top = Math.min(rect.top, ...labelRects.map((labelRect) => labelRect.top));
      const bottom = Math.max(rect.bottom, ...labelRects.map((labelRect) => labelRect.bottom));
      return { left, right, top, bottom, width: right - left, height: bottom - top };
    };
    const clipped = [...document.querySelectorAll('a, button, input:not([type="hidden"]), select, textarea, [role="button"]')]
      .filter(visible)
      .filter((element) => {
        const rect = element.getBoundingClientRect();
        return rect.left < -1 || rect.right > viewportWidth + 1;
      })
      .slice(0, 20)
      .map((element) => ({
        tag: element.tagName.toLowerCase(),
        name: (element.getAttribute('aria-label') || element.textContent || element.getAttribute('name') || '').trim().slice(0, 100),
      }));
    const overflowingElements = [...document.body.querySelectorAll('*')]
      .filter(visible)
      .map((element) => ({ element, rect: element.getBoundingClientRect() }))
      .filter(({ rect }) => rect.left < -1 || rect.right > viewportWidth + 1)
      .slice(0, 20)
      .map(({ element, rect }) => ({
        tag: element.tagName.toLowerCase(),
        classes: typeof element.className === 'string' ? element.className.slice(0, 120) : '',
        left: Math.round(rect.left),
        right: Math.round(rect.right),
        width: Math.round(rect.width),
        scrollWidth: element.scrollWidth,
        clientWidth: element.clientWidth,
        overflowX: getComputedStyle(element).overflowX,
      }));
    const undersizedTargets = controls
      .filter((element, index) => {
        const rect = targetRect(element);
        if (rect.width >= 24 && rect.height >= 24) return false;
        const centerX = rect.left + rect.width / 2;
        const centerY = rect.top + rect.height / 2;
        return controls.some((other, otherIndex) => {
          if (otherIndex === index) return false;
          const otherRect = targetRect(other);
          const otherCenterX = otherRect.left + otherRect.width / 2;
          const otherCenterY = otherRect.top + otherRect.height / 2;
          return Math.hypot(centerX - otherCenterX, centerY - otherCenterY) < 24;
        });
      })
      .slice(0, 20)
      .map((element) => ({
        tag: element.tagName.toLowerCase(),
        name: (element.getAttribute('aria-label') || element.textContent || element.getAttribute('name') || '').trim().slice(0, 100),
        width: Math.round(targetRect(element).width),
        height: Math.round(targetRect(element).height),
      }));
    const openDialogs = [...document.querySelectorAll('dialog[open], [role="dialog"][aria-modal="true"]')]
      .filter(visible).length;
    const reducedMotionAnimations = [...document.querySelectorAll('*')]
      .filter(visible)
      .map((element) => getComputedStyle(element))
      .filter((style) => style.animationName !== 'none'
        && style.animationDuration.split(',').some((duration) => Number.parseFloat(duration) > 0.01))
      .length;
    return {
      label: surfaceLabel,
      viewportWidth,
      documentWidth: document.documentElement.scrollWidth,
      overflowingElements,
      clippedControls: clipped,
      undersizedTargets,
      openDialogs,
      reducedMotionAnimations,
    };
  }, label);
}

async function runAxe(page) {
  await page.addScriptTag({ content: axe.source });
  return page.evaluate(async () => {
    const result = await window.axe.run(document, {
      runOnly: {
        type: 'tag',
        values: ['wcag2a', 'wcag2aa', 'wcag21a', 'wcag21aa', 'wcag22aa', 'best-practice'],
      },
    });
    return {
      violations: result.violations.map((violation) => ({
        id: violation.id,
        impact: violation.impact,
        help: violation.help,
        nodes: violation.nodes.map((node) => ({
          target: node.target,
          failureSummary: node.failureSummary,
        })),
      })),
      incomplete: result.incomplete.map((item) => ({ id: item.id, impact: item.impact, nodes: item.nodes.length })),
    };
  });
}

async function audit(page, testInfo, viewport, label, url, results, responsive) {
  const response = await page.goto(url, { waitUntil: 'domcontentloaded' });
  expect(response?.status(), `${label} should load on the isolated browser fixture`).toBe(200);
  await page.evaluate(() => {
    document.body.setAttribute('tabindex', '-1');
    document.body.focus({ preventScroll: true });
    document.body.removeAttribute('tabindex');
  });
  await page.keyboard.press('Tab');
  const focus = await page.evaluate(() => {
    const element = document.activeElement;
    const style = element ? getComputedStyle(element) : null;
    return {
      tag: element?.tagName?.toLowerCase() || '',
      name: (element?.getAttribute?.('aria-label') || element?.textContent || element?.getAttribute?.('name') || '').trim().slice(0, 80),
      visible: Boolean(element && element.getClientRects().length && style
        && style.visibility !== 'hidden' && style.display !== 'none'),
      focusIndicator: Boolean(style && ((style.outlineStyle !== 'none' && style.outlineWidth !== '0px') || style.boxShadow !== 'none')),
    };
  });
  const axeResult = await runAxe(page);
  const layout = await inspectResponsiveSurface(page, label);
  results.push({ viewport, label, url: new URL(url).pathname, focus, ...axeResult });
  responsive.push(layout);
}

async function startAndCompletePractice(page, testInfo, viewport, results, responsive) {
  const setupUrl = `${PUBLIC}/quiz?exam=LET`;
  const setupResponse = await page.goto(setupUrl, { waitUntil: 'domcontentloaded' });
  expect(setupResponse?.status(), 'quiz setup should load').toBe(200);
  await audit(page, testInfo, viewport, 'quiz setup', setupUrl, results, responsive);

  const subject = await page.locator('#quiz-subject option[data-exam="LET"]').first().getAttribute('value');
  expect(subject).toBeTruthy();
  await page.locator('#quiz-subject').selectOption(subject);
  await page.locator('#quiz-count').selectOption('5');
  await page.locator('#quiz-mode').selectOption('practice');

  await page.getByRole('button', { name: 'Start practice' }).click();
  await expect(page.locator('.quiz-question')).toBeVisible();
  await expect(page.locator('.quiz-meta')).toContainText('Question 1 / 5');
  await audit(page, testInfo, viewport, 'active practice', page.url(), results, responsive);

  for (let index = 0; index < 5; index += 1) {
    await page.locator('input[name="answer"]').first().check();
    await page.getByRole('button', { name: /submit answer/i }).click();
    await expect(page.locator('.quiz-feedback')).toBeVisible();
    await page.getByRole('button', { name: index === 4 ? 'Finish Quiz' : 'Next Question' }).click();
    if (index < 4) await expect(page.locator('.quiz-answer-form')).toBeVisible();
  }
  await expect(page.getByRole('heading', { name: /Quiz Result/i })).toBeVisible();
  await audit(page, testInfo, viewport, 'completed quiz result', page.url(), results, responsive);
}

test('automated accessibility and responsive sweep across learner and reviewer surfaces', async ({ page }, testInfo) => {
  test.setTimeout(300_000);
  test.skip(testInfo.project.name !== 'accessibility', 'Run once in the dedicated accessibility project.');
  await signInSyntheticReviewer(page);

  const learnerRoutes = [
    ['home', `${PUBLIC}/`],
    ['examination selection', `${PUBLIC}/exams`],
    ['quiz history', `${PUBLIC}/history`],
    ['progress report', `${PUBLIC}/progress`],
    ['study dashboard', `${PUBLIC}/study`],
    ['study materials', `${PUBLIC}/study-library`],
    ['flashcards', `${PUBLIC}/flashcards`],
    ['learner settings', `${PUBLIC}/profile`],
    ['question reports', `${PUBLIC}/question-reports`],
    ['data and privacy', `${PUBLIC}/privacy`],
  ];
  const authenticatedRoutes = [
    ['account settings', `${AUTH}/account/profile`],
    ['academic review workbench', `${AUTH}/developer/academic-review`],
  ];
  const results = [];
  const responsive = [];

  for (const viewport of viewports) {
    await page.setViewportSize(viewport);
    await page.emulateMedia({ reducedMotion: 'reduce' });
    for (const [label, url] of learnerRoutes) {
      await audit(page, testInfo, viewport, label, url, results, responsive);
    }
    for (const [label, url] of authenticatedRoutes) {
      await audit(page, testInfo, viewport, label, url, results, responsive);
    }
    await audit(
      page, testInfo, viewport, 'Question Audit Center',
      `${DEVELOPER}/question-audit`, results, responsive
    );
    if (viewport.width === 320) {
      const dialogPromise = page.waitForEvent('dialog').then(async (dialog) => {
        const observedDialog = { type: dialog.type(), message: dialog.message() };
        await dialog.dismiss();
        return observedDialog;
      });
      await page.getByRole('button', { name: 'Apply selected' }).click();
      await expect(dialogPromise).resolves.toEqual({
        type: 'alert',
        message: 'Select at least one question.',
      });
    }
    await audit(
      page, testInfo, viewport, 'Question Audit Center detail',
      `${DEVELOPER}/question-audit/question?id=1610&source=CANONICAL`, results, responsive
    );
    await audit(
      page, testInfo, viewport, 'review proposal detail',
      `${AUTH}/developer/academic-review/proposal?id=batch695-9348`, results, responsive
    );
    await startAndCompletePractice(page, testInfo, viewport, results, responsive);

    if (viewport.width === 320) {
      await page.addStyleTag({ content: 'html { font-size: 200% !important; }' });
      const scaled = await inspectResponsiveSurface(page, 'completed quiz result at 200% text size');
      responsive.push(scaled);
      await expect.poll(async () => page.evaluate(() => document.documentElement.scrollWidth))
        .toBeLessThanOrEqual(viewport.width + 2);
    }
  }

  const violations = results.flatMap((result) => result.violations.map((violation) => ({
    viewport: `${result.viewport.width}x${result.viewport.height}`,
    route: result.label,
    id: violation.id,
    impact: violation.impact,
    targets: violation.nodes.map((node) => node.target),
  })));
  const reflowFailures = responsive.filter((item) => item.documentWidth > item.viewportWidth + 2);
  const clippedControls = responsive.filter((item) => item.clippedControls.length > 0);
  const focusFailures = results.filter((result) => !result.focus.visible || !result.focus.focusIndicator);
  const undersizedControls = responsive.filter((item) => item.undersizedTargets.length > 0);
  const reducedMotionFailures = responsive.filter((item) => item.reducedMotionAnimations > 0);
  const evidence = {
    axeCoreVersion: require('axe-core/package.json').version,
    viewports,
    results,
    responsive,
    automatedViolations: violations,
    responsiveFailures: [
      ...reflowFailures.map((item) => ({ kind: 'reflow', ...item })),
      ...clippedControls.map((item) => ({ kind: 'clipped_controls', ...item })),
      ...undersizedControls.map((item) => ({ kind: 'undersized_targets', ...item })),
      ...reducedMotionFailures.map((item) => ({ kind: 'reduced_motion', ...item })),
    ],
    focusFailures: focusFailures.map((result) => ({
      route: result.label,
      viewport: result.viewport,
      focus: result.focus,
    })),
  };
  await testInfo.attach('accessibility-responsive-sweep.json', {
    body: JSON.stringify(evidence, null, 2),
    contentType: 'application/json',
  });
  recordBrowserEvidence('accessibility-responsive-sweep', {
    axe_core: evidence.axeCoreVersion,
    tested_viewports: viewports.map(({ width, height }) => `${width}x${height}`),
    audited_route_states: results.length,
    automated_violation_count: violations.length,
    automated_violations: violations,
    manual_incomplete_items: results.reduce((count, result) => count + result.incomplete.length, 0),
    responsive_failure_count: evidence.responsiveFailures.length,
    responsive_failures: evidence.responsiveFailures,
    focus_failure_count: focusFailures.length,
    focus_failures: evidence.focusFailures,
    reduced_motion_emulated: true,
    text_scale_200_percent: true,
    human_acceptance: 'NOT_PERFORMED',
  }, testInfo);

  expect({ violations, reflowFailures, clippedControls, focusFailures, undersizedControls, reducedMotionFailures },
    'Automated WCAG/semantic, keyboard focus, reflow, clipping, target-size, or reduced-motion checks found issues.'
  ).toEqual({
    violations: [],
    reflowFailures: [],
    clippedControls: [],
    focusFailures: [],
    undersizedControls: [],
    reducedMotionFailures: [],
  });
});
