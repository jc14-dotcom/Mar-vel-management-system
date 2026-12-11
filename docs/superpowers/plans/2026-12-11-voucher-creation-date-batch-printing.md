# Voucher Creation-Date Batch Printing Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Let users find vouchers by the Asia/Manila calendar date they were entered and print up to 100 selected vouchers in one batch.

**Architecture:** Add an exact `created_date` filter to the existing Inertia voucher list, matching `created_at` timestamps against Asia/Manila day boundaries converted to UTC. Keep the existing server-side print permission and status rules, increase the validated batch limit to 100, and show up to 100 filtered results per page so one date can be selected in one batch.

**Tech Stack:** Laravel, PHP, Vue 3, Inertia, MySQL, PHPUnit, Dompdf.

**Spec:** `Mar-vel OMS Ph1 Architecture.md`, Stage 5 of `Mar-vel-OMS plan.md`, and the confirmed conversation requirements: creation date (not `voucher_date`), Asia/Manila calendar days, all users' vouchers, and 100 vouchers per batch.

## Global Constraints

- Phase 1 is a LAN-only Laravel modular monolith using Vue 3, Inertia, MySQL, Reverb, and Echo.
- Keep voucher business rules in Laravel. Vue pages must not be the authority for permissions, totals, numbering, or revisions.
- Preserve `voucher_date`, system timestamps, `created_by`, and editable `prepared_by` as separate values.
- Enforce authorization in Laravel for every protected read and write; hiding a button in Vue does not grant or enforce permission.
- Maintain one print layout contract for PDF preview/download and printing, including the two-up half-Letter layout and continuation behavior.
- Do not add a package, API, database migration, or schema field for this filter.

## Review Focus

- Asia/Manila midnight boundaries: a voucher created shortly after local midnight is included in that local date even when its UTC timestamp is on the prior day. Test in Task 1.
- Different `voucher_date` values on vouchers created the same local day: all must match based on `created_at`, not `voucher_date`. Test in Task 1.
- Combining the creation-date filter with search/status and pagination must preserve the full query. Test in Task 1.
- The 100-item batch boundary must accept 100 and reject 101 without partial printing or history changes. Test in Task 2.
- Cancelled vouchers and users without `vouchers.print` must remain excluded/denied. Retain the existing request and lifecycle coverage in Task 2.

---

### Task 1: Filter by the Asia/Manila creation date

**Files:**
- Modify: `app/Http/Controllers/VoucherController.php`
- Test: `tests/Feature/VoucherPagesTest.php`

**Interfaces:**
- Consumes the optional query parameter `created_date` in `YYYY-MM-DD` format.
- Returns the selected value as `filters.created_date`.
- Uses `created_at` for date matching; it does not filter by `voucher_date` or `created_by`.
- Keeps the existing 15-item page size without a creation-date filter and uses 100 items per page when one is selected.

- [x] **Step 1: Write a failing exact-date test** named `test_voucher_list_filters_by_creation_date_in_asia_manila_time`. Create vouchers from multiple users with distinct `voucher_date` values and explicit UTC `created_at` timestamps, including values inside and just outside the requested Asia/Manila day. Combine `created_date` with `search` and `status`; assert that matching vouchers inside the local day are returned and vouchers outside the day or not matching the other filters are excluded.

- [x] **Step 2: Run the test to verify it fails**

Run: `php -d extension=php_pdo_sqlite.dll vendor\bin\phpunit tests\Feature\VoucherPagesTest.php --filter=test_voucher_list_filters_by_creation_date_in_asia_manila_time`

Expected: FAIL because the current list does not apply the `created_date` query parameter.

- [x] **Step 3: Implement the validated filter** in `VoucherController::index`. Validate `created_date` with `date_format:Y-m-d`; compute the start of that date and the next date in `Asia/Manila`, convert both boundaries to UTC, and query `created_at >= start` and `created_at < nextStart`. Do not change the application's global UTC timezone.

- [x] **Step 4: Add a pagination regression test** named `test_creation_date_filter_paginates_100_results_and_preserves_the_filter`. Create 101 vouchers matching the same `created_date`, `search`, and `status` filters. Assert the first page contains 100, the second contains one, and the pagination URL retains all three filters.

- [x] **Step 5: Run the page tests**

Run: `php -d extension=php_pdo_sqlite.dll vendor\bin\phpunit tests\Feature\VoucherPagesTest.php`

Expected: PASS, including exact-date matching, combined existing filters, and pagination.

### Task 2: Raise the print batch limit to 100

**Files:**
- Modify: `app/Http/Requests/StoreVoucherPrintRequest.php`
- Test: `tests/Feature/VoucherPrintingTest.php`

**Interfaces:**
- The existing `voucher_ids` request remains the batch-print contract.
- Accept 1 through 100 distinct existing voucher IDs.
- Preserve the existing permission checks and the rule that cancelled vouchers cannot be printed.

- [x] **Step 1: Write failing batch-limit tests** named `test_batch_print_accepts_100_vouchers` and `test_batch_print_rejects_101_vouchers`. The valid case must assert a successful PDF response and 100 printed revisions. The invalid case must assert a validation error and no revisions, audit events, or stored PDF.

- [x] **Step 2: Run the tests to verify the current 30-item limit fails the new contract**

Run: `php -d extension=php_pdo_sqlite.dll vendor\bin\phpunit tests\Feature\VoucherPrintingTest.php --filter="test_batch_print_accepts_100_vouchers|test_batch_print_rejects_101_vouchers"`

Expected: FAIL because 100 vouchers are currently rejected and the validation message still enforces a 30-item maximum.

- [x] **Step 3: Change the request maximum** in `StoreVoucherPrintRequest` from 30 to 100. Keep the distinct-ID, existing-voucher, authentication, and authorization checks unchanged.

- [x] **Step 4: Run the printing tests**

Run: `php -d extension=php_pdo_sqlite.dll vendor\bin\phpunit tests\Feature\VoucherPrintingTest.php`

Expected: PASS, with the 100-item request accepted and the 101-item request rejected without side effects.

### Task 3: Add the creation-date control and document the behavior

**Files:**
- Modify: `resources/js/Pages/Vouchers/Index.vue`
- Modify: `Mar-vel OMS Ph1 Architecture.md`
- Modify: `Mar-vel-OMS plan.md`

**Interfaces:**
- Add a date input labeled `Created on` and submit it as `created_date`.
- Preserve the selected date with existing search/status filters and pagination.
- Clear the date along with the other filters when `Clear filters` is used.
- Keep individual and select-all controls limited to printable vouchers on the current page. With more than 100 results for a date, users print each page as a separate batch.

- [x] **Step 1: Add the `created_date` filter state** to the Inertia page props, form state, filter request, and clear-filter handler. Add the date input beside the existing search and status controls.

- [x] **Step 2: Verify filtering and page selection behavior** through the existing voucher page feature tests; confirm the selected date is returned in `filters` and page navigation retains it.

- [x] **Step 3: Update the architecture and implementation plan** to specify that the date filter uses the system creation timestamp in Asia/Manila, applies to vouchers from all users, and supports up to 100 vouchers per print batch.

- [x] **Step 4: Run final verification**

Run: `npm run build`

Expected: PASS for Vue type-checking and production bundling.

Run: `php -d extension=php_pdo_sqlite.dll vendor\bin\phpunit`

Expected: All affected tests pass. Report any unrelated existing full-suite failure by test name.
