'use strict';

const { test, expect, assertPageHealthy, recordBrowserEvidence } = require('../fixtures/test.cjs');

const developerBase = process.env.BOARDPREP_DEVELOPER_BROWSER_URL || 'http://127.0.0.1:4174';

test.describe('Question Audit Center browser acceptance', () => {
  test('AUDIT-UI-01 opens the board breakdown, preserves filters, and inspects a historical question', async ({ page }, testInfo) => {
    test.setTimeout(180_000);
    const dashboard = await page.goto(`${developerBase}/question-audit`);
    expect(dashboard?.status()).toBe(200);
    await expect(page.getByRole('heading', { name: 'Question Audit Center' })).toBeVisible();
    await expect(page.locator('.audit-board-card')).toHaveCount(10);
    await expect(page.locator('.audit-metric').filter({ hasText: 'Question inventory' })).toContainText('9,399');

    const boardList = await page.goto(`${developerBase}/question-audit?board=let&status=OPEN`);
    expect(boardList?.status()).toBe(200);
    const boardFilter = page.locator('.audit-filter-form select[name="board"]');
    await expect(boardFilter).toHaveValue('let');
    await expect(page.locator('.audit-empty-state')).toContainText('No findings match these filters');

    await page.goto(`${developerBase}/question-audit`);
    await page.locator('#audit-mode').selectOption('question');
    await page.locator('#question-audit-run-form input[name="question_id"]').fill('1610');
    const auditCompletion = page.waitForResponse(async (response) => {
      if (!response.url().endsWith('/question-audit/process') || response.request().method() !== 'POST') return false;
      const payload = await response.json().catch(() => null);
      return payload?.ok === true && ['COMPLETED', 'COMPLETED_WITH_FAILURES'].includes(payload.run?.status);
    }, { timeout: 120000 });
    const auditReload = page.waitForNavigation({ waitUntil: 'load', timeout: 120000 });
    await page.getByRole('button', { name: 'Run selected audit' }).click();
    await Promise.all([auditCompletion, auditReload]);

    const returnUrl = encodeURIComponent('/question-audit?board=let&status=OPEN');
    const detail = await page.goto(`${developerBase}/question-audit/question?id=1610&source=CANONICAL&return=${returnUrl}`);
    expect(detail?.status()).toBe(200);
    await expect(page.getByRole('heading', { name: 'Question #1610' })).toBeVisible();
    await expect(page.locator('body')).toContainText('QUESTION_1610_REVIEW');
    await expect(page.getByRole('button', { name: 'Rerun this question audit' })).toBeVisible();

    await page.getByRole('link', { name: 'Return to findings' }).click();
    await expect(page).toHaveURL(/\/question-audit\?board=let&status=OPEN/);
    await expect(page.locator('.audit-filter-form select[name="board"]')).toHaveValue('let');

    await page.goto(`${developerBase}/question-audit`);
    await page.evaluate(() => {
      const nativeTimeout = window.setTimeout.bind(window);
      window.setTimeout = (callback, delay, ...args) => {
        if (delay === 30) {
          window.__questionAuditReleaseNextBatch = () => callback(...args);
          return 0;
        }
        return nativeTimeout(callback, delay, ...args);
      };
    });
    await page.locator('#audit-mode').selectOption('question');
    await page.locator('#question-audit-run-form input[name="question_id"]').fill('1610');
    const checkpointResponse = page.waitForResponse(async (response) => {
      if (!response.url().endsWith('/question-audit/process') || response.request().method() !== 'POST') return false;
      const payload = await response.json().catch(() => null);
      return payload?.ok === true && payload.run?.status === 'RUNNING'
        && payload.run?.stage === 'STRUCTURAL_AND_QUALITY_CHECKS' && payload.run?.processed === 1;
    }, { timeout: 120000 });
    await page.getByRole('button', { name: 'Run selected audit' }).click();
    await checkpointResponse;
    await page.waitForFunction(() => typeof window.__questionAuditReleaseNextBatch === 'function');
    const cancelButton = page.getByRole('button', { name: 'Cancel after current checkpoint' });
    await expect(cancelButton).toBeVisible();
    await expect(cancelButton).toBeEnabled();
    const cancellationResponse = page.waitForResponse(async (response) => {
      return response.url().endsWith('/question-audit/cancel') && response.request().method() === 'POST';
    }, { timeout: 120000 });
    const cancellationReload = page.waitForNavigation({ waitUntil: 'load', timeout: 120000 });
    page.once('dialog', (dialog) => dialog.accept());
    await cancelButton.click();
    const cancelResponse = await cancellationResponse;
    expect(cancelResponse.status()).toBe(200);
    const cancelPayload = await cancelResponse.json();
    expect(cancelPayload.ok).toBe(true);
    expect(cancelPayload.run?.status).toBe('CANCELLED');
    await cancellationReload;
    const resumeButton = page.getByRole('button', { name: 'Resume from saved checkpoint' });
    await expect(resumeButton).toBeVisible();
    await expect(page.locator('#audit-progress-label')).toContainText('CANCELLED');
    const resumedCompletion = page.waitForResponse(async (response) => {
      if (!response.url().endsWith('/question-audit/process') || response.request().method() !== 'POST') return false;
      const payload = await response.json().catch(() => null);
      return payload?.ok === true && payload.run?.status === 'COMPLETED';
    }, { timeout: 120000 });
    const resumedReload = page.waitForNavigation({ waitUntil: 'load', timeout: 120000 });
    await resumeButton.click();
    await Promise.all([resumedCompletion, resumedReload]);
    await expect(page.getByRole('button', { name: 'Resume from saved checkpoint' })).toHaveCount(0);

    await assertPageHealthy(page, testInfo, 'question-audit-center-filter-return', { screenshot: false });
    recordBrowserEvidence('question-audit-center', {
      inventory_count: 9399,
      board_count: 10,
      historical_question_inspected: '1610',
      filters_preserved_on_return: true,
      cancelled_run_resumed_from_checkpoint: true,
      result: 'PASS',
    }, testInfo);
  });
});
