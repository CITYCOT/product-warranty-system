<?php
declare(strict_types=1);

function e(string $value): string
{
    return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

// Phase 6C: the public shop is the landing page; the workspace stays at ?page=dashboard.
$storePages = ['home', 'shop', 'product', 'compare', 'wishlist', 'cart', 'checkout', 'order', 'register', 'verify-email'];
$pageInput = $_GET['page'] ?? 'home';
$page = is_string($pageInput) && in_array(
    $pageInput,
    array_merge(['login', 'forgot-password', 'reset-password', 'dashboard', 'module', 'verify', 'forbidden', 'not-found'], $storePages),
    true
) ? $pageInput : 'not-found';
$isStorePage = in_array($page, $storePages, true);
$supportedModules = [
    'customers', 'products', 'warranty-registration', 'warranty-lookup',
    'qr-verification', 'claims', 'repairs', 'replacements', 'reports',
    'users-and-roles', 'settings', 'my-warranties', 'submit-claim',
    'claim-tracking', 'profile', 'notifications', 'catalog', 'inventory',
    // Phase 6E-6I: orders, point of sale, returns, sales reports, store
    // settings, purchase-link reviews and the customer's own areas.
    'orders', 'pos', 'returns', 'sales-reports', 'store-settings', 'link-reviews',
    'my-orders', 'my-devices', 'my-addresses', 'link-purchase',
];
$moduleInput = $_GET['module'] ?? '';
$module = is_string($moduleInput) && in_array($moduleInput, $supportedModules, true)
    ? $moduleInput
    : '';
$recordIdInput = $_GET['id'] ?? '';
$recordId = is_scalar($recordIdInput) && preg_match('/^\d{1,18}$/D', (string) $recordIdInput) === 1
    ? (string) $recordIdInput
    : '';
if ($page === 'module' && $module === '') {
    $page = 'not-found';
}
$scriptDirectory = str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? '/lab3/web/index.php'));
$projectBase = dirname($scriptDirectory);
$projectBase = $projectBase === '/' || $projectBase === '.' ? '' : rtrim($projectBase, '/');
$apiBase = $projectBase . '/api/v1';
// Phase 5C: how often the notification bell refreshes its unread count, in
// seconds (default 60; 0 = only on page load, when the tab becomes visible and
// when the bell is opened). The browser test server sets 0, because headless
// Edge's virtual time would otherwise fire the timer continuously.
$pollSetting = getenv('NOTIFICATION_POLL_SECONDS');
$notificationPollSeconds = $pollSetting === false || $pollSetting === '' ? 60 : (int) $pollSetting;
$notificationPollSeconds = $notificationPollSeconds <= 0 ? 0 : min(3600, max(15, $notificationPollSeconds));
// Phase 5D: the configured public address (same setting as the API). The QR
// scanner offers it when the page was opened over plain http, where browsers
// block the camera. Only an absolute http(s) address is passed on.
$publicUrlSetting = getenv('APP_PUBLIC_URL');
$publicUrl = is_string($publicUrlSetting) && preg_match('#^https?://[^\s"\'<>]+$#i', $publicUrlSetting) === 1
    ? rtrim($publicUrlSetting, '/') : '';

// Phase 5D security headers. No automatic http -> https redirect here: that is
// the web server's job (see docs/HTTPS_SETUP.md) and avoids redirect loops
// behind proxies. HSTS is sent only when explicitly enabled and the request
// itself arrived over https.
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: strict-origin-when-cross-origin');
header('X-Frame-Options: SAMEORIGIN');
header('Permissions-Policy: camera=(self), microphone=(), geolocation=()');
$hstsSeconds = (int) (getenv('HSTS_MAX_AGE') ?: 0);
$servedOverHttps = !empty($_SERVER['HTTPS']) && strtolower((string) $_SERVER['HTTPS']) !== 'off';
if ($hstsSeconds > 0 && $servedOverHttps) {
    header('Strict-Transport-Security: max-age=' . min($hstsSeconds, 63072000));
}
?>
<!doctype html>
<html lang="so" data-theme="light">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="theme-color" content="#02182d">
    <meta name="description" content="<?= $isStorePage ? 'Dammaanad Electronics, Boosaaso: smartphones and laptops with a digital store warranty' : 'Dammaanad digital product warranty management' ?>">
<?php if ($page === 'forgot-password' || $page === 'reset-password' || $page === 'verify-email'): ?>
    <!-- Recovery pages: never send this address (or a reset link) as a Referer. -->
    <meta name="referrer" content="no-referrer">
    <meta name="robots" content="noindex">
<?php endif; ?>
    <title><?= $isStorePage ? 'Dammaanad Electronics | Taleefanno iyo laabtoobyo leh dammaanad' : 'Dammaanad | Product Warranty Management' ?></title>
    <!-- RC3 brand: SVG favicon, a PNG fallback and the home-screen icon (all local files). -->
    <link rel="icon" href="assets/images/brand-mark.svg" type="image/svg+xml">
    <link rel="icon" href="assets/images/brand-icon-32.png" sizes="32x32" type="image/png">
    <link rel="apple-touch-icon" href="assets/images/brand-icon-180.png">
    <script>
        // Apply the saved theme before the first paint, so dark mode never
        // flashes light while the modules load (same rule as initializePreferences).
        try {
            // Somali is the default language for new visitors (Phase 6C); a saved choice is kept.
            document.documentElement.lang = localStorage.getItem("dammaanad-language") === "en" ? "en" : "so";
            const savedTheme = localStorage.getItem("dammaanad-theme");
            const darkTheme = savedTheme === "dark" || (savedTheme !== "light" && window.matchMedia("(prefers-color-scheme: dark)").matches);
            document.documentElement.dataset.theme = darkTheme ? "dark" : "light";
        } catch (error) {
            // Storage unavailable: keep the light theme.
        }
    </script>
    <link rel="stylesheet" href="assets/css/app.css">
    <link rel="stylesheet" href="assets/css/store.css">
    <script>
        window.DAMMAANAD_CONFIG = Object.freeze({
            apiBaseUrl: <?= json_encode($apiBase, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>,
            notificationPollSeconds: <?= (int) $notificationPollSeconds ?>,
            publicUrl: <?= json_encode($publicUrl, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_SLASHES) ?>
        });
    </script>
    <script type="module" src="assets/js/app.js"></script>
</head>
<body data-page="<?= e($page) ?>">
<div id="toastRegion" class="toast-region" aria-live="polite" aria-relevant="additions"></div>
<!-- Phase 5E: one short, targeted announcement when a screen has finished loading
     (instead of making whole screens live regions). -->
<div id="screenAnnouncer" class="sr-only" role="status" aria-live="polite" aria-atomic="true"></div>
<div id="loadingOverlay" class="loading-overlay" hidden>
    <span class="spinner" aria-hidden="true"></span>
    <span data-i18n="common.loading">Loading your workspace…</span>
</div>

<?php if ($page === 'login'): ?>
    <?php require __DIR__ . '/partials/login.php'; ?>
<?php elseif ($page === 'forgot-password' || $page === 'reset-password'): ?>
    <?php require __DIR__ . '/partials/recovery.php'; ?>
<?php elseif ($page === 'dashboard' || $page === 'module'): ?>
    <div class="app-shell" id="appShell">
        <a class="skip-link" href="#mainContent" data-i18n="common.skipToContent">Skip to main content</a>
        <div class="sidebar-scrim" id="sidebarScrim" hidden></div>
        <?php require __DIR__ . '/partials/sidebar.php'; ?>
        <section class="workspace">
            <?php require __DIR__ . '/partials/header.php'; ?>
            <main id="mainContent" class="main-content" tabindex="-1">
                <?php if ($page === 'dashboard'): ?>
                    <?php require __DIR__ . '/partials/dashboard.php'; ?>
                <?php else: ?>
                    <?php require __DIR__ . '/partials/module.php'; ?>
                <?php endif; ?>
            </main>
        </section>
    </div>
    <nav id="mobileNav" class="mobile-bottom-nav" aria-label="Mobile navigation"></nav>
<?php elseif ($page === 'verify'): ?>
    <?php require __DIR__ . '/partials/public-verify.php'; ?>
<?php elseif ($isStorePage): ?>
    <?php require __DIR__ . '/partials/store.php'; ?>
<?php else: ?>
    <main class="state-page">
        <a class="brand brand-dark" href="?page=home" aria-label="Dammaanad home">
            <img src="assets/images/brand-mark.svg" alt="" width="42" height="42">
            <span>Dammaanad</span>
        </a>
        <section class="surface-card state-card">
            <span class="state-icon" aria-hidden="true">
                <svg class="icon icon-large"><use href="assets/icons.svg#shield"></use></svg>
            </span>
            <h1 id="stateTitle" data-i18n="<?= $page === 'forbidden' ? 'auth.forbiddenTitle' : 'common.notFoundTitle' ?>">
                <?= $page === 'forbidden' ? 'Access restricted' : 'Page not found' ?>
            </h1>
            <p id="stateMessage" class="muted" data-i18n="<?= $page === 'forbidden' ? 'auth.forbiddenDescription' : 'common.notFoundDescription' ?>">
                <?= $page === 'forbidden' ? 'Your account does not have permission to open this area.' : 'The page you requested could not be found.' ?>
            </p>
            <?php if ($page !== 'forbidden'): ?>
                <a class="button button-primary" href="?page=dashboard" data-i18n="common.backToDashboard">Back to dashboard</a>
            <?php endif; ?>
            <button class="button button-primary" id="stateLogoutButton" type="button" data-i18n="auth.signOut" hidden>Sign out</button>
        </section>
    </main>
<?php endif; ?>
</body>
</html>
