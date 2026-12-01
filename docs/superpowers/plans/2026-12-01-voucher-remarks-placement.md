# Voucher Remarks Placement Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Align half-sheet voucher remarks to the bottom of the particulars area to match the supplied printed reference.

**Architecture:** Keep the existing Blade table, row-height calculation, and overflow decision. Add a half-sheet-only CSS rule to bottom-align remark cells in their reserved rows; verify the rendered PDF as well as the existing content and fit behavior.

**Tech Stack:** Laravel Blade, Dompdf, PHPUnit.

**Spec:** `docs/superpowers/specs/2026-12-01-voucher-remarks-placement-design.md`

## Global Constraints

- Apply the placement change only to half-sheet vouchers; leave full-sheet output unchanged.
- Preserve remark order, color, escaping, amount-column behavior, and placement before the total.
- Do not change row sizing, overflow classification, typography, or signature layout.

## Review Focus

- One remark on a half-sheet must sit at the lower edge of its reserved particulars row; pin with `test_half_sheet_remarks_render_at_the_bottom_of_their_particulars_cell`.
- Full-sheet output must not inherit the alignment change; keep the CSS rule scoped under `.voucher-half` and cover with the existing `test_full_sheet_voucher_pdf_uses_one_page`.
- Multiple black/red remarks must retain order, color, and escaped text; cover with the existing `test_headings_and_ordered_remarks_render_before_the_total_without_exposing_markup`.
- Half-sheet remark rows must retain their current allocated heights; cover with the existing `test_half_sheet_particulars_height_is_shared_by_item_and_remark_rows`.
- A multiline remark that no longer fits must still use full-sheet output; cover with the existing `test_multiline_remark_that_exceeds_the_half_sheet_row_height_uses_a_full_sheet`.

---

### Task 1: Bottom-align half-sheet remarks

**Files:**
- Modify: `resources/views/vouchers/print.blade.php`
- Test: `tests/Feature/VoucherDocumentViewTest.php`

**Interfaces:**
- Consumes: Existing `.voucher-half`, `.particulars`, and `.remark-row` classes and the current `particularRowHeight`.
- Produces: Half-sheet remark cells styled with `vertical-align: bottom`; no changes to markup or PHP fit logic.

- [x] **Step 1: Write the failing test**

Add `test_half_sheet_remarks_render_at_the_bottom_of_their_particulars_cell` to `VoucherDocumentViewTest`. Render a real half-sheet PDF with one red remark, capture the remark span and its containing particulars cell with Dompdf frame callbacks, and assert that the text ends within 4 pt of the cell's bottom edge.

- [x] **Step 2: Run the test and confirm it fails**

Run: `php artisan test --compact tests/Feature/VoucherDocumentViewTest.php --filter=test_half_sheet_remarks_render_at_the_bottom_of_their_particulars_cell`

Expected: FAIL because the remark remains top-aligned in its reserved cell.

- [x] **Step 3: Add the scoped alignment rule**

In `resources/views/vouchers/print.blade.php`, add `vertical-align: bottom` for `.voucher-half .particulars tbody tr.remark-row td`. Do not change cell padding, row heights, or the full-sheet styles.

- [x] **Step 4: Run focused print tests**

Run:

```powershell
php -d extension=pdo_sqlite -d extension=sqlite3 vendor/bin/phpunit tests/Feature/VoucherDocumentViewTest.php
php -d extension=pdo_sqlite -d extension=sqlite3 vendor/bin/phpunit tests/Feature/VoucherPrintingTest.php
```

Expected: PASS, including the new alignment test and existing remark ordering, escaping, half-sheet fit, and overflow tests.

- [x] **Step 5: Verify the rendered PDF**

Use Dompdf's rendered frame geometry to confirm the remark text ends within 4 pt of the particulars-cell bottom. The focused print suites also pass the full-sheet page, overflow, and signature checks. `git diff --check` passes.
