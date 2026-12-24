<?php
declare(strict_types=1);

require_once __DIR__ . '/../helpers/response.php';
require_once __DIR__ . '/../helpers/validation.php';
require_once __DIR__ . '/../helpers/statistics.php';
require_once __DIR__ . '/../middleware/roles.php';

/* Management reports: managers and administrators (staff have no report access). */
final class ReportController
{
    private const CATEGORIES = ['active', 'expired', 'revoked', 'transferred', 'claim-related'];

    public function __construct(private readonly PDO $pdo)
    {
    }

    public function warranties(): never
    {
        requireRole('manager', 'administrator');
        [$category, $where, $params, $claimJoin] = $this->reportFilters();
        $pagination = paginationParams();
        [$rows, $total] = paginatedQuery(
            $this->pdo,
            'SELECT COUNT(*) FROM warranties w' . $claimJoin . $where,
            $this->reportSelect($category) . $claimJoin . $where . $this->reportOrder($category),
            $params,
            $pagination
        );
        sendSuccess(200, array_map(fn (array $row): array => $this->withStatus($row), $rows), paginationMeta($pagination, $total));
    }

    /**
     * GET /reports/warranties/export?category&from&to&lang (Phase 5D): every
     * matching row as a CSV download, streamed in chunks so memory stays
     * bounded however many rows there are. Same roles, filters and order as
     * GET /reports/warranties. The rows come from one consistent database
     * snapshot, so a record written during the download can neither appear
     * twice nor push another row out. Cells that a spreadsheet would run as a
     * formula are prefixed with an apostrophe.
     */
    public function exportWarranties(): never
    {
        requireRole('manager', 'administrator');
        [$category, $where, $params, $claimJoin] = $this->reportFilters();
        $language = $_GET['lang'] ?? 'en';
        if (!is_string($language) || !in_array($language, ['en', 'so'], true)) {
            validateFields([['field' => 'lang', 'code' => 'INVALID_VALUE', 'message' => 'Use en or so.']]);
        }
        // The download can take a while: release the session lock so the
        // person's other requests in this browser are not held up.
        session_write_close();
        // If the person cancels or loses the connection, stop at the next
        // chunk boundary (connection_aborted below) and end the read-only
        // transaction cleanly, instead of PHP stopping mid-write.
        ignore_user_abort(true);
        $started = microtime(true);

        $this->pdo->exec('SET SESSION TRANSACTION ISOLATION LEVEL REPEATABLE READ');
        $this->pdo->exec('START TRANSACTION WITH CONSISTENT SNAPSHOT, READ ONLY');
        $count = $this->pdo->prepare('SELECT COUNT(*) FROM warranties w' . $claimJoin . $where);
        $count->execute($params);
        $total = (int) $count->fetchColumn();

        $filename = $this->exportFilename($category, $params);
        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename="' . $filename . '"');
        header('Cache-Control: no-store');
        header('X-Content-Type-Options: nosniff');
        header('X-Accel-Buffering: no');
        header('X-Export-Row-Count: ' . $total);
        header('Access-Control-Expose-Headers: Content-Disposition, X-Export-Row-Count');
        while (ob_get_level() > 0) {
            ob_end_flush();
        }

        $written = 0;
        $chunks = 0;
        $querySeconds = 0.0;
        try {
            echo "\u{FEFF}", self::csvLine($this->exportHeaders($category, $language));
            $claimRelated = $category === 'claim-related';
            $after = null;
            $chunkSize = self::EXPORT_CHUNK_ROWS;
            do {
                $queryStarted = microtime(true);
                $rows = $claimRelated
                    ? $this->claimExportChunk($category, $claimJoin, $where, $params, $after, $chunkSize)
                    : $this->warrantyExportChunk($category, $where, $params, $after === null ? null : $after[0], $chunkSize);
                $querySeconds += microtime(true) - $queryStarted;
                $buffer = '';
                foreach ($rows as $row) {
                    $buffer .= self::csvLine($this->exportRow($this->withStatus($row), $category, $language));
                }
                echo $buffer;
                $written += count($rows);
                $chunks++;
                if ($rows !== []) {
                    $last = $rows[count($rows) - 1];
                    $after = [(int) $last['id'], (int) ($last['claimId'] ?? 0)];
                }
                unset($rows, $buffer);
                flush();
                if (connection_aborted()) {
                    break;
                }
            } while ($written < $total && $chunks <= intdiv($total, $chunkSize) + 1);
            $this->pdo->exec('COMMIT');
            if ($written !== $total && !connection_aborted()) {
                throw new RuntimeException('Row count changed during the export.');
            }
        } catch (Throwable $exception) {
            // Headers are already sent: end the file with a marker the web app
            // recognises, so an incomplete file is never mistaken for a full one.
            echo "\r\n", self::csvLine([self::EXPORT_INCOMPLETE_MARKER]);
            error_log('[Dammaanad API ' . requestId() . '] CSV export stopped after ' . $written . ' of ' . $total . ' rows: ' . get_class($exception));
        }
        if (APP_ENV === 'test') {
            // Measurements for tests/export_performance.php (test server only).
            error_log(sprintf(
                '[Dammaanad export] category=%s rows=%d of %d chunks=%d peak_memory_bytes=%d seconds=%.3f aborted=%d query_seconds=%.3f',
                $category, $written, $total, $chunks, memory_get_peak_usage(true), microtime(true) - $started, connection_aborted() ? 1 : 0, $querySeconds
            ));
        }
        exit;
    }

    /** Text the web app looks for at the end of a download to detect an interrupted export. */
    public const EXPORT_INCOMPLETE_MARKER = '# EXPORT INCOMPLETE: the download stopped early. Download the file again.';
    private const EXPORT_CHUNK_ROWS = 1000;

    /** @return array{0:string,1:string,2:array<string,string>,3:string} category, WHERE clause, parameters, claim join */
    private function reportFilters(): array
    {
        $category = $_GET['category'] ?? null;
        if (!is_string($category) || !in_array($category, self::CATEGORIES, true)) {
            validateFields([['field' => 'category', 'code' => 'INVALID_VALUE', 'message' => 'Use active, expired, revoked, transferred, or claim-related.']]);
        }
        $filters = [];
        $params = [];
        if ($category !== 'claim-related') {
            $filters[] = warrantyStatusSql('w', $category);
        } else {
            $filters[] = 'EXISTS (SELECT 1 FROM claims cl WHERE cl.warranty_id = w.id)';
        }
        if (isset($_GET['from'])) {
            $filters[] = 'w.coverage_start >= :date_from';
            $params['date_from'] = validDate($_GET['from'], 'from');
        }
        if (isset($_GET['to'])) {
            $filters[] = 'w.coverage_start <= :date_to';
            $params['date_to'] = validDate($_GET['to'], 'to');
        }
        if (isset($params['date_from'], $params['date_to']) && $params['date_from'] > $params['date_to']) {
            validateFields([['field' => 'dateRange', 'code' => 'INVALID_RANGE', 'message' => 'from must not be after to.']]);
        }
        $claimJoin = $category === 'claim-related' ? ' JOIN claims cl ON cl.warranty_id = w.id' : '';
        return [$category, ' WHERE ' . implode(' AND ', $filters), $params, $claimJoin];
    }

    /**
     * One export chunk of a warranty category, newest first. Two statements,
     * measured in Phase 5D: a join with ORDER BY ... LIMIT let MariaDB sort
     * every remaining row for each chunk (50,000 rows took about 25 s, and
     * worse with stale table statistics). Instead the chunk's ids come from the
     * primary key alone (an ordered range scan that stops after $size matches),
     * then the details are joined for that id range only. Both run inside the
     * export's consistent snapshot, so the range holds exactly those rows.
     */
    private function warrantyExportChunk(string $category, string $where, array $params, ?int $afterId, int $size): array
    {
        $keyset = $afterId === null ? '' : ' AND w.id < :after_w';
        $ids = $this->pdo->prepare('SELECT w.id FROM warranties w FORCE INDEX (PRIMARY)' . $where . $keyset . ' ORDER BY w.id DESC LIMIT ' . $size);
        $ids->execute($afterId === null ? $params : $params + ['after_w' => $afterId]);
        $chunk = array_map('intval', $ids->fetchAll(PDO::FETCH_COLUMN));
        if ($chunk === []) {
            return [];
        }
        $details = $this->pdo->prepare(
            $this->reportSelect($category, true) . $where . ' AND w.id BETWEEN :chunk_low AND :chunk_high' . $this->reportOrder($category)
        );
        $details->execute($params + ['chunk_low' => $chunk[count($chunk) - 1], 'chunk_high' => $chunk[0]]);
        $rows = $details->fetchAll();
        if (array_map(static fn (array $row): int => (int) $row['id'], $rows) !== $chunk) {
            throw new RuntimeException('Export chunk rows did not match their ids.');
        }
        return $rows;
    }

    /**
     * One export chunk of the claim-related report (one row per claim, newest
     * warranty then newest claim), by keyset paging. Claims are far fewer than
     * warranties; the optimiser's own plan is kept.
     */
    private function claimExportChunk(string $category, string $claimJoin, string $where, array $params, ?array $after, int $size): array
    {
        $keyset = '';
        if ($after !== null) {
            $keyset = ' AND (w.id < :after_w OR (w.id = :after_w2 AND cl.id < :after_c))';
            $params += ['after_w' => $after[0], 'after_w2' => $after[0], 'after_c' => $after[1]];
        }
        $statement = $this->pdo->prepare($this->reportSelect($category) . $claimJoin . $where . $keyset . $this->reportOrder($category) . ' LIMIT ' . $size);
        $statement->execute($params);
        return $statement->fetchAll();
    }

    /** $primaryKeyOrder: read warranties newest first by primary key (export chunks). */
    private function reportSelect(string $category, bool $primaryKeyOrder = false): string
    {
        return 'SELECT ' . ($primaryKeyOrder ? 'STRAIGHT_JOIN ' : '') . 'w.id, w.customer_id AS customerId, c.full_name AS customerName,
                    p.sku, p.brand, p.model, p.category, pi.serial_number AS serialNumber, pi.imei,
                    w.purchase_date AS purchaseDate, w.coverage_start AS coverageStart, w.expires_on AS expiresOn,
                    w.revoked_at AS revokedAt, ' . warrantyTransferredAtSql('w') . ' AS transferredAt' .
            ($category === 'claim-related' ? ', cl.id AS claimId, cl.status AS claimStatus' : '') .
            ' FROM warranties w' . ($primaryKeyOrder ? ' FORCE INDEX (PRIMARY)' : '') . '
              JOIN customers c ON c.id = w.customer_id
              JOIN product_items pi ON pi.id = w.product_item_id
              JOIN products p ON p.id = pi.product_id';
    }

    /** Stable order: a claim-related report has one row per claim, so the claim id breaks ties. */
    private function reportOrder(string $category): string
    {
        return $category === 'claim-related' ? ' ORDER BY w.id DESC, cl.id DESC' : ' ORDER BY w.id DESC';
    }

    private function withStatus(array $row): array
    {
        $row['status'] = warrantyStatus($row['expiresOn'], $row['revokedAt'], $row['transferredAt']);
        unset($row['revokedAt'], $row['transferredAt']);
        return $row;
    }

    private const EXPORT_LABELS = [
        'warranty' => ['Warranty', 'Dammaanad'], 'customer' => ['Customer', 'Macmiil'], 'sku' => ['SKU', 'SKU'],
        'brand' => ['Brand', 'Summad'], 'model' => ['Model', 'Nooc'], 'category' => ['Category', 'Qayb'],
        'serial' => ['Serial number', 'Lambarka taxanaha'], 'imei' => ['IMEI', 'IMEI'],
        'purchase' => ['Purchase date', 'Taariikhda iibka'], 'start' => ['Coverage start', 'Bilowga daboolista'],
        'expires' => ['Expires', 'Wuxuu dhacayaa'], 'status' => ['Status', 'Xaalad'],
        'claim' => ['Claim', 'Codsi'], 'claimStatus' => ['Claim status', 'Xaaladda codsiga'],
    ];
    private const STATUS_LABELS = [
        'active' => ['Active', 'Shaqaynaya'], 'expired' => ['Expired', 'Dhacay'], 'revoked' => ['Revoked', 'La buriyey'],
        'transferred' => ['Transferred', 'La wareejiyey'], 'submitted' => ['Submitted', 'La gudbiyey'],
        'approved' => ['Approved', 'La oggolaaday'], 'rejected' => ['Rejected', 'La diiday'],
        'in_repair' => ['In repair', 'Dayactir ku jira'], 'resolved' => ['Resolved', 'La xalliyey'], 'closed' => ['Closed', 'La xiray'],
    ];

    private function exportHeaders(string $category, string $language): array
    {
        $index = $language === 'so' ? 1 : 0;
        $keys = ['warranty', 'customer', 'sku', 'brand', 'model', 'category', 'serial', 'imei', 'purchase', 'start', 'expires', 'status'];
        if ($category === 'claim-related') {
            array_push($keys, 'claim', 'claimStatus');
        }
        return array_map(static fn (string $key): string => self::EXPORT_LABELS[$key][$index], $keys);
    }

    private function exportRow(array $row, string $category, string $language): array
    {
        $index = $language === 'so' ? 1 : 0;
        $status = static fn (?string $value): string => $value === null ? '' : (self::STATUS_LABELS[$value][$index] ?? $value);
        // Reference numbers match the web app (W-000001, CLM-000001).
        $cells = [
            'W-' . str_pad((string) $row['id'], 6, '0', STR_PAD_LEFT), $row['customerName'], $row['sku'], $row['brand'],
            $row['model'], $row['category'], $row['serialNumber'], $row['imei'], $row['purchaseDate'], $row['coverageStart'],
            $row['expiresOn'], $status($row['status']),
        ];
        if ($category === 'claim-related') {
            $cells[] = isset($row['claimId']) ? 'CLM-' . str_pad((string) $row['claimId'], 6, '0', STR_PAD_LEFT) : '';
            $cells[] = $status($row['claimStatus'] ?? null);
        }
        return $cells;
    }

    /** One CSV record: every cell quoted, quotes doubled, CRLF line end (RFC 4180, opens cleanly in Excel). */
    public static function csvLine(array $cells): string
    {
        $quoted = array_map(static function (mixed $value): string {
            $text = $value === null ? '' : (string) $value;
            // Spreadsheet formula injection: text starting with = + - @ tab or CR
            // is stored as text by prefixing an apostrophe.
            if ($text !== '' && strpbrk($text[0], "=+-@\t\r") !== false) {
                $text = "'" . $text;
            }
            return '"' . str_replace('"', '""', $text) . '"';
        }, $cells);
        return implode(',', $quoted) . "\r\n";
    }

    private function exportFilename(string $category, array $params): string
    {
        $range = isset($params['date_from']) || isset($params['date_to'])
            ? '_' . ($params['date_from'] ?? 'start') . '_to_' . ($params['date_to'] ?? 'today')
            : '_all-dates';
        return 'dammaanad-' . $category . '-warranties' . $range . '_' . gmdate('Ymd-His') . 'Z.csv';
    }

    /**
     * GET /reports/summary?from&to: record counts created in the range (default:
     * the last 12 months), status distributions and monthly registrations.
     */
    public function summary(): never
    {
        requireRole('manager', 'administrator');
        $range = statisticsRange();
        $range['filtered'] = true; // a summary always reports the selected range
        sendSuccess(200, [
            'range' => ['from' => $range['from'], 'to' => $range['to']],
            'warranties' => warrantyStatusCounts($this->pdo, null, $range),
            'claims' => claimStatusCounts($this->pdo, null, $range),
            'repairs' => repairStatusCounts($this->pdo, null, $range),
            'replacements' => replacementStatusCounts($this->pdo, null, $range),
            'monthlyRegistrations' => monthlyRegistrations($this->pdo, $range),
            'notes' => [
                'Counts include records created between from and to (inclusive).',
                'Warranty status is evaluated today, not on the date the warranty was created.',
            ],
        ]);
    }
}
