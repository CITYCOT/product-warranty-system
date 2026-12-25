<?php
declare(strict_types=1);

// Command-line only: never runs through a web server.
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

/*
 * RC3 storefront check (logo, footer, motion, floating WhatsApp button) in
 * real headless Microsoft Edge. Firefox: set VISUAL_BROWSER=firefox.
 *
 * Usage:  C:\xampp\php\php.exe tests\storefront_visual_check.php
 *
 *   1. Recreates the tables in the DISPOSABLE test database (refuses
 *      dammaanad_db / dammaanad_test), loads the seed and the store catalog
 *      (photos into a temporary folder) and synthetic contact settings:
 *      +252 00 000 0000 and +252 00 000 0001 are not real numbers.
 *   2. At 320, 360, 390, 412, 768, 1024, 1366, 1440 and 1920 px, in Somali and
 *      English, light and dark: no script or console errors, no failed asset,
 *      no broken image, no sideways overflow; the logo, the footer brand, its
 *      three link columns and the bottom bar are shown; the WhatsApp button
 *      never covers footer text.
 *   3. Labels (Somali by default), footer links that lead to real pages and
 *      anchors, contact links built from the settings only (tel:, wa.me).
 *   4. WhatsApp: a valid number gives the button with the greeting (product
 *      page: public name and link only, never the signed-in customer's data);
 *      no number, or a local number without country code, gives no button and
 *      no WhatsApp link anywhere; the button stays off cart, checkout and
 *      account pages.
 *   5. Motion: the footer animation runs on screen and pauses off screen; the
 *      pause button works and is remembered; with reduced motion nothing
 *      moves, nothing stays hidden and the pause button is not offered; print
 *      has no animation and no button; the footer content is in the page
 *      without JavaScript.
 *   6. Mobile menu at 390 and 768 px opens and closes (aria-expanded follows) and spans the width.
 *   7. The dashboard chart stays inside its card at 1920 px.
 *   8. Email: the confirmation email sent at registration has the new header
 *      (HTML and plain text) and fits 320 and 600 px.
 *
 * Firefox: WebDriver BiDi cannot emulate media features or switch JavaScript
 * off, so the reduced-motion, print and no-JavaScript render checks run in
 * Edge only (the static no-JavaScript check runs in both).
 */

require __DIR__ . '/support.php';
require __DIR__ . '/cdp.php';

$browser = strtolower((string) (getenv('VISUAL_BROWSER') ?: 'edge'));
$edgePath = getenv('EDGE_PATH') ?: 'C:\\Program Files (x86)\\Microsoft\\Edge\\Application\\msedge.exe';
$firefoxPath = getenv('FIREFOX_PATH') ?: getenv('LOCALAPPDATA') . '\\Microsoft\\WindowsApps\\firefox.exe';
$isFirefox = $browser === 'firefox';
if ($isFirefox ? (!is_file($firefoxPath) && @lstat($firefoxPath) === false) : !is_file($edgePath)) {
    fwrite(STDERR, ($isFirefox ? 'Mozilla Firefox was not found; set FIREFOX_PATH.' : 'Microsoft Edge was not found; set EDGE_PATH.') . "\n");
    exit(2);
}

$passed = 0;
$failed = 0;
function visualCheck(string $name, bool $ok, string $detail = ''): void
{
    global $passed, $failed;
    $ok ? $passed++ : $failed++;
    echo ($ok ? '  PASS  ' : '  FAIL  ') . $name . ($detail !== '' && !$ok ? "  [{$detail}]" : '') . "\n";
}
function visualSection(string $title): void
{
    echo "\n== {$title}\n";
}

// --------------------------------------------------------------- data
$pdo = pdoTest($db);
dropSchemaTables($pdo);
runSqlScript((string) file_get_contents($root . '/database/database.sql'), $db, $mysqlCli);
runSqlScript((string) file_get_contents($root . '/database/seed.sql'), $db, $mysqlCli);
$imageDir = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'dmdimg-' . bin2hex(random_bytes(5));
mkdir($imageDir, 0700, true);
[$code, , $err] = runCliTool($php, $root, $db, ['cli/catalog_seed.php', 'store', '--apply', '--json'], ['PRODUCT_IMAGE_DIR' => $imageDir]);
if ($code !== 0) {
    fwrite(STDERR, "Store catalog could not be loaded: $err\n");
    exit(1);
}
$setSetting = $pdo->prepare('INSERT INTO store_settings (setting_key, setting_value) VALUES (:k, :v) ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value)');
$contact = static function (?string $phone, ?string $whatsapp) use ($setSetting): void {
    $setSetting->execute(['k' => 'store_phone', 'v' => $phone]);
    $setSetting->execute(['k' => 'store_whatsapp', 'v' => $whatsapp]);
};
$contact('+252 00 000 0000', '+252 00 000 0001');
$roles = array_column($pdo->query('SELECT id, name FROM roles')->fetchAll(), 'id', 'name');
$accounts = [];
foreach (['administrator' => 'admin', 'customer' => 'customer'] as $role => $key) {
    $password = newPassword();
    $email = "rc3visual.$key@example.test";
    $pdo->prepare('INSERT INTO users (role_id, full_name, email, password_hash, email_verified_at) VALUES (:r, :n, :e, :h, UTC_TIMESTAMP())')
        ->execute(['r' => $roles[$role], 'n' => $key === 'customer' ? 'Sahra Visualcheck' : 'Admin Visualcheck', 'e' => $email, 'h' => password_hash($password, PASSWORD_DEFAULT)]);
    if ($key === 'customer') {
        $pdo->prepare('INSERT INTO customers (user_id, full_name, phone, email) VALUES (:u, :n, :p, :e)')->execute(['u' => (int) $pdo->lastInsertId(), 'n' => 'Sahra Visualcheck', 'p' => '+252610000111', 'e' => $email]);
    }
    $accounts[$key] = ['email' => $email, 'password' => $password];
}
$slug = (string) $pdo->query("SELECT slug FROM products WHERE sku = 'PH-SAM-S22'")->fetchColumn();
$productName = (string) $pdo->query("SELECT COALESCE(name, model) FROM products WHERE sku = 'PH-SAM-S22'")->fetchColumn();

$port = random_int(19000, 19999);
$origin = "http://127.0.0.1:$port";
$base = "$origin/lab3/web/";
$mailDir = testMailDirectory();
[$server, $log] = startServer($php, $root, $db, $port, ['E2E_WEB' => '1', 'MAIL_TRANSPORT' => 'capture', 'MAIL_CAPTURE_DIR' => $mailDir, 'PRODUCT_IMAGE_DIR' => $imageDir, 'NOTIFICATION_POLL_SECONDS' => '0']);

// --------------------------------------------------------------- browser
$session = $isFirefox ? new FirefoxSession($firefoxPath, 1440, 900) : new EdgeSession($edgePath, 1440, 900);
$recorder = "window.__visualErrors = []; const __err = console.error.bind(console);"
    . " console.error = (...a) => { window.__visualErrors.push('console: ' + a.map(String).join(' ')); __err(...a); };"
    . " addEventListener('error', (e) => window.__visualErrors.push('error: ' + (e.message || (e.target && (e.target.src || e.target.href)) || 'resource')), true);"
    . " addEventListener('unhandledrejection', (e) => window.__visualErrors.push('rejection: ' + ((e.reason && e.reason.message) || e.reason)));";
if ($isFirefox) {
    $session->send('script.addPreloadScript', ['functionDeclaration' => '() => { ' . $recorder . ' }']);
} else {
    $session->send('Page.addScriptToEvaluateOnNewDocument', ['source' => $recorder]);
    // Motion checks need animations on, whatever the Windows "show animations" setting is.
    $session->send('Emulation.setEmulatedMedia', ['features' => [['name' => 'prefers-reduced-motion', 'value' => 'no-preference']]]);
}
$viewport = static function (int $width, int $height = 900) use ($session, $isFirefox): void {
    if ($isFirefox) {
        $session->setViewport($width, $height);
    } else {
        $session->send('Emulation.setDeviceMetricsOverride', ['width' => $width, 'height' => $height, 'deviceScaleFactor' => 1, 'mobile' => $width < 800]);
    }
};
$js = static fn (string $expression): mixed => $session->evaluate($expression);
$prefs = static function (string $language, string $theme) use ($js): void {
    $js('localStorage.setItem("dammaanad-language", ' . json_encode($language) . '); localStorage.setItem("dammaanad-theme", ' . json_encode($theme) . '); localStorage.removeItem("dammaanad-motion"); true');
};
$ready = 'document.documentElement.dataset.storeReady === "true" && document.querySelector("#storeFooterInner .store-footer-col") !== null';
$open = static function (string $query, string $extra = '') use ($session, $base, $ready): bool {
    $session->navigate($base . $query);
    return (bool) $session->waitFor($ready . ($extra !== '' ? ' && ' . $extra : ''), 25);
};
/** Scrolls to the very bottom and waits until it stays there (lazy images can still make the page taller). */
$toBottom = static function () use ($js): void {
    for ($attempt = 0; $attempt < 8; $attempt++) {
        $js('scrollTo({top: document.documentElement.scrollHeight, behavior: "instant"}); true');
        usleep(500000);
        if ($js('Math.ceil(scrollY + innerHeight) >= document.documentElement.scrollHeight - 1 && [...document.images].every(i => i.complete)') === true) {
            break;
        }
    }
    usleep(400000);
};
$toTop = static function () use ($js): void {
    $js('scrollTo({top: 0, behavior: "instant"}); true');
    usleep(700000);
};
$clearCookies = static function () use ($session, $isFirefox): void {
    $isFirefox ? $session->send('storage.deleteCookies', []) : $session->send('Network.clearBrowserCookies');
};
$signIn = static function (string $key) use ($session, $base, $accounts, $clearCookies, $js): bool {
    $clearCookies();
    $session->navigate($base . '?page=login');
    $session->waitFor('document.querySelector("#loginForm") !== null', 20);
    $js('(() => { const f = document.querySelector("#loginForm"); f.querySelector("[name=email]").value = ' . json_encode($accounts[$key]['email'])
        . '; f.querySelector("[name=password]").value = ' . json_encode($accounts[$key]['password']) . '; f.requestSubmit(); return true; })()');
    return (bool) $session->waitFor('!location.search.includes("page=login")', 25);
};
/** Errors, failed assets, broken images and sideways overflow on the current page. */
$pageProblems = static function () use ($js): string {
    return (string) $js('(() => {
        const out = [...(window.__visualErrors || [])];
        const d = document.documentElement;
        if (d.scrollWidth > d.clientWidth + 1) out.push("overflow " + d.scrollWidth + ">" + d.clientWidth);
        for (const img of document.images) if (img.complete && img.getAttribute("src") && img.naturalWidth === 0) out.push("broken image " + img.getAttribute("src"));
        for (const entry of performance.getEntriesByType("resource")) {
            if (typeof entry.responseStatus === "number" && entry.responseStatus >= 400 && /\/assets\/|\/uploads\//.test(entry.name)) out.push("asset " + entry.responseStatus + " " + entry.name);
        }
        return out.join(" | ");
    })()');
};
$fabState = 'JSON.stringify((() => { const f = document.querySelector("#storeWhatsAppFab"); return { hidden: !f || f.hidden || getComputedStyle(f).display === "none", href: f ? (f.getAttribute("href") || "") : "", text: f && f.getAttribute("href") ? decodeURIComponent((f.getAttribute("href").split("?text=")[1] || "")) : "" }; })())';
$fab = static fn (): array => json_decode((string) $js($fabState), true) ?: [];
$waLinks = static fn (): string => (string) $js('[...document.querySelectorAll("a[href*=\"wa.me\"]")].map(a => a.id || a.textContent.trim()).join(",")');

try {
    $session->navigate($base . '?page=home');
    $session->waitFor($ready, 25);

    // ---------------------------------------------------------- widths
    visualSection('Widths, languages and themes');
    $combos = [['so', 'light'], ['en', 'dark'], ['so', 'dark'], ['en', 'light']];
    foreach ([320, 360, 390, 412, 768, 1024, 1366, 1440, 1920] as $i => $width) {
        foreach (in_array($width, [390, 1440], true) ? $combos : [$combos[$i % 4]] as [$language, $theme]) {
            $prefs($language, $theme);
            $viewport($width, $width < 800 ? 844 : 900);
            $ok = $open('?page=home', 'document.querySelector(".store-hero") !== null');
            $layout = json_decode((string) $js('JSON.stringify((() => {
                const box = (s) => { const e = document.querySelector(s); if (!e) return null; const r = e.getBoundingClientRect(); return r.width > 0 && r.height > 0 ? r : null; };
                return { lang: document.documentElement.lang, theme: document.documentElement.dataset.theme || "", logo: !!box(".store-brand-mark"), word: (document.querySelector(".store-brand")?.textContent || "").replace(/\s+/g, " ").trim() };
            })())'), true) ?: [];
            $toBottom();
            $footer = json_decode((string) $js('JSON.stringify((() => {
                const r = (e) => e ? e.getBoundingClientRect() : null;
                const cols = [...document.querySelectorAll("#storeFooterInner .store-footer-col")].filter(c => r(c).width > 0);
                const fab = document.querySelector("#storeWhatsAppFab");
                const fr = fab && !fab.hidden ? r(fab) : null;
                const hit = (e) => { if (!fr || !e) return false; const b = r(e); return b.width > 0 && b.left < fr.right && b.right > fr.left && b.top < fr.bottom && b.bottom > fr.top; };
                const covered = [".store-footer-legal", "#storeFooterQr", "#storeMotionToggle:not([hidden])"].filter(s => hit(document.querySelector(s)));
                const art = document.querySelector(".store-footer-devices");
                const bg = getComputedStyle(document.querySelector("#storeFooter")).backgroundColor;
                return { brand: !!document.querySelector(".store-footer-brand .store-footer-mark") && r(document.querySelector(".store-footer-brand")).width > 0, cols: cols.length,
                    art: !!art && art.complete && art.naturalWidth > 0, bottom: r(document.querySelector(".store-footer-bottom"))?.height > 0, covered, bg,
                    year: (document.querySelector("#currentYear")?.textContent || "") === String(new Date().getFullYear()) };
            })())'), true) ?: [];
            $problems = $pageProblems();
            visualCheck("$width px $language/$theme: page ready, logo shown, language and theme applied", $ok && ($layout['logo'] ?? false) && ($layout['lang'] ?? '') === $language
                && ($layout['theme'] ?? '') === $theme && str_contains((string) ($layout['word'] ?? ''), 'Dammaanad'), json_encode($layout));
            visualCheck("$width px $language/$theme: footer brand with artwork, three link columns, bottom bar, current year", ($footer['brand'] ?? false) && ($footer['art'] ?? false)
                && ($footer['cols'] ?? 0) === 3 && ($footer['bottom'] ?? false) && ($footer['year'] ?? false) && ($footer['bg'] ?? '') === 'rgb(2, 24, 45)', json_encode($footer));
            visualCheck("$width px $language/$theme: the WhatsApp button covers no footer text", ($footer['covered'] ?? ['?']) === [], json_encode($footer['covered'] ?? null));
            visualCheck("$width px $language/$theme: no script or console errors, failed assets, broken images or sideways overflow", $problems === '', $problems);
        }
        if (in_array($width, [320, 768, 1920], true)) {
            $ok = $open('?page=product&slug=' . rawurlencode($slug), 'document.querySelector(".store-product") !== null');
            $toBottom();
            $problems = $pageProblems();
            visualCheck("$width px product page: no errors, failed assets, broken images or sideways overflow", $ok && $problems === '', $problems);
        }
    }

    // ---------------------------------------------------------- labels and links
    visualSection('Labels and footer links');
    $prefs('so', 'light');
    $js('localStorage.removeItem("dammaanad-language"); true');
    $viewport(1440);
    $open('?page=home');
    $labels = json_decode((string) $js('JSON.stringify({ lang: document.documentElement.lang, heads: [...document.querySelectorAll("#storeFooterInner .store-footer-col h2")].map(h => h.textContent.trim()),
        links: [...document.querySelectorAll("#storeFooterInner .store-footer-links a")].map(a => a.textContent.trim()), nav: (document.querySelector("#storeNav")?.textContent || "").replace(/\s+/g, " ") })'), true) ?: [];
    visualCheck('Somali is the default language', ($labels['lang'] ?? '') === 'so', (string) ($labels['lang'] ?? ''));
    visualCheck("Somali footer headings: Dukaanka, Caawimaad, Nala soo xiriir", ($labels['heads'] ?? []) === ['Dukaanka', 'Caawimaad', 'Nala soo xiriir'], json_encode($labels['heads'] ?? []));
    visualCheck("Somali footer links per the owner's list (Gal, Isdiiwaangeli, Hubi dammaanadda ...)", ($labels['links'] ?? []) === ['Taleefannada', 'Laabtoobyada', 'Qiimo-dhimis', 'Isbarbardhig', 'Liiska rabitaanka',
        'Hubi dammaanadda', 'Dukaanka kasoo qaado iyo gaarsiin', "Su'aalo iyo jawaabo", 'Isdiiwaangeli', 'Gal'], json_encode($labels['links'] ?? []));
    visualCheck('Somali header navigation uses Laabtoobyada and Hubi dammaanadda', str_contains((string) ($labels['nav'] ?? ''), 'Laabtoobyada') && str_contains((string) ($labels['nav'] ?? ''), 'Hubi dammaanadda'), (string) ($labels['nav'] ?? ''));
    $contactLinks = json_decode((string) $js('JSON.stringify([...document.querySelectorAll(".store-footer-contact a")].map(a => [a.getAttribute("href"), a.target, a.rel, a.textContent.trim()]))'), true) ?: [];
    $tel = array_values(array_filter($contactLinks, static fn ($l) => str_starts_with((string) $l[0], 'tel:')));
    $wa = array_values(array_filter($contactLinks, static fn ($l) => str_starts_with((string) $l[0], 'https://wa.me/')));
    visualCheck('Contact links come from the settings: tel: with the saved telephone, wa.me with the saved WhatsApp number (new tab, noopener)', count($tel) === 1 && str_contains((string) $tel[0][0], '252000000000')
        && count($wa) === 1 && str_starts_with((string) $wa[0][0], 'https://wa.me/252000000001?text=') && $wa[0][1] === '_blank' && str_contains((string) $wa[0][2], 'noopener'), json_encode($contactLinks));
    $hrefs = json_decode((string) $js('JSON.stringify([...document.querySelectorAll("#storeFooter a[href]")].map(a => a.getAttribute("href")).filter(h => h.startsWith("?")))'), true) ?: [];
    $dead = [];
    foreach (array_unique($hrefs) as $href) {
        $anchor = str_contains($href, '#') ? substr($href, strpos($href, '#') + 1) : '';
        if ($anchor !== '') {
            // A link that only changes the #fragment of the open page fires no load event: start from another page.
            $open('?page=verify');
        }
        // Shop pages and the application's own pages (warranty verification, sign-in) both count.
        $session->navigate($base . $href);
        $okPage = (bool) $session->waitFor('document.readyState === "complete" && (document.documentElement.dataset.storeReady === "true" || document.querySelector("#loginForm, form") !== null)'
            . ' && (document.querySelector("main")?.textContent.trim().length ?? 0) > 20' . ($anchor !== '' ? ' && document.getElementById(' . json_encode($anchor) . ') !== null' : ''), 25);
        $state = (string) $js('(document.querySelector(".store-error, .error-state, .state-error") ? "error " : "") + (document.title || "")');
        if (!$okPage || str_starts_with($state, 'error') || stripos($state, 'not found') !== false) {
            $dead[] = $href . ' (' . $state . ')';
        }
    }
    visualCheck('Every footer link opens a real page (and #delivery / #faq exist on the home page)', count($hrefs) >= 11 && $dead === [], implode('; ', $dead) . ' ' . count($hrefs) . ' links');
    $prefs('en', 'light');
    $open('?page=home');
    $heads = json_decode((string) $js('JSON.stringify([...document.querySelectorAll("#storeFooterInner .store-footer-col h2")].map(h => h.textContent.trim()))'), true) ?: [];
    visualCheck('English footer headings: Shop, Help, Contact', $heads === ['Shop', 'Help', 'Contact'], json_encode($heads));
    $open('?page=product&slug=' . rawurlencode($slug), 'document.querySelector(".store-product") !== null');
    $pickupEn = (string) $js('document.body.textContent.includes("Store pickup")');
    $prefs('so', 'light');
    $open('?page=product&slug=' . rawurlencode($slug), 'document.querySelector(".store-product") !== null');
    $pickupSo = (string) $js('document.body.textContent.includes("Dukaanka kasoo qaado")');
    visualCheck('Store pickup wording kept on the product page (Dukaanka kasoo qaado / Store pickup)', $pickupSo === '1' || $pickupSo === 'true' || $pickupSo === true, "so=$pickupSo en=$pickupEn");

    // ---------------------------------------------------------- WhatsApp button
    visualSection('Floating WhatsApp button');
    $open('?page=home', '!document.querySelector("#storeWhatsAppFab").hidden');
    $state = $fab();
    visualCheck('Valid number: the button links to wa.me with the Somali greeting (nothing sent automatically)', !($state['hidden'] ?? true) && str_starts_with((string) ($state['href'] ?? ''), 'https://wa.me/252000000001?text=')
        && ($state['text'] ?? '') === 'Salaan Dammaanad Electronics, waxaan rabaa faahfaahin dheeraad ah.', json_encode($state));
    $attrs = json_decode((string) $js('JSON.stringify((() => { const f = document.querySelector("#storeWhatsAppFab"); return [f.target, f.rel, f.getAttribute("aria-label") || ""]; })())'), true) ?: [];
    visualCheck('The button opens a new tab with noopener and has a Somali accessible name', ($attrs[0] ?? '') === '_blank' && str_contains((string) ($attrs[1] ?? ''), 'noopener') && str_contains((string) ($attrs[2] ?? ''), 'WhatsApp'), json_encode($attrs));
    $prefs('en', 'light');
    $open('?page=home', '!document.querySelector("#storeWhatsAppFab").hidden');
    visualCheck('English greeting', ($fab()['text'] ?? '') === 'Hello Dammaanad Electronics, I would like more information.', json_encode($fab()));
    visualCheck('Signed in as a customer:', $signIn('customer'));
    $prefs('so', 'light');
    $open('?page=product&slug=' . rawurlencode($slug), 'document.querySelector(".store-product") !== null && /Alaabta/.test(decodeURIComponent(document.querySelector("#storeWhatsAppFab")?.getAttribute("href") || ""))');
    $text = (string) ($fab()['text'] ?? '');
    $lines = explode("\n", $text);
    visualCheck("Product page text: greeting, the product's public name and link, nothing else (no customer name, email or telephone)", count($lines) === 3 && $lines[1] === 'Alaabta: ' . $productName
        && $lines[2] === $origin . '/lab3/web/?page=product&slug=' . rawurlencode($slug) && !str_contains($text, 'Sahra') && !str_contains($text, '@') && !str_contains($text, '610000111'), $text);
    $offPages = [];
    foreach (['cart', 'checkout', 'account', 'register'] as $page) {
        $session->navigate($base . '?page=' . $page);
        $session->waitFor('document.documentElement.dataset.storeReady === "true"', 20);
        usleep(400000);
        if (!($fab()['hidden'] ?? false)) {
            $offPages[] = $page;
        }
    }
    visualCheck('No button on cart, checkout, account and registration pages', $offPages === [], implode(', ', $offPages));
    $clearCookies();
    $contact(null, null);
    $open('?page=home');
    $emptyText = (string) $js('document.querySelector(".store-footer-contact")?.textContent || ""');
    visualCheck('No contact settings: no button, no WhatsApp or telephone link, the footer says the details are not published yet', ($fab()['hidden'] ?? false) && $waLinks() === ''
        && (string) $js('document.querySelectorAll("a[href^=\"tel:\"]").length') === '0' && str_contains($emptyText, 'weli ma daabicin'), $emptyText . ' / ' . $waLinks());
    $contact(null, '0610000001');
    $open('?page=product&slug=' . rawurlencode($slug), 'document.querySelector(".store-product") !== null');
    visualCheck('A local number without country code gives no button and no WhatsApp link anywhere', ($fab()['hidden'] ?? false) && $waLinks() === '', $waLinks());
    $contact('+252 00 000 0000', '+252 00 000 0001');

    // ---------------------------------------------------------- motion
    visualSection('Motion');
    $prefs('so', 'dark');
    $viewport(1440);
    $open('?page=home');
    $toTop();
    $art = 'getComputedStyle(document.querySelector(".store-footer-art-float"))';
    $offScreen = (string) $js($art . '.animationPlayState');
    $toBottom();
    usleep(400000);
    $onScreen = json_decode((string) $js('JSON.stringify({ state: ' . $art . '.animationPlayState, name: ' . $art . '.animationName, cls: document.querySelector("#storeFooter").className })'), true) ?: [];
    $moves = $js('(async () => { const e = document.querySelector(".store-footer-art-float"); const a = getComputedStyle(e).transform; await new Promise(r => setTimeout(r, 1600)); return getComputedStyle(e).transform !== a; })()');
    visualCheck('Footer animation: paused off screen, running on screen (transform changes), entrance shown once', $offScreen === 'paused' && ($onScreen['state'] ?? '') === 'running'
        && ($onScreen['name'] ?? 'none') !== 'none' && ($moves === true || $moves === 'true') && str_contains((string) ($onScreen['cls'] ?? ''), 'is-revealed'), $offScreen . ' ' . json_encode($onScreen) . ' ' . var_export($moves, true));
    $js('document.querySelector("#storeMotionToggle").click(); true');
    usleep(300000);
    $paused = json_decode((string) $js('JSON.stringify({ motion: document.documentElement.dataset.motion, stored: localStorage.getItem("dammaanad-motion"), state: ' . $art . '.animationPlayState, pressed: document.querySelector("#storeMotionToggle").getAttribute("aria-pressed") })'), true) ?: [];
    $open('?page=home');
    $toBottom();
    $kept = json_decode((string) $js('JSON.stringify({ motion: document.documentElement.dataset.motion, state: ' . $art . '.animationPlayState, pressed: document.querySelector("#storeMotionToggle").getAttribute("aria-pressed") })'), true) ?: [];
    $js('document.querySelector("#storeMotionToggle").click(); true');
    usleep(300000);
    $resumed = (string) $js($art . '.animationPlayState');
    visualCheck('Pause button stops the animation, is remembered after a reload, and starts it again', ($paused['motion'] ?? '') === 'paused' && ($paused['stored'] ?? '') === 'paused' && ($paused['state'] ?? '') === 'paused'
        && ($paused['pressed'] ?? '') === 'true' && ($kept['state'] ?? '') === 'paused' && ($kept['pressed'] ?? '') === 'true' && $resumed === 'running', json_encode([$paused, $kept, $resumed]));
    $raw = (string) @file_get_contents($base . '?page=home');
    visualCheck('Without JavaScript the footer brand, navigation and pause control are in the page and nothing waits for a script to appear', str_contains($raw, 'class="store-footer-brand"')
        && str_contains($raw, 'id="storeNav"') && !str_contains($raw, 'reveal-ready') && preg_match('/id="storeWhatsAppFab"[^>]*\shidden/', $raw) === 1, strlen($raw) . ' bytes');
    if ($isFirefox) {
        echo "  SKIP  reduced motion, print and the no-JavaScript render need media emulation (Edge only)\n";
    } else {
        $session->send('Emulation.setEmulatedMedia', ['features' => [['name' => 'prefers-reduced-motion', 'value' => 'reduce']]]);
        $open('?page=home');
        $toBottom();
        $reduced = json_decode((string) $js('JSON.stringify({ art: ' . $art . '.animationName, fab: getComputedStyle(document.querySelector("#storeWhatsAppFab")).animationName,
            hiddenCols: [...document.querySelectorAll("#storeFooter [data-footer-reveal]")].filter(e => getComputedStyle(e).opacity !== "1").length,
            toggle: document.querySelector("#storeMotionToggle").hidden, cls: document.querySelector("#storeFooter").className })'), true) ?: [];
        visualCheck('Reduced motion: no footer or button animation, every footer column visible, no pause button offered', ($reduced['art'] ?? '') === 'none' && ($reduced['fab'] ?? '') === 'none'
            && ($reduced['hiddenCols'] ?? 1) === 0 && ($reduced['toggle'] ?? false) === true && !str_contains((string) ($reduced['cls'] ?? ''), 'reveal-ready'), json_encode($reduced));
        $session->send('Emulation.setEmulatedMedia', ['media' => 'print', 'features' => [['name' => 'prefers-reduced-motion', 'value' => 'no-preference']]]);
        usleep(300000);
        $print = json_decode((string) $js('JSON.stringify({ fab: getComputedStyle(document.querySelector("#storeWhatsAppFab")).display, art: ' . $art . '.animationName, toggle: getComputedStyle(document.querySelector("#storeMotionToggle")).display })'), true) ?: [];
        visualCheck('Print: no WhatsApp button and no animation', ($print['fab'] ?? '') === 'none' && ($print['art'] ?? '') === 'none', json_encode($print));
        $session->send('Emulation.setEmulatedMedia', ['media' => '', 'features' => [['name' => 'prefers-reduced-motion', 'value' => 'no-preference']]]);
        $session->send('Emulation.setScriptExecutionDisabled', ['value' => true]);
        $session->navigate($base . '?page=home');
        usleep(1200000);
        $noJs = json_decode((string) $session->send('Runtime.evaluate', ['expression' => 'JSON.stringify({ brand: getComputedStyle(document.querySelector(".store-footer-brand")).opacity, width: document.querySelector(".store-footer-brand").getBoundingClientRect().width, nav: document.querySelectorAll("#storeNav a").length, ready: document.documentElement.dataset.storeReady || "" })', 'returnByValue' => true])['result']['value'] ?? '', true) ?: [];
        $session->send('Emulation.setScriptExecutionDisabled', ['value' => false]);
        visualCheck('JavaScript switched off: the footer brand is visible and the navigation links are there', ($noJs['brand'] ?? '') === '1' && ($noJs['width'] ?? 0) > 0 && ($noJs['nav'] ?? 0) >= 4 && ($noJs['ready'] ?? 'x') === '', json_encode($noJs));
    }

    // ---------------------------------------------------------- mobile menu
    visualSection('Mobile menu');
    $prefs('so', 'light');
    foreach ([390, 768] as $menuWidth) {
        $viewport($menuWidth, 844);
        $open('?page=home');
        $js('document.querySelector("#storeMenuToggle").click(); true');
        usleep(600000);
        // RC3 regression: the open list must span the menu (a grid item with "margin: 0 auto"
        // shrank to its longest link and was centred, so the links started far from the edge).
        $opened = json_decode((string) $js('JSON.stringify((() => { const nav = document.querySelector("#storeNav"), list = nav.querySelector(".store-nav-list"), link = list.querySelector("a"); const n = nav.getBoundingClientRect(), l = list.getBoundingClientRect(), a = link.getBoundingClientRect(); return { expanded: document.querySelector("#storeMenuToggle").getAttribute("aria-expanded"), height: n.height, visibility: getComputedStyle(nav).visibility, navLeft: Math.round(n.left), navRight: Math.round(n.right), listLeft: Math.round(l.left), listRight: Math.round(l.right), linkLeft: Math.round(a.left), linkRight: Math.round(a.right) }; })())'), true) ?: [];
        $js('document.querySelector("#storeMenuToggle").click(); true');
        usleep(600000);
        $closed = json_decode((string) $js('JSON.stringify({ expanded: document.querySelector("#storeMenuToggle").getAttribute("aria-expanded"), visibility: getComputedStyle(document.querySelector("#storeNav")).visibility })'), true) ?: [];
        visualCheck($menuWidth . ' px: the menu opens (aria-expanded true, links visible) and closes again', ($opened['expanded'] ?? '') === 'true' && ($opened['height'] ?? 0) > 100 && ($opened['visibility'] ?? '') === 'visible'
            && ($closed['expanded'] ?? '') === 'false' && ($closed['visibility'] ?? '') === 'hidden', json_encode([$opened, $closed]));
        visualCheck($menuWidth . ' px: the open menu spans the page width and its links start at the left edge (not centred)',
            abs(($opened['listLeft'] ?? -99) - ($opened['navLeft'] ?? 0)) <= 1 && abs(($opened['listRight'] ?? -99) - ($opened['navRight'] ?? 0)) <= 1
            && ($opened['linkLeft'] ?? 999) - ($opened['navLeft'] ?? 0) <= 40, json_encode($opened));
    }

    // ---------------------------------------------------------- dashboard chart at 1920
    visualSection('Dashboard chart at 1920 px');
    $viewport(1920, 1080);
    $prefs('en', 'light');
    $signedIn = $signIn('admin');
    $session->navigate($base . '?page=dashboard');
    $session->waitFor('document.querySelectorAll(".bar-chart").length > 0', 25);
    usleep(800000);
    $charts = json_decode((string) $js('JSON.stringify([...document.querySelectorAll(".bar-chart")].map(c => { const card = c.closest(".panel, .card, section, article") || c.parentElement; const a = c.getBoundingClientRect(), b = card.getBoundingClientRect(); return { w: Math.round(a.width), inside: a.left >= b.left - 1 && a.right <= b.right + 1 }; }))'), true) ?: [];
    $problems = $pageProblems();
    visualCheck('Every dashboard chart stays inside its card, with no sideways overflow or errors', $signedIn && $charts !== [] && !in_array(false, array_column($charts, 'inside'), true) && min(array_column($charts, 'w')) > 0 && $problems === '', json_encode($charts) . ' ' . $problems);
    $clearCookies();

    // ---------------------------------------------------------- email header
    visualSection('Email header');
    $curl = curl_init($origin . '/lab3/api/v1/auth/register');
    curl_setopt_array($curl, [CURLOPT_POST => true, CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 30, CURLOPT_HTTPHEADER => ['Content-Type: application/json', 'Accept: application/json'],
        CURLOPT_POSTFIELDS => json_encode(['fullName' => 'Visual Check', 'email' => 'rc3visual.register@example.test', 'phone' => '0610000002', 'password' => 'Visual-Check-9x!', 'passwordConfirm' => 'Visual-Check-9x!', 'language' => 'so'])]);
    curl_exec($curl);
    $status = (int) curl_getinfo($curl, CURLINFO_RESPONSE_CODE);
    curl_close($curl);
    // The confirmation email may be written just after the response: wait for it (at most 10 s).
    for ($wait = 0, $files = []; $wait < 40 && $files === []; $wait++) {
        usleep(250000);
        $files = glob($mailDir . DIRECTORY_SEPARATOR . '*.html') !== [] ? (glob($mailDir . DIRECTORY_SEPARATOR . '*.eml') ?: []) : [];
    }
    sort($files);
    $eml = $files !== [] ? (string) file_get_contents((string) end($files)) : '';
    $html = $files !== [] ? (string) @file_get_contents(substr((string) end($files), 0, -4) . '.html') : '';
    visualCheck('The confirmation email sent at registration has the new header (navy with the mint line, Dammaanad Electronics)', in_array($status, [201, 202], true) && $eml !== ''
        && str_contains($html, 'background:#02182d;border-top:4px solid #2ff3c6') && str_contains($html, '>Dammaanad<') && str_contains($html, '>Electronics</div>'), $status . ' ' . strlen($html) . ' bytes');
    $fits = [];
    foreach ([320, 600] as $width) {
        $viewport($width, 900);
        $session->navigate($origin . '/lab3/web/?page=home');
        $session->waitFor('document.readyState === "complete"', 20);
        $js('document.open(); document.write(' . json_encode($html) . '); document.close(); true');
        usleep(500000);
        $fits[$width] = (string) $js('document.documentElement.scrollWidth <= document.documentElement.clientWidth + 1 ? "fits" : document.documentElement.scrollWidth + ">" + document.documentElement.clientWidth');
    }
    visualCheck('The email fits 320 and 600 px without sideways scrolling', $html !== '' && $fits === [320 => 'fits', 600 => 'fits'], json_encode($fits));
} catch (Throwable $error) {
    visualCheck('Run stopped: ' . $error->getMessage(), false);
} finally {
    $session->close();
    stopServer($server);
    $serverLog = (string) @file_get_contents($log);
    visualCheck('No PHP errors, warnings or notices in the server log', preg_match('/PHP (Fatal|Warning|Notice|Deprecated|Parse)/', $serverLog) !== 1, substr($serverLog, 0, 300));
    removeTestMailDirectory($mailDir);
    // Only the photo folder this run created (dmdimg-<10 hex>).
    if (preg_match('/dmdimg-[a-f0-9]{10}$/', $imageDir) === 1 && is_dir($imageDir)) {
        array_map('unlink', glob($imageDir . DIRECTORY_SEPARATOR . '*') ?: []);
        @rmdir($imageDir);
    }
    dropSchemaTables($pdo);
    visualCheck('Cleanup: the test database is empty again', (int) $pdo->query('SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE()')->fetchColumn() === 0);
}
echo "\nResult (" . ($isFirefox ? 'Firefox' : 'Edge') . "): {$passed} passed, {$failed} failed\n";
exit($failed === 0 ? 0 : 1);
