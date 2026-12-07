<?php $providers = is_array($providers ?? null) ? $providers : []; ?>
<?php if (isset($providers['google']) || isset($providers['facebook'])): ?>
    <div class="social-auth-options" role="group" aria-label="Social sign-in options">
        <?php if (isset($providers['google'])): ?>
            <a class="social-auth-button social-auth-google" href="/account/social/google/start" aria-label="Continue with Google">
                <svg aria-hidden="true" viewBox="0 0 48 48" focusable="false"><path fill="#4285F4" d="M43.6 24.5c0-1.4-.1-2.8-.4-4.1H24v7.8h11a9.4 9.4 0 0 1-4.1 6.2v5.1h6.7c3.9-3.6 6-8.8 6-15z"/><path fill="#34A853" d="M24 44c5.5 0 10.1-1.8 13.5-4.9l-6.7-5.1c-1.8 1.2-4 1.9-6.8 1.9-5.2 0-9.6-3.5-11.2-8.2H5.9v5.2A20 20 0 0 0 24 44z"/><path fill="#FBBC05" d="M12.8 27.7a12 12 0 0 1 0-7.4v-5.2H5.9a20 20 0 0 0 0 17.8l6.9-5.2z"/><path fill="#EA4335" d="M24 12.1c3 0 5.7 1 7.8 3.1l5.9-5.9A19.7 19.7 0 0 0 24 4 20 20 0 0 0 5.9 15.1l6.9 5.2c1.6-4.7 6-8.2 11.2-8.2z"/></svg>
                <span>Continue with Google</span>
            </a>
        <?php endif; ?>
        <?php if (isset($providers['facebook'])): ?>
            <a class="social-auth-button social-auth-facebook" href="/account/social/facebook/start" aria-label="Continue with Facebook">
                <svg aria-hidden="true" viewBox="0 0 24 24" focusable="false"><path fill="currentColor" d="M13.4 21v-8.2h2.8l.4-3.2h-3.2V7.5c0-.9.3-1.5 1.6-1.5h1.7V3.1c-.3 0-1.4-.1-2.6-.1-2.6 0-4.4 1.6-4.4 4.5v2.1H6.8v3.2h2.9V21h3.7z"/></svg>
                <span>Continue with Facebook</span>
            </a>
        <?php endif; ?>
    </div>
    <p class="social-auth-note">New provider identities create a separate BoardPrep account. Email addresses are never used to merge accounts.</p>
    <p class="social-auth-divider"><span>or use your username and password</span></p>
<?php endif; ?>
