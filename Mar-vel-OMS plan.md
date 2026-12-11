# Mar-vel OMS Phase 1 Implementation Plan

**Status:** Approved plan; implementation is in progress. This document distinguishes implemented work from work that still needs implementation or acceptance evidence.
**Audience:** Agentic coding agents implementing Phase 1.
**Source of truth:** [Mar-vel OMS Ph1 Architecture.md](Mar-vel%20OMS%20Ph1%20Architecture.md), this plan, and the reference voucher images in `docs/reference/vouchers/`. Use `IMG_20261127_102616_639.jpg` as the primary print-layout reference.

## How to Use This Plan

1. Read the root `AGENTS.md` and the architecture document before changing application code.
2. Implement stages in order. A stage may be split into smaller tasks, but do not start a dependent stage before its predecessor passes its exit gate.
3. Keep database and UI contracts aligned. Update this plan and the architecture document when the user approves a material decision change.
4. If a missing decision affects money, numbering, authorization, audit history, or printed records, stop and ask the user. For minor implementation details, use the defaults in this plan and report the choice.
5. Do not claim an acceptance check passed unless it was actually run and its output was inspected. Record checks that could not be run.

## Implementation Progress Snapshot — 2026-11-30

The application and Git repository already exist. “Implemented” below means code is present; it does not mean every exit check has passed.

| Stage | Current status | Remaining work or evidence |
|---|---|---|
| 0 — Foundation | Laravel application and repository are established; the current frontend build passed. | Verify a clean local setup, migrations, secrets handling, and login. The build result does not replace a fresh-setup check. |
| 1 — Accounts and RBAC | Authentication, account, and permission implementation is present. | Resolve or confirm the intended behavior for the failing temporary-password redirect test; complete the permission-matrix checks. |
| 2 — Projects and settings | Project autocomplete, explicit project-add selection, and the approved project/scope editor layout are implemented. | Verify project rename/merge history behavior and print-template settings against their exit checks. |
| 3 — Voucher rules | Voucher create/edit, server-side business rules, fixed wording for new vouchers, and printed-name snapshots are implemented. | Re-run the complete business-rule checks, including parallel numbering, backdating, totals, and legacy category preservation. |
| 4 — Audit and lifecycle | Audit, revision, cancellation, and edit-conflict code is present. | Verify stale-edit rejection, complete revision history, retained cancellation gaps, and authorization through the stage exit checks. |
| 5 — Screens and realtime | Inertia/Vue voucher screens and realtime integration are present. | Verify the two-session update, private-channel authorization, and socket-disconnect/reconnect acceptance cases. |
| 6 — Print and PDF | The eight-row half-sheet fit, signatory consistency, and half-sheet remark placement fixes are implemented. Focused print tests pass; Dompdf verifies remark text ends within 4 pt of the particulars-cell bottom. | Complete remaining Stage 6 checks for deductions, long descriptions, multi-page continuation, and other print acceptance cases before marking the stage complete. |
| 7 — Search and Excel export | Not implemented or evidenced in the current code review. | Implement filters and the protected `.xlsx` export, then inspect workbook values, types, and formula-injection handling. |
| 8 — Deployment, backups, and pilot | Not implemented or evidenced in the current code review. | Confirm the LAN setup, Windows service supervision, separate backup destination, restore test, and pilot. |

**Latest verification recorded:** `VoucherDocumentViewTest.php` and `VoucherPrintingTest.php` passed (28 tests, 102 assertions) with the existing PDO SQLite extensions enabled for the test processes. Dompdf confirms half-sheet remark text ends within 4 pt of the particulars-cell bottom; existing checks cover the half-sheet, two-up, overflow, and signatory layouts. The full suite reported 170 tests, 169 passed, and one unrelated failure: `StageOneAccessTest::test_new_accounts_are_required_to_change_their_temporary_password` expects a `/profile` redirect but receives `/dashboard`. Other Stage 6 scenarios remain outstanding.

## Fixed Phase 1 Decisions

- Build a LAN-only Laravel modular monolith on the required shared Windows PC. Use Laravel 13, Vue 3 with Inertia, MySQL, Laravel Reverb, and Echo. Do not introduce microservices.
- Inertia and Laravel web routes handle application requests. Do not add a separate REST API in Phase 1. Revisit this only if another client or integration is approved.
- Use app-managed employee accounts. No public sign-up. The Super Admin manages accounts, permissions, settings, and project maintenance.
- All employees can view, create, edit, and print shared vouchers by default. Permission controls can restrict users. Separate vouchers can be created concurrently; stale edits to the same voucher must be detected and rejected with a reload prompt.
- Assign `DV-YYYY-####` when the voucher is first saved, based on the system entry year. Backdating the voucher date must not change its number. Never reuse a cancelled number.
- Keep the voucher date separate from system creation, update, print, and audit timestamps.
- `Prepared By` starts with the logged-in account name but is editable. Store the actual creator account independently and immutably.
- Each voucher has a project and free-text scope; the optional category field remains separate in storage for legacy/history and future exports. Project is searchable. An unknown typed name is added only after the user selects the explicit Add option. The editor and newly generated printouts omit category.
- Preserve the approved office-form layout while using available screen width. In the editor, align field labels and underline rules on the same row; show Paid To and the full date without overlap or clipping. Show the date as a full month-name date, for example `November 30, 2026`, without changing the stored date.
- Put Project and Scope of Work on one row separated by a dash, with separate underlined values. Use the exact scope placeholder `scope of work`.
- Particulars are free-text expense, deduction, or amount-free heading rows. Expense and deduction rows require positive decimal amounts; headings require a description and have no amount. Only expense and deduction amounts contribute to the server-calculated total, and every voucher must contain at least one monetary row. Store ordered black/red remarks separately with their author and creation time; color is presentation only, not an approval or workflow state.
- Signature lines remain on paper. Prepared By remains editable printed text; Recommended By, Noted By, Checked By, Approved By, and Received By are nullable free-text printed-name snapshots suggested from active employees, not account IDs. The app does not capture digital approvals or track whether paper signatures were returned.
- Vouchers do not offer a per-voucher Full/Partial choice. New vouchers store the approved fixed `full/partial` marker, while edits preserve legacy payment-type values. Printed wording is always literal lowercase `full/partial`, regardless of stored legacy data.
- A post-print edit requires a reason, creates a new revision for fresh signatures, and supersedes the previous print. A cancelled voucher remains in the database with its number and reason.
- Phase 1 has no PR/PO fields, receipt uploads, or supporting-file attachments.
- Export a generic `.xlsx` with one row per particular. Printing provides PDF preview/download and a Print action using the same generated output.
- The backup destination is not yet selected. A separate external drive, NAS, or second machine is required before production use.

## Stage 0 — Repository and Local Development Foundation

**Goal:** Establish a reproducible baseline for the existing application and future changes.

**Tasks:**

- Preserve the existing Laravel application, Git history, architecture document, implementation plan, and voucher reference images. Do not reinitialize or overwrite the existing repository.
- Maintain the current Laravel 13 application with PHP 8.5, Vue 3, TypeScript, and Inertia. Keep the frontend and backend in one deployable application; do not scaffold a second app.
- Configure a supported MySQL release and a local development connection. Keep real credentials in ignored environment files and provide only safe example values in `.env.example`.
- Configure the database-backed queue for the small LAN deployment. Do not add Redis, Docker, cloud services, or a separate API unless a later approved requirement needs them.
- Establish a small feature-oriented structure using Laravel conventions; add only dependencies needed for an approved feature.

**Exit checks:**

- A fresh local setup can install dependencies, run migrations, build frontend assets, and serve the login screen.
- No real secrets are tracked. The application has no public registration route.
- The repository retains both project guidance documents and the reference voucher images.

## Stage 1 — Accounts, Authentication, and RBAC

**Goal:** Establish individual accountability and server-enforced permissions.

**Tasks:**

- Add app-managed user accounts with active/disabled state and a safe Super Admin bootstrap process. Never ship a shared default password or public account-registration flow.
- Implement Super Admin and Employee roles plus explicit permissions for voucher view, create, edit, print, export, cancel, account administration, project administration, and settings.
- Use `spatie/laravel-permission` for role and permission relationships while keeping app-managed account creation, temporary-password enforcement, and the existing audit event contract.
- Give employees view/create/edit/print access to shared vouchers by default. Keep permission administration Super Admin-only. Record permission changes in the audit history.
- Use Laravel policies or gates for every protected action. Frontend visibility is a usability aid, never the authorization boundary.
- Prefill `Prepared By` from the authenticated user, allow an authorized employee to edit that display value, and retain `created_by` as the actual account that saved the voucher.

**Exit checks:**

- Unauthenticated requests cannot reach voucher or project data.
- Employee and Super Admin accounts can print; accounts without `vouchers.print` are still denied.
- Prepared By can be edited while the creator identity remains attributable in the audit record.

## Stage 2 — Projects and Form Settings

**Goal:** Make project entry consistent while allowing new and historical projects.

**Tasks:**

- Create a searchable project master. Normalize whitespace and case for duplicate checks; display existing matches while an employee types.
- When the typed name is not an exact existing match, offer an explicit Add option and create the shared project only when the user selects it. Do not create a project from partial typing or silently merge similar names.
- Allow the Super Admin to rename or merge duplicate project records. Preserve the project name recorded on existing vouchers so maintenance does not rewrite historical documents.
- Store voucher scope and optional expense category as separate header values. Do not build a category management table. The editor and newly generated print documents collect/display scope only; preserve existing category values in storage and future exports.
- Add configurable print-template settings for company name, form number `MCS-OP-ACC-01F3`, effective date, template revision, and the notices shown in the reference voucher images.

**Exit checks:**

- A newly added project is available to other users and later searches only after the user selects the explicit Add option.
- Admin rename/merge actions are permission-protected and audited; old vouchers retain their recorded project display.
- Scope remains free text; category remains a separate stored value without a managed catalog and is not collected by the current editor.

## Stage 3 — Voucher Data and Business Rules

**Goal:** Implement the core voucher record and reliable calculations.

**Tasks:**

- Add `vouchers` and `voucher_items`. A voucher stores its unique number, actual voucher date, payee, project reference and name snapshot, scope, category, the approved fixed `full/partial` marker for new records, creator, Prepared By display name, five nullable free-text printed-name snapshots (Recommended By, Noted By, Checked By, Approved By, and Received By), status, and timestamps. Do not offer a per-voucher Full/Partial choice; preserve existing legacy payment-type values when editing.
- Add voucher items with description, nullable decimal amount, line type (`expense`, `deduction`, or `heading`), and display order. Expense and deduction rows require positive amounts; headings have no amount. Do not add quantity/unit/rate fields in Phase 1.
- Calculate totals on the server using decimal arithmetic: sum expenses minus sum deductions, ignoring headings. Require at least one expense or deduction row. Treat submitted browser totals as display-only and recalculate before saving and printing.
- Store remarks as ordered records separate from voucher items, with `black`/`red` presentation color and server-assigned author/time. Include them in audit and revision snapshots; never treat their color as workflow status.
- Add a yearly sequence record and allocate numbers inside a database transaction with a unique constraint. Use the system entry year; format with at least four sequence digits and allow the sequence to grow beyond four digits.
- Support backdated voucher dates without altering `created_at`, number sequence, or audit timestamps.
- Require the fields needed to produce a valid voucher: voucher date, payee, project, payment type, and at least one expense or deduction row with a valid amount. A heading-only voucher is invalid. Keep scope free text; category remains optional, separate in storage, and preserved when omitted by the editor.

**Exit checks:**

- Parallel voucher creation cannot produce duplicate numbers.
- Backdated vouchers receive the next entry-year number and retain distinct system timestamps.
- Expense, deduction, and total values are correct to two decimal places and use PHP currency formatting; headings do not affect totals, and a voucher cannot contain only headings.
- The voucher can be edited before its first print without losing its creator or activity history.

## Stage 4 — Audit, Revisions, Cancellation, and Edit Conflicts

**Goal:** Preserve a reliable history of changes and printed versions.

**Tasks:**

- Add append-only audit events for voucher creation, edits, cancellation, project maintenance, permission changes, and printing. Record actor, timestamp, action, and field changes; never log passwords or secrets.
- Add a monotonically increasing record version for optimistic concurrency. Reject a save based on a stale version, show that another user saved first, and reload the current values.
- Keep a voucher lifecycle such as `draft`, `printed`, `reprint_required`, and `cancelled`. Do not invent a digital `signed` or `approved` state.
- Require a reason for post-print edits and cancellations. Preserve a complete snapshot for each printed revision, including all five nullable printed-name values, identify prior prints as superseded after a new revision is printed, and retain each generated unsigned PDF in protected local storage.
- Do not hard-delete vouchers, revisions, or audit events. Never recycle cancelled voucher numbers.

**Exit checks:**

- The audit trail distinguishes the actual creator from editable Prepared By text and shows who changed each field and when.
- A stale editor cannot silently overwrite a newer save.
- Editing a printed voucher requires a reason and produces a new revision; the old revision remains accessible and marked superseded.
- Cancellation leaves a retained record and a permanent sequence gap.

## Stage 5 — Voucher Screens and Real-Time Updates

**Goal:** Let employees work from a shared browser interface and see relevant changes promptly.

**Tasks:**

- Build Inertia/Vue pages for the voucher list, search/filter, create/edit form, activity history, project autocomplete, and permission-controlled actions. Filter the list by the system creation date in Asia/Manila across all users, separately from `voucher_date`; preserve this filter with search/status and pagination and show 100 results per filtered page for batch selection. Keep the editor wide enough to use available screen space while preserving the office form's print layout.
- Align field labels and underline rules horizontally. Keep Paid To and the non-wrapping full month-name date visible together. Place Project and Scope of Work on one row, separated by a dash, with independent underlines and the exact `scope of work` placeholder. Do not render or submit the expense category.
- Let users explicitly choose an expense, deduction, or description-only heading row. Keep heading amounts empty and omit them from the total preview; require amounts for expenses/deductions and prevent saving a voucher that has no monetary row.
- Allow ordered remark rows beneath particulars and before the total, each with text and a black/red presentation-color choice. Do not expose remark author/time as editable fields; omitted remarks preserve the current list and a submitted list synchronizes it (`[]` clears it).
- Use searchable employee suggestions for the five optional signatory fields while allowing arbitrary free-text names without creating or requiring employee accounts. Keep the entered names as printed-name snapshots, separate from audit actor identity.
- Use Laravel validation and authorization for all writes. The browser may calculate a preview, but only the server decides saved totals and permissions.
- Broadcast voucher/project change events through Reverb and Echo after the database transaction commits. Use authenticated private channels and send only the identifiers and version needed to refresh the screen.
- On a relevant event, refresh the affected Inertia data. Show connection state; after a WebSocket reconnect, fetch current data because the database is authoritative.
- Use MySQL for the queue. Supervise the Reverb process and queue worker as auto-starting services on the Windows host.

**Exit checks:**

- At the agreed desktop viewport, the authenticated editor uses the available width; inline labels/rules, Paid To/date, the Project/Scope row, and category omission match the approved layout.
- The date is visibly formatted as a full month-name date, and the five employee-suggested signatory fields still accept arbitrary free-text names without creating employee accounts.
- Headings and remarks can be entered in order; an empty submitted remark list clears current remarks while an omitted list preserves them, and client input cannot set remark authorship or timestamps.
- Two browser sessions see newly created and updated vouchers without manual full-page refresh under normal LAN operation.
- Unauthorized users cannot subscribe to protected channels or receive voucher data.
- If Reverb disconnects, saving and viewing still work through the application; clients refresh after reconnection.
- Filtering by creation date uses Asia/Manila day boundaries against `created_at`, includes matching vouchers from all users regardless of `voucher_date`, and preserves search/status through pagination.

## Stage 6 — Print Layout and PDF

**Goal:** Reproduce the provided form cleanly while supporting readable variable-length vouchers.

**Tasks:**

- Implement one print template based on the reference voucher images, including Paid To, Cost Center/Project, Scope of Work, Date, Particulars, Amount, Total, payment receipt wording, signature lines, form number, effective date, template revision, and footer notices.
- Always print the literal lowercase wording `full/partial`, independent of the stored payment-type value. Print the five optional signatory names in their matching signature cells; keep all user-provided values escaped.
- Render amount-free headings without an amount, then render ordered black/red remarks in the particulars column before the total. Read remarks from the immutable voucher revision snapshot; preserve earlier snapshots and generated PDFs after edits.
- Display the project and scope together on one row, separated by a dash; retain category separately in storage and omit it from the editor and newly generated printouts. Show dates with the full month name. Center and uppercase the printed names without changing stored names. Keep voucher revision distinct from form-template revision.
- Generate PDF output with the selected PHP Dompdf wrapper and store each generated unsigned PDF privately by voucher revision. The Print action should print the same generated PDF used for preview/download.
- Allow individual and batch reprinting of printed vouchers from their latest active revision, with batches limited to 100 voucher IDs. Reprints must not change voucher status, record version, revision count, or the original revision PDF; retain the new batch PDF separately and reference it in a `voucher.reprinted` audit event. Keep cancelled vouchers unprintable.
- Lay out two half-Letter vouchers vertically on one Letter-sized short-bond sheet when both fit, with a cut guide. If a voucher needs more than half a sheet, allocate it a full sheet and start the next voucher on a fresh sheet.
- Continue very long vouchers onto full short-bond sheets, repeat the voucher number, and keep the total and signature block together on the final sheet. Preserve readable type; do not shrink text to force-fit.

**Exit checks:**

- Render and inspect single, two-up, deduction, long-description, and multi-page cases at actual print size.
- Verify headings never display an amount, remarks retain order/color and escape user text, half-sheet remarks sit at the bottom of the particulars area, and remark content participates in half-sheet fit and overflow without separating the total/signatures.
- Compare spacing, footer, labels, borders, amount alignment, and signature blocks against the reference images. Confirm the full date is not clipped beside Paid To, field labels align with their rules, and the Project/Scope row follows the approved layout.
- Confirm each nullable optional printed name appears in its matching cell, and legacy payment-type values still produce the fixed `full/partial` wording.
- Confirm generated printouts center and uppercase printed names and omit expense category while retaining existing category values in storage and future exports.
- Confirm the PDF preview and Print action produce the same layout and that totals/signatures are not split incorrectly.
- Confirm a batch of 100 vouchers is accepted, a batch of 101 is rejected without side effects, and server-side permission/cancelled-voucher checks remain enforced.
- Confirm a printed voucher can be reprinted individually and in a mixed batch without changing its current revision or original PDF, and that cancelled vouchers remain excluded.

## Stage 7 — Search and Excel Export

**Goal:** Support follow-up Excel encoding without a company-specific workbook.

**Tasks:**

- Add filters for voucher number, voucher date, project, payee, and category, with sensible date-range defaults.
- Generate a generic `.xlsx` with one row per particular and repeated voucher metadata. Include voucher number, actual date, system entry timestamp, payee, project, scope, category, payment type, description, line type, amount, and creator/Prepared By values.
- Export numeric cells as numeric values. Include an explicit deduction type and signed/net amount suitable for spreadsheet calculations; protect against spreadsheet formula injection in text fields.
- Apply the same server-side authorization to searches, detail views, and exports.

**Exit checks:**

- The export opens in Excel, has one row per particular, preserves decimals/dates, and totals consistently with the voucher.
- Search results and exports respect permission restrictions and filters.

## Stage 8 — LAN Deployment, Backups, and Pilot

**Goal:** Run the app reliably on the available shared Windows PC and prepare for office use.

**Tasks:**

- Configure the web server to serve only Laravel's `public` directory. Bind MySQL to the host; expose only the application and WebSocket ports to the office LAN through Windows Firewall.
- Configure a stable LAN hostname or reserved address and HTTPS with an office-trusted certificate where feasible. Disable production debug output.
- Run MySQL, the web server, Reverb, and the queue worker as supervised auto-start services. Ensure the shared PC does not sleep during office hours and document that a shutdown makes the system unavailable.
- Provide a separate backup destination before launch. Schedule daily database backups, retain rotating daily and monthly copies, keep a separate/offline copy, and perform a documented restore check before rollout and on a regular schedule.
- Pilot with a small employee group. Compare printouts with the existing form, verify Excel encoding, exercise role permissions, and keep the existing paper process available during the pilot.
- Record maintenance steps for deployment, process restart, log review, account deactivation, backup, and restore in this plan or the existing project guidance; do not add cloud runtime dependencies.

**Release gate:**

- A Windows restart brings the required services back automatically.
- Only office-LAN clients can reach the app; employee PCs cannot connect directly to MySQL.
- A backup from the separate destination has been restored successfully into a test database.
- Users complete a voucher from entry through printed revision and Excel export using the agreed rules.

## Phase 2 and Later

Keep later work outside Phase 1 unless separately approved. Candidate modules include PR/PO linkage, receipt attachments, digital approvals, project budgets, and other office-management features. Add these as modules inside the Laravel application first; reconsider separate services only if scale or independent deployment needs justify them.

## Final Acceptance Checklist

- Accounts, permissions, account deactivation, and private-channel authorization behave as defined.
- Backdated date, entry timestamp, yearly numbering, cancellation, and revision history remain distinct and auditable.
- Parallel creation is safe; stale same-voucher edits are rejected without data loss.
- Scope free text, explicit project-add/merge, expense rows, deduction rows, amount-free headings, ordered black/red remarks, and server-calculated totals are correct. A voucher must contain a monetary row; headings and remarks are not monetary entries. Existing category values remain stored and available to future exports but are not collected or shown in the editor or new printouts.
- Print and PDF match the sample, two-up sheets cut cleanly, long vouchers continue readably, and only the final page carries the complete total/signature block.
- New vouchers use the fixed `full/partial` marker, legacy values are preserved on edit, printed wording is fixed, and nullable printed-name snapshots appear in their matching cells without becoming account identities or digital approvals.
- `.xlsx` export reflects the same values as the saved voucher and does not evaluate user text as formulas.
- Realtime failure does not corrupt or block persisted voucher data.
- Restore from the production backup destination succeeds.
