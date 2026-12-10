'use strict';

(() => {
  const form = document.getElementById('question-audit-run-form');
  const progress = document.getElementById('audit-progress');
  const panel = document.getElementById('audit-progress-panel');
  if (!form || !progress || !panel) return;

  const label = document.getElementById('audit-progress-label');
  const percent = document.getElementById('audit-progress-percent');
  const detail = document.getElementById('audit-progress-detail');
  const error = document.getElementById('audit-progress-error');
  const start = document.getElementById('audit-start-button');
  const csrf = form.querySelector('[name="csrf_token"]')?.value || '';
  const ruleVersionMismatch = panel.dataset.ruleMismatch === '1';
  const batchSize = Math.max(1, Number.parseInt(panel.dataset.batchSize || '100', 10) || 100);
  let cancelRequested = false;

  const post = async (url, values = {}) => {
    const data = new URLSearchParams({ csrf_token: csrf, ...values });
    const response = await fetch(url, {
      method: 'POST',
      credentials: 'same-origin',
      headers: { 'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8', 'Accept': 'application/json' },
      body: data,
    });
    let payload;
    try { payload = await response.json(); } catch (_) { throw new Error(`Request failed (${response.status}).`); }
    if (!response.ok || payload.ok !== true) throw new Error(payload.error || `Request failed (${response.status}).`);
    return payload;
  };

  const attachCancel = () => {
    let button = document.getElementById('audit-cancel-button');
    if (!button) {
      const actions = form.querySelector('.audit-actions');
      if (!actions) return;
      button = document.createElement('button');
      button.type = 'button';
      button.id = 'audit-cancel-button';
      button.className = 'button button-outline';
      button.textContent = 'Cancel after current checkpoint';
      actions.append(button);
    }
    if (button.dataset.bound === '1') return;
    button.dataset.bound = '1';
    button.addEventListener('click', async () => {
      if (!window.confirm('Stop the audit after its current saved batch? The checkpoint will be kept for resumption.')) return;
      cancelRequested = true;
      button.disabled = true;
      error.textContent = '';
      try {
        const payload = await post('/question-audit/cancel');
        show(payload.run);
        error.textContent = 'Audit cancelled at its saved checkpoint. Reload to resume it when ready.';
        window.location.reload();
      } catch (exception) {
        button.disabled = false;
        cancelRequested = false;
        error.textContent = exception.message;
      }
    });
  };

  const show = (run) => {
    panel.classList.add('is-active');
    panel.dataset.status = String(run.status || '');
    const value = Math.max(0, Math.min(100, Number(run.progress_percent || 0)));
    progress.value = value;
    percent.textContent = `${value}%`;
    label.textContent = `${run.status} · ${run.stage}`;
    detail.textContent = `${Number(run.processed || 0).toLocaleString()} processed · ${Number(run.remaining || 0).toLocaleString()} remaining · ${Number(run.failed_checks ?? run.failed ?? 0).toLocaleString()} failed checks · duplicate stage ${Number(run.duplicate_processed || 0).toLocaleString()} / ${Number(run.total || 0).toLocaleString()} · checkpoint ${run.last_checkpoint_at || 'pending'}`;
    if (run.status === 'RUNNING') attachCancel();
    else document.getElementById('audit-cancel-button')?.remove();
    if (run.status === 'CANCELLED') {
      start.disabled = true;
      label.textContent = 'CANCELLED · checkpoint saved';
      error.textContent = 'Resume from the saved checkpoint to continue this audit.';
    }
    if (run.status !== 'RUNNING' && run.status !== 'CANCELLED') {
      start.disabled = false;
      label.textContent = `${run.status} · ${run.stage}`;
      if (run.status === 'COMPLETED' || run.status === 'COMPLETED_WITH_FAILURES') {
        detail.textContent += ` · completed ${run.completed_at || ''} · audit version ${run.audit_version || ''}`;
      }
    }
  };

  const continueRun = async (initial) => {
    cancelRequested = false;
    start.disabled = true;
    error.textContent = '';
    let run = initial;
    show(run);
    while (run.status === 'RUNNING' && !cancelRequested) {
      const payload = await post('/question-audit/process', { limit: String(batchSize) });
      run = payload.run;
      show(run);
      await new Promise((resolve) => window.setTimeout(resolve, 30));
    }
  };

  form.addEventListener('submit', async (event) => {
    event.preventDefault();
    error.textContent = '';
    const values = new FormData(form);
    const mode = String(values.get('mode') || 'all');
    if (mode === 'board' && !values.get('board')) { error.textContent = 'Choose a board for a board audit.'; return; }
    if (mode === 'subject' && !values.get('subject')) { error.textContent = 'Choose a subject for a subject audit.'; return; }
    if (mode === 'question' && !String(values.get('question_id') || '').trim()) { error.textContent = 'Enter a question ID for a single-question audit.'; return; }
    try {
      start.disabled = true;
      const payload = await post('/question-audit/run', Object.fromEntries(values.entries()));
      await continueRun(payload.run);
      if (payload.run.status !== 'RUNNING') window.location.reload();
      else window.location.reload();
    } catch (exception) {
      start.disabled = false;
      error.textContent = exception.message;
    }
  });

  const resume = document.getElementById('audit-resume-button');
  if (resume) resume.addEventListener('click', async () => {
    try {
      resume.disabled = true;
      error.textContent = '';
      const payload = await post('/question-audit/process', { limit: String(batchSize) });
      await continueRun(payload.run);
      window.location.reload();
    } catch (exception) {
      resume.disabled = false;
      error.textContent = exception.message;
    }
  });

  if (panel.dataset.active === '1' && ruleVersionMismatch) {
    start.disabled = false;
    document.getElementById('audit-resume-button')?.remove();
    document.getElementById('audit-cancel-button')?.remove();
    error.textContent = 'This saved run used a different rule version and cannot resume safely. Start a new run to archive the incomplete checkpoint and continue with the current rules.';
  }
  if (panel.dataset.active === '1' && panel.dataset.status === 'RUNNING' && !ruleVersionMismatch) attachCancel();
  if (panel.dataset.active === '1' && panel.dataset.status === 'CANCELLED' && !ruleVersionMismatch) {
    start.disabled = true;
    error.textContent = 'Resume from the saved checkpoint to continue this audit.';
  }

  const selectPage = document.getElementById('audit-select-page');
  if (selectPage) selectPage.addEventListener('change', () => {
    document.querySelectorAll('.audit-row-select').forEach((item) => { item.checked = selectPage.checked; });
  });

  const bulk = document.getElementById('audit-bulk-form');
  if (bulk) bulk.addEventListener('submit', (event) => {
    const selectedCount = bulk.querySelectorAll('.audit-row-select:checked').length;
    const action = bulk.querySelector('[name="action"]')?.value || '';
    if (selectedCount === 0) { event.preventDefault(); window.alert('Select at least one question.'); return; }
    const labelText = action === 'RERUN_SELECTED' ? 'rerun audits for' : action === 'REQUEST_SOURCE' ? 'request source verification for' : action === 'SET_REVIEW_CATEGORY' ? 'assign the selected review category to' : 'mark for academic review';
    if (!window.confirm(`Apply “${labelText}” to ${selectedCount} selected question(s)?`)) event.preventDefault();
  });

  const exportSelected = document.getElementById('audit-export-selected');
  if (exportSelected && bulk) exportSelected.addEventListener('click', () => {
    const selected = [...bulk.querySelectorAll('.audit-row-select:checked')].map((item) => item.value).filter(Boolean);
    if (selected.length === 0) { window.alert('Select at least one question.'); return; }
    const params = new URLSearchParams({ format: 'csv', ids: selected.join(',') });
    window.location.href = `/question-audit/export?${params.toString()}`;
  });

  if (panel.dataset.active === '1' && !resume && !ruleVersionMismatch) {
    error.textContent = 'An audit is active. Reload after confirming the current checkpoint, then use Resume active run.';
  }
})();
