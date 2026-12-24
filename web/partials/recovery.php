<?php
// Self-service password recovery (Phase 5C): request a link (forgot-password)
// and choose a new password from that link (reset-password). Both pages use
// the sign-in layout; assets/js/recovery.js handles the forms and states.
$isReset = $page === 'reset-password';
?>
<main class="login-layout recovery-layout">
    <?php require __DIR__ . '/login-showcase.php'; ?>

    <section class="login-panel">
        <div class="login-panel-tools">
            <button class="icon-button theme-toggle" type="button" aria-label="Switch to dark mode" title="Switch theme">
                <svg class="icon"><use href="assets/icons.svg#moon"></use></svg>
            </button>
            <button class="language-toggle" type="button" aria-label="Switch language" title="Switch language">SO</button>
        </div>
        <div class="login-card recovery-card">
            <?php if (!$isReset): ?>
                <div id="recoveryRequestView">
                    <div class="login-heading">
                        <span class="recovery-mark" aria-hidden="true">
                            <svg class="icon icon-large"><use href="assets/icons.svg#key"></use></svg>
                        </span>
                        <p class="eyebrow" data-i18n="recovery.eyebrow">ACCOUNT RECOVERY</p>
                        <h2 class="recovery-title" data-i18n="recovery.title">Reset your password</h2>
                        <p class="muted" data-i18n="recovery.subtitle">Enter the email address you use to sign in. If it belongs to an account, we will email you a link to choose a new password.</p>
                    </div>
                    <form id="recoveryForm" class="form-stack" method="post" novalidate>
                        <div class="form-field">
                            <label for="recoveryEmail" data-i18n="login.email">Email address</label>
                            <div class="input-with-icon">
                                <svg class="icon" aria-hidden="true"><use href="assets/icons.svg#mail"></use></svg>
                                <input id="recoveryEmail" name="email" type="email" autocomplete="username" inputmode="email"
                                       maxlength="254" required aria-describedby="recoveryEmailError"
                                       data-i18n-placeholder="login.emailPlaceholder" placeholder="you@company.com">
                            </div>
                            <p class="field-error" id="recoveryEmailError" aria-live="polite"></p>
                        </div>
                        <p id="recoveryError" class="form-message form-message-error" role="alert" hidden></p>
                        <button class="button button-primary button-wide login-submit" id="recoverySubmit" type="submit">
                            <span data-i18n="recovery.submit">Send reset link</span>
                        </button>
                    </form>
                    <p class="login-help" data-i18n="recovery.privacy">For your security we never say whether an email address has an account.</p>
                </div>
                <div id="recoverySentView" class="recovery-state" hidden tabindex="-1" aria-labelledby="recoverySentTitle">
                    <span class="recovery-state-icon is-success" aria-hidden="true">
                        <svg class="icon icon-large"><use href="assets/icons.svg#mail"></use></svg>
                    </span>
                    <h2 class="recovery-title" id="recoverySentTitle" data-i18n="recovery.sentTitle">Check your email</h2>
                    <p class="recovery-state-body" id="recoverySentBody"></p>
                    <p class="muted recovery-state-hint" data-i18n="recovery.sentHint">No email after a few minutes? Check your spam or junk folder, or contact your system administrator.</p>
                    <button class="button button-secondary button-wide" id="recoveryAgain" type="button" data-i18n="recovery.tryAgain">Use a different email address</button>
                </div>
            <?php else: ?>
                <div id="resetRoot" class="recovery-reset" aria-live="polite">
                    <div class="recovery-state" id="resetChecking" role="status">
                        <span class="spinner spinner-dark" aria-hidden="true"></span>
                        <p class="muted" data-i18n="reset.checking">Checking your reset link…</p>
                    </div>
                </div>
                <noscript><p class="form-message form-message-error">JavaScript is required to reset your password.</p></noscript>
            <?php endif; ?>
            <a class="recovery-back" href="?page=login">
                <svg class="icon" aria-hidden="true"><use href="assets/icons.svg#chevron-left"></use></svg>
                <span data-i18n="recovery.back">Back to sign in</span>
            </a>
        </div>
        <footer class="login-panel-footer">
            <span>© <span id="currentYear"></span> Dammaanad</span>
            <span data-i18n="login.version">Warranty management system</span>
        </footer>
    </section>
</main>
