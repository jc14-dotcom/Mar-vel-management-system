# Voucher Signatory Consistency Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Make all six printed signatory names match the Prepared By name's font size and spacing above its underline.

**Architecture:** Keep the existing Blade/Dompdf voucher layout and apply one shared name style to all signatory roles. Preserve the approved 46.2 pt spacing between the two signature rows; the rendered-PDF test confirms existing cell padding remains correct.

**Tech Stack:** Laravel, Blade, Dompdf, PHPUnit.

**Spec:** `docs/superpowers/specs/2026-12-01-voucher-print-layout-design.md`

## Global Constraints

- Use the Prepared By name style as the reference for all six signatory names.
- Preserve the six role labels, their order, and the 46.2 pt inter-row spacing.
- Preserve the existing font family and bold styling.

## Review Focus

- All six names render at 11 pt with the Prepared By name-to-underline placement in both sheet layouts.
- Changing name-box height must not change the 46.2 pt spacing between the two signature rows.
- Role labels, footer placement, and PDF page layout remain unchanged.

---

### Task 1: Unify printed signatory name styling

**Files:**
- Modify: `resources/views/vouchers/print.blade.php`
- Modify: `resources/views/vouchers/partials/document.blade.php`
- Test: `tests/Feature/VoucherDocumentViewTest.php`

**Interfaces:**
- Consumes: the existing `vouchers.print` Blade view and `Frame::get_style()` PDF callbacks.
- Produces: all six `.signature-name` frames use 11 pt text, 1 pt top padding, and a 13 pt minimum height on half- and full-sheet PDFs; both layouts retain a 46.2 pt inter-row pitch.

- [x] **Step 1: Add a regression test for every signatory style**

Update the PDF text-style helper in `VoucherDocumentViewTest` to accept a sheet type and a document, and capture each `.signature-name` frame's font size, top padding, and minimum height. Replace the Prepared By-only compact-class test with `test_all_signatory_names_match_prepared_by_style_on_half_and_full_sheets`. Populate all six names and assert each frame uses 11 pt, 1 pt top padding, and 13 pt minimum height for both sheet types.

- [x] **Step 2: Run the regression test and confirm it fails on the current mismatch**

Run: `php artisan test --compact tests/Feature/VoucherDocumentViewTest.php --filter=all_signatory_names_match_prepared_by_style`

Expected: FAIL because non-prepared names currently have different font size or name-box spacing.

- [x] **Step 3: Apply the shared Prepared By name style**

Set the shared `.signature-name` rule to 11 pt, 1 pt top padding, and 13 pt minimum height. Remove the Prepared By-only typography modifier from the document markup and styles. Keep the existing half-sheet (11 pt) and full-sheet (8 pt) signature-cell top padding; the row-pitch test passes without changing them.

- [x] **Step 4: Run focused PDF tests**

Run: `php artisan test --compact tests/Feature/VoucherDocumentViewTest.php`

Expected: PASS, including identical styling for all six names and the existing 46.2 pt row-pitch assertion for half- and full-sheet PDFs.

- [x] **Step 5: Inspect the rendered PDF**

Inspect half- and full-sheet outputs at 100% PDF zoom and at whole-page scale. Confirm all six names sit consistently against their underlines and the labels, footer, and signature-row spacing remain unchanged.

- [x] **Step 6: Format and check the final diff**

Run: `vendor/bin/pint --dirty --format agent`

Run: `git diff --check`

Expected: both commands complete successfully.

Verification: the focused print tests passed (27 tests, 98 assertions). The full suite reported 169 tests, 168 passed, and the unrelated temporary-password redirect failure recorded in the parent OMS plan.
