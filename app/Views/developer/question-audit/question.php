<?php
$escape = static fn(mixed $value): string => htmlspecialchars((string) (is_scalar($value) ? $value : ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
$detail = is_array($detail ?? null) ? $detail : [];
$q = is_array($detail['question'] ?? null) ? $detail['question'] : [];
$raw = is_array($detail['raw'] ?? null) ? $detail['raw'] : [];
$record = is_array($detail['record'] ?? null) ? $detail['record'] : [];
$review = is_array($detail['review_state'] ?? null) ? $detail['review_state'] : [];
$source = (string) ($detail['source'] ?? 'CANONICAL');
$duplicateId = (int) ($detail['duplicate_id_count'] ?? 0) > 1;
$csrf = (string) ($csrfToken ?? '');
$returnUrl = (string) ($returnUrl ?? '/question-audit');
$sourceIds = array_values(array_map('strval', (array) ($q['source_ids'] ?? [])));
$choices = is_array($q['choices'] ?? null) ? $q['choices'] : [];
$contentBlocks = array_values(array_filter((array) ($raw['proposed_question']['content_blocks'] ?? $raw['content_blocks'] ?? []), 'is_array'));
$localAssetUrl = static function (mixed $asset): string {
    if (!is_string($asset) || preg_match('/\Aassets\/[A-Za-z0-9._\/-]+\z/', $asset) !== 1 || str_contains($asset, '..')) return '';
    return '/' . implode('/', array_map('rawurlencode', explode('/', $asset)));
};
$notice = (string) ($notice ?? '');
$form = static function (string $action, string $questionId, string $source, string $returnUrl) use ($escape, $csrf, $detail): void { ?><form method="post" action="<?= $escape($action) ?>"><input type="hidden" name="csrf_token" value="<?= $escape($csrf) ?>"><input type="hidden" name="question_id" value="<?= $escape($questionId) ?>"><input type="hidden" name="question_key" value="<?= $escape($detail['question_key'] ?? '') ?>"><input type="hidden" name="source" value="<?= $escape($source) ?>"><input type="hidden" name="return" value="<?= $escape($returnUrl) ?>"><?php };
?>
<link rel="stylesheet" href="/assets/css/question-audit.css">
<section class="page-header"><div><p class="eyebrow">Question audit workspace · <?= $escape($source) ?></p><h1>Question #<?= $escape($q['question_id'] ?? '') ?></h1><p><?= $escape($q['board_id'] ?? '') ?> · <?= $escape($q['subject_id'] ?? '') ?> · <?= $escape($q['topic_id'] ?? '') ?></p></div><a class="button button-outline" href="<?= $escape($returnUrl) ?>">Return to findings</a></section>
<?php if ($notice !== ''): ?><div class="audit-callout" role="status"><?= $escape($notice) ?></div><?php endif; ?>
<div class="audit-question-layout">
    <div class="audit-question-content">
        <section class="card" aria-labelledby="audit-question-content-heading">
            <h2 id="audit-question-content-heading">Current question content</h2>
            <p class="audit-question-stem"><?= nl2br($escape($q['question'] ?? '')) ?></p>
            <?php if ($contentBlocks !== []): ?><section class="audit-supporting-content" aria-labelledby="audit-supporting-content-heading"><h3 id="audit-supporting-content-heading">Supporting material</h3>
                <?php foreach ($contentBlocks as $block): $blockType = strtolower((string) ($block['type'] ?? '')); ?>
                    <?php if ($blockType === 'table'):
                        $columns = array_values(array_filter((array) ($block['columns'] ?? []), 'is_scalar'));
                        $rows = array_values(array_filter((array) ($block['rows'] ?? []), 'is_array'));
                    ?>
                        <div class="audit-table-scroll" role="region" aria-label="Question data table" tabindex="0"><table class="audit-supporting-table"><thead><tr><?php foreach ($columns as $column): ?><th scope="col"><?= $escape($column) ?></th><?php endforeach; ?></tr></thead><tbody>
                            <?php foreach ($rows as $row): ?><tr><?php foreach (array_values($row) as $cell): ?><td><?= nl2br($escape($cell)) ?></td><?php endforeach; ?></tr><?php endforeach; ?>
                        </tbody></table></div>
                    <?php elseif ($blockType === 'figure'):
                        $assetUrl = $localAssetUrl($block['asset'] ?? null);
                    ?>
                        <figure class="audit-supporting-figure"><?php if ($assetUrl !== ''): ?><img src="<?= $escape($assetUrl) ?>" alt="<?= $escape($block['alt'] ?? 'Supporting question figure') ?>" loading="lazy"><?php else: ?><p class="muted">The referenced supporting figure could not be rendered from a safe local asset path.</p><?php endif; ?><?php if (trim((string) ($block['caption'] ?? '')) !== ''): ?><figcaption><?= $escape($block['caption']) ?></figcaption><?php endif; ?></figure>
                    <?php elseif ($blockType === 'text'): ?>
                        <div class="audit-supporting-text"><?php if (trim((string) ($block['label'] ?? '')) !== ''): ?><strong><?= $escape($block['label']) ?></strong><?php endif; ?><p><?= nl2br($escape($block['value'] ?? '')) ?></p></div>
                    <?php elseif ($blockType === 'equation'): ?>
                        <div class="audit-supporting-equation"><code><?= $escape($block['value'] ?? $block['fallback'] ?? '') ?></code><?php if (trim((string) ($block['fallback'] ?? '')) !== '' && ($block['fallback'] ?? '') !== ($block['value'] ?? '')): ?><p class="muted"><?= $escape($block['fallback']) ?></p><?php endif; ?></div>
                    <?php endif; ?>
                <?php endforeach; ?>
            </section><?php endif; ?>
            <ol class="audit-choice-list" type="A"><?php foreach ($choices as $choice): ?><li><?= nl2br($escape($choice['text'] ?? '')) ?></li><?php endforeach; ?></ol>
            <p class="audit-key-answer"><strong>Current answer key:</strong> <?= nl2br($escape($q['answer'] ?? '')) ?></p>
            <h3>Explanation</h3><p><?= nl2br($escape($q['explanation'] ?? '')) ?: '<span class="muted">No explanation in the source record.</span>' ?></p>
            <dl class="audit-detail-metadata"><dt>Question state</dt><dd><?= $escape($q['approval_state'] ?? '') ?> · not equivalent to human academic verification</dd><?php if ($source === 'PENDING_PROPOSAL'): ?><dt>Proposal workflow state</dt><dd><?= $escape($raw['_audit_workflow_state'] ?? 'PENDING_REVIEW') ?></dd><dt>Proposal revision</dt><dd><?= (int) ($raw['_audit_current_revision_number'] ?? 0) ?> · <?= (int) ($raw['_audit_revision_count'] ?? 0) ?> recorded revisions</dd><?php endif; ?><dt>Question type</dt><dd><?= $escape($q['type'] ?? '') ?></dd><dt>Difficulty</dt><dd><?= $escape($q['difficulty'] ?? '') ?></dd><dt>Content fingerprint</dt><dd><code><?= $escape($record['content_fingerprint'] ?? '') ?></code></dd><dt>Last audit</dt><dd><?= $escape($record['audited_at'] ?? 'Not audited yet') ?> · rules <?= $escape($record['audit_version'] ?? '') ?></dd><dt>Automated status</dt><dd><?= $escape($record['automated_status'] ?? 'NOT_AUDITED') ?></dd><dt>Academic verification</dt><dd><?= $escape($record['academic_verification_status'] ?? 'NOT_AUDITED') ?></dd><dt>Source verification</dt><dd><?= $escape($record['source_verification_status'] ?? 'NOT_AUDITED') ?></dd></dl>
            <?php if (is_array($record['human_verification'] ?? null)): ?><div class="audit-callout"><strong>Human verification recorded</strong><p><?= $escape($record['human_verification']['verified_at'] ?? '') ?> · reviewer <?= $escape($record['human_verification']['reviewer_id'] ?? '') ?></p><p><?= $escape($record['human_verification']['rationale'] ?? '') ?></p><p><strong>Source basis:</strong> <?= $escape($record['human_verification']['source_basis'] ?? '') ?></p></div><?php endif; ?>
            <form method="post" action="/question-audit/review" class="audit-review-form"><input type="hidden" name="csrf_token" value="<?= $escape($csrf) ?>"><input type="hidden" name="action" value="RERUN"><input type="hidden" name="question_id" value="<?= $escape($q['question_id'] ?? '') ?>"><input type="hidden" name="question_key" value="<?= $escape($detail['question_key'] ?? '') ?>"><input type="hidden" name="source" value="<?= $escape($source) ?>"><input type="hidden" name="return" value="<?= $escape($returnUrl) ?>"><button class="button button-outline" type="submit">Rerun this question audit</button></form>
        </section>

        <section class="card" aria-labelledby="audit-findings-heading"><h2 id="audit-findings-heading">Automated findings and historical review</h2>
            <?php if (($detail['findings'] ?? []) === []): ?><p class="audit-empty-state">This question has no persisted finding yet. Run the question audit to create an audit record.</p><?php else: ?>
                <?php foreach ((array) $detail['findings'] as $finding): ?>
                    <article class="audit-finding-card"><span class="severity-pill severity-<?= strtolower($escape($finding['severity'] ?? 'informational')) ?>"><?= $escape($finding['severity'] ?? '') ?></span> <strong><?= $escape($finding['classification'] ?? '') ?></strong><h3><?= $escape($finding['title'] ?? $finding['code'] ?? '') ?></h3><p><strong><?= $escape($finding['category'] ?? '') ?> · <?= $escape($finding['code'] ?? '') ?></strong> · <?= $escape($finding['status'] ?? '') ?></p><p><strong>Evidence:</strong> <?= $escape($finding['evidence'] ?? '') ?></p><p><strong>Why it was raised:</strong> <?= $escape($finding['reason'] ?? '') ?></p><p><strong>Severity basis:</strong> <?= $escape($finding['severity_reason'] ?? '') ?></p><?php if (!empty($finding['resolution']['reason'])): ?><p><strong>Latest reviewer decision:</strong> <?= $escape($finding['resolution']['action'] ?? '') ?> — <?= $escape($finding['resolution']['reason']) ?> (<?= $escape($finding['resolution']['at'] ?? '') ?>)</p><?php endif; ?>
                        <?php if (in_array($finding['status'] ?? '', ['OPEN', 'REOPENED', 'STALE'], true)): ?>
                            <?php $form('/question-audit/review', (string) ($q['question_id'] ?? ''), $source, $returnUrl); ?><input type="hidden" name="finding_id" value="<?= $escape($finding['id'] ?? '') ?>"><label>Reviewer justification<textarea name="reason" minlength="8" maxlength="1200" required></textarea></label><div class="audit-actions"><button class="button button-outline" type="submit" name="action" value="RESOLVE">Resolve after verification</button><button class="button button-outline" type="submit" name="action" value="DISMISS">Dismiss false positive</button></div></form>
                        <?php else: ?>
                            <?php $form('/question-audit/review', (string) ($q['question_id'] ?? ''), $source, $returnUrl); ?><input type="hidden" name="finding_id" value="<?= $escape($finding['id'] ?? '') ?>"><label>Reason to reopen<textarea name="reason" minlength="8" maxlength="1200" required></textarea></label><button class="button button-outline" type="submit" name="action" value="REOPEN">Reopen finding</button></form>
                        <?php endif; ?>
                    </article>
                <?php endforeach; ?>
            <?php endif; ?>
            <?php foreach ((array) ($record['historical_review_flags'] ?? []) as $flag): ?><article class="audit-finding-card"><span class="severity-pill severity-medium">HISTORICAL</span><h3><?= $escape($flag['code'] ?? '') ?></h3><p><?= $escape($flag['attribution'] ?? '') ?></p><p>Status: <?= $escape($flag['status'] ?? 'OPEN_HISTORICAL_REVIEW') ?>. A new automated pass does not close this concern.</p></article><?php endforeach; ?>
        </section>

        <section class="card" aria-labelledby="audit-related-heading"><h2 id="audit-related-heading">Duplicate and related questions</h2>
            <?php if (($detail['related_questions'] ?? []) === []): ?><p>No duplicate group has been recorded for this item.</p><?php else: ?><ul><?php foreach ((array) $detail['related_questions'] as $related): $peerId = (string) ($related['question_id'] ?? ''); ?><li><a href="/question-audit/question?id=<?= rawurlencode($peerId) ?>&amp;source=<?= rawurlencode((string) ($related['source'] ?? 'CANONICAL')) ?>&amp;key=<?= rawurlencode((string) ($related['question_key'] ?? '')) ?>&amp;return=<?= rawurlencode($returnUrl) ?>">Question #<?= $escape($peerId) ?> · <?= $escape($related['board_id'] ?? '') ?> / <?= $escape($related['subject_id'] ?? '') ?></a> — <?= $escape($related['title'] ?? '') ?></li><?php endforeach; ?></ul><?php endif; ?>
        </section>
    </div>

    <aside class="audit-question-side">
        <section class="card"><h2>Reviewer actions</h2>
            <?php $form('/question-audit/review', (string) ($q['question_id'] ?? ''), $source, $returnUrl); ?><button class="button button-outline" name="action" value="MARK_REVIEW">Mark for academic review</button></form>
            <?php $form('/question-audit/review', (string) ($q['question_id'] ?? ''), $source, $returnUrl); ?><button class="button button-outline" name="action" value="REQUEST_SOURCE">Request source verification</button></form>
            <?php $form('/question-audit/review', (string) ($q['question_id'] ?? ''), $source, $returnUrl); ?><h3>Record source verification</h3><label>Source title<input name="source_title" maxlength="240" placeholder="Official source title"></label><label>Document identifier<input name="document_id" maxlength="160" placeholder="Act number, standard, edition, or stable document ID"></label><label>Source URL<input name="source_url" type="url" maxlength="500" placeholder="https://…"></label><label>Relevant section or locator<input name="source_section" maxlength="240" required></label><label>Edition or effective date<input name="source_edition" maxlength="120" required></label><label>Verification date<input name="verification_date" type="date" value="<?= $escape(gmdate('Y-m-d')) ?>" required></label><label>Source outcome<select name="verification_outcome" required><option value="SUPPORTS">Source supports the recorded claim</option><option value="CONTRADICTS">Source contradicts the recorded claim</option><option value="INCONCLUSIVE">Source does not settle the claim</option></select></label><label>Evidence from the inspected source<textarea name="source_evidence" minlength="30" maxlength="1600" required></textarea></label><label>Remaining uncertainty<textarea name="remaining_uncertainty" minlength="5" maxlength="800" required></textarea></label><button class="button button-outline" name="action" value="VERIFY_SOURCE">Save source verification record</button></form>
            <p>Requires an active reviewer authorization with SOURCE_REVIEW scope. A source check records whether the citation supports the claim; it does not approve the question or answer.</p>
            <?php $form('/question-audit/review', (string) ($q['question_id'] ?? ''), $source, $returnUrl); ?><label>Assign reviewer ID<input name="assigned_reviewer" maxlength="120" value="<?= $escape($review['assigned_reviewer'] ?? '') ?>" required></label><button class="button button-outline" name="action" value="ASSIGN">Assign reviewer</button></form>
            <?php $form('/question-audit/review', (string) ($q['question_id'] ?? ''), $source, $returnUrl); ?><label>Reviewer note<textarea name="reason" maxlength="1200" required></textarea></label><button class="button button-outline" name="action" value="NOTE">Save reviewer note</button></form>
            <?php if ($source === 'CANONICAL' && !empty($record['content_fingerprint'])): ?>
                <?php $form('/question-audit/review', (string) ($q['question_id'] ?? ''), $source, $returnUrl); ?><label>Academic verification rationale<textarea name="reason" minlength="30" maxlength="1200" required></textarea></label><label>Authoritative source basis and locator<textarea name="source_basis" minlength="20" maxlength="1200" required placeholder="Name the authoritative source, applicable edition or effective date, and inspected location."></textarea></label><button class="button button-outline" name="action" value="VERIFY_ACADEMICALLY">Record human academic verification</button></form>
                <p>Requires an active board and subject scoped REVIEW authorization. This action records a human conclusion against the current fingerprint.</p>
            <?php endif; ?>
            <?php if ($source === 'CANONICAL' && !$duplicateId): ?><a class="button" href="#correction-proposal">Create correction proposal</a><?php elseif ($source === 'CANONICAL'): ?><p class="audit-callout">Correction proposals are disabled because this question ID is duplicated. Resolve the technical ID collision first so an academic change cannot target the wrong record.</p><?php endif; ?>
            <p>Review category: <?= $escape($review['review_category'] ?? 'Not assigned') ?>. These actions record review state and never change the canonical question. Approvals remain in the academic review workbench.</p>
            <?php $form('/question-audit/review', (string) ($q['question_id'] ?? ''), $source, $returnUrl); ?><label>Assign review category<select name="review_category" required><?php foreach (\App\Services\Question\QuestionAuditService::categories() as $category): ?><option value="<?= $escape($category) ?>"<?= ($review['review_category'] ?? '') === $category ? ' selected' : '' ?>><?= $escape(str_replace('_', ' ', $category)) ?></option><?php endforeach; ?></select></label><button class="button button-outline" name="action" value="SET_REVIEW_CATEGORY">Save review category</button></form>
        </section>
        <section class="card"><h2>Source references</h2>
            <?php if ($sourceIds === []): ?><p>No structured source IDs are recorded. <?= $escape($q['source_reference'] ?? '') ?></p><?php else: ?>
                <?php foreach ((array) ($detail['source_records'] ?? []) as $sourceRecord): $url = (string) ($sourceRecord['url'] ?? ''); $safeUrl = preg_match('/\Ahttps?:\/\//i', $url) === 1; ?><article class="audit-source-ref"><h3><?= $escape($sourceRecord['title'] ?? $sourceRecord['id'] ?? '') ?></h3><p><?= $escape($sourceRecord['authority'] ?? '') ?> · <?= $escape($sourceRecord['version'] ?? $sourceRecord['publication_date'] ?? '') ?></p><p>ID: <code><?= $escape($sourceRecord['id'] ?? '') ?></code></p><?php if ($safeUrl): ?><a href="<?= $escape($url) ?>" target="_blank" rel="noopener noreferrer">Open registered source</a><?php endif; ?><p>Reference presence or URL availability does not establish claim support. No external source content was verified by this audit.</p></article><?php endforeach; ?>
            <?php endif; ?>
            <?php if (is_array($raw['references'] ?? null) && $raw['references'] !== []): ?><ul><?php foreach ($raw['references'] as $reference): ?><li><?= $escape($reference) ?></li><?php endforeach; ?></ul><?php endif; ?>
            <?php if (($review['source_verifications'] ?? []) !== []): ?><h3>Recorded source checks</h3><?php foreach (array_reverse((array) $review['source_verifications']) as $sourceCheck): ?><article class="audit-source-ref"><strong><?= $escape($sourceCheck['source_title'] ?? $sourceCheck['document_id'] ?? 'Source') ?></strong><p><?= $escape($sourceCheck['section'] ?? '') ?> · <?= $escape($sourceCheck['edition_or_effective_date'] ?? '') ?> · verified <?= $escape($sourceCheck['verification_date'] ?? '') ?> by <?= $escape($sourceCheck['reviewer_id'] ?? '') ?></p><p>Outcome: <?= $escape($sourceCheck['outcome'] ?? '') ?><?= !empty($sourceCheck['source_url']) ? ' · ' . $escape($sourceCheck['source_url']) : '' ?></p><p><strong>Evidence:</strong> <?= $escape($sourceCheck['evidence'] ?? '') ?></p><p><strong>Remaining uncertainty:</strong> <?= $escape($sourceCheck['remaining_uncertainty'] ?? '') ?></p><?php if (($sourceCheck['content_fingerprint'] ?? '') !== ($record['content_fingerprint'] ?? '')): ?><p class="audit-error">This evidence belongs to an older question fingerprint and needs rechecking.</p><?php endif; ?></article><?php endforeach; ?><?php endif; ?>
        </section>
        <section class="card"><h2>Prior audits and reviewer notes</h2>
            <?php if (($record['history'] ?? []) === []): ?><p>No earlier audit version is recorded.</p><?php else: ?><ol class="audit-history-list"><?php foreach (array_reverse((array) $record['history']) as $old): ?><li><?= $escape($old['audited_at'] ?? '') ?> · rules <?= $escape($old['audit_version'] ?? '') ?> · fingerprint <code><?= $escape($old['fingerprint'] ?? '') ?></code></li><?php endforeach; ?></ol><?php endif; ?>
            <?php if (($review['notes'] ?? []) === []): ?><p>No reviewer notes yet.</p><?php else: ?><ul class="audit-history-list"><?php foreach (array_reverse((array) $review['notes']) as $note): ?><li><?= $escape($note['created_at'] ?? '') ?> · <?= $escape($note['actor'] ?? '') ?>: <?= $escape($note['note'] ?? '') ?></li><?php endforeach; ?></ul><?php endif; ?>
            <?php if (($review['history'] ?? []) !== []): ?><details><summary>Review decision history</summary><ul class="audit-history-list"><?php foreach (array_reverse((array) $review['history']) as $event): ?><li><?= $escape($event['at'] ?? '') ?> · <?= $escape($event['actor'] ?? '') ?> · <?= $escape($event['action'] ?? '') ?> · <?= $escape($event['reason'] ?? '') ?></li><?php endforeach; ?></ul></details><?php endif; ?>
        </section>
        <?php if (($detail['proposals'] ?? []) !== []): ?>
            <section class="card"><h2>Existing correction or proposal workflow</h2>
                <?php foreach ((array) $detail['proposals'] as $proposal):
                    $proposalWorkflow = (new \App\Services\Question\AcademicReviewWorkflowService())->record((string) ($proposal['id'] ?? ''));
                    $proposed = is_array($proposal['proposed_question'] ?? null) ? $proposal['proposed_question'] : [];
                    $originalProposal = is_array($proposal['original_question_snapshot'] ?? null) ? $proposal['original_question_snapshot'] : $raw;
                    $originalTaxonomy = is_array($originalProposal['taxonomy'] ?? null) ? $originalProposal['taxonomy'] : [];
                ?>
                    <article class="audit-finding-card">
                        <h3><?= $escape($proposal['id'] ?? '') ?></h3>
                        <p><?= $escape($proposalWorkflow['state'] ?? 'PENDING_REVIEW') ?> · <?= $escape($proposal['production_status'] ?? 'NONCANONICAL') ?></p>
                        <div class="audit-proposal-compare">
                            <div><strong>Before</strong><p><?= $escape($originalProposal['question'] ?? $originalProposal['stem'] ?? '') ?></p><ul><?php foreach ((array) ($originalProposal['choices'] ?? $originalProposal['options'] ?? []) as $choice): ?><li><?= $escape(is_array($choice) ? ($choice['text'] ?? $choice['label'] ?? '') : $choice) ?></li><?php endforeach; ?></ul><p>Answer: <?= $escape($originalProposal['answer'] ?? '') ?></p><p>Explanation: <?= $escape($originalProposal['explanation'] ?? '') ?></p><p>Subject/topic: <?= $escape($originalTaxonomy['subject_id'] ?? $originalProposal['subject_id'] ?? '') ?> / <?= $escape($originalTaxonomy['topic_id'] ?? $originalProposal['topic_id'] ?? '') ?></p><p>Sources: <?= $escape(implode(', ', array_map('strval', (array) ($originalProposal['source_ids'] ?? [])))) ?></p></div>
                            <div><strong>Proposed</strong><p><?= $escape($proposed['stem'] ?? '') ?></p><ul><?php foreach ((array) ($proposed['choices'] ?? []) as $choice): ?><li><?= $escape(is_array($choice) ? ($choice['text'] ?? $choice['label'] ?? '') : $choice) ?></li><?php endforeach; ?></ul><p>Answer: <?= $escape($proposed['proposed_answer'] ?? '') ?></p><p>Explanation: <?= $escape($proposed['explanation'] ?? '') ?></p><p>Subject/topic: <?= $escape($proposal['subject_id'] ?? '') ?> / <?= $escape($proposal['topic_id'] ?? '') ?></p><p>Sources: <?= $escape(implode(', ', array_map('strval', (array) ($proposal['source_ids'] ?? [])))) ?></p></div>
                        </div>
                        <p>Reviewer justification: <?= $escape($proposal['proposal_reason']['specific_claim_to_review'] ?? '') ?></p>
                        <a class="button button-outline" href="/developer/academic-review/proposal?id=<?= rawurlencode((string) ($proposal['id'] ?? '')) ?>">Open existing academic review workflow</a>
                    </article>
                <?php endforeach; ?>
            </section>
        <?php endif; ?>
    </aside>
</div>

<?php if ($source === 'CANONICAL' && !$duplicateId): ?>
<section id="correction-proposal" class="card" aria-labelledby="correction-proposal-heading"><h2 id="correction-proposal-heading">Propose a correction</h2><p>The proposal is noncanonical and enters the existing reviewer assignment, source review, decision, and separate-importer gates. The current learner question stays unchanged until all required approvals pass.</p>
    <form method="post" action="/question-audit/correction" class="audit-review-form">
        <input type="hidden" name="csrf_token" value="<?= $escape($csrf) ?>"><input type="hidden" name="question_id" value="<?= $escape($q['question_id'] ?? '') ?>"><input type="hidden" name="return" value="<?= $escape($returnUrl) ?>">
        <label>Proposed wording<textarea name="stem" maxlength="10000" required><?= $escape($q['question'] ?? '') ?></textarea></label>
        <div class="audit-proposal-compare"><div><strong>Current answer choices</strong><?php foreach ($choices as $index => $choice): ?><label>Choice <?= chr(65 + $index) ?><input value="<?= $escape($choice['text'] ?? '') ?>" readonly></label><?php endforeach; ?></div><div><strong>Proposed answer choices</strong><?php foreach ($choices as $index => $choice): ?><label>Choice <?= chr(65 + $index) ?><input name="choices[]" value="<?= $escape($choice['text'] ?? '') ?>" maxlength="2000" required></label><?php endforeach; ?><label>Additional choice<input name="choices[]" maxlength="2000" placeholder="Optional fourth or additional choice"></label></div></div>
        <label>Proposed answer<input name="answer" value="<?= $escape($q['answer'] ?? '') ?>" maxlength="2000" required></label>
        <label>Proposed explanation<textarea name="explanation" maxlength="12000" required><?= $escape($q['explanation'] ?? '') ?></textarea></label>
        <div class="audit-run-fields"><label>Subject ID<input name="subject_id" value="<?= $escape($q['subject_id'] ?? '') ?>" maxlength="180" required></label><label>Topic ID<input name="topic_id" value="<?= $escape($q['topic_id'] ?? '') ?>" maxlength="180" required></label><label>Registered source IDs<input name="source_ids[]" value="<?= $escape(implode(', ', $sourceIds)) ?>" maxlength="160" placeholder="Comma separated source IDs"></label><label>Difficulty<input name="difficulty" value="<?= $escape($q['difficulty'] ?? 'medium') ?>" maxlength="40"></label></div>
        <label>Specific justification for the correction<textarea name="reason" minlength="20" maxlength="1200" required placeholder="Describe the evidence or exact problem that supports this proposed correction."></textarea></label>
        <button class="button" type="submit">Create noncanonical correction proposal</button>
    </form>
</section>
<?php endif; ?>
