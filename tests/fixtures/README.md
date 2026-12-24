# Test fixtures

## `seed_corrections.sql`

Corrections for the **disposable test copy** of `database/seed.sql`. Lab 06 Phase 5B.

- **Applied by:** `applySeedFixtureCorrections()` in `tests/support.php`, right after `seed.sql`.
- **Used by:** `tests/e2e_replay.php`, `tests/data_audit.php`, `tests/print_check.php` and `tests/keyboard_check.php`.
- **Runs only in** the database named by `TEST_DB_NAME` (default `test`). `tests/support.php` refuses the protected names `dammaanad_db` and `dammaanad_test`.
- **Does not change** `database/seed.sql` or any real database.

Each block names the audit finding it resolves (`database/integrity_audit.sql`). After the corrections the copy audits with 0 findings; `tests/data_audit.php` asserts this.

For why each record needed correcting, and the proposal to fix `seed.sql` itself (awaiting owner approval), see `docs/DATA_INTEGRITY.md`.

## Browser suite fixtures

The groups in `tests/e2e_runner.html` create their own records through the API:

- `serviceFixture()`, `fixtureWarranty()` and `fixtureApprovedClaim()`;
- named with the run name and the group tag, e.g. `Hibo Warsame <run> Manager`, product `PH-FX-<RUN>-MANAGER`;
- phone numbers from `fixturePhone()`, unique per run.

Because each group creates its own records:

- no group depends on records another group created or changed;
- the groups pass in any order, or alone: `php tests/e2e_replay.php <group>`.

Each group signs out and clears the stored theme, language and sidebar preferences afterwards. All data is synthetic.
