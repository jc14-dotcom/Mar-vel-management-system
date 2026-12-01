# Voucher Print Layout Design

## Intent

Make ordinary generated vouchers, including the pictured voucher with eight short particulars, fit one half of short bond paper (8.5 x 5.5 inches) without changing the PDF's font family or font sizes. Keep long vouchers readable by moving them to full-sheet output rather than clipping or shrinking text. Match PDF signatory spacing to the current system preview.

## Constraints and non-goals

- Preserve the existing Letter portrait PDF contract: two half-sheet vouchers per sheet when they fit, with the existing cut guide.
- Keep totals and all six signatory fields together; retain full-sheet handling for content that cannot fit.
- Preserve the generated PDF's typography, voucher information, and existing print/revision behavior.
- Do not redesign the overall voucher or change business rules.

## Sizing analysis

The original half-voucher box was 378 pt high with 10 pt top and 7 pt bottom padding (395 pt total, about 5.49 in). The current box uses 4 pt top and 7 pt bottom padding (389 pt total, about 5.40 in), inside a 396 pt (5.5 in) slot. The current box is smaller, not larger. However, the fit calculation divides a 128 pt particulars budget among rows, subtracts 6 pt of assumed padding, and compares the result to an 11.5 pt line height. At eight single-line rows this yields 10 pt per row and zero allowable lines, so the example is classified as full-sheet.

A rendered half-sheet PDF measures 31.358 pt between the two signatory rows. The system preview uses a 3.35rem row height plus a 0.5rem gap, approximately 46.2 pt at the default 16 px root size.

The revised fit budget is 110 pt. With eight particulars, each row receives 11.75 pt of content height plus 2 pt of vertical padding, allowing one 11.5 pt text line without reducing font size. Nine particulars remain full-sheet. Half- and full-sheet signature cell padding now produces the target 46.2 pt row pitch.

## Approaches

1. **Adjust the existing layout and fit calculation (selected).** Keep the current Dompdf template and paper contract; make row/signatory spacing and the half-sheet fit threshold agree with actual rendered heights. The user selected the system preview as the signatory-spacing reference.
2. **Shrink or clip content to force half-sheet output.** Rejected because it harms readability and can omit voucher information.
3. **Replace the current two-up layout with a different page format.** Rejected because it conflicts with the approved Letter/two-up print contract.

## Implementation calls

- Calibrate the half-sheet layout against an ordinary eight-single-line-particular voucher. Preserve text sizes; use vertical spacing and row-height changes to fit.
- Send genuinely overlong content to full-sheet output using the existing overflow behavior.
- Match PDF signatory row pitch to the system preview: its 3.35rem minimum row height plus 0.5rem row gap is approximately 46.2 pt at the default 16 px root size. Preserve PDF font style and size.
- Verify rendered PDF page count and inspect the half-sheet, two-up, and overflow layouts at actual print size.

## Approval

Approved by the user on 2026-12-01. The current system preview is the reference for PDF signatory spacing.

## Signatory name and underline consistency

- **Intent:** Make all six printed signatory names match the Prepared By name's font size and spacing above its underline.
- **Selected approach:** Use the Prepared By name treatment for every signatory in both half- and full-sheet PDFs. Preserve the role labels, order, and the approved 46.2 pt spacing between signature rows; adjust only signature-cell padding if needed to keep that row pitch.
- **Rejected alternatives:** Keep separate per-role styling, which perpetuates the mismatch, or change Prepared By to match the other names, which ignores the user's chosen reference.
- **Constraints:** Do not change signature labels, font family, or role order. Verify the rendered PDF, not only the Blade markup.
- **Approval:** Approved by the user on 2026-12-01.
- **Verified result:** All six names share the 11 pt, 1 pt top-padding, 13 pt minimum-height treatment. Existing cell padding retained the 46.2 pt row pitch in both PDF layouts.
