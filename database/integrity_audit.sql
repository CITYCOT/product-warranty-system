-- Dammaanad data integrity audit (Lab 06 Phase 5B). READ ONLY.
--
-- Every statement below is a SELECT; nothing is changed. Each row returned is
-- one finding: check_code, the record it concerns and a short explanation. An
-- empty result means the data passed every check.
--
-- Automated use: tests/data_audit.php runs this file against the disposable
-- "test" database only (it refuses dammaanad_db and dammaanad_test) inside a
-- READ ONLY transaction. A database owner may run it by hand on another copy
-- after reviewing it; findings must then be reviewed and corrected manually.
-- Requires migrations 001 (warranty transfer columns) and 004 (replacement
-- coverage snapshot). Checks 26-28 were added in Phase 5C.
--
-- Statements are separated by a semicolon at the end of a line.

-- 1. Chronology: a replacement decided before it was requested.
SELECT 'REPLACEMENT_DECIDED_BEFORE_REQUEST' AS check_code,
       CONCAT('RPL-', LPAD(r.id, 6, '0')) AS record,
       CONCAT('requested ', r.created_at, ', decided ', r.decision_at) AS detail
FROM replacements r
WHERE r.decision_at IS NOT NULL AND r.decision_at < r.created_at;

-- 2. Chronology: a replacement completed before its decision.
SELECT 'REPLACEMENT_FINALIZED_BEFORE_DECISION', CONCAT('RPL-', LPAD(r.id, 6, '0')),
       CONCAT('decided ', r.decision_at, ', completed ', r.finalized_at)
FROM replacements r
WHERE r.finalized_at IS NOT NULL AND r.decision_at IS NOT NULL AND r.finalized_at < r.decision_at;

-- 3. Chronology: a replacement requested before its claim was submitted.
SELECT 'REPLACEMENT_BEFORE_CLAIM', CONCAT('RPL-', LPAD(r.id, 6, '0')),
       CONCAT('requested ', r.created_at, ', claim CLM-', LPAD(c.id, 6, '0'), ' submitted ', c.created_at)
FROM replacements r JOIN claims c ON c.id = r.claim_id
WHERE r.created_at < c.created_at;

-- 4. Chronology: claim history dated before the claim record itself.
SELECT 'CLAIM_HISTORY_BEFORE_CLAIM', CONCAT('CLM-', LPAD(c.id, 6, '0')),
       CONCAT('first history entry ', MIN(h.changed_at), ', claim record created ', c.created_at)
FROM claims c JOIN claim_status_history h ON h.claim_id = c.id
GROUP BY c.id, c.created_at
HAVING MIN(h.changed_at) < c.created_at - INTERVAL 1 MINUTE;

-- 5. Coverage: a claim submitted outside its warranty's coverage period.
--    created_at is a UTC moment; coverage_start and expires_on are calendar days
--    in the shop's local time zone, which the database does not record (see
--    docs/DATA_INTEGRITY.md, "Business time zone"). A claim within one day of
--    either boundary may be inside coverage locally, so only claims more than
--    one day outside are reported.
SELECT 'CLAIM_OUTSIDE_COVERAGE', CONCAT('CLM-', LPAD(c.id, 6, '0')),
       CONCAT('submitted ', DATE(c.created_at), ', coverage W-', LPAD(w.id, 6, '0'), ' ', w.coverage_start, ' to ', w.expires_on)
FROM claims c JOIN warranties w ON w.id = c.warranty_id
WHERE DATE(c.created_at) < w.coverage_start - INTERVAL 1 DAY OR DATE(c.created_at) > w.expires_on + INTERVAL 1 DAY;

-- 6. Chronology: a repair opened before its claim was submitted.
SELECT 'REPAIR_BEFORE_CLAIM', CONCAT('RPR-', LPAD(r.id, 6, '0')),
       CONCAT('opened ', r.opened_at, ', claim CLM-', LPAD(c.id, 6, '0'), ' submitted ', c.created_at)
FROM repairs r JOIN claims c ON c.id = r.claim_id
WHERE r.opened_at < c.created_at - INTERVAL 1 MINUTE;

-- 7. Status: a resolved or closed claim with unfinished repair work.
SELECT 'RESOLVED_CLAIM_WITH_OPEN_REPAIR', CONCAT('CLM-', LPAD(c.id, 6, '0')),
       CONCAT('claim ', c.status, ', repair RPR-', LPAD(r.id, 6, '0'), ' ', r.status)
FROM claims c JOIN repairs r ON r.claim_id = c.id
WHERE c.status IN ('resolved', 'closed') AND r.status IN ('requested', 'in_progress');

-- 8. Status: an approved claim with an open repair (opening a repair moves the claim to in_repair).
SELECT 'APPROVED_CLAIM_WITH_OPEN_REPAIR', CONCAT('CLM-', LPAD(c.id, 6, '0')),
       CONCAT('claim approved, repair RPR-', LPAD(r.id, 6, '0'), ' ', r.status)
FROM claims c JOIN repairs r ON r.claim_id = c.id
WHERE c.status = 'approved' AND r.status IN ('requested', 'in_progress');

-- 9. Status: a claim marked in_repair that has never had a repair.
SELECT 'IN_REPAIR_CLAIM_WITHOUT_REPAIR', CONCAT('CLM-', LPAD(c.id, 6, '0')), 'claim in_repair, no repair recorded'
FROM claims c
WHERE c.status = 'in_repair' AND NOT EXISTS (SELECT 1 FROM repairs r WHERE r.claim_id = c.id);

-- 10. Status: repair or replacement work on a claim that was never approved.
SELECT 'SERVICE_ON_UNAPPROVED_CLAIM', CONCAT('CLM-', LPAD(c.id, 6, '0')),
       CONCAT('claim ', c.status, ' without an approval in its history, but has ',
              (SELECT COUNT(*) FROM repairs r WHERE r.claim_id = c.id), ' repair(s) and ',
              (SELECT COUNT(*) FROM replacements p WHERE p.claim_id = c.id), ' replacement(s)')
FROM claims c
WHERE (EXISTS (SELECT 1 FROM repairs r WHERE r.claim_id = c.id) OR EXISTS (SELECT 1 FROM replacements p WHERE p.claim_id = c.id))
  AND NOT EXISTS (SELECT 1 FROM claim_status_history h WHERE h.claim_id = c.id AND h.new_status = 'approved');

-- 11. Repairs: completion date and status disagree.
SELECT 'REPAIR_COMPLETION_MISMATCH', CONCAT('RPR-', LPAD(r.id, 6, '0')),
       CONCAT('status ', r.status, ', completed_at ', IFNULL(r.completed_at, 'empty'))
FROM repairs r
WHERE (r.status = 'completed' AND r.completed_at IS NULL) OR (r.status <> 'completed' AND r.completed_at IS NOT NULL);

-- 12. Claim history: a step that skips the previous status or is not an allowed transition.
SELECT 'CLAIM_HISTORY_INVALID_STEP', CONCAT('CLM-', LPAD(x.claim_id, 6, '0')),
       CONCAT('history #', x.id, ': ', IFNULL(x.previous_status, 'start'), ' -> ', x.new_status,
              IF(NOT (x.previous_status <=> x.prior_new), CONCAT(' (previous entry ended at ', IFNULL(x.prior_new, 'nothing'), ')'), ' (transition not allowed)'))
FROM (
    SELECT h.id, h.claim_id, h.previous_status, h.new_status,
           LAG(h.new_status) OVER (PARTITION BY h.claim_id ORDER BY h.changed_at, h.id) AS prior_new
    FROM claim_status_history h
) x
WHERE NOT (x.previous_status <=> x.prior_new)
   OR CONCAT(IFNULL(x.previous_status, 'start'), '>', x.new_status) NOT IN (
       'start>submitted', 'submitted>approved', 'submitted>rejected', 'approved>in_repair',
       'approved>resolved', 'in_repair>resolved', 'rejected>closed', 'resolved>closed');

-- 13. Claim history: the latest entry does not match the claim's status.
SELECT 'CLAIM_STATUS_NOT_IN_HISTORY', CONCAT('CLM-', LPAD(c.id, 6, '0')),
       CONCAT('claim ', c.status, ', latest history entry ', IFNULL(
           (SELECT h.new_status FROM claim_status_history h WHERE h.claim_id = c.id ORDER BY h.changed_at DESC, h.id DESC LIMIT 1), 'missing'))
FROM claims c
WHERE NOT (c.status <=> (SELECT h.new_status FROM claim_status_history h WHERE h.claim_id = c.id ORDER BY h.changed_at DESC, h.id DESC LIMIT 1));

-- 14. Coverage: expiry date does not follow the inclusive rule (start + duration - 1 day).
SELECT 'WARRANTY_EXPIRY_RULE', CONCAT('W-', LPAD(w.id, 6, '0')),
       CONCAT(w.coverage_start, ' + ', w.coverage_duration_days, ' days should end ',
              DATE_ADD(w.coverage_start, INTERVAL w.coverage_duration_days - 1 DAY), ', stored ', w.expires_on)
FROM warranties w
WHERE w.expires_on <> DATE_ADD(w.coverage_start, INTERVAL w.coverage_duration_days - 1 DAY);

-- 15. Coverage: purchase recorded after coverage starts (transferred coverage starts later by design).
SELECT 'WARRANTY_PURCHASE_AFTER_START', CONCAT('W-', LPAD(w.id, 6, '0')),
       CONCAT('purchased ', w.purchase_date, ', coverage starts ', w.coverage_start)
FROM warranties w
WHERE w.purchase_date > w.coverage_start;

-- 16. Chronology: a warranty registered (created) after its coverage had already ended.
--     Same allowance as check 5: created_at is UTC, expires_on a local calendar day.
SELECT 'WARRANTY_REGISTERED_AFTER_EXPIRY', CONCAT('W-', LPAD(w.id, 6, '0')),
       CONCAT('registered ', DATE(w.created_at), ', coverage ended ', w.expires_on)
FROM warranties w
WHERE DATE(w.created_at) > w.expires_on + INTERVAL 1 DAY;

-- 17. Transfers: a completed replacement without its new warranty, or with a broken link.
SELECT 'FINALIZED_WITHOUT_TRANSFER', CONCAT('RPL-', LPAD(r.id, 6, '0')),
       CONCAT('replacement warranty ', IFNULL(CONCAT('W-', LPAD(r.replacement_warranty_id, 6, '0')), 'missing'),
              ', original W-', LPAD(c.warranty_id, 6, '0'), IF(o.transferred_at IS NULL, ' not marked transferred', ' transferred'),
              IF(n.id IS NOT NULL AND NOT (n.transferred_from_warranty_id <=> c.warranty_id), ', new warranty points elsewhere', ''))
FROM replacements r
JOIN claims c ON c.id = r.claim_id
JOIN warranties o ON o.id = c.warranty_id
LEFT JOIN warranties n ON n.id = r.replacement_warranty_id
WHERE r.status = 'finalized'
  AND (r.replacement_warranty_id IS NULL OR o.transferred_at IS NULL OR n.id IS NULL
       OR NOT (n.transferred_from_warranty_id <=> c.warranty_id) OR NOT (n.product_item_id <=> r.replacement_product_item_id));

-- 18. Status: a completed replacement whose claim is not resolved or closed.
SELECT 'FINALIZED_CLAIM_NOT_RESOLVED', CONCAT('RPL-', LPAD(r.id, 6, '0')),
       CONCAT('claim CLM-', LPAD(c.id, 6, '0'), ' is ', c.status)
FROM replacements r JOIN claims c ON c.id = r.claim_id
WHERE r.status = 'finalized' AND c.status NOT IN ('resolved', 'closed');

-- 19. Transfers: a warranty marked transferred with no successor, or a successor whose original is not marked.
SELECT 'TRANSFER_CHAIN_BROKEN', CONCAT('W-', LPAD(w.id, 6, '0')),
       IF(w.transferred_at IS NOT NULL, 'marked transferred but no warranty continues it', CONCAT('continues W-', LPAD(w.transferred_from_warranty_id, 6, '0'), ', which is not marked transferred'))
FROM warranties w
LEFT JOIN warranties successor ON successor.transferred_from_warranty_id = w.id
LEFT JOIN warranties original ON original.id = w.transferred_from_warranty_id
WHERE (w.transferred_at IS NOT NULL AND successor.id IS NULL)
   OR (w.transferred_from_warranty_id IS NOT NULL AND original.transferred_at IS NULL);

-- 20. Possible duplicates: two customer records sharing a phone number or email address (review: a shared family phone can be legitimate).
SELECT 'POSSIBLE_DUPLICATE_CUSTOMER', CONCAT('customers ', a.id, ' and ', b.id),
       IF(a.phone = b.phone, CONCAT('same phone ', a.phone), 'same email address')
FROM customers a JOIN customers b ON b.id > a.id
WHERE (a.phone IS NOT NULL AND a.phone <> '' AND a.phone = b.phone)
   OR (a.email IS NOT NULL AND a.email <> '' AND LOWER(a.email) = LOWER(b.email));

-- 21. Duplicates: overlapping live coverage on the same unit.
SELECT 'OVERLAPPING_WARRANTIES', CONCAT('W-', LPAD(a.id, 6, '0'), ' and W-', LPAD(b.id, 6, '0')),
       CONCAT('both cover unit ', a.product_item_id, ' between ', GREATEST(a.coverage_start, b.coverage_start), ' and ', LEAST(a.expires_on, b.expires_on))
FROM warranties a JOIN warranties b ON b.product_item_id = a.product_item_id AND b.id > a.id
WHERE a.revoked_at IS NULL AND b.revoked_at IS NULL AND a.transferred_at IS NULL AND b.transferred_at IS NULL
  AND a.coverage_start <= b.expires_on AND b.coverage_start <= a.expires_on;

-- 22. Duplicates: more than one open claim on a warranty.
SELECT 'MULTIPLE_OPEN_CLAIMS', CONCAT('W-', LPAD(c.warranty_id, 6, '0')), CONCAT(COUNT(*), ' open claims')
FROM claims c WHERE c.status IN ('submitted', 'approved', 'in_repair')
GROUP BY c.warranty_id HAVING COUNT(*) > 1;

-- 23. Duplicates: more than one open repair on a claim.
SELECT 'MULTIPLE_OPEN_REPAIRS', CONCAT('CLM-', LPAD(r.claim_id, 6, '0')), CONCAT(COUNT(*), ' open repairs')
FROM repairs r WHERE r.status IN ('requested', 'in_progress')
GROUP BY r.claim_id HAVING COUNT(*) > 1;

-- 24. Duplicates: more than one active or completed replacement on a claim.
SELECT 'MULTIPLE_ACTIVE_REPLACEMENTS', CONCAT('CLM-', LPAD(r.claim_id, 6, '0')), CONCAT(COUNT(*), ' pending, approved or completed replacements')
FROM replacements r WHERE r.status IN ('pending', 'approved', 'finalized')
GROUP BY r.claim_id HAVING COUNT(*) > 1;

-- 25. Accounts: a customer-role account without a customer record, or a record linked to another role.
SELECT 'CUSTOMER_LINK_MISMATCH', CONCAT('user ', u.id),
       IF(ro.name = 'customer', 'customer role without a linked customer record', CONCAT(IFNULL(ro.name, 'roleless'), ' account linked to customer record ', c.id))
FROM users u
LEFT JOIN roles ro ON ro.id = u.role_id
LEFT JOIN customers c ON c.user_id = u.id
WHERE (ro.name = 'customer' AND c.id IS NULL) OR (c.id IS NOT NULL AND NOT (ro.name <=> 'customer'));

-- 26. Identifiers (Phase 5C): an IMEI whose 15th digit fails the Luhn check.
--     New units are validated by the API; older records are reported here and
--     never changed automatically (the number may have been mistyped).
SELECT 'IMEI_CHECK_DIGIT_INVALID', CONCAT('unit ', pi.id), CONCAT('IMEI ', pi.imei, ' (serial ', IFNULL(pi.serial_number, '-'), ')')
FROM product_items pi
WHERE pi.imei IS NOT NULL AND pi.imei REGEXP '^[0-9]{15}$'
  AND MOD(SUBSTRING(pi.imei, 1, 1)+SUBSTRING(pi.imei, 3, 1)+SUBSTRING(pi.imei, 5, 1)+SUBSTRING(pi.imei, 7, 1)+SUBSTRING(pi.imei, 9, 1)+SUBSTRING(pi.imei, 11, 1)+SUBSTRING(pi.imei, 13, 1)+SUBSTRING(pi.imei, 15, 1)
         + (2 * SUBSTRING(pi.imei, 2, 1)) DIV 10 + (2 * SUBSTRING(pi.imei, 2, 1)) MOD 10
         + (2 * SUBSTRING(pi.imei, 4, 1)) DIV 10 + (2 * SUBSTRING(pi.imei, 4, 1)) MOD 10
         + (2 * SUBSTRING(pi.imei, 6, 1)) DIV 10 + (2 * SUBSTRING(pi.imei, 6, 1)) MOD 10
         + (2 * SUBSTRING(pi.imei, 8, 1)) DIV 10 + (2 * SUBSTRING(pi.imei, 8, 1)) MOD 10
         + (2 * SUBSTRING(pi.imei, 10, 1)) DIV 10 + (2 * SUBSTRING(pi.imei, 10, 1)) MOD 10
         + (2 * SUBSTRING(pi.imei, 12, 1)) DIV 10 + (2 * SUBSTRING(pi.imei, 12, 1)) MOD 10
         + (2 * SUBSTRING(pi.imei, 14, 1)) DIV 10 + (2 * SUBSTRING(pi.imei, 14, 1)) MOD 10, 10) <> 0;

-- 27. Replacements (Phase 5C): approved without the coverage recorded at
--     approval (approved before migration 004). The API completes such a
--     replacement only while the original warranty is still active; otherwise
--     a person must review it (409 COVERAGE_REVIEW_REQUIRED).
SELECT 'APPROVED_REPLACEMENT_WITHOUT_SNAPSHOT', CONCAT('RPL-', LPAD(r.id, 6, '0')),
       CONCAT('decided ', r.decision_at, ', original warranty W-', LPAD(w.id, 6, '0'), ' ends ', w.expires_on)
FROM replacements r JOIN claims c ON c.id = r.claim_id JOIN warranties w ON w.id = c.warranty_id
WHERE r.status = 'approved' AND r.approved_on IS NULL;

-- 28. Replacements (Phase 5C): a replacement warranty that ends before the
--     warranty it continues (the customer lost coverage in the exchange).
SELECT 'REPLACEMENT_COVERAGE_SHORTENED', CONCAT('W-', LPAD(n.id, 6, '0')),
       CONCAT('ends ', n.expires_on, ', continues W-', LPAD(o.id, 6, '0'), ' which ended ', o.expires_on)
FROM warranties n JOIN warranties o ON o.id = n.transferred_from_warranty_id
WHERE n.expires_on < o.expires_on;
