# Flexible Voucher Table Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Support amount-free description headings and ordered black/red remarks in the voucher editor and print output without weakening numeric totals or revision history.

**Architecture:** Add an explicit `heading` item type whose amount is null; expense and deduction rows keep positive decimal amounts and remain the only rows used in totals. Store remarks as ordered `voucher_remarks` records with server-assigned author/time, include them in audit/revision snapshots, and render them from the immutable snapshot.

**Tech Stack:** Laravel 13, PHP 8.5, Vue 3, TypeScript, Inertia, MySQL, Dompdf, PHPUnit.

**Spec:** [Flexible Voucher Table Design](../specs/2026-11-30-flexible-voucher-table-design.md); [Mar-vel OMS Ph1 Architecture](../../../Mar-vel%20OMS%20Ph1%20Architecture.md); [Mar-vel OMS plan](../../../Mar-vel-OMS%20plan.md).

## Global Constraints

- Build a LAN-only Laravel modular monolith using Vue 3, Inertia, MySQL, Reverb, and Echo; do not add a separate REST API or cloud runtime service.
- Keep voucher business rules, authorization, and totals in Laravel. The Vue preview is not authoritative.
- Store currency as decimal values with two fractional digits and do not use binary floating-point for money.
- Recompute totals on the server from expense and deduction rows; deductions are entered as positive amounts and subtracted.
- Require a reason for post-print edits. Preserve prior revision snapshots and generated PDFs; never hard-delete vouchers, revisions, or audit records.
- Audit the actor, action, timestamp, and relevant before/after values. Never trust client-supplied authorship or timestamps for remarks.
- Escape user content in HTML/PDF output and accept only the two approved remark colors.
- Use migrations for schema changes; do not rewrite an already-applied migration. Preserve existing voucher amounts and remark history. If feature data exists, use a forward recovery rather than a destructive rollback.
- Do not add dependencies, REST/API routes, digital approval states, receipt uploads, or changes to voucher numbering.
- Preserve unrelated existing worktree changes. Stage only task-owned files and hunks.
- The architecture, roadmap, and several planned code/test files already contain unrelated uncommitted changes. Do not stage or commit those files wholesale; leave implementation uncommitted unless the user authorizes staging of reviewed task-owned hunks.
- Confirm `pdo_sqlite` is enabled for the active PHP CLI before running tests; it blocked prior test runs in this environment.

## Review Focus

- An amount-free `heading` must not affect the total or render an amount. Test a heading between expense rows and assert the stored and displayed total uses only monetary rows.
- Expense/deduction rows with a missing, blank, malformed, zero, or negative amount must still be rejected. Add conditional-validation cases to the existing amount tests.
- A forged remark ID, author, or timestamp must not attach another voucher's remark or impersonate its creator. Test cross-voucher IDs and assert authorship/time come from the authenticated actor and server.
- Remark content must remain escaped and color must be restricted to `black` or `red`. Test HTML-like content, line breaks, and an unsupported color in request/view tests.
- A post-print remark change must require a reason and create/update only the pending revision, preserving the previous snapshot and PDF. Test a printed voucher with both a valid and missing reason.

---

### Task 1: Update the Approved Architecture and Roadmap

**Files:**
- Modify: `Mar-vel OMS Ph1 Architecture.md`
- Modify: `Mar-vel-OMS plan.md`

**Interfaces:**
- Consumes: [Flexible Voucher Table Design](../specs/2026-11-30-flexible-voucher-table-design.md).
- Produces: One consistent Phase 1 rule: voucher items may be expense, deduction, or amount-free heading rows; only expense/deduction amounts contribute to totals; remarks are ordered, colored annotations with recorded authorship/time and no approval semantics.

- [x] **Step 1: Update the architecture's voucher data rules**

Replace the rule requiring an amount for every particular with the three explicit item types and their amount requirements. Add the separate remark record, its `black`/`red` presentation color, author/time, snapshot/audit behavior, and the rule that color is not approval status. Clarify future exports must not treat headings or remarks as monetary entries; do not implement export behavior here.

- [x] **Step 2: Update the implementation roadmap**

Update the fixed Phase 1 decision, Stage 3 data/business-rule tasks and exit checks, Stage 5 editor behavior, Stage 6 print behavior, and final acceptance checklist. Keep the existing Stage 7 export scope unchanged.

- [x] **Step 3: Review the documentation for consistency**

Check that neither document still requires every item to have an amount, and that neither describes remark colors as workflow or approval states. Confirm the Phase 1 boundaries and existing numbering, audit, revision, print, and export rules remain intact.

### Task 2: Add Amount-Free Heading Rows to Voucher Rules

**Files:**
- Create: `database/migrations/<timestamp>_allow_amount_free_voucher_headings.php` using `php artisan make:migration allow_amount_free_voucher_headings --no-interaction`
- Modify: `app/Models/VoucherItem.php`
- Modify: `app/Http/Requests/SaveVoucherRequest.php`
- Modify: `app/Actions/Vouchers/CalculateVoucherTotal.php`
- Modify: `app/Actions/Vouchers/CreateVoucherAction.php`
- Modify: `app/Actions/Vouchers/UpdateVoucherAction.php`
- Test: `tests/Feature/VoucherBusinessRulesTest.php`

**Interfaces:**
- Consumes: Existing `CreateVoucherAction::handle(User $creator, array $data): Voucher`, `UpdateVoucherAction::handle(User $actor, Voucher $voucher, array $data): Voucher`, and `CalculateVoucherTotal::handle(array $items): string`.
- Produces: Item data with `line_type` equal to `expense`, `deduction`, or `heading`; `amount` is a positive decimal string for the first two and null for `heading`. `CalculateVoucherTotal::handle()` ignores headings and returns the existing two-decimal string result.

- [x] **Step 1: Write failing business-rule tests**

In `VoucherBusinessRulesTest`, add `test_amount_free_heading_rows_do_not_contribute_to_server_calculated_total` with a heading between an expense and deduction; assert the heading stores a null amount and the voucher total remains the expense minus deduction. Add validation cases proving a heading with an amount is rejected and an expense or deduction with a missing/blank amount is rejected. Keep the existing zero, negative, fractional-cent, exponent, and unknown-line-type cases.

- [x] **Step 2: Run the focused tests and confirm they fail**

Run: `php artisan test --compact tests/Feature/VoucherBusinessRulesTest.php`

Expected: The heading payload is rejected or incorrectly handled by the current required-amount validation/calculation.

- [x] **Step 3: Add the nullable amount migration and conditional validation**

Make only `voucher_items.amount` nullable; `line_type` already has room for the `heading` value. Keep the applied create migration unchanged. Make rollback refuse to restore `NOT NULL` while any heading row has a null amount. Validate descriptions for every row, allow only the three line types, require the existing positive decimal format for expense/deduction, reject a non-empty amount for headings, and require at least one expense or deduction row per voucher. Keep item ordering from the submitted array.

- [x] **Step 4: Update item persistence and server totals**

Update the item PHPDoc/data shapes and `VoucherItem` handling for nullable amounts. Store heading amounts as null in both create and update actions. In `CalculateVoucherTotal::handle()`, add/subtract only expense/deduction amounts; do not interpret an unknown type as an expense. Preserve integer-cent arithmetic and the existing overflow validation.

- [x] **Step 5: Run the focused business-rule tests**

Run: `php artisan test --compact tests/Feature/VoucherBusinessRulesTest.php`

Expected: All tests pass, including the new heading and invalid-amount cases.

### Task 3: Persist Remarks in Audits and Revision Snapshots

**Files:**
- Create: `database/migrations/<timestamp>_create_voucher_remarks_table.php` using `php artisan make:migration create_voucher_remarks_table --no-interaction`
- Create: `app/Models/VoucherRemark.php` and `database/factories/VoucherRemarkFactory.php` using `php artisan make:model VoucherRemark -f --no-interaction`
- Modify: `app/Models/Voucher.php`
- Modify: `app/Http/Requests/SaveVoucherRequest.php`
- Modify: `app/Actions/Vouchers/CreateVoucherAction.php`
- Modify: `app/Actions/Vouchers/UpdateVoucherAction.php`
- Modify: `app/Actions/Vouchers/BuildVoucherRevisionSnapshotAction.php`
- Test: `tests/Feature/VoucherBusinessRulesTest.php`
- Test: `tests/Feature/VoucherLifecycleTest.php`

**Interfaces:**
- Produces: `VoucherRemark` rows with `voucher_id`, `text`, `color` (`black` or `red`), `sort_order`, `created_by`, and timestamps; `Voucher::remarks(): HasMany` ordered by `sort_order` then `id`.
- Request shape: optional `remarks` list of `{id?: int, text: string, color: 'black'|'red'}`. The server derives sort order and assigns `created_by`/timestamps. Existing IDs must belong to the voucher being edited; an omitted list preserves existing remarks, while a submitted list synchronizes it and `remarks: []` clears the current list. Removed remarks remain represented in prior revision snapshots and audit history.
- Snapshot shape: ordered `remarks` entries containing `text`, `color`, `sort_order`, `created_by`, and ISO-8601 `created_at`. Audit before/after data includes the ordered remark contents and colors.

- [x] **Step 1: Write failing persistence, audit, and revision tests**

Add a creation/edit test proving multiple remarks persist in order with the authenticated actor and server time, and that client-supplied `created_by` or timestamps are rejected. Add a cross-voucher remark-ID test that fails validation without writes, plus checks that an omitted list preserves existing remarks and an empty list clears only the current list. Extend lifecycle coverage to assert first-print snapshots contain ordered remarks and a post-print remark edit updates the pending snapshot, requires a reason, records the actor in audit history, and leaves the previous printed snapshot and PDF path unchanged.

- [x] **Step 2: Run the focused tests and confirm they fail**

Run:

```bash
php artisan test --compact tests/Feature/VoucherBusinessRulesTest.php
php artisan test --compact tests/Feature/VoucherLifecycleTest.php
```

Expected: The tests fail because voucher remarks do not yet have storage or snapshot/audit integration.

- [x] **Step 3: Add the remarks table and Eloquent relationship**

Create `voucher_remarks` with restrictive foreign keys to vouchers and users, text, a short color value, unsigned sort order, and timestamps. Make rollback refuse to drop this table while it contains remarks. Add the `VoucherRemark` model/factory and ordered `Voucher::remarks()` relation. Do not add an approval/status field.

- [x] **Step 4: Validate and synchronize remarks transactionally**

Validate optional remark rows and restrict colors to `black`/`red`. Reject IDs on create and IDs not belonging to the edited voucher. In create/update actions, assign the authenticated actor and server timestamps for new remarks; preserve original author/time for existing IDs; derive sort order from array position; and synchronize only when the request includes `remarks`. Include remarks in before/after audit data. Keep all voucher, remark, audit, and revision writes inside the existing transaction.

- [x] **Step 5: Add remarks to immutable revision snapshots**

Load the ordered remarks in `BuildVoucherRevisionSnapshotAction::handle(Voucher $voucher): array` and add the snapshot shape defined above. Ensure existing vouchers with no remarks produce an empty array and existing item snapshot keys remain unchanged.

- [x] **Step 6: Run the focused lifecycle and business-rule tests**

Run:

```bash
php artisan test --compact tests/Feature/VoucherBusinessRulesTest.php
php artisan test --compact tests/Feature/VoucherLifecycleTest.php
```

Expected: Both files pass, including actor/time, cross-voucher-ID, and post-print snapshot assertions.

### Task 4: Add Heading and Remark Controls to the Inertia Form

**Files:**
- Modify: `app/Http/Controllers/VoucherController.php`
- Modify: `resources/js/Pages/Vouchers/Form.vue`
- Test: `tests/Feature/VoucherPagesTest.php`

**Interfaces:**
- Controller edit prop: `voucher.items` includes `line_type: 'expense'|'deduction'|'heading'` and `amount: string|null`; `voucher.remarks` contains ordered `{id, text, color}` values. Do not expose client-editable authorship fields.
- Vue form item shape: `{description: string, amount: string, line_type: 'expense'|'deduction'|'heading'}`; convert a server null amount to an empty input value and submit it as empty/null for headings.
- Vue form remark shape: `{id?: number, text: string, color: 'black'|'red'}`.

- [x] **Step 1: Write failing Inertia prop tests**

Extend `VoucherPagesTest` to assert the edit page returns an amount-free heading and ordered remark IDs/text/colors, and the create page starts with no persisted remarks.

- [x] **Step 2: Run the focused page test**

Run: `php artisan test --compact tests/Feature/VoucherPagesTest.php`

Expected: The new assertions fail because the controller does not yet load or serialize remarks.

- [x] **Step 3: Return the voucher's ordered remarks to the form**

Load `items` and `remarks` in `VoucherController::edit()` and serialize only the ID/text/color fields needed for editing. Ensure empty/new voucher forms use an empty remarks list.

- [x] **Step 4: Add explicit heading and remark controls**

In `Form.vue`, add `Description only` to the item-type selector. For headings, keep the amount cell blank and non-required; for expense/deduction, retain the decimal input and required behavior. Update `totalPreview` to skip headings. Add ordered remark rows beneath item rows and before the total, with text input, black/red selection, add/remove controls, and no editable author/time fields. Preserve existing form, cancellation, stale-version, and post-print-reason behavior.

- [x] **Step 5: Verify page props and frontend types**

Run:

```bash
php artisan test --compact tests/Feature/VoucherPagesTest.php
npm run build
```

Expected: The focused page tests pass and the production frontend build completes without TypeScript errors.

### Task 5: Render Headings and Remarks from the Printed Revision

**Files:**
- Modify: `app/Actions/Vouchers/PrintVouchersAction.php`
- Modify: `resources/views/vouchers/partials/document.blade.php`
- Modify: `resources/views/vouchers/print.blade.php` only if remark styling needs a print-specific rule
- Test: `tests/Feature/VoucherDocumentViewTest.php`
- Test: `tests/Feature/VoucherPrintingTest.php`

**Interfaces:**
- Print documents are built only from revision snapshots. Heading rows have an empty `amount_label`; expense/deduction rows keep the current formatted numeric label. Remarks remain ordered with their validated color and escaped text.
- The half-sheet fit calculation counts multiline heading and remark text; the default particulars table height remains when content fits, while overflow continues through the existing full-sheet behavior.

- [x] **Step 1: Write failing rendered-document tests**

Extend `VoucherDocumentViewTest` with a heading row and two remarks. Assert order, blank heading amount, numeric monetary amount, red/black styling, and that markup-like remark text is escaped. Add a multiline remark case to verify the rendered line breaks and full/half sheet font rules.

- [x] **Step 2: Run the focused document tests and confirm they fail**

Run: `php artisan test --compact tests/Feature/VoucherDocumentViewTest.php`

Expected: The current renderer formats every amount as numeric and does not render remarks.

- [x] **Step 3: Prepare snapshot values for printing**

In `PrintVouchersAction`, leave heading `amount_label` empty rather than formatting null as `0.00`. Include remark lines when estimating whether a voucher fits a half sheet. Ensure the print path continues to use the revision snapshot and loads required data before snapshot creation.

- [x] **Step 4: Render the table rows**

In `vouchers.partials.document`, render headings with a blank amount cell and no deduction prefix. Render each remark after item rows and before the total, in the particulars column, using only fixed black/red classes and escaped text with line breaks. Include remarks when allocating the default particulars table height. Preserve 80/20 column widths, default table height, two-up layout, and existing continuation/signature behavior.

- [x] **Step 5: Run print and document regression tests**

Run:

```bash
php artisan test --compact tests/Feature/VoucherDocumentViewTest.php
php artisan test --compact tests/Feature/VoucherPrintingTest.php
```

Expected: Both files pass; the generated PDF contains no amount for headings and preserves the remarks' order and colors.

- [x] **Step 6: Inspect representative PDFs at actual print size**

Generate vouchers containing a single heading plus item, multiple headings, multiline remarks in both colors, and enough content to continue onto a full sheet. Verify default table height, 80/20 columns, remark placement, text wrapping, total/signature placement, and old-PDF immutability. If the local PDF preview remains blank, record that limitation and use a rendered PDF inspection method before claiming the visual check passed.

- [x] **Step 7: Run formatting and final focused verification**

Run:

```bash
vendor/bin/pint --dirty --format agent
php artisan test --compact tests/Feature/VoucherBusinessRulesTest.php tests/Feature/VoucherLifecycleTest.php tests/Feature/VoucherPagesTest.php tests/Feature/VoucherDocumentViewTest.php tests/Feature/VoucherPrintingTest.php
npm run build
git diff --check
```

Expected: Pint makes no unreviewed changes, the focused PHP tests pass, the frontend build succeeds, and `git diff --check` reports no whitespace errors. Actual-size PDF inspection is a separate required acceptance check.
