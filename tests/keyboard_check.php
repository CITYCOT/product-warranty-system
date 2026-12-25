<?php
declare(strict_types=1);

// Command-line only: never runs through a web server.
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

/*
 * Keyboard and screen-reader structure checks (Lab 06 Phase 5B) in real
 * headless Microsoft Edge.
 *
 * Usage:  C:\xampp\php\php.exe tests\keyboard_check.php
 *
 * Keys are pressed through the browser's own input pipeline (DevTools
 * Input.dispatchKeyEvent), not as synthetic DOM events, so focus movement,
 * :focus-visible, form submission, <dialog> and Escape behave as they do for a
 * keyboard user. Uses the DISPOSABLE test database only; tables are dropped at
 * the end. What this cannot replace: listening with a real screen reader
 * (NVDA, JAWS, Narrator, VoiceOver), which remains a manual check.
 */

require __DIR__ . '/support.php';
require __DIR__ . '/cdp.php';

$edgePath = getenv('EDGE_PATH') ?: 'C:\\Program Files (x86)\\Microsoft\\Edge\\Application\\msedge.exe';
if (!is_file($edgePath)) {
    fwrite(STDERR, "Microsoft Edge was not found; set EDGE_PATH.\n");
    exit(2);
}
$passed = 0;
$failed = 0;
function keyCheck(string $name, bool $ok, string $detail = ''): void
{
    global $passed, $failed;
    $ok ? $passed++ : $failed++;
    echo ($ok ? '  PASS  ' : '  FAIL  ') . $name . ($detail !== '' ? "  [{$detail}]" : '') . "\n";
}

$pdo = pdoTest($db);
dropSchemaTables($pdo);
runSqlScript((string) file_get_contents($root . '/database/database.sql'), $db, $mysqlCli);
runSqlScript((string) file_get_contents($root . '/database/seed.sql'), $db, $mysqlCli);
$roles = array_column($pdo->query('SELECT id, name FROM roles')->fetchAll(), 'id', 'name');
$accounts = [];
foreach (['staff', 'manager'] as $key) {
    $password = newPassword();
    $email = 'keys.' . $key . '.' . bin2hex(random_bytes(3)) . '@example.test';
    $pdo->prepare('INSERT INTO users (role_id, full_name, email, password_hash) VALUES (:role, :name, :email, :hash)')
        ->execute(['role' => $roles[$key], 'name' => 'Keyboard ' . ucfirst($key), 'email' => $email, 'hash' => password_hash($password, PASSWORD_DEFAULT)]);
    $accounts[$key] = ['email' => $email, 'password' => $password];
    $accounts[$key]['id'] = (int) $pdo->lastInsertId();
}
// Phase 5C: two unread staff notices for the notification bell checks.
$notice = $pdo->prepare("INSERT INTO notifications (user_id, audience_role, category, type, event_key, entity_type, entity_id, params, created_at)
    VALUES (:user, 'staff', 'claim', 'claim.submitted', :event, 'claim', :claim, :params, UTC_TIMESTAMP() - INTERVAL :age MINUTE)");
foreach ([[1, 30], [2, 5]] as [$claimId, $age]) {
    $notice->execute(['user' => $accounts['staff']['id'], 'event' => 'keyboard:claim:' . $claimId, 'claim' => $claimId, 'age' => $age,
        'params' => json_encode(['claimId' => $claimId, 'warrantyId' => $claimId, 'product' => 'Keyboard Test Phone ' . $claimId])]);
}
$port = (int) (getenv('TEST_API_PORT') ?: random_int(19000, 19999));
$base = 'http://127.0.0.1:' . $port . '/lab3';
$web = $base . '/web/';
// Phase 5C: any email goes to a private capture folder in the temp directory, removed afterwards.
$mailDir = testMailDirectory();
[$server, $serverLog] = startServer($php, $root, $db, $port, ['E2E_WEB' => '1', 'MAIL_TRANSPORT' => 'capture', 'MAIL_CAPTURE_DIR' => $mailDir]);
$edge = null;
register_shutdown_function(static function () use (&$server, &$edge, $pdo, $serverLog, $mailDir): void {
    removeTestMailDirectory($mailDir);
    $edge?->close();
    if ($server !== null) {
        stopServer($server);
        $server = null;
    }
    @unlink($serverLog);
    dropSchemaTables($pdo);
});

/** The dashboard or module page has finished loading (no spinner or loading rows left). */
const PAGE_READY = '(document.getElementById("moduleView") ? Boolean(document.querySelector("#moduleView .module-card")) && !document.querySelector("#moduleView .module-loading, #moduleView .table-loading") : document.querySelectorAll(".metric-card:not(.metric-skeleton)").length > 0)';

/** Description of the focused element and whether a focus indicator is drawn. */
const FOCUS_STATE = '(() => { const el = document.activeElement; if (!el || el === document.body) return { tag: "BODY" };
    const s = getComputedStyle(el); const r = el.getBoundingClientRect();
    const outline = s.outlineStyle !== "none" && parseFloat(s.outlineWidth) > 0;
    const shadow = s.boxShadow && s.boxShadow !== "none";
    return { tag: el.tagName, id: el.id, cls: String(el.className).slice(0, 40), text: (el.getAttribute("aria-label") || el.textContent || "").trim().slice(0, 30),
        ring: outline || shadow, visible: r.width > 0 && r.height > 0, inDialog: Boolean(el.closest("dialog[open]")), inSidebar: Boolean(el.closest(".sidebar")) }; })()';

$edge = new EdgeSession($edgePath, 1366, 900);
try {
    // ------------------------------------------------ keyboard-only sign-in
    echo "== Sign-in with the keyboard only\n";
    $edge->navigate($web . '?page=login');
    $edge->waitFor('document.querySelector("#loginForm")?.dataset.ready === "true"', 20);
    // Phase 6C: Somali is the default for a new visitor; these checks read the
    // English wording, so English is chosen first (as a visitor would).
    $edge->evaluate('localStorage.setItem("dammaanad-language", "en"); true');
    $edge->navigate($web . '?page=login');
    $edge->waitFor('document.querySelector("#loginForm")?.dataset.ready === "true"', 20);
    usleep(1200000);
    $reached = false;
    for ($i = 0; $i < 10 && !$reached; $i++) {
        $edge->press('Tab');
        $reached = $edge->evaluate('document.activeElement?.id === "email"') === true;
    }
    keyCheck('Tab reaches the email field', $reached);
    $state = $edge->evaluate(FOCUS_STATE);
    keyCheck('The focused email field shows a focus indicator', ($state['ring'] ?? false) === true, json_encode($state));
    $edge->send('Input.insertText', ['text' => $accounts['staff']['email']]);
    $edge->press('Tab');
    keyCheck('Tab moves on to the password field', $edge->evaluate('document.activeElement?.id === "password"') === true);
    // Phase 5C: the recovery link comes after the password field and before "Sign in".
    $order = (string) $edge->evaluate('[...document.querySelectorAll("#loginForm a[href], #loginForm input, #loginForm button")].filter((el) => el.tabIndex >= 0).map((el) => el.id || el.className).join(" > ")');
    keyCheck('Login keyboard order: email, password, show password, "Forgot password?", Sign in', $order === 'email > password > passwordToggle > forgot-link > loginSubmit', $order);
    $edge->send('Input.insertText', ['text' => $accounts['staff']['password']]);
    $edge->press('Enter');
    keyCheck('Enter signs in and opens the dashboard', (bool) $edge->waitFor('location.href.includes("page=dashboard") && document.querySelectorAll(".metric-card:not(.metric-skeleton)").length > 0', 25));
    usleep(800000);

    // --------------------------------------------------------- skip link
    echo "== Skip link and focus indicators (staff dashboard)\n";
    $edge->evaluate('document.activeElement?.blur(); window.scrollTo(0, 0); true');
    $edge->press('Tab');
    usleep(400000); // the link slides in (CSS transition)
    $skip = $edge->evaluate('(() => { const el = document.activeElement; const r = el.getBoundingClientRect(); return { skip: el.classList.contains("skip-link"), text: el.textContent.trim(), onScreen: r.top >= 0 && r.bottom <= innerHeight && r.width > 0 }; })()');
    keyCheck('The first Tab lands on a visible "Skip to main content" link', ($skip['skip'] ?? false) && ($skip['onScreen'] ?? false) && ($skip['text'] ?? '') === 'Skip to main content', json_encode($skip));
    $edge->press('Enter');
    usleep(300000);
    keyCheck('Enter on the skip link moves focus to the main content', $edge->evaluate('document.activeElement?.id === "mainContent"') === true, (string) $edge->evaluate('document.activeElement?.id || document.activeElement?.tagName'));
    $edge->evaluate('document.activeElement?.blur(); window.scrollTo(0, 0); true');
    $seen = [];
    $noRing = [];
    $hidden = [];
    for ($i = 0; $i < 60; $i++) {
        $edge->press('Tab');
        $state = $edge->evaluate(FOCUS_STATE);
        if (($state['tag'] ?? 'BODY') === 'BODY') {
            continue;
        }
        $label = $state['tag'] . '#' . $state['id'] . '.' . $state['cls'] . ' "' . $state['text'] . '"';
        $seen[$label] = true;
        if (!$state['ring']) {
            $noRing[$label] = true;
        }
        if (!$state['visible']) {
            $hidden[$label] = true;
        }
    }
    keyCheck('Tab moves through the dashboard (sidebar, header, content)', count($seen) >= 15, count($seen) . ' distinct stops');
    keyCheck('Every keyboard stop shows a focus indicator', $noRing === [], implode(' | ', array_slice(array_keys($noRing), 0, 6)));
    keyCheck('Focus never lands on an invisible element', $hidden === [], implode(' | ', array_slice(array_keys($hidden), 0, 6)));

    // ------------------------------------------------ confirmation dialog
    echo "== Confirmation dialog with the keyboard (CLM-000001)\n";
    $edge->navigate($web . '?page=module&module=claims&id=1');
    $edge->waitFor('[...document.querySelectorAll("button")].some((b) => b.textContent.trim() === "Approve claim")', 25);
    usleep(600000);
    $edge->evaluate('[...document.querySelectorAll("button")].find((b) => b.textContent.trim() === "Approve claim").focus(); true');
    $edge->press('Enter');
    keyCheck('Enter on "Approve claim" opens the confirmation dialog', (bool) $edge->waitFor('Boolean(document.querySelector("dialog.confirm-dialog[open]"))', 5));
    $dialog = $edge->evaluate('(() => { const d = document.querySelector("dialog[open]"); return { modal: d?.matches(":modal"), labelled: Boolean(d && document.getElementById(d.getAttribute("aria-labelledby"))?.textContent.trim()), described: Boolean(d && document.getElementById(d.getAttribute("aria-describedby"))?.textContent.trim()), focusInside: d?.contains(document.activeElement), cancelFocused: document.activeElement?.textContent.trim() }; })()');
    keyCheck('The dialog is modal, named and described', ($dialog['modal'] ?? false) && ($dialog['labelled'] ?? false) && ($dialog['described'] ?? false), json_encode($dialog));
    keyCheck('Focus starts on the safe choice (Cancel) inside the dialog', ($dialog['focusInside'] ?? false) && ($dialog['cancelFocused'] ?? '') === 'Cancel', (string) ($dialog['cancelFocused'] ?? ''));
    $escaped = [];
    for ($i = 0; $i < 6; $i++) {
        $edge->press('Tab');
        $state = $edge->evaluate(FOCUS_STATE);
        if (($state['tag'] ?? 'BODY') !== 'BODY' && !($state['inDialog'] ?? false)) {
            $escaped[] = $state['tag'] . ' ' . $state['text'];
        }
    }
    keyCheck('Tab stays inside the open dialog', $escaped === [], implode(' | ', $escaped));
    $edge->press('Escape');
    usleep(300000);
    $after = $edge->evaluate('({ open: Boolean(document.querySelector("dialog[open]")), back: document.activeElement?.textContent.trim() })');
    keyCheck('Escape closes the dialog and focus returns to "Approve claim"', ($after['open'] ?? true) === false && ($after['back'] ?? '') === 'Approve claim', json_encode($after));
    keyCheck('Escape changed nothing (claim still submitted)', $pdo->query('SELECT status FROM claims WHERE id = 1')->fetchColumn() === 'submitted');

    // ----------------------------------------------------- form validation
    echo "== Form validation messages\n";
    $edge->navigate($web . '?page=module&module=customers&new=1');
    $edge->waitFor('document.querySelector("#customerCreateForm button[type=submit]")', 25);
    usleep(500000);
    $edge->evaluate('document.querySelector("#customerCreateForm button[type=submit]").focus(); true');
    $edge->press('Enter');
    usleep(400000);
    keyCheck('Submitting an empty required field moves focus to it', $edge->evaluate('document.activeElement?.name === "fullName" && !document.activeElement.validity.valid') === true, (string) $edge->evaluate('document.activeElement?.name ?? document.activeElement?.tagName'));
    $labelled = $edge->evaluate('[...document.querySelectorAll("#customerCreateForm input, #customerCreateForm select, #customerCreateForm textarea")].every((c) => c.labels?.length || c.getAttribute("aria-label") || c.getAttribute("aria-labelledby"))');
    keyCheck('Every field of the form has a label', $labelled === true);
    // The browser accepts "name@example" as an email address; the server does
    // not (no dot in the domain), so this is a genuine server-side 422.
    $edge->evaluate('document.querySelector("#customerCreateForm [name=fullName]").focus(); true');
    $edge->send('Input.insertText', ['text' => 'Amina Keys']);
    $edge->press('Tab');
    $edge->send('Input.insertText', ['text' => '+25261' . random_int(1000000, 9999999)]);
    $edge->press('Tab');
    $onEmail = $edge->evaluate('document.activeElement?.name === "email"') === true;
    $edge->send('Input.insertText', ['text' => 'amina.keys@example']);
    $edge->press('Enter');
    $invalid = $edge->waitFor('document.querySelector("#customerCreateForm [name=email][aria-invalid=true]") ? (() => { const c = document.querySelector("#customerCreateForm [name=email]"); const ids = (c.getAttribute("aria-describedby") || "").split(" "); const msg = ids.map((id) => document.getElementById(id)?.textContent.trim()).filter(Boolean).join(" / "); return { focused: document.activeElement === c, msg, alert: Boolean(document.querySelector("#customerCreateForm [role=alert]")) }; })() : false', 15);
    keyCheck('Tab moves from name to phone to email', $onEmail);
    keyCheck('A server-rejected email marks the field invalid (aria-invalid)', is_array($invalid), json_encode($invalid));
    keyCheck('The field is linked to its own error message (aria-describedby)', is_array($invalid) && $invalid['msg'] !== '' && !str_contains($invalid['msg'], 'INVALID'), (string) ($invalid['msg'] ?? ''));
    keyCheck('Focus moves to the rejected field and the summary is announced (role=alert)', is_array($invalid) && $invalid['focused'] && $invalid['alert']);
    keyCheck('Nothing was saved', (int) $pdo->query("SELECT COUNT(*) FROM customers WHERE full_name = 'Amina Keys'")->fetchColumn() === 0);
    $edge->send('Input.insertText', ['text' => '.so']);
    keyCheck('Typing in the field clears its error state', $edge->evaluate('document.querySelector("#customerCreateForm [name=email]").getAttribute("aria-invalid") === null') === true);
    $edge->press('Enter');
    keyCheck('Corrected form saves with Enter', (bool) $edge->waitFor('Boolean(document.querySelector("#customerCreateForm .inline-success, .toast")) || location.href.includes("&id=")', 15));

    // ------------------------------------------- notification bell (5C)
    echo "== Notification bell with the keyboard\n";
    $edge->navigate($web . '?page=dashboard');
    $edge->waitFor('document.querySelector("#notificationBadge") && !document.querySelector("#notificationBadge").hidden', 25);
    usleep(600000);
    $bellState = 'JSON.stringify({ open: !document.getElementById("notificationPanel").hidden, expanded: document.getElementById("notificationButton").getAttribute("aria-expanded"), focus: document.activeElement?.id || document.activeElement?.className, text: (document.activeElement?.textContent || "").trim().slice(0, 160), keys: (window.__keys || []).join(",") })';
    keyCheck('The bell refreshes its count every 60 seconds by default (NOTIFICATION_POLL_SECONDS unset)', $edge->evaluate('window.DAMMAANAD_CONFIG.notificationPollSeconds') === 60);
    keyCheck('The bell names its unread count', $edge->evaluate('document.getElementById("notificationButton").getAttribute("aria-label")') === 'Notifications, 2 unread');
    // Reach the bell with real Tab presses (a scripted focus() shows no keyboard ring).
    $edge->evaluate('window.__keys = []; document.addEventListener("keydown", (e) => window.__keys.push(e.key), true); document.getElementById("notificationButton").focus(); true');
    $edge->press('Tab');
    $edge->press('Tab', 8);
    $ring = $edge->evaluate(FOCUS_STATE);
    keyCheck('The bell shows a focus indicator', (bool) ($ring['ring'] ?? false) && ($ring['id'] ?? '') === 'notificationButton', json_encode($ring));
    $edge->press('ArrowDown');
    $edge->waitFor('document.activeElement?.classList.contains("notification-link")', 10);
    $state = json_decode((string) $edge->evaluate($bellState), true);
    keyCheck('ArrowDown on the bell opens the list and focuses the newest notice', $state['open'] && $state['expanded'] === 'true' && str_contains($state['text'], 'Keyboard Test Phone 2'), json_encode($state));
    $edge->press('ArrowDown');
    $state = json_decode((string) $edge->evaluate($bellState), true);
    keyCheck('ArrowDown moves to the next notice', str_contains($state['text'], 'Keyboard Test Phone 1'), json_encode($state));
    $edge->press('End');
    $state = json_decode((string) $edge->evaluate($bellState), true);
    keyCheck('End moves to "View all notifications"', str_contains($state['text'], 'View all notifications'), json_encode($state));
    $edge->press('Home');
    $state = json_decode((string) $edge->evaluate($bellState), true);
    keyCheck('Home returns to the first notice', str_contains($state['text'], 'Keyboard Test Phone 2'), json_encode($state));
    $edge->press('ArrowUp');
    $state = json_decode((string) $edge->evaluate($bellState), true);
    keyCheck('ArrowUp from the first notice wraps to the last item', str_contains($state['text'], 'View all notifications'), json_encode($state));
    $edge->press('Escape');
    usleep(200000);
    $state = json_decode((string) $edge->evaluate($bellState), true);
    keyCheck('Escape closes the list and focus returns to the bell', !$state['open'] && $state['expanded'] === 'false' && $state['focus'] === 'notificationButton', json_encode($state));
    $edge->press('Enter');
    $edge->waitFor('document.querySelectorAll("#notificationPanel .notification-item").length === 2', 10);
    $state = json_decode((string) $edge->evaluate($bellState), true);
    keyCheck('Enter on the bell opens the list and keeps focus on the bell', $state['open'] && $state['focus'] === 'notificationButton', json_encode($state));
    $edge->press('Tab');
    $state = json_decode((string) $edge->evaluate($bellState), true);
    keyCheck('Tab moves from the bell into the open list ("Mark all read")', $state['open'] && $state['focus'] === 'notificationMarkAll', json_encode($state));
    $edge->press('Enter');
    $edge->waitFor('document.getElementById("notificationBadge").hidden', 10);
    $state = json_decode((string) $edge->evaluate($bellState), true);
    keyCheck('Enter on "Mark all read" clears the badge and returns focus to the bell', $state['focus'] === 'notificationButton' && $edge->evaluate('document.getElementById("notificationButton").getAttribute("aria-label")') === 'Notifications, none unread', json_encode($state));
    keyCheck('Read state saved on the server', (int) $pdo->query('SELECT COUNT(*) FROM notifications WHERE user_id = ' . (int) $accounts['staff']['id'] . ' AND read_at IS NULL')->fetchColumn() === 0);
    $edge->press('Escape');

    // ---------------------------------------------------- structure checks
    echo "== Names, labels, landmarks and text alternatives\n";
    $structure = '(() => { const visible = (el) => el.offsetParent !== null || getComputedStyle(el).position === "fixed";
        const name = (el) => (el.getAttribute("aria-label") || el.getAttribute("aria-labelledby") && document.getElementById(el.getAttribute("aria-labelledby"))?.textContent || el.textContent || el.getAttribute("title") || el.querySelector("img")?.alt || "").trim();
        return {
            unnamed: [...document.querySelectorAll("button, a[href], [role=button]")].filter(visible).filter((el) => !name(el)).map((el) => el.outerHTML.slice(0, 80)),
            unlabelled: [...document.querySelectorAll("input:not([type=hidden]), select, textarea")].filter(visible).filter((c) => !(c.labels?.length || c.getAttribute("aria-label") || c.getAttribute("aria-labelledby"))).map((c) => c.name || c.id),
            noAlt: [...document.querySelectorAll("img")].filter((img) => !img.hasAttribute("alt")).map((img) => img.src.slice(-40)),
            mains: document.querySelectorAll("main").length,
            navs: [...document.querySelectorAll("nav")].filter((n) => !n.getAttribute("aria-label") && !n.getAttribute("aria-labelledby")).length,
            lang: document.documentElement.lang,
            live: document.getElementById("toastRegion")?.getAttribute("aria-live")
        }; })()';
    $pages = [
        ['staff', 'dashboard', '?page=dashboard'],
        ['staff', 'customers', '?page=module&module=customers'],
        ['staff', 'claim detail', '?page=module&module=claims&id=2'],
        ['staff', 'replacement detail', '?page=module&module=replacements&id=2'],
        ['staff', 'registration wizard', '?page=module&module=warranty-registration'],
        ['manager', 'manager dashboard', '?page=dashboard'],
        ['manager', 'reports', '?page=module&module=reports'],
    ];
    $signedInAs = 'staff';
    foreach ($pages as [$role, $name, $path]) {
        if ($role !== $signedInAs) {
            $edge->navigate($web . '?page=login');
            $edge->waitFor('document.querySelector("#loginForm")?.dataset.ready === "true"', 20);
            usleep(1200000);
            $edge->evaluate('fetch("' . $base . '/api/v1/auth/session", { method: "POST", credentials: "include", headers: { "Content-Type": "application/json" }, body: JSON.stringify(' . json_encode(['email' => $accounts[$role]['email'], 'password' => $accounts[$role]['password']]) . ') }).then((r) => r.status)');
            $signedInAs = $role;
        }
        $edge->navigate($web . $path);
        $edge->waitFor(PAGE_READY, 25);
        usleep(1500000);
        $result = $edge->evaluate($structure);
        keyCheck("{$name}: every button and link has an accessible name", ($result['unnamed'] ?? ['?']) === [], implode(' | ', array_slice($result['unnamed'] ?? [], 0, 3)));
        keyCheck("{$name}: every form control has a label", ($result['unlabelled'] ?? ['?']) === [], implode(', ', $result['unlabelled'] ?? []));
        keyCheck("{$name}: every image has alt text (empty for decoration)", ($result['noAlt'] ?? ['?']) === [], implode(', ', $result['noAlt'] ?? []));
        keyCheck("{$name}: one main landmark, every navigation is labelled, page language set", ($result['mains'] ?? 0) === 1 && ($result['navs'] ?? 1) === 0 && ($result['lang'] ?? '') === 'en', json_encode([$result['mains'] ?? null, $result['navs'] ?? null, $result['lang'] ?? null]));
        keyCheck("{$name}: notifications are announced (aria-live region)", ($result['live'] ?? '') === 'polite');
    }
    $charts = $edge->evaluate('[...document.querySelectorAll("svg.chart-svg")].map((svg) => { const card = svg.closest(".surface-card, .data-card, section"); const summary = [...(card?.querySelectorAll(".sr-only") ?? [])].map((n) => n.textContent.trim()).join(" "); return { label: svg.getAttribute("aria-label") || "", summary: summary.slice(0, 160), focusable: svg.querySelectorAll("[tabindex=\"0\"][aria-label]").length }; })');
    keyCheck('Reports charts have a text alternative (label plus a written summary)', is_array($charts) && $charts !== [] && array_reduce($charts, static fn (bool $ok, array $c): bool => $ok && $c['label'] !== '' && strlen($c['summary']) > 20, true), json_encode($charts));
    keyCheck('Each month of the chart can be read with the keyboard', is_array($charts) && $charts !== [] && array_reduce($charts, static fn (bool $ok, array $c): bool => $ok && $c['focusable'] >= 1, true));

    // ------------------------------------------- contrast in both themes
    echo "== Text contrast (WCAG AA) in light and dark themes\n";
    $contrast = '(() => { const parse = (c) => { const m = c.match(/rgba?\(([^)]+)\)/); if (!m) return null; const p = m[1].split(/[ ,/]+/).filter(Boolean).map(Number); return { r: p[0], g: p[1], b: p[2], a: p.length > 3 ? p[3] : 1 }; };
        const lum = ({ r, g, b }) => { const f = (v) => { v /= 255; return v <= 0.03928 ? v / 12.92 : ((v + 0.055) / 1.055) ** 2.4; }; return 0.2126 * f(r) + 0.7152 * f(g) + 0.0722 * f(b); };
        const blend = (top, under) => ({ r: top.r * top.a + under.r * (1 - top.a), g: top.g * top.a + under.g * (1 - top.a), b: top.b * top.a + under.b * (1 - top.a), a: 1 });
        const background = (el) => { const layers = []; for (let n = el; n; n = n.parentElement) { const s = getComputedStyle(n); if (s.backgroundImage !== "none" && !s.backgroundImage.startsWith("url")) return null; const c = parse(s.backgroundColor); if (c && c.a > 0) { layers.push(c); if (c.a >= 1) break; } } let base = { r: 255, g: 255, b: 255, a: 1 }; for (const layer of layers.reverse()) base = blend(layer, base); return base; };
        const fails = []; let checked = 0;
        const walker = document.createTreeWalker(document.body, NodeFilter.SHOW_TEXT);
        const seen = new Set();
        while (walker.nextNode()) { const el = walker.currentNode.parentElement; if (!el || seen.has(el) || !walker.currentNode.textContent.trim()) continue; seen.add(el);
            if (el.closest("[hidden], .sr-only, [aria-hidden=true], svg, .skip-link, .loading-overlay, input, select, textarea")) continue;
            const r = el.getBoundingClientRect(); if (!r.width || !r.height || r.bottom < 0 || r.top > innerHeight) continue;
            const s = getComputedStyle(el); if (s.visibility === "hidden" || Number(s.opacity) < 0.99) continue;
            const bg = background(el); const fg = parse(s.color); if (!bg || !fg) continue;
            const text = blend(fg, bg); const a = lum(text), b = lum(bg); const ratio = (Math.max(a, b) + 0.05) / (Math.min(a, b) + 0.05);
            const size = parseFloat(s.fontSize); const large = size >= 24 || (size >= 18.66 && Number(s.fontWeight) >= 700);
            const disabled = el.closest(":disabled, [aria-disabled=true]");
            checked++; if (!disabled && ratio < (large ? 3 : 4.5)) fails.push(`${ratio.toFixed(2)} "${el.textContent.trim().slice(0, 28)}" (${el.tagName.toLowerCase()}.${String(el.className).split(" ")[0]})`); }
        return { checked, fails }; })()';
    foreach ([['light', 'en'], ['dark', 'en'], ['dark', 'so']] as [$theme, $lang]) {
        foreach (['dashboard' => '?page=dashboard', 'reports' => '?page=module&module=reports', 'claims list' => '?page=module&module=claims'] as $name => $path) {
            $edge->evaluate('localStorage.setItem("dammaanad-theme", "' . $theme . '"); localStorage.setItem("dammaanad-language", "' . $lang . '"); true');
            $edge->navigate($web . $path);
            $edge->waitFor(PAGE_READY, 25);
            usleep(1500000);
            $result = $edge->evaluate($contrast);
            keyCheck("{$theme}/{$lang} {$name}: text meets AA contrast", is_array($result) && $result['checked'] > 20 && $result['fails'] === [], ($result['checked'] ?? 0) . ' checked; ' . implode(' | ', array_slice($result['fails'] ?? ['?'], 0, 5)));
        }
    }
    $edge->evaluate('localStorage.removeItem("dammaanad-theme"); localStorage.setItem("dammaanad-language", "en"); true');

    // ------------------------------------------------- touch target size
    echo "== Touch targets at 390 px (WCAG 2.2 minimum 24 x 24 CSS px)\n";
    $edge->send('Emulation.setDeviceMetricsOverride', ['width' => 390, 'height' => 844, 'deviceScaleFactor' => 1, 'mobile' => true]);
    $targets = '(() => { const small = []; let checked = 0; document.querySelectorAll("button, a[href], input:not([type=hidden]), select, [role=button], summary").forEach((el) => {
        if (el.closest(".sidebar:not(.is-open), [hidden], .sr-only, .skip-link")) return; const own = el.getBoundingClientRect(); if (!own.width || !own.height) return;
        const label = el.matches("input[type=radio], input[type=checkbox]") ? el.closest("label") || el.labels?.[0] : null; const r = label ? label.getBoundingClientRect() : own; // a wrapping label is part of the target
        if (el.tagName === "A" && getComputedStyle(el).display === "inline" && el.closest("p, li, td")) return; // inline text links are exempt
        checked++; if (r.width < 24 || r.height < 24) small.push(`${Math.round(r.width)}x${Math.round(r.height)} ${(el.getAttribute("aria-label") || el.textContent || el.name || "").trim().slice(0, 24)}`); });
        return { checked, small }; })()';
    foreach (['dashboard' => '?page=dashboard', 'claims list' => '?page=module&module=claims', 'claim detail' => '?page=module&module=claims&id=2', 'registration wizard' => '?page=module&module=warranty-registration'] as $name => $path) {
        $edge->navigate($web . $path);
        $edge->waitFor(PAGE_READY, 25);
        usleep(1200000);
        $result = $edge->evaluate($targets);
        keyCheck("390 px {$name}: every control is at least 24 x 24 px", is_array($result) && $result['checked'] > 3 && $result['small'] === [], ($result['checked'] ?? 0) . ' checked; ' . implode(' | ', array_slice($result['small'] ?? ['?'], 0, 6)));
    }
    $edge->send('Emulation.clearDeviceMetricsOverride');

    // ----------------------------------------------- phone drawer with keys
    echo "== Phone menu (390 px) with the keyboard\n";
    $edge->send('Emulation.setDeviceMetricsOverride', ['width' => 390, 'height' => 844, 'deviceScaleFactor' => 1, 'mobile' => true]);
    $edge->navigate($web . '?page=module&module=customers');
    $edge->waitFor('Boolean(document.querySelector("#mobileMenu")) && ' . PAGE_READY, 25);
    usleep(800000);
    $edge->evaluate('document.querySelector("#mobileMenu").focus(); true');
    $edge->press('Enter');
    usleep(500000);
    keyCheck('Enter on the menu button opens the drawer with focus inside it', $edge->evaluate('document.body.classList.contains("drawer-open") && Boolean(document.activeElement?.closest(".sidebar"))') === true);
    $outside = [];
    for ($i = 0; $i < 25; $i++) {
        $edge->press('Tab');
        $state = $edge->evaluate(FOCUS_STATE);
        if (($state['tag'] ?? 'BODY') !== 'BODY' && !($state['inSidebar'] ?? false)) {
            $outside[] = $state['tag'] . ' ' . $state['text'];
        }
    }
    keyCheck('Tab stays inside the open drawer', $outside === [], implode(' | ', array_slice($outside, 0, 4)));
    $edge->press('Escape');
    usleep(500000);
    keyCheck('Escape closes the drawer and returns focus to the menu button', $edge->evaluate('!document.body.classList.contains("drawer-open") && document.activeElement?.id === "mobileMenu"') === true);
    $edge->send('Emulation.clearDeviceMetricsOverride');
} catch (Throwable $error) {
    keyCheck('Keyboard check stopped: ' . $error->getMessage(), false);
}
$phpErrors = preg_match_all('/PHP (Fatal|Warning|Notice|Deprecated|Parse)/', (string) @file_get_contents($serverLog));
keyCheck('No PHP errors or warnings in the server log', $phpErrors === 0, (string) $phpErrors);
echo "\nKeyboard check result: {$passed} passed, {$failed} failed\n";
exit($failed === 0 ? 0 : 1);
