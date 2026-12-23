<main class="login-layout">
    <section class="login-showcase" aria-label="Dammaanad">
        <div class="showcase-top">
            <a class="brand brand-light" href="?page=login" aria-label="Dammaanad">
                <img src="assets/images/brand-mark.svg" alt="" width="44" height="44">
                <span>Dammaanad</span>
            </a>
            <div class="login-preferences">
                <button class="icon-button theme-toggle" type="button" aria-label="Switch to dark mode" title="Switch theme">
                    <svg class="icon"><use href="assets/icons.svg#moon"></use></svg>
                </button>
                <button class="language-toggle" type="button" aria-label="Switch language" title="Switch language">SO</button>
            </div>
        </div>
        <div class="showcase-copy">
            <p class="eyebrow eyebrow-mint" data-i18n="login.eyebrow">WARRANTY, MADE SIMPLE</p>
            <h1 data-i18n-html="login.heroTitle">Every product.<br>Protected with care.</h1>
            <p data-i18n="login.heroDescription">One trusted place to register, verify and manage product warranties.</p>
        </div>
        <div class="showcase-art">
            <img src="assets/images/login-hero.jpg" alt="" fetchpriority="high">
            <div class="showcase-trust">
                <span class="trust-icon" aria-hidden="true">
                    <svg class="icon"><use href="assets/icons.svg#shield-check"></use></svg>
                </span>
                <span>
                    <strong data-i18n="login.trustedTitle">Protection you can trust</strong>
                    <small data-i18n="login.trustedDescription">Digital records. Clear coverage.</small>
                </span>
            </div>
        </div>
        <p class="showcase-footer" data-i18n="login.footer">Built for confidence, designed for care.</p>
    </section>

    <section class="login-panel">
        <div class="login-panel-tools">
            <button class="icon-button theme-toggle" type="button" aria-label="Switch to dark mode" title="Switch theme">
                <svg class="icon"><use href="assets/icons.svg#moon"></use></svg>
            </button>
            <button class="language-toggle" type="button" aria-label="Switch language" title="Switch language">SO</button>
        </div>
        <div class="login-card">
            <div class="login-heading">
                <span class="login-mark" aria-hidden="true">
                    <svg class="icon icon-large"><use href="assets/icons.svg#shield-check"></use></svg>
                </span>
                <p class="eyebrow" data-i18n="login.welcome">WELCOME BACK</p>
                <h2 data-i18n="login.title">Sign in to your account</h2>
                <p class="muted" data-i18n="login.subtitle">Enter your details to continue to your workspace.</p>
            </div>

            <form id="loginForm" class="form-stack" novalidate>
                <div class="form-field">
                    <label for="email" data-i18n="login.email">Email address</label>
                    <div class="input-with-icon">
                        <svg class="icon" aria-hidden="true"><use href="assets/icons.svg#mail"></use></svg>
                        <input id="email" name="email" type="email" autocomplete="username" inputmode="email"
                               maxlength="254" required aria-describedby="emailError"
                               data-i18n-placeholder="login.emailPlaceholder" placeholder="you@company.com">
                    </div>
                    <p class="field-error" id="emailError" aria-live="polite"></p>
                </div>

                <div class="form-field">
                    <div class="label-row">
                        <label for="password" data-i18n="login.password">Password</label>
                    </div>
                    <div class="input-with-icon">
                        <svg class="icon" aria-hidden="true"><use href="assets/icons.svg#lock"></use></svg>
                        <input id="password" name="password" type="password" autocomplete="current-password"
                               maxlength="1024" required aria-describedby="passwordError"
                               data-i18n-placeholder="login.passwordPlaceholder" placeholder="Enter your password">
                        <button class="password-toggle" id="passwordToggle" type="button" aria-label="Show password" aria-pressed="false">
                            <svg class="icon" aria-hidden="true"><use href="assets/icons.svg#eye"></use></svg>
                        </button>
                    </div>
                    <p class="field-error" id="passwordError" aria-live="polite"></p>
                </div>

                <p id="loginError" class="form-message form-message-error" role="alert" hidden></p>
                <button class="button button-primary button-wide login-submit" id="loginSubmit" type="submit">
                    <span data-i18n="login.submit">Sign in</span>
                    <svg class="icon" aria-hidden="true"><use href="assets/icons.svg#arrow-right"></use></svg>
                </button>
            </form>

            <p class="login-security">
                <svg class="icon" aria-hidden="true"><use href="assets/icons.svg#lock"></use></svg>
                <span data-i18n="login.security">Your account is protected by secure session authentication.</span>
            </p>
            <p class="login-help" data-i18n="login.noRecovery">Need help? Contact your system administrator.</p>
            <a class="public-verify-link" href="?page=verify">
                <svg class="icon" aria-hidden="true"><use href="assets/icons.svg#qr"></use></svg>
                <span data-i18n="qr.publicLink">Verify a warranty QR</span>
            </a>
        </div>
        <footer class="login-panel-footer">
            <span>© <span id="currentYear"></span> Dammaanad</span>
            <span data-i18n="login.version">Warranty management system</span>
        </footer>
    </section>
</main>
