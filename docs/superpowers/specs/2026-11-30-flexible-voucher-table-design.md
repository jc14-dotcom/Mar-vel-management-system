# Flexible Voucher Table Design

## Intent

Let users reproduce the varied particulars shown in the office voucher samples: descriptive heading rows without amounts, multiline particulars, and separate black or red remarks. Preserve reliable voucher totals, printable revisions, and audit history.

## Goals

- Allow an explicit heading/description-only row with no amount.
- Keep expense and deduction amounts numeric and positive; calculate totals on the server from those rows only.
- Preserve multiline particulars as free text.
- Allow multiple remarks with individually selected black or red text, shown in the particulars column below the item rows and before the total.
- Record who added each remark and when. Include remarks in revision snapshots and printed output.
- Allow remarks before or after printing. A post-print change requires a reason, creates or updates the pending revision, and does not alter an already-generated PDF.

## Non-goals

- Free-text amounts, quantity/unit/rate fields, or user-entered totals.
- Automatic subtotals for groups of particulars.
- Treating remark color as an approval, review, or workflow status.
- Digital approvals, receipt attachments, or changes to voucher numbering.
- Changing exports in this feature; future exports must not treat headings or remarks as monetary entries.

## Constraints

- The current request validation and `voucher_items` schema require every row to have a positive decimal amount and an expense/deduction line type. Supporting headings therefore changes an existing business rule and requires coordinated schema, validation, total calculation, UI, print, and plan updates.
- Keep business rules and totals in Laravel. A heading must never affect the total; a missing amount must not silently turn an expense or deduction into a heading.
- Preserve existing voucher revisions, generated PDFs, and audit events. Do not edit a previously generated PDF when a remark or row changes.
- Keep user-provided text escaped in HTML/PDF output and preserve the existing Phase 1 architecture.

## Approaches

1. **Allow free text in both columns.** This seems flexible, but makes totals, deductions, and numeric exports ambiguous and unsafe.
2. **Use explicit amount-free heading rows and keep monetary rows numeric (selected).** This supports descriptive group labels without weakening calculation rules. Store remarks separately so each can have its own color and author/time. This matches the selected `flexible_text_rows` approach while keeping accounting values unambiguous.
3. **Add structured groups and subtotals.** This could model grouped calculations directly, but adds complexity beyond the samples and request; internal calculations can remain multiline descriptive text for now.

## Design

An item row is either an expense, a deduction, or a heading. Expense and deduction rows require a positive decimal amount; a heading requires a description and has no amount. The server sums expense amounts and subtracts deduction amounts, ignoring headings. The editor makes the row kind explicit so a blank amount cannot silently change the meaning of an existing row.

Store remarks as separate ordered entries with text, a black/red display color, author, and creation time. Color is presentation only. Render remarks within the particulars column after item rows and before the total. Capture them in voucher revision snapshots and audit the change. On a post-print edit, use the existing reason and pending-revision behavior; keep the prior PDF immutable.

The implementation must update the architecture and implementation plan to permit amount-free headings and define remark behavior before product code is changed.

## Acceptance checks

- A heading can be saved and printed without an amount and never changes the total.
- An expense or deduction without a valid positive decimal amount is rejected.
- Multiline descriptions and multiple black/red remarks render in the intended order and column.
- Remarks preserve author/time and appear in revision snapshots and audit history.
- A post-print remark change requires a reason, preserves the old PDF, and appears only in the pending/new revision.
- Totals remain server-calculated and existing expense/deduction behavior is unchanged.

## Approval

Approved by the user. Product implementation has not started.
