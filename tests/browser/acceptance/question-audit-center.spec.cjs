'use strict';

const { test, expect, assertPageHealthy, recordBrowserEvidence } = require('../fixtures/test.cjs');

const developerBase = process.env.BOARDPREP_DEVELOPER_BROWSER_URL || 'http://127.0.0.1:4174';

test.describe('Question Audit Center browser acceptance', () => {
  test('AUDIT-UI-01 opens the board breakdown, preserves filters, and inspects a historical question', async ({ page }, testInfo) => {
    test.setTimeout(180_000);
    await page.addInitScript(() => {
      const nativeFetch = window.fetch.bind(window);
      window.fetch = async (...args) => {
        const response = await nativeFetch(...args);
        const input = args[0];
        const requestUrl = typeof input === 'string' ? input : input?.url || '';
        const method = String(args[1]?.method || input?.method || 'GET').toUpperCase();
        let pathname = '';
        try { pathname = new URL(requestUrl, window.location.href).pathname; } catch (_) { return response; }
        if (method === 'POST' && ['/question-audit/process', '/question-audit/cancel'].includes(pathname)) {
          try {
            const payload = JSON.parse(await response.clone().text());
            sessionStorage.setItem('__questionAuditLastResponse', JSON.stringify({ pathname, payload }));
          } catch (_) {}
        }
        return response;
      };
    });
    const dashboard = await page.goto(`${developerBase}/question-audit`);
    expect(dashboard?.status()).toBe(200);
    await expect(page.getByRole('heading', { name: 'Question Audit Center' })).toBeVisible();
    await expect(page.locator('.audit-board-card')).toHaveCount(10);
    await expect(page.locator('.audit-metric').filter({ hasText: 'Auditable records' })).toContainText('9,399');
    await expect(page.locator('.audit-metric').filter({ hasText: 'Canonical questions' })).toContainText('9,123');
    await page.locator('.audit-metric').filter({ hasText: 'Heuristic review cues' }).getByRole('link').click();
    await expect(page).toHaveURL(/classification=HEURISTIC_REVIEW_CUE/);
    await expect(page.locator('.audit-filter-form select[name="classification"]')).toHaveValue('HEURISTIC_REVIEW_CUE');
    await page.goto(`${developerBase}/question-audit`);
    await page.locator('.audit-metric').filter({ hasText: 'No automated finding' }).getByRole('link').click();
    await expect(page).toHaveURL(/question_list=1.*verification_state=NO_AUTOMATED_FINDING/);
    await expect(page.getByRole('heading', { name: 'Question inventory review list' })).toBeVisible();
    await expect(page.locator('#question-inventory select[name="verification_state"]')).toHaveValue('NO_AUTOMATED_FINDING');

    const boardList = await page.goto(`${developerBase}/question-audit?board=let&status=OPEN`);
    expect(boardList?.status()).toBe(200);
    const boardFilter = page.locator('.audit-filter-form select[name="board"]');
    await expect(boardFilter).toHaveValue('let');
    await expect(page.locator('.audit-empty-state')).toContainText('No findings match these filters');

    await page.goto(`${developerBase}/question-audit`);
    await page.locator('#audit-mode').selectOption('question');
    await page.locator('#question-audit-run-form input[name="question_id"]').fill('1610');
    const auditReload = page.waitForNavigation({ waitUntil: 'load', timeout: 120000 });
    await page.getByRole('button', { name: 'Run selected audit' }).click();
    await auditReload;
    await page.waitForFunction(() => {
      try {
        const captured = JSON.parse(sessionStorage.getItem('__questionAuditLastResponse') || 'null');
        return captured?.pathname === '/question-audit/process' && captured.payload?.ok === true
          && ['COMPLETED', 'COMPLETED_WITH_FAILURES'].includes(captured.payload.run?.status);
      } catch (_) { return false; }
    }, undefined, { timeout: 120000 });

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
    await page.evaluate(() => sessionStorage.removeItem('__questionAuditLastResponse'));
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
    await page.getByRole('button', { name: 'Run selected audit' }).click();
    await page.waitForFunction(() => {
      try {
        const captured = JSON.parse(sessionStorage.getItem('__questionAuditLastResponse') || 'null');
        return captured?.pathname === '/question-audit/process' && captured.payload?.ok === true
          && captured.payload.run?.status === 'RUNNING' && captured.payload.run?.stage === 'STRUCTURAL_AND_QUALITY_CHECKS'
          && captured.payload.run?.processed === 1;
      } catch (_) { return false; }
    }, undefined, { timeout: 120000 });
    await page.waitForFunction(() => typeof window.__questionAuditReleaseNextBatch === 'function');
    const cancelButton = page.getByRole('button', { name: 'Cancel after current checkpoint' });
    await expect(cancelButton).toBeVisible();
    await expect(cancelButton).toBeEnabled();
    const cancellationReload = page.waitForNavigation({ waitUntil: 'load', timeout: 120000 });
    page.once('dialog', (dialog) => dialog.accept());
    await cancelButton.click();
    await cancellationReload;
    const cancelPayload = await page.evaluate(() => {
      try {
        const captured = JSON.parse(sessionStorage.getItem('__questionAuditLastResponse') || 'null');
        return captured?.pathname === '/question-audit/cancel' ? captured.payload : null;
      } catch (_) { return null; }
    });
    expect(cancelPayload.ok).toBe(true);
    expect(cancelPayload.run?.status).toBe('CANCELLED');
    const resumeButton = page.getByRole('button', { name: 'Resume from saved checkpoint' });
    await expect(resumeButton).toBeVisible();
    await expect(page.locator('#audit-progress-label')).toContainText('CANCELLED');
    await page.evaluate(() => sessionStorage.removeItem('__questionAuditLastResponse'));
    const resumedReload = page.waitForNavigation({ waitUntil: 'load', timeout: 120000 });
    await resumeButton.click();
    await resumedReload;
    await page.waitForFunction(() => {
      try {
        const captured = JSON.parse(sessionStorage.getItem('__questionAuditLastResponse') || 'null');
        return captured?.pathname === '/question-audit/process' && captured.payload?.ok === true
          && captured.payload.run?.status === 'COMPLETED';
      } catch (_) { return false; }
    }, undefined, { timeout: 120000 });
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
