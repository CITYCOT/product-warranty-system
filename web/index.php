<?php
declare(strict_types=1);

function e(string $value): string
{
    return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

$pageInput = $_GET['page'] ?? 'dashboard';
$page = is_string($pageInput) && in_array(
    $pageInput,
    ['login', 'dashboard', 'module', 'verify', 'forbidden', 'not-found'],
    true
) ? $pageInput : 'not-found';
$supportedModules = [
    'customers', 'products', 'warranty-registration', 'warranty-lookup',
    'qr-verification', 'claims', 'repairs', 'replacements', 'reports',
    'users-and-roles', 'settings', 'my-warranties', 'submit-claim',
    'claim-tracking', 'profile',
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
?>
<!doctype html>
<html lang="en" data-theme="light">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="theme-color" content="#0b1f3a">
    <meta name="description" content="Dammaanad digital product warranty management">
    <title>Dammaanad | Product Warranty Management</title>
    <link rel="icon" href="assets/images/brand-mark.svg" type="image/svg+xml">
    <link rel="stylesheet" href="assets/css/app.css">
    <script>
        window.DAMMAANAD_CONFIG = Object.freeze({
            apiBaseUrl: <?= json_encode($apiBase, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>
        });
    </script>
    <script type="module" src="assets/js/app.js"></script>
</head>
<body data-page="<?= e($page) ?>">
<div id="toastRegion" class="toast-region" aria-live="polite" aria-relevant="additions"></div>
<div id="loadingOverlay" class="loading-overlay" hidden>
    <span class="spinner" aria-hidden="true"></span>
    <span data-i18n="common.loading">Loading your workspace…</span>
</div>

<?php if ($page === 'login'): ?>
    <?php require __DIR__ . '/partials/login.php'; ?>
<?php elseif ($page === 'dashboard' || $page === 'module'): ?>
    <div class="app-shell" id="appShell">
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
<?php else: ?>
    <main class="state-page">
        <a class="brand brand-dark" href="?page=dashboard" aria-label="Dammaanad home">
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
