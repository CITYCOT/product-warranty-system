# Warranty report CSV export

Phase 5D. Managers and administrators can download a warranty report as CSV
from **Reports → Warranty list**:

- **Download this page (CSV)** saves the rows on screen. The browser builds
  the file; nothing changed in Phase 5D.
- **Download all matching rows (CSV)** streams every row matching the current
  filters (report type and coverage-start date range) from the server. It
  replaced the earlier browser-side export, which stopped at 5,000 rows.
  While the download runs, the button shows progress ("Downloading… 1.2 MB
  received") and a **Cancel download** button. The status line then gives
  the file name and the row count, or says that nothing was saved.

API contract: [API_DESIGN.md, "Phase 5D contract changes"](API_DESIGN.md#phase-5d-contract-changes-24-december-2026).

## What the file contains

- UTF-8 with a byte-order mark, so Excel shows Somali and other non-ASCII text
  correctly when the file is double-clicked. Lines end with CRLF.
- A heading row in the interface language (`lang=en` or `so`), then one row per
  warranty, newest first. The claim-related report has one row per claim, newest
  claim first, and adds "Claim" and "Claim status".
- Columns: Warranty reference, Customer, SKU, Brand, Model, Category, Serial
  number, IMEI, Purchase date, Coverage start, Expires, Status. The file has
  the same fields as the on-screen report: no phone numbers, email addresses,
  QR codes or internal ids.
- Every cell is quoted, and quotes inside a value are doubled. Commas and line
  breaks inside a name stay in one cell.
- **Formula injection protection.** A value starting with `=`, `+`, `-`, `@`,
  a tab or a carriage return is written with a leading apostrophe
  (`'=HYPERLINK(…)`), so Excel, LibreOffice and Google Sheets show it as text
  instead of running it. Values people typed are otherwise exported unchanged.
- File name: `dammaanad-<report>-warranties_<from>_to_<to>_<UTC time>Z.csv`,
  or `…_all-dates_…` without a date filter.

## How it stays correct and light

- **Server-side permissions.** The API checks the role on every request: 401
  without a session, 403 for staff and customers. Hiding the button is not
  the protection.
- **One consistent snapshot.** The server counts the matching rows (sent as
  `X-Export-Row-Count`), then reads them inside the same read-only
  `REPEATABLE READ` transaction. Rows added or changed during the download do
  not appear, shift or repeat.
- **Chunks of 1,000 rows, keyset paging.** Each chunk's warranty ids come from
  the primary key alone, an ordered range scan that stops after 1,000 matches.
  The details are then joined for that id range only. The chunk is formatted,
  sent and flushed before the next is read, so server memory does not grow
  with the report size.
- **Why two statements.** The first version used a single join with
  `ORDER BY … LIMIT`. MariaDB then sorted every remaining row for each chunk,
  and 50,000 rows took about 25 s. Index hints helped (about 9 s) but depended
  on table statistics. The two-statement form reads each row once: about
  1.4 s for 50,000 rows on this machine.
- **Interrupted downloads.** If the person cancels or the connection drops,
  the server notices when a write fails. It stops at the next chunk and ends
  the transaction. The web app saves nothing: a dropped stream gives
  `EXPORT_INCOMPLETE`, a cancel gives "Download cancelled. No file was saved."
- **Server-side failure after streaming began.** The file ends with a line
  starting `# EXPORT INCOMPLETE`. The web app detects it and refuses to save
  the file, so an incomplete file is never mistaken for a complete one.
- **Session lock released.** The rest of the app stays usable while a large
  file downloads.

## Measured results

Measured by `php tests/export_performance.php <folder>` during the final
Phase 5D regression. The script inserts synthetic warranties (each with its own
customer and unit) into the disposable `test` database, downloads the manager's
"active" export twice per size through the PHP built-in server, and reads every
file back row by row:

- every row exactly once;
- newest first;
- the count equal to the header and to the server's own count;
- the byte-order mark and the heading row present;
- no incomplete marker.

Machine: this development PC (Windows 11, PHP 8.2.12, MariaDB 10.4, PHP
built-in single-process server). The times are wall-clock times measured by
curl on the same machine, so network transfer is negligible. Server peak
memory is PHP's `memory_get_peak_usage(true)`, written by the API to its log
in the test environment only.

| Rows | Run | Total time (s) | First byte (s) | File size | Server peak memory | Server time (s) | Database time (s) | Integrity |
|---:|---:|---:|---:|---:|---:|---:|---:|---|
| 0 | 1 / 2 | 0.062 / 0.042 | 0.060 / 0.041 | 0.1 KB | 4.0 MB | 0.002 / 0.002 | 0.000 / 0.001 | heading only, pass |
| 1 | 1 / 2 | 0.044 / 0.047 | 0.042 / 0.045 | 0.3 KB | 4.0 MB | 0.003 / 0.002 | 0.001 / 0.001 | 1 row, pass |
| 5,000 | 1 / 2 | 0.157 / 0.170 | 0.053 / 0.066 | 757.4 KB | 4.0 MB | 0.106 / 0.105 | 0.059 / 0.058 | 5,000 rows, pass |
| 5,001 | 1 / 2 | 0.143 / 0.156 | 0.037 / 0.042 | 757.5 KB | 4.0 MB | 0.107 / 0.116 | 0.059 / 0.065 | 5,001 rows, pass |
| 10,000 | 1 / 2 | 0.261 / 0.264 | 0.044 / 0.046 | 1,515.7 KB | 4.0 MB | 0.226 / 0.223 | 0.122 / 0.126 | 10,000 rows, pass |
| 50,000 | 1 / 2 | 1.404 / 1.423 | 0.205 / 0.175 | 7,621.1 KB | 4.0 MB | 1.357 / 1.373 | 0.723 / 0.765 | 50,000 rows, pass |

Peak memory is the same 4.0 MB for every size. PHP reserves memory in 2 MB
blocks, so smaller differences are not visible.

Interrupted download: the client stopped reading after 312,734 bytes of the
50,000-row export. The server noticed, stopped after writing 4,000 rows (abort
flag set), ended its transaction, and answered `/health` normally
straight afterwards.

Before the fix, the same 50,000-row export took 27.1 s and 24.5 s with a
single join; the 10,000-row export took 0.83 s. Those are earlier runs of the
same script, kept to show the change.

## Limitations

- The times come from one development PC with the PHP built-in server, not from
  a production server under load. Apache or PHP-FPM behind a real network will
  differ. Treat the numbers as evidence that the export grows linearly and stays
  flat in memory, not as a performance guarantee.
- Very large reports take longer to download than to generate: about 156 bytes
  per row, so 50,000 rows are about 7.6 MB. The web app keeps the received file
  in browser memory until it is saved (the Streams API is used for progress,
  not for writing to disk), so a browser on a low-memory phone may struggle with
  hundreds of thousands of rows.
- A web server or proxy that buffers responses delays the first byte and the
  progress display. The response sends `X-Accel-Buffering: no` for nginx; Apache
  with `mod_deflate` may still buffer `text/csv`.
- The claim-related export uses the database's own plan (one row per claim,
  ordered by two keys). It was tested for correctness, not measured at 50,000
  claims.
- Printing still uses the on-screen report, up to 500 rows (unchanged).
