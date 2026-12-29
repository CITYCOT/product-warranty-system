<?php
declare(strict_types=1);

// Command-line only: never runs through a web server.
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

/*
 * Test-only helpers (Lab 06 Phase 5B) for tests/print_check.php and
 * tests/keyboard_check.php:
 *   - EdgeSession: starts headless Microsoft Edge with a throw-away profile and
 *     talks to it over the Chrome DevTools Protocol (a minimal WebSocket client;
 *     no extra software). Only the Edge process started here is stopped.
 *   - FirefoxSession (Phase 5B): the same for Mozilla Firefox over WebDriver
 *     BiDi (--remote-debugging-port), with its own throw-away profile and
 *     -no-remote, so a Firefox the person already has open is never touched.
 *   - pdfInspect(): reads a PDF produced by the browser: page count, the real
 *     MediaBox of every page and the text on each page (FlateDecode content and
 *     ToUnicode maps), so page size, headings and row splits can be checked.
 */

/** Minimal WebSocket client (text frames, client masking) shared by both browser sessions. */
trait WebSocketTransport
{
    /** @var resource|null */
    private $socket = null;

    private function connect(string $url): void
    {
        $parts = parse_url($url);
        $this->socket = @stream_socket_client('tcp://' . $parts['host'] . ':' . $parts['port'], $errno, $error, 10);
        if (!$this->socket) {
            throw new RuntimeException('browser connection failed: ' . $error);
        }
        $key = base64_encode(random_bytes(16));
        fwrite($this->socket, "GET {$parts['path']} HTTP/1.1\r\nHost: {$parts['host']}:{$parts['port']}\r\nUpgrade: websocket\r\n"
            . "Connection: Upgrade\r\nSec-WebSocket-Key: {$key}\r\nSec-WebSocket-Version: 13\r\n\r\n");
        $response = '';
        while (!str_contains($response, "\r\n\r\n")) {
            $chunk = fread($this->socket, 1);
            if ($chunk === '' || $chunk === false) {
                throw new RuntimeException('browser handshake failed.');
            }
            $response .= $chunk;
        }
        if (!preg_match('#^HTTP/1\.1 101#', $response)) {
            throw new RuntimeException('browser refused the WebSocket upgrade.');
        }
    }

    private function writeFrame(string $payload): void
    {
        $length = strlen($payload);
        $header = chr(0x81);
        if ($length < 126) {
            $header .= chr(0x80 | $length);
        } elseif ($length < 65536) {
            $header .= chr(0x80 | 126) . pack('n', $length);
        } else {
            $header .= chr(0x80 | 127) . pack('J', $length);
        }
        $mask = random_bytes(4);
        $masked = $payload ^ substr(str_repeat($mask, intdiv($length, 4) + 1), 0, $length);
        $frame = $header . $mask . $masked;
        for ($written = 0; $written < strlen($frame);) {
            $count = fwrite($this->socket, substr($frame, $written));
            if ($count === false || $count === 0) {
                throw new RuntimeException('browser connection closed while writing.');
            }
            $written += $count;
        }
    }

    private function readExact(int $length, float $deadline): string
    {
        $data = '';
        while (strlen($data) < $length) {
            $remaining = $deadline - microtime(true);
            if ($remaining <= 0) {
                throw new RuntimeException('Timed out waiting for the browser.');
            }
            $read = [$this->socket];
            $write = $except = null;
            if (stream_select($read, $write, $except, (int) $remaining, (int) (($remaining - (int) $remaining) * 1e6)) === 0) {
                continue;
            }
            $chunk = fread($this->socket, $length - strlen($data));
            if ($chunk === false || ($chunk === '' && feof($this->socket))) {
                throw new RuntimeException('browser connection closed.');
            }
            $data .= $chunk;
        }
        return $data;
    }

    private function readMessage(float $deadline): string
    {
        $message = '';
        while (true) {
            $head = unpack('C2', $this->readExact(2, $deadline));
            $final = ($head[1] & 0x80) !== 0;
            $opcode = $head[1] & 0x0f;
            $length = $head[2] & 0x7f;
            if ($length === 126) {
                $length = unpack('n', $this->readExact(2, $deadline))[1];
            } elseif ($length === 127) {
                $length = unpack('J', $this->readExact(8, $deadline))[1];
            }
            $payload = $length > 0 ? $this->readExact($length, $deadline) : '';
            if ($opcode === 0x9) {
                continue; // ping: browser does not require a pong for short sessions
            }
            if ($opcode === 0x8) {
                throw new RuntimeException('browser closed the connection.');
            }
            $message .= $payload;
            if ($final) {
                return $message;
            }
        }
    }
}

final class EdgeSession
{
    use WebSocketTransport;

    /** @var resource|null */
    private $process = null;
    private int $nextId = 0;
    private array $events = [];
    private string $profile;

    public function __construct(string $edge, int $width = 1280, int $height = 900)
    {
        $port = random_int(20000, 29999);
        $this->profile = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'dmd-cdp-' . bin2hex(random_bytes(4));
        mkdir($this->profile);
        $this->process = proc_open([
            $edge, '--headless=new', '--disable-gpu', '--no-first-run', '--no-default-browser-check',
            '--remote-debugging-port=' . $port, '--remote-allow-origins=*', '--user-data-dir=' . $this->profile,
            '--window-size=' . $width . ',' . $height, 'about:blank',
        ], [0 => ['pipe', 'r'], 1 => ['file', 'NUL', 'w'], 2 => ['file', 'NUL', 'w']], $pipes);
        $target = null;
        for ($i = 0; $i < 100 && $target === null; $i++) {
            usleep(150000);
            $list = @file_get_contents('http://127.0.0.1:' . $port . '/json/list');
            foreach (json_decode((string) $list, true) ?: [] as $entry) {
                if (($entry['type'] ?? '') === 'page' && isset($entry['webSocketDebuggerUrl'])) {
                    $target = $entry['webSocketDebuggerUrl'];
                    break;
                }
            }
        }
        if ($target === null) {
            $this->close();
            throw new RuntimeException('Edge did not open a browser page target.');
        }
        $this->connect($target);
        $this->send('Page.enable');
        $this->send('Runtime.enable');
    }

    /** Sends one browser command and returns its result (events are queued). */
    public function send(string $method, array $params = [], float $timeout = 90): array
    {
        $id = ++$this->nextId;
        $this->writeFrame((string) json_encode(['id' => $id, 'method' => $method, 'params' => (object) $params]));
        $deadline = microtime(true) + $timeout;
        while (true) {
            $message = json_decode($this->readMessage($deadline), true);
            if (($message['id'] ?? null) === $id) {
                if (isset($message['error'])) {
                    throw new RuntimeException($method . ': ' . ($message['error']['message'] ?? 'error'));
                }
                return $message['result'] ?? [];
            }
            if (isset($message['method'])) {
                $this->events[] = $message;
            }
        }
    }

    public function navigate(string $url, float $timeout = 30): void
    {
        $this->events = [];
        $this->send('Page.navigate', ['url' => $url]);
        $deadline = microtime(true) + $timeout;
        while (microtime(true) < $deadline) {
            foreach ($this->events as $event) {
                if ($event['method'] === 'Page.loadEventFired') {
                    return;
                }
            }
            $message = json_decode($this->readMessage($deadline), true);
            if (isset($message['method'])) {
                $this->events[] = $message;
            }
        }
        throw new RuntimeException('Page did not load: ' . $url);
    }

    /** Evaluates JavaScript in the page (promises awaited) and returns the value. */
    public function evaluate(string $expression, float $timeout = 60): mixed
    {
        $result = $this->send('Runtime.evaluate', ['expression' => $expression, 'awaitPromise' => true, 'returnByValue' => true], $timeout);
        if (isset($result['exceptionDetails'])) {
            throw new RuntimeException('Script error: ' . ($result['exceptionDetails']['exception']['description'] ?? $result['exceptionDetails']['text'] ?? '?'));
        }
        return $result['result']['value'] ?? null;
    }

    /** Polls a JavaScript condition until it is truthy; returns its last value. */
    public function waitFor(string $condition, float $timeout = 20): mixed
    {
        $deadline = microtime(true) + $timeout;
        do {
            $value = $this->evaluate('(() => { try { const v = (' . $condition . '); return v instanceof Node ? true : v; } catch { return false; } })()');
            if ($value) {
                return $value;
            }
            usleep(200000);
        } while (microtime(true) < $deadline);
        return $value;
    }

    /** Presses one key through the real browser input pipeline (not a synthetic DOM event). */
    public function press(string $key, int $modifiers = 0): void
    {
        $codes = ['Tab' => [9, 'Tab'], 'Enter' => [13, 'Enter'], 'Escape' => [27, 'Escape'], ' ' => [32, 'Space'], 'ArrowDown' => [40, 'ArrowDown'], 'ArrowUp' => [38, 'ArrowUp'], 'Home' => [36, 'Home'], 'End' => [35, 'End']];
        [$code, $name] = $codes[$key] ?? [0, $key];
        $base = ['key' => $key, 'code' => $name, 'windowsVirtualKeyCode' => $code, 'nativeVirtualKeyCode' => $code, 'modifiers' => $modifiers];
        // Once Tab has moved focus past the end of the page and back, headless Edge's
        // own focus handling keeps taking rawKeyDown arrows, Home and End before the
        // page sees them (Phase 6C: the dashboard Tab loop now wraps). keyDown still
        // goes through the same input pipeline and reaches the page.
        $type = in_array($key, ['Home', 'End', 'ArrowDown', 'ArrowUp'], true) ? 'keyDown' : 'rawKeyDown';
        $this->send('Input.dispatchKeyEvent', $base + ['type' => $type] + ($key === 'Enter' ? ['text' => "\r"] : ($key === ' ' ? ['text' => ' '] : [])));
        if ($key === 'Enter' || $key === ' ') {
            $this->send('Input.dispatchKeyEvent', $base + ['type' => 'char', 'text' => $key === 'Enter' ? "\r" : ' ']);
        }
        $this->send('Input.dispatchKeyEvent', $base + ['type' => 'keyUp']);
    }

    /** Prints the current page like the browser's Print / Save as PDF (CSS @page size honoured). */
    public function printToPdf(): string
    {
        $result = $this->send('Page.printToPDF', ['preferCSSPageSize' => true, 'printBackground' => true, 'displayHeaderFooter' => false], 120);
        return base64_decode((string) ($result['data'] ?? ''), true) ?: '';
    }

    public function close(): void
    {
        if ($this->socket) {
            try {
                $this->writeFrame((string) json_encode(['id' => ++$this->nextId, 'method' => 'Browser.close']));
            } catch (Throwable) {
                // already gone
            }
            @fclose($this->socket);
            $this->socket = null;
        }
        if (is_resource($this->process)) {
            $status = proc_get_status($this->process);
            usleep(500000);
            if (($status['running'] ?? false) && PHP_OS_FAMILY === 'Windows' && !empty($status['pid'])) {
                exec('taskkill /F /T /PID ' . (int) $status['pid'] . ' >NUL 2>&1');
            }
            proc_close($this->process);
            $this->process = null;
        }
        if (str_starts_with(basename($this->profile), 'dmd-cdp-') && is_dir($this->profile)) {
            usleep(500000);
            $items = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($this->profile, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST);
            foreach ($items as $item) {
                $item->isDir() && !$item->isLink() ? @rmdir($item->getPathname()) : @unlink($item->getPathname());
            }
            @rmdir($this->profile);
        }
    }

    public function __destruct()
    {
        $this->close();
    }
}

/**
 * Mozilla Firefox over WebDriver BiDi. Offers the subset of EdgeSession the
 * Phase 5B checks need: navigate, evaluate, waitFor, press, setViewport and
 * printToPdf (WebDriver print on A4 paper). Firefox runs headless with a new
 * profile and -no-remote; only the process started here is stopped.
 */
final class FirefoxSession
{
    use WebSocketTransport;

    /** @var resource|null */
    private $process = null;
    private int $nextId = 0;
    private string $profile;
    private string $context = '';

    /**
     * $prefs: extra profile preferences (name => bool|int|string), for example
     * RC4's "the operating system asks for dark mode" check. Profile only; no
     * system setting is changed.
     */
    public function __construct(string $firefox, int $width = 1366, int $height = 900, array $prefs = [])
    {
        $port = random_int(20000, 29999);
        $this->profile = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'dmd-cdp-ff-' . bin2hex(random_bytes(4));
        mkdir($this->profile);
        $extra = [];
        foreach ($prefs as $name => $value) {
            $extra[] = 'user_pref(' . json_encode((string) $name) . ', ' . json_encode($value) . ');';
        }
        // Profile preferences only (no system settings): no first-run pages, no update checks, no telemetry.
        file_put_contents($this->profile . DIRECTORY_SEPARATOR . 'user.js', implode("\n", array_merge([
            'user_pref("browser.shell.checkDefaultBrowser", false);',
            'user_pref("browser.aboutwelcome.enabled", false);',
            'user_pref("browser.startup.homepage_override.mstone", "ignore");',
            'user_pref("datareporting.policy.dataSubmissionEnabled", false);',
            'user_pref("toolkit.telemetry.reportingpolicy.firstRun", false);',
            'user_pref("app.update.disabledForTesting", true);',
        ], $extra)) . "\n");
        $this->process = proc_open([
            $firefox, '--headless', '--no-remote', '--profile', $this->profile,
            '--remote-debugging-port=' . $port, '--window-size=' . $width . ',' . $height, 'about:blank',
        ], [0 => ['pipe', 'r'], 1 => ['file', 'NUL', 'w'], 2 => ['file', 'NUL', 'w']], $pipes);
        $connected = false;
        for ($i = 0; $i < 120 && !$connected; $i++) {
            usleep(250000);
            try {
                $this->connect('ws://127.0.0.1:' . $port . '/session');
                $connected = true;
            } catch (Throwable) {
                if ($this->socket) {
                    @fclose($this->socket);
                    $this->socket = null;
                }
            }
        }
        if (!$connected) {
            $this->close();
            throw new RuntimeException('Firefox did not open a WebDriver BiDi endpoint.');
        }
        $this->send('session.new', ['capabilities' => ['alwaysMatch' => ['acceptInsecureCerts' => false]]]);
        // Right after session.new, Firefox may not have opened its first window yet
        // (getTree lists no context, or lists one that is being replaced). Wait for
        // a usable context; after 5 s ask for a new window. A context counts as
        // usable once the viewport can be set on it.
        $started = microtime(true);
        $lastError = '';
        while (true) {
            try {
                $tree = $this->send('browsingContext.getTree', []);
                $this->context = (string) ($tree['contexts'][0]['context'] ?? '');
                if ($this->context === '' && microtime(true) - $started > 5) {
                    $created = $this->send('browsingContext.create', ['type' => 'window']);
                    $this->context = (string) ($created['context'] ?? '');
                }
                if ($this->context !== '') {
                    $this->setViewport($width, $height);
                    return;
                }
            } catch (RuntimeException $error) {
                $lastError = $error->getMessage();
                $this->context = '';
            }
            if (microtime(true) - $started > 30) {
                $this->close();
                throw new RuntimeException('Firefox opened no usable browsing context' . ($lastError !== '' ? ': ' . $lastError : ''));
            }
            usleep(250000);
        }
    }

    public function version(): string
    {
        return (string) $this->evaluate('navigator.userAgent');
    }

    /** Sends one BiDi command and returns its result (events are ignored). */
    public function send(string $method, array $params = [], float $timeout = 90): array
    {
        $id = ++$this->nextId;
        $this->writeFrame((string) json_encode(['id' => $id, 'method' => $method, 'params' => (object) $params]));
        $deadline = microtime(true) + $timeout;
        while (true) {
            $message = json_decode($this->readMessage($deadline), true);
            if (($message['id'] ?? null) === $id) {
                if (($message['type'] ?? '') === 'error') {
                    throw new RuntimeException($method . ': ' . ($message['error'] ?? 'error') . ' ' . ($message['message'] ?? ''));
                }
                return $message['result'] ?? [];
            }
        }
    }

    public function navigate(string $url, float $timeout = 60): void
    {
        $this->send('browsingContext.navigate', ['context' => $this->context, 'url' => $url, 'wait' => 'complete'], $timeout);
    }

    public function setViewport(int $width, int $height): void
    {
        $this->send('browsingContext.setViewport', ['context' => $this->context, 'viewport' => ['width' => $width, 'height' => $height]]);
    }

    public function evaluate(string $expression, float $timeout = 60): mixed
    {
        $result = $this->send('script.evaluate', [
            'expression' => $expression, 'target' => ['context' => $this->context], 'awaitPromise' => true,
            'resultOwnership' => 'none', 'serializationOptions' => ['maxObjectDepth' => 20],
        ], $timeout);
        if (($result['type'] ?? '') === 'exception') {
            throw new RuntimeException('Script error: ' . ($result['exceptionDetails']['text'] ?? '?'));
        }
        return self::value($result['result'] ?? ['type' => 'undefined']);
    }

    /** Polls a JavaScript condition until it is truthy; returns its last value. */
    public function waitFor(string $condition, float $timeout = 20): mixed
    {
        $deadline = microtime(true) + $timeout;
        do {
            $value = $this->evaluate('(() => { try { const v = (' . $condition . '); return v instanceof Node ? true : v; } catch { return false; } })()');
            if ($value) {
                return $value;
            }
            usleep(250000);
        } while (microtime(true) < $deadline);
        return $value;
    }

    /** Presses one key through Firefox's real input pipeline (WebDriver key actions). */
    public function press(string $key): void
    {
        $codes = ['Tab' => "\u{E004}", 'Enter' => "\u{E007}", 'Escape' => "\u{E00C}", ' ' => ' ', 'ArrowDown' => "\u{E015}", 'ArrowUp' => "\u{E013}"];
        $value = $codes[$key] ?? $key;
        $this->send('input.performActions', ['context' => $this->context, 'actions' => [[
            'type' => 'key', 'id' => 'keyboard', 'actions' => [['type' => 'keyDown', 'value' => $value], ['type' => 'keyUp', 'value' => $value]],
        ]]]);
    }

    /** Prints the page with Firefox's own print engine on A4 paper (210 x 297 mm); page margins come from the page's CSS. */
    public function printToPdf(): string
    {
        $result = $this->send('browsingContext.print', [
            'context' => $this->context, 'background' => true, 'orientation' => 'portrait',
            'page' => ['width' => 21.0, 'height' => 29.7], 'margin' => ['top' => 0, 'bottom' => 0, 'left' => 0, 'right' => 0],
        ], 120);
        return base64_decode((string) ($result['data'] ?? ''), true) ?: '';
    }

    public function close(): void
    {
        if ($this->socket) {
            try {
                $this->writeFrame((string) json_encode(['id' => ++$this->nextId, 'method' => 'browser.close', 'params' => (object) []]));
                usleep(800000);
            } catch (Throwable) {
                // already gone
            }
            @fclose($this->socket);
            $this->socket = null;
        }
        if (is_resource($this->process)) {
            $status = proc_get_status($this->process);
            if (($status['running'] ?? false) && PHP_OS_FAMILY === 'Windows' && !empty($status['pid'])) {
                exec('taskkill /F /T /PID ' . (int) $status['pid'] . ' >NUL 2>&1');
            }
            proc_close($this->process);
            $this->process = null;
        }
        if (str_starts_with(basename($this->profile), 'dmd-cdp-ff-') && is_dir($this->profile)) {
            usleep(800000);
            $items = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($this->profile, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST);
            foreach ($items as $item) {
                $item->isDir() && !$item->isLink() ? @rmdir($item->getPathname()) : @unlink($item->getPathname());
            }
            @rmdir($this->profile);
        }
    }

    public function __destruct()
    {
        $this->close();
    }

    /** Converts a BiDi remote value into plain PHP values (DOM nodes and other handles become true). */
    private static function value(array $remote): mixed
    {
        $value = $remote['value'] ?? null;
        switch ($remote['type'] ?? 'undefined') {
            case 'undefined':
            case 'null':
                return null;
            case 'string':
            case 'boolean':
            case 'date':
            case 'bigint':
                return $value;
            case 'number':
                return is_string($value) ? ($value === '-0' ? 0 : NAN) : $value;
            case 'array':
            case 'set':
                return array_map([self::class, 'value'], $value ?? []);
            case 'object':
            case 'map':
                $out = [];
                foreach ($value ?? [] as [$key, $item]) {
                    $out[is_array($key) ? (string) self::value($key) : (string) $key] = self::value($item);
                }
                return $out;
            default:
                return true;
        }
    }
}

/**
 * Reads a browser-made PDF. Returns ['pages' => [['width' => pt, 'height' => pt,
 * 'text' => string], ...]]. Supports the uncompressed object layout and the
 * FlateDecode streams that Chromium writes; not a general PDF parser.
 */
function pdfInspect(string $pdf): array
{
    preg_match_all('/(?<![0-9])(\d+)\s+0\s+obj\b/', $pdf, $matches, PREG_OFFSET_CAPTURE);
    $objects = [];
    foreach ($matches[1] as $index => [$number, $offset]) {
        $start = $matches[0][$index][1] + strlen($matches[0][$index][0]);
        $end = strpos($pdf, 'endobj', $start);
        $objects[(int) $number] = substr($pdf, $start, ($end === false ? strlen($pdf) : $end) - $start);
    }
    $dictionary = static function (string $body): string {
        $position = strpos($body, 'stream');
        return $position === false ? $body : substr($body, 0, $position);
    };
    $stream = static function (string $body) use ($dictionary): string {
        $position = strpos($body, 'stream');
        if ($position === false) {
            return '';
        }
        // The data starts after the end-of-line that follows "stream" and is
        // exactly /Length bytes long. Never trim it: compressed data may itself
        // end in a CR or LF byte.
        $data = substr($body, $position + 6);
        $data = str_starts_with($data, "\r\n") ? substr($data, 2) : (str_starts_with($data, "\n") || str_starts_with($data, "\r") ? substr($data, 1) : $data);
        if (preg_match('#/Length\s+(\d+)(?!\s+\d+\s+R)#', $dictionary($body), $length) === 1) {
            $data = substr($data, 0, (int) $length[1]);
        } else {
            $data = rtrim(substr($data, 0, (int) strrpos($data, 'endstream')), "\r\n");
        }
        if (str_contains($dictionary($body), '/FlateDecode')) {
            $inflated = @gzuncompress($data);
            return $inflated === false ? '' : $inflated;
        }
        return $data;
    };
    $resolve = static fn (string $text): array => preg_match_all('/(\d+)\s+0\s+R/', $text, $refs) ? array_map('intval', $refs[1]) : [];

    // Page order from the page tree.
    $root = null;
    foreach ($objects as $number => $body) {
        if (preg_match('#/Type\s*/Pages\b#', $dictionary($body)) && !preg_match('#/Parent\s#', $dictionary($body))) {
            $root = $number;
            break;
        }
    }
    $pages = [];
    $walk = static function (int $number, ?string $inheritedBox) use (&$walk, &$pages, $objects, $dictionary, $resolve): void {
        $dict = $dictionary($objects[$number] ?? '');
        $box = preg_match('#/MediaBox\s*\[([^\]]+)\]#', $dict, $m) ? $m[1] : $inheritedBox;
        if (preg_match('#/Type\s*/Pages\b#', $dict)) {
            if (preg_match('#/Kids\s*\[([^\]]*)\]#', $dict, $kids)) {
                foreach ($resolve($kids[1]) as $kid) {
                    $walk($kid, $box);
                }
            }
            return;
        }
        $pages[] = ['object' => $number, 'box' => $box];
    };
    if ($root !== null) {
        $walk($root, null);
    }

    $cmaps = [];
    $toUnicode = static function (int $fontObject) use (&$cmaps, $objects, $dictionary, $stream): array {
        if (isset($cmaps[$fontObject])) {
            return $cmaps[$fontObject];
        }
        $map = [];
        if (preg_match('#/ToUnicode\s+(\d+)\s+0\s+R#', $dictionary($objects[$fontObject] ?? ''), $m)) {
            $cmap = $stream($objects[(int) $m[1]] ?? '');
            if (preg_match_all('/beginbfchar(.*?)endbfchar/s', $cmap, $blocks)) {
                foreach ($blocks[1] as $block) {
                    preg_match_all('/<([0-9A-Fa-f]+)>\s*<([0-9A-Fa-f]+)>/', $block, $pairs, PREG_SET_ORDER);
                    foreach ($pairs as [, $code, $unicode]) {
                        $map[strtoupper($code)] = mb_convert_encoding(hex2bin($unicode), 'UTF-8', 'UTF-16BE');
                    }
                }
            }
            if (preg_match_all('/beginbfrange(.*?)endbfrange/s', $cmap, $blocks)) {
                foreach ($blocks[1] as $block) {
                    preg_match_all('/<([0-9A-Fa-f]+)>\s*<([0-9A-Fa-f]+)>\s*(<[0-9A-Fa-f]+>|\[[^\]]*\])/', $block, $ranges, PREG_SET_ORDER);
                    foreach ($ranges as [, $low, $high, $target]) {
                        $width = strlen($low);
                        $targets = $target[0] === '[' ? (preg_match_all('/<([0-9A-Fa-f]+)>/', $target, $t) ? $t[1] : []) : null;
                        for ($code = hexdec($low), $i = 0; $code <= hexdec($high); $code++, $i++) {
                            $unicode = $targets !== null ? ($targets[$i] ?? '') : str_pad(dechex(hexdec(trim($target, '<>')) + $i), strlen(trim($target, '<>')), '0', STR_PAD_LEFT);
                            $map[strtoupper(str_pad(dechex($code), $width, '0', STR_PAD_LEFT))] = $unicode === '' ? '' : mb_convert_encoding(hex2bin(strlen($unicode) % 2 ? '0' . $unicode : $unicode), 'UTF-8', 'UTF-16BE');
                        }
                    }
                }
            }
        }
        return $cmaps[$fontObject] = $map;
    };

    $result = [];
    foreach ($pages as $page) {
        $numbers = array_map('floatval', preg_split('/\s+/', trim((string) $page['box'])) ?: []);
        $dict = $dictionary($objects[$page['object']] ?? '');
        // Fonts: /Resources may be inline or a reference; /Font likewise.
        $resources = preg_match('#/Resources\s+(\d+)\s+0\s+R#', $dict, $m) ? $dictionary($objects[(int) $m[1]] ?? '') : $dict;
        $fontDict = '';
        if (preg_match('#/Font\s+(\d+)\s+0\s+R#', $resources, $m)) {
            $fontDict = $dictionary($objects[(int) $m[1]] ?? '');
        } elseif (preg_match('#/Font\s*<<(.*?)>>#s', $resources, $m)) {
            $fontDict = $m[1];
        }
        $fonts = [];
        if (preg_match_all('#/([A-Za-z0-9_.+-]+)\s+(\d+)\s+0\s+R#', $fontDict, $entries, PREG_SET_ORDER)) {
            foreach ($entries as [, $name, $object]) {
                $fonts[$name] = (int) $object;
            }
        }
        $content = '';
        if (preg_match('#/Contents\s*(\[[^\]]*\]|\d+\s+0\s+R)#', $dict, $m)) {
            foreach ($resolve($m[1]) as $contentObject) {
                $content .= $stream($objects[$contentObject] ?? '') . "\n";
            }
        }
        $text = '';
        $map = [];
        preg_match_all('#/([A-Za-z0-9_.+-]+)\s+[-\d.]+\s+Tf|<([0-9A-Fa-f\s]+)>|\b(Td|TD|Tm|T\*|ET)\b#', $content, $tokens, PREG_SET_ORDER);
        foreach ($tokens as $token) {
            if (($token[1] ?? '') !== '') {
                $map = isset($fonts[$token[1]]) ? $toUnicode($fonts[$token[1]]) : [];
            } elseif (($token[2] ?? '') !== '') {
                $hex = strtoupper((string) preg_replace('/\s+/', '', $token[2]));
                $width = 4;
                foreach (array_keys($map) as $code) {
                    $width = strlen((string) $code);
                    break;
                }
                foreach (str_split($hex, $width) as $code) {
                    $text .= $map[$code] ?? '';
                }
            } else {
                $text .= ' ';
            }
        }
        $result[] = ['width' => ($numbers[2] ?? 0) - ($numbers[0] ?? 0), 'height' => ($numbers[3] ?? 0) - ($numbers[1] ?? 0), 'text' => $text];
    }
    return ['pages' => $result];
}
