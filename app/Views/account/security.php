<?php
$providers = is_array($providers ?? null) ? $providers : [];
$identities = array_values(array_filter((array) ($account['social_identities'] ?? []), 'is_array'));
$connected = [];
foreach ($identities as $identity) $connected[(string) ($identity['provider'] ?? '')] = $identity;
$providerNames = ['google' => 'Google', 'facebook' => 'Facebook'];
?>
<section class="account-page" aria-labelledby="account-security-title">
    <p class="eyebrow">Account security</p>
    <h1 id="account-security-title">Sign-in methods and recovery</h1>
    <?php if (is_string($message ?? null) && $message !== ''): ?>
        <p class="alert <?= ($error ?? false) ? 'alert-danger' : 'alert-success' ?>" role="status"><?= htmlspecialchars($message, ENT_QUOTES, 'UTF-8') ?></p>
    <?php endif; ?>
    <?php if (is_array($flash ?? null)): ?>
        <p class="alert <?= ($flash['type'] ?? '') === 'error' ? 'alert-danger' : 'alert-success' ?>" role="status"><?= htmlspecialchars((string) ($flash['message'] ?? ''), ENT_QUOTES, 'UTF-8') ?></p>
    <?php endif; ?>

    <section class="card" aria-labelledby="connected-methods-title">
        <h2 id="connected-methods-title">Connected sign-in methods</h2>
        <p>Provider identifiers stay private and provider access tokens are not retained. Linking requires this signed-in account; a matching email never links or merges accounts.</p>
        <?php if ($identities === []): ?>
            <p>No social provider is connected.</p>
        <?php else: ?>
            <ul>
                <?php foreach ($identities as $identity): ?>
                    <?php $provider = (string) ($identity['provider'] ?? ''); ?>
                    <?php if (!isset($providerNames[$provider])) continue; ?>
                    <li><?= htmlspecialchars($providerNames[$provider], ENT_QUOTES, 'UTF-8') ?> connected<?= trim((string) ($identity['linked_at'] ?? '')) !== '' ? ' on ' . htmlspecialchars((string) $identity['linked_at'], ENT_QUOTES, 'UTF-8') : '' ?>.</li>
                <?php endforeach; ?>
            </ul>
        <?php endif; ?>
        <div class="social-auth-options" aria-label="Manage social sign-in methods">
            <?php foreach ($providerNames as $provider => $label): ?>
                <?php if (isset($connected[$provider])): ?>
                    <?php if (!empty($account['has_password']) || count($identities) > 1): ?>
                        <?php if (!empty($account['has_password'])): ?>
                            <form method="post" action="/account/social/unlink">
                                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars((string) ($csrfToken ?? ''), ENT_QUOTES, 'UTF-8') ?>">
                                <input type="hidden" name="provider" value="<?= htmlspecialchars($provider, ENT_QUOTES, 'UTF-8') ?>">
                                <div class="form-field"><label for="unlink-confirm-<?= htmlspecialchars($provider, ENT_QUOTES, 'UTF-8') ?>">Type <?= htmlspecialchars($provider, ENT_QUOTES, 'UTF-8') ?> to disconnect it</label><input id="unlink-confirm-<?= htmlspecialchars($provider, ENT_QUOTES, 'UTF-8') ?>" name="confirm_provider" autocomplete="off" required></div>
                                <div class="form-field"><label for="unlink-password-<?= htmlspecialchars($provider, ENT_QUOTES, 'UTF-8') ?>">Confirm your password</label><input id="unlink-password-<?= htmlspecialchars($provider, ENT_QUOTES, 'UTF-8') ?>" name="current_password" type="password" autocomplete="current-password" required></div>
                                <button type="submit" class="button button-outline">Disconnect <?= htmlspecialchars($label, ENT_QUOTES, 'UTF-8') ?></button>
                            </form>
                        <?php elseif (isset($providers[$provider])): ?>
                            <form method="post" action="/account/social/<?= htmlspecialchars($provider, ENT_QUOTES, 'UTF-8') ?>/confirm-unlink">
                                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars((string) ($csrfToken ?? ''), ENT_QUOTES, 'UTF-8') ?>">
                                <button type="submit" class="button button-outline">Reconfirm with <?= htmlspecialchars($label, ENT_QUOTES, 'UTF-8') ?> before disconnecting</button>
                            </form>
                            <form method="post" action="/account/social/unlink">
                                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars((string) ($csrfToken ?? ''), ENT_QUOTES, 'UTF-8') ?>">
                                <input type="hidden" name="provider" value="<?= htmlspecialchars($provider, ENT_QUOTES, 'UTF-8') ?>">
                                <div class="form-field"><label for="unlink-confirm-<?= htmlspecialchars($provider, ENT_QUOTES, 'UTF-8') ?>">Type <?= htmlspecialchars($provider, ENT_QUOTES, 'UTF-8') ?> to disconnect it</label><input id="unlink-confirm-<?= htmlspecialchars($provider, ENT_QUOTES, 'UTF-8') ?>" name="confirm_provider" autocomplete="off" required></div>
                                <button type="submit" class="button button-outline">Confirm disconnect <?= htmlspecialchars($label, ENT_QUOTES, 'UTF-8') ?></button>
                            </form>
                        <?php else: ?>
                            <p><?= htmlspecialchars($label, ENT_QUOTES, 'UTF-8') ?> sign-in is currently unavailable. Contact the account owner for recovery before changing this method.</p>
                        <?php endif; ?>
                    <?php else: ?>
                        <p>Keep at least one usable sign-in method. Add a password or a second provider before disconnecting <?= htmlspecialchars($label, ENT_QUOTES, 'UTF-8') ?>.</p>
                    <?php endif; ?>
                <?php elseif (isset($providers[$provider])): ?>
                    <form method="post" action="/account/social/<?= htmlspecialchars($provider, ENT_QUOTES, 'UTF-8') ?>/link">
                        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars((string) ($csrfToken ?? ''), ENT_QUOTES, 'UTF-8') ?>">
                        <button type="submit" class="button button-outline">Connect <?= htmlspecialchars($label, ENT_QUOTES, 'UTF-8') ?></button>
                    </form>
                <?php endif; ?>
            <?php endforeach; ?>
        </div>
    </section>

    <?php if (!empty($account['has_password'])): ?>
        <section class="card">
            <h2>Change password</h2>
            <p>Changing your password signs out other active sessions.</p>
            <form method="post" action="/account/password">
                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars((string) ($csrfToken ?? ''), ENT_QUOTES, 'UTF-8') ?>">
                <div class="form-field"><label for="current-password">Current password</label><input id="current-password" name="current_password" type="password" autocomplete="current-password" required></div>
                <div class="form-field"><label for="new-password">New password</label><input id="new-password" name="new_password" type="password" minlength="12" maxlength="128" autocomplete="new-password" required></div>
                <div class="form-field"><label for="new-password-confirmation">Confirm new password</label><input id="new-password-confirmation" name="new_password_confirmation" type="password" minlength="12" maxlength="128" autocomplete="new-password" required></div>
                <button type="submit">Change password</button>
            </form>
        </section>
        <section class="card">
            <h2>Recovery codes</h2>
            <p>Save recovery codes somewhere private. Each code can be used once to set a new password if you lose access.</p>
            <form method="post" action="/account/recovery-codes">
                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars((string) ($csrfToken ?? ''), ENT_QUOTES, 'UTF-8') ?>">
                <div class="form-field"><label for="recovery-current-password">Current password</label><input id="recovery-current-password" name="current_password" type="password" autocomplete="current-password" required></div>
                <button type="submit" class="button button-outline">Replace recovery codes</button>
            </form>
        </section>
    <?php else: ?>
        <section class="card">
            <h2>Recover access</h2>
            <p>BoardPrep does not retain access tokens for social providers. Save your one time recovery codes; each can set a password if your provider account is unavailable. You may also add a password now or connect a second provider.</p>
            <p>Recovery codes remaining: <?= (int) ($account['recovery_code_count'] ?? 0) ?>.</p>
            <?php if ($canEnrollPassword ?? false): ?>
                <form method="post" action="/account/password/enroll">
                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars((string) ($csrfToken ?? ''), ENT_QUOTES, 'UTF-8') ?>">
                    <div class="form-field"><label for="enroll-password">New password</label><input id="enroll-password" name="new_password" type="password" minlength="12" maxlength="128" autocomplete="new-password" required></div>
                    <div class="form-field"><label for="enroll-password-confirmation">Confirm new password</label><input id="enroll-password-confirmation" name="new_password_confirmation" type="password" minlength="12" maxlength="128" autocomplete="new-password" required></div>
                    <button type="submit">Add password</button>
                </form>
            <?php else: ?>
                <?php foreach ($identities as $identity): ?>
                    <?php $provider = (string) ($identity['provider'] ?? ''); ?>
                    <?php if (in_array($provider, ['google', 'facebook'], true) && isset($providers[$provider])): ?>
                        <form method="post" action="/account/social/<?= htmlspecialchars($provider, ENT_QUOTES, 'UTF-8') ?>/enroll-password">
                            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars((string) ($csrfToken ?? ''), ENT_QUOTES, 'UTF-8') ?>">
                            <button type="submit" class="button button-outline">Reconfirm with <?= htmlspecialchars($providerNames[$provider], ENT_QUOTES, 'UTF-8') ?> to add a password</button>
                        </form>
                    <?php endif; ?>
                <?php endforeach; ?>
            <?php endif; ?>
        </section>
        <section class="card">
            <h2>Replace recovery codes</h2>
            <p>Reconfirm with a connected provider before replacing the current one time codes.</p>
            <?php if ($canRotateRecoveryCodes ?? false): ?>
                <form method="post" action="/account/recovery-codes">
                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars((string) ($csrfToken ?? ''), ENT_QUOTES, 'UTF-8') ?>">
                    <div class="form-field"><label for="confirm-recovery-rotation">Type ROTATE to replace the codes</label><input id="confirm-recovery-rotation" name="confirm_recovery" autocomplete="off" required></div>
                    <button type="submit" class="button button-outline">Replace recovery codes</button>
                </form>
            <?php else: ?>
                <?php foreach ($identities as $identity): ?>
                    <?php $provider = (string) ($identity['provider'] ?? ''); ?>
                    <?php if (in_array($provider, ['google', 'facebook'], true) && isset($providers[$provider])): ?>
                        <form method="post" action="/account/social/<?= htmlspecialchars($provider, ENT_QUOTES, 'UTF-8') ?>/confirm-recovery">
                            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars((string) ($csrfToken ?? ''), ENT_QUOTES, 'UTF-8') ?>">
                            <button type="submit" class="button button-outline">Reconfirm with <?= htmlspecialchars($providerNames[$provider], ENT_QUOTES, 'UTF-8') ?></button>
                        </form>
                    <?php endif; ?>
                <?php endforeach; ?>
            <?php endif; ?>
        </section>
    <?php endif; ?>
    <p><a href="/account/profile">Return to account profile</a></p>
</section>
