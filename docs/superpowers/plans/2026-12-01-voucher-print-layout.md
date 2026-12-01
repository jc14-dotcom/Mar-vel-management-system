# Voucher Print Layout Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Fit ordinary eight-row vouchers on a half-short-bond slot and match PDF signatory row spacing to the system preview without changing PDF typography.

**Architecture:** Keep the existing Laravel/Dompdf Letter portrait output and its two-up half-sheet contract. Adjust the existing half-sheet fit calculation and print CSS together, retaining full-sheet handling for longer content.

**Tech Stack:** Laravel 13, PHP 8.5, Dompdf, Blade, PHPUnit.

**Spec:** `docs/superpowers/specs/2026-12-01-voucher-print-layout-design.md`

## Global Constraints

- Preserve the generated PDF's font family and font sizes.
- Keep the existing Letter portrait PDF contract: two half-sheet vouchers per sheet when they fit, with the existing cut guide.
- Keep totals and all six signatory fields together; retain full-sheet handling for content that cannot fit.
- Preserve the generated PDF's typography, voucher information, and existing print/revision behavior.
- Do not redesign the overall voucher or change business rules.

## Review Focus

- Eight short single-line particulars should use a half sheet; pin this in `VoucherPrintingTest`.
- Nine particulars and genuinely long/multiline rows should retain full-sheet behavior; retain the existing nine-particular and multiline-remark tests.
- Two half-sheet vouchers must remain two-up on one Letter page with a cut guide; retain the existing batch-print test and inspect a rendered two-up PDF.
- Signatory row pitch should match the system preview's 3.35rem minimum row height plus 0.5rem gap (about 46.2 pt at a 16 px root size), without altering type sizes; assert the PDF row pitch and preserve font-size checks in `VoucherDocumentViewTest`.
- Long remarks must not separate the total/signatures or clip content; retain the existing full-sheet overflow test and inspect the resulting PDF.

---

### Task 1: Calibrate half-sheet fit and signatory spacing

**Files:**
- Modify: `app/Actions/Vouchers/PrintVouchersAction.php::fitsHalfSheet`
- Modify: `resources/views/vouchers/print.blade.php`
- Test: `tests/Feature/VoucherPrintingTest.php`
- Test: `tests/Feature/VoucherDocumentViewTest.php`
- Modify: `docs/superpowers/specs/2026-12-01-voucher-print-layout-design.md`

**Interfaces:**
- Consumes: `PrintVouchersAction::fitsHalfSheet(array $document): bool` and the existing `vouchers.print` Blade view.
- Produces: The pictured eight-single-line-particular voucher is classified as `half`; the existing nine-particular and long-remark cases remain `full`. Half-sheet PDF signatory spacing follows the current system preview, with existing PDF font families/sizes unchanged.

- [x] **Step 1: Add regression coverage for the eight-row fit boundary**

Add a test named `test_eight_short_particulars_use_a_half_sheet` in `VoucherPrintingTest.php`. Submit eight one-line expense items and capture the `sheets` argument passed to `vouchers.print`; assert the first sheet type is `half`. Keep `test_vouchers_with_nine_particulars_use_a_full_sheet` unchanged.

- [x] **Step 2: Run the targeted test to verify the boundary regression**

Run: `php artisan test --compact tests/Feature/VoucherPrintingTest.php --filter=eight_short_particulars`
Expected: FAIL because the voucher currently gets classified as `full`.

- [x] **Step 3: Add a PDF signatory-spacing regression**

Add `test_signatory_row_spacing_matches_system_preview_on_half_and_full_sheets` in `VoucherDocumentViewTest.php`. Capture the `y` positions of the first and second `.signature-name` rows using `Frame::get_position('y')`; assert the difference is 46.2 pt within 1 pt for both sheet sizes. Keep existing DejaVu Sans and 10 pt content assertions unchanged.

- [x] **Step 4: Run the targeted signatory test to verify the spacing regression**

Run: `php artisan test --compact tests/Feature/VoucherDocumentViewTest.php --filter=signatory`
Expected: FAIL against the current PDF spacing.

- [x] **Step 5: Adjust fit calculation and half-sheet row spacing**

Update `fitsHalfSheet` to account for rendered line height and vertical cell padding so eight short rows fit, while nine rows and multiline content that exceed the measured half-sheet budget remain full-sheet. Update the half-sheet particular-cell vertical spacing to match that calculation. Do not reduce font sizes or change the full-sheet template.

- [x] **Step 6: Align PDF signatory spacing to the system preview**

Set the signatory row pitch in both PDF layouts to approximately 46.2 pt, matching the system preview's 3.35rem row height plus 0.5rem gap at a 16 px root size. This expands the current 31.358 pt half-sheet row pitch and may tighten the full-sheet layout. Preserve font family, font size, and role order.

- [x] **Step 7: Run focused print tests**

Run: `php artisan test --compact tests/Feature/VoucherPrintingTest.php tests/Feature/VoucherDocumentViewTest.php`
Expected: PASS, including eight-row half-sheet, nine-row full-sheet, long-remark overflow, existing two-up/page-count, and typography checks.

- [x] **Step 8: Inspect the generated layouts at actual print size**

At 100% PDF zoom, inspect the one-voucher eight-row half-sheet, two-up output, and nine-row full-sheet overflow. Verify the half-sheet boundary, amount column, cut guide, footer, totals, and signatures. The rendered samples show no clipping.

- [x] **Step 9: Record the verified acceptance result**

The print-sizing change's acceptance cases passed; the parent Stage 6 remains in progress because deduction, long-description continuation, and other stage-level print checks are still outstanding. The two focused print test files passed (26 tests, 97 assertions). The full suite had one separate reproducible failure in `StageOneAccessTest::test_new_accounts_are_required_to_change_their_temporary_password` (expected `/profile`, received `/dashboard`).
