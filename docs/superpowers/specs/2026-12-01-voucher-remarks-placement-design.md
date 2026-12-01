# Voucher Remarks Placement Design

## Intent

Place remarks at the bottom of the particulars area on half-sheet vouchers, matching the supplied printed-voucher reference.

## Current behavior

Remarks render as ordered rows after voucher items. Half-sheet rows already receive reserved heights from the particulars fit calculation, but their cells are top-aligned, leaving remarks above the bottom edge.

## Approaches

1. **Bottom-align existing half-sheet remark cells (selected).** Reuse the current row heights and bottom-align remark content within each reserved row. This is the smallest change and leaves fit and overflow behavior intact.
2. **Rebuild the particulars area as a fixed-height layout.** Could group multiple remarks together, but adds structural complexity and Dompdf layout risk for the pictured case.
3. **Insert spacer rows.** Rejected because additional rows would affect the existing fit calculation and can create overflow.

## Constraints and non-goals

- Apply the placement change only to half-sheet vouchers; leave full-sheet output unchanged.
- Preserve remark order, color, escaping, amount-column behavior, and placement before the total.
- Do not change row sizing, overflow classification, typography, or signature layout.

## Verification

Add a focused regression assertion for half-sheet remark-cell alignment and run the relevant PDF tests. Inspect rendered output to confirm remarks sit near the bottom rule without moving the total or signatures.

## Approval

Approved by the user on 2026-12-01.
