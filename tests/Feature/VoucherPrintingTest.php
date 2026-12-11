<?php

namespace Tests\Feature;

use App\Actions\Vouchers\BuildVoucherRevisionSnapshotAction;
use App\Models\AuditEvent;
use App\Models\Permission;
use App\Models\Project;
use App\Models\Role;
use App\Models\User;
use App\Models\Voucher;
use App\Models\VoucherRevision;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class VoucherPrintingTest extends TestCase
{
    use RefreshDatabase;

    public function test_printing_a_draft_saves_and_returns_its_generated_pdf(): void
    {
        Storage::fake('local');
        $employee = $this->employeeWithPrintPermission();
        $voucher = Voucher::factory()->create([
            'payee' => 'Office supplies',
            'scope_of_work' => 'Supplies',
        ]);
        foreach (range(0, 7) as $sortOrder) {
            $voucher->items()->create([
                'description' => 'Office supplies item '.($sortOrder + 1),
                'amount' => '42.00',
                'line_type' => 'expense',
                'sort_order' => $sortOrder,
            ]);
        }

        $response = $this->actingAs($employee)
            ->post(route('vouchers.print.store'), ['voucher_ids' => [$voucher->id]]);

        $response->assertOk()
            ->assertHeader('content-type', 'application/pdf');

        $revision = $voucher->revisions()->sole();
        $this->assertNotNull($revision->generated_pdf_path);
        Storage::disk('local')->assertExists($revision->generated_pdf_path);
        $this->assertSame('printed', $voucher->fresh()->status);
    }

    public function test_vouchers_with_nine_particulars_use_a_full_sheet(): void
    {
        Storage::fake('local');
        $employee = $this->employeeWithPrintPermission();
        $voucher = Voucher::factory()->create();

        foreach (range(1, 9) as $sortOrder) {
            $voucher->items()->create([
                'description' => 'Office supplies',
                'amount' => '42.00',
                'line_type' => 'expense',
                'sort_order' => $sortOrder,
            ]);
        }

        $pdf = \Mockery::mock(\Barryvdh\DomPDF\PDF::class);
        $pdf->shouldReceive('setPaper')->once()->with('letter', 'portrait')->andReturnSelf();
        $pdf->shouldReceive('output')->once()->andReturn('%PDF-1.4 test');
        $printedSheets = [];

        Pdf::shouldReceive('loadView')
            ->once()
            ->withArgs(function (string $viewName, array $viewData) use (&$printedSheets): bool {
                $printedSheets = $viewData['sheets'];

                return $viewName === 'vouchers.print';
            })
            ->andReturn($pdf);

        $this->actingAs($employee)
            ->post(route('vouchers.print.store'), ['voucher_ids' => [$voucher->id]])
            ->assertOk();

        $this->assertSame('full', $printedSheets[0]['type']);
    }

    public function test_eight_short_particulars_use_a_half_sheet(): void
    {
        Storage::fake('local');
        $employee = $this->employeeWithPrintPermission();
        $voucher = Voucher::factory()->create([
            'payee' => 'Office supplies',
            'project_name_snapshot' => 'Office',
            'scope_of_work' => 'Supplies',
        ]);

        foreach (range(0, 7) as $sortOrder) {
            $voucher->items()->create([
                'description' => 'Office supplies item '.($sortOrder + 1),
                'amount' => '42.00',
                'line_type' => 'expense',
                'sort_order' => $sortOrder,
            ]);
        }

        $pdf = \Mockery::mock(\Barryvdh\DomPDF\PDF::class);
        $pdf->shouldReceive('setPaper')->once()->with('letter', 'portrait')->andReturnSelf();
        $pdf->shouldReceive('output')->once()->andReturn('%PDF-1.4 test');
        $printedSheets = [];

        Pdf::shouldReceive('loadView')
            ->once()
            ->withArgs(function (string $viewName, array $viewData) use (&$printedSheets): bool {
                $printedSheets = $viewData['sheets'];

                return $viewName === 'vouchers.print';
            })
            ->andReturn($pdf);

        $this->actingAs($employee)
            ->post(route('vouchers.print.store'), ['voucher_ids' => [$voucher->id]])
            ->assertOk();

        $this->assertSame('half', $printedSheets[0]['type']);
    }

    public function test_full_sheet_voucher_pdf_uses_one_page(): void
    {
        $pdf = Pdf::loadView('vouchers.print', [
            'sheets' => [[
                'type' => 'full',
                'documents' => [[
                    'voucher_number' => 'DV-2026-0001',
                    'payee' => 'Office supplies',
                    'voucher_date_label' => 'November 30, 2026',
                    'project_scope_label' => 'Office - Supplies',
                    'items' => array_fill(0, 9, [
                        'description' => 'Paper and office supplies',
                        'line_type' => 'expense',
                        'amount_label' => '42.00',
                    ]),
                    'total_label' => '378.00',
                    'payment_type_label' => 'full',
                    'prepared_by' => 'Prepared By',
                    'recommended_by' => null,
                    'noted_by' => null,
                    'checked_by' => null,
                    'approved_by' => null,
                    'received_by' => null,
                ]],
            ]],
            'settings' => [
                'company_name' => 'Mar-vel',
                'form_number' => 'MCS-OP-ACC-01F3',
                'effective_date' => null,
                'template_revision' => '1',
                'procedural_notices' => '',
            ],
        ])->setPaper('letter', 'portrait');

        $pdf->output();

        $this->assertSame(1, $pdf->getDomPDF()->getCanvas()->get_page_count());
    }

    public function test_batch_print_accepts_100_vouchers(): void
    {
        Storage::fake('local');
        $employee = $this->employeeWithPrintPermission();
        $project = Project::factory()->create();
        $vouchers = Voucher::factory()->count(100)->create([
            'project_id' => $project->id,
            'project_name_snapshot' => $project->name,
            'created_by' => $employee->id,
            'total_amount' => '1.00',
        ]);

        foreach ($vouchers as $voucher) {
            $voucher->items()->create([
                'description' => 'Office supplies',
                'amount' => '1.00',
                'line_type' => 'expense',
                'sort_order' => 0,
            ]);
        }

        $pdf = \Mockery::mock(\Barryvdh\DomPDF\PDF::class);
        $pdf->shouldReceive('setPaper')->once()->with('letter', 'portrait')->andReturnSelf();
        $pdf->shouldReceive('output')->once()->andReturn('%PDF-1.4 batch');
        $printedDocumentCount = 0;
        Pdf::shouldReceive('loadView')
            ->once()
            ->withArgs(function (string $viewName, array $viewData) use (&$printedDocumentCount): bool {
                $printedDocumentCount = array_sum(array_map(
                    fn (array $sheet): int => count($sheet['documents']),
                    $viewData['sheets'],
                ));

                return $viewName === 'vouchers.print';
            })
            ->andReturn($pdf);

        $this->actingAs($employee)
            ->post(route('vouchers.print.store'), ['voucher_ids' => $vouchers->modelKeys()])
            ->assertOk()
            ->assertHeader('content-type', 'application/pdf');

        $this->assertSame(100, $printedDocumentCount);
        $this->assertSame(100, Voucher::query()->where('status', 'printed')->count());
        $this->assertSame(100, VoucherRevision::query()->count());
        $this->assertSame(100, AuditEvent::query()->where('action', 'voucher.printed')->count());
        Storage::disk('local')->assertExists(VoucherRevision::query()->value('generated_pdf_path'));
    }

    public function test_batch_print_rejects_101_vouchers_without_creating_history_or_pdfs(): void
    {
        Storage::fake('local');
        $employee = $this->employeeWithPrintPermission();
        $project = Project::factory()->create();
        $vouchers = Voucher::factory()->count(101)->create([
            'project_id' => $project->id,
            'project_name_snapshot' => $project->name,
            'created_by' => $employee->id,
        ]);

        $this->actingAs($employee)
            ->from('/vouchers')
            ->post(route('vouchers.print.store'), ['voucher_ids' => $vouchers->modelKeys()])
            ->assertRedirect('/vouchers')
            ->assertSessionHasErrors([
                'voucher_ids' => 'The voucher ids field must not have more than 100 items.',
            ]);

        $this->assertSame(0, VoucherRevision::query()->count());
        $this->assertSame(0, AuditEvent::query()->count());
        $this->assertSame([], Storage::disk('local')->allFiles('vouchers/prints'));
    }

    public function test_printing_two_drafts_persists_one_two_up_pdf_for_both_revisions(): void
    {
        Storage::fake('local');
        $employee = $this->employeeWithPrintPermission();
        $vouchers = Voucher::factory()->count(2)->create();

        foreach ($vouchers as $voucher) {
            $voucher->items()->create([
                'description' => 'Office supplies',
                'amount' => '42.00',
                'line_type' => 'expense',
                'sort_order' => 0,
            ]);
        }

        $response = $this->actingAs($employee)
            ->post(route('vouchers.print.store'), [
                'voucher_ids' => $vouchers->modelKeys(),
            ]);

        $response->assertOk()
            ->assertHeader('content-type', 'application/pdf');

        $revisions = VoucherRevision::query()->orderBy('voucher_id')->get();
        $this->assertCount(2, $revisions);
        $this->assertSame($revisions[0]->generated_pdf_path, $revisions[1]->generated_pdf_path);
        Storage::disk('local')->assertExists($revisions[0]->generated_pdf_path);
    }

    public function test_reprinting_a_printed_voucher_reuses_its_current_revision_and_preserves_history(): void
    {
        Storage::fake('local');
        $employee = $this->employeeWithPrintPermission();
        $voucher = Voucher::factory()->create([
            'payee' => 'Current voucher value',
            'status' => 'printed',
            'record_version' => 7,
        ]);
        $voucher->items()->create([
            'description' => 'Lighting parts',
            'amount' => '100.00',
            'line_type' => 'expense',
            'sort_order' => 0,
        ]);
        $snapshot = app(BuildVoucherRevisionSnapshotAction::class)->handle($voucher);
        $olderSnapshot = $snapshot;
        $olderSnapshot['payee'] = 'Superseded snapshot';
        $snapshot['payee'] = 'Current printed snapshot';
        $olderPdfPath = 'vouchers/prints/older.pdf';
        $currentPdfPath = 'vouchers/prints/current.pdf';
        Storage::disk('local')->put($olderPdfPath, '%PDF-1.4 older');
        Storage::disk('local')->put($currentPdfPath, '%PDF-1.4 current');

        VoucherRevision::factory()->for($voucher)->for($employee, 'actor')->create([
            'revision_number' => 1,
            'snapshot' => $olderSnapshot,
            'generated_pdf_path' => $olderPdfPath,
            'printed_at' => now()->subMinutes(2),
            'superseded_at' => now()->subMinute(),
        ]);
        $currentRevision = VoucherRevision::factory()->for($voucher)->for($employee, 'actor')->create([
            'revision_number' => 2,
            'snapshot' => $snapshot,
            'generated_pdf_path' => $currentPdfPath,
            'printed_at' => now()->subMinute(),
            'superseded_at' => null,
        ]);

        $pdf = \Mockery::mock(\Barryvdh\DomPDF\PDF::class);
        $pdf->shouldReceive('setPaper')->once()->with('letter', 'portrait')->andReturnSelf();
        $pdf->shouldReceive('output')->once()->andReturn('%PDF-1.4 reprint');
        $printedDocuments = [];
        Pdf::shouldReceive('loadView')
            ->once()
            ->withArgs(function (string $viewName, array $viewData) use (&$printedDocuments): bool {
                $printedDocuments = $viewData['sheets'][0]['documents'];

                return $viewName === 'vouchers.print';
            })
            ->andReturn($pdf);

        $response = $this->actingAs($employee)
            ->post(route('vouchers.print.store'), ['voucher_ids' => [$voucher->id]]);

        $response->assertOk()
            ->assertHeader('content-type', 'application/pdf');
        $this->assertSame('Current printed snapshot', $printedDocuments[0]['payee']);
        $this->assertDatabaseCount('voucher_revisions', 2);
        $this->assertDatabaseHas('vouchers', [
            'id' => $voucher->id,
            'status' => 'printed',
            'record_version' => 7,
        ]);
        $this->assertSame($currentPdfPath, $currentRevision->fresh()->generated_pdf_path);
        Storage::disk('local')->assertExists($olderPdfPath);
        Storage::disk('local')->assertExists($currentPdfPath);

        $reprintEvent = AuditEvent::query()
            ->where('auditable_type', Voucher::class)
            ->where('auditable_id', $voucher->id)
            ->where('action', 'voucher.reprinted')
            ->sole();
        $this->assertSame($employee->id, $reprintEvent->actor_id);
        $this->assertSame(2, $reprintEvent->metadata['revision_number']);
        $this->assertNotSame($currentPdfPath, $reprintEvent->metadata['pdf_path']);
        Storage::disk('local')->assertExists($reprintEvent->metadata['pdf_path']);
    }

    public function test_batch_print_includes_printed_vouchers_without_changing_their_revision(): void
    {
        Storage::fake('local');
        $employee = $this->employeeWithPrintPermission();
        $draft = Voucher::factory()->create([
            'payee' => 'Draft voucher',
            'record_version' => 1,
        ]);
        $draft->items()->create([
            'description' => 'Office supplies',
            'amount' => '42.00',
            'line_type' => 'expense',
            'sort_order' => 0,
        ]);
        $printed = Voucher::factory()->create([
            'payee' => 'Current voucher value',
            'status' => 'printed',
            'record_version' => 5,
        ]);
        $printed->items()->create([
            'description' => 'Office supplies',
            'amount' => '58.00',
            'line_type' => 'expense',
            'sort_order' => 0,
        ]);
        $snapshot = app(BuildVoucherRevisionSnapshotAction::class)->handle($printed);
        $snapshot['payee'] = 'Already printed snapshot';
        $originalPdfPath = 'vouchers/prints/original.pdf';
        Storage::disk('local')->put($originalPdfPath, '%PDF-1.4 original');
        $printedRevision = VoucherRevision::factory()->for($printed)->for($employee, 'actor')->create([
            'revision_number' => 3,
            'snapshot' => $snapshot,
            'generated_pdf_path' => $originalPdfPath,
            'printed_at' => now()->subMinute(),
            'superseded_at' => null,
        ]);

        $pdf = \Mockery::mock(\Barryvdh\DomPDF\PDF::class);
        $pdf->shouldReceive('setPaper')->once()->with('letter', 'portrait')->andReturnSelf();
        $pdf->shouldReceive('output')->once()->andReturn('%PDF-1.4 batch');
        $printedDocuments = [];
        Pdf::shouldReceive('loadView')
            ->once()
            ->withArgs(function (string $viewName, array $viewData) use (&$printedDocuments): bool {
                $printedDocuments = $viewData['sheets'][0]['documents'];

                return $viewName === 'vouchers.print';
            })
            ->andReturn($pdf);

        $response = $this->actingAs($employee)
            ->post(route('vouchers.print.store'), ['voucher_ids' => [$draft->id, $printed->id]]);

        $response->assertOk()
            ->assertHeader('content-type', 'application/pdf');
        $this->assertSame(['Draft voucher', 'Already printed snapshot'], array_column($printedDocuments, 'payee'));
        $this->assertDatabaseHas('vouchers', [
            'id' => $draft->id,
            'status' => 'printed',
            'record_version' => 2,
        ]);
        $this->assertDatabaseHas('vouchers', [
            'id' => $printed->id,
            'status' => 'printed',
            'record_version' => 5,
        ]);
        $this->assertDatabaseCount('voucher_revisions', 2);
        $this->assertSame($originalPdfPath, $printedRevision->fresh()->generated_pdf_path);
        Storage::disk('local')->assertExists($originalPdfPath);

        $batchPath = $draft->revisions()->sole()->generated_pdf_path;
        $this->assertNotNull($batchPath);
        Storage::disk('local')->assertExists($batchPath);
        $reprintEvent = AuditEvent::query()
            ->where('auditable_type', Voucher::class)
            ->where('auditable_id', $printed->id)
            ->where('action', 'voucher.reprinted')
            ->sole();
        $this->assertSame(3, $reprintEvent->metadata['revision_number']);
        $this->assertSame($batchPath, $reprintEvent->metadata['pdf_path']);
    }

    public function test_batch_print_rejects_cancelled_vouchers_without_creating_history_or_pdfs(): void
    {
        Storage::fake('local');
        $employee = $this->employeeWithPrintPermission();
        $voucher = Voucher::factory()->create([
            'status' => 'cancelled',
            'record_version' => 2,
        ]);

        $this->actingAs($employee)
            ->post(route('vouchers.print.store'), ['voucher_ids' => [$voucher->id]])
            ->assertConflict();

        $this->assertDatabaseHas('vouchers', [
            'id' => $voucher->id,
            'status' => 'cancelled',
            'record_version' => 2,
        ]);
        $this->assertDatabaseCount('voucher_revisions', 0);
        $this->assertDatabaseCount('audit_events', 0);
        $this->assertSame([], Storage::disk('local')->allFiles('vouchers/prints'));
    }

    public function test_employees_without_print_permission_cannot_generate_voucher_pdfs(): void
    {
        $this->seed();
        $employee = User::factory()->create();
        $employeeRole = Role::query()->where('name', 'employee')->firstOrFail();
        $employee->roles()->attach($employeeRole);
        $employeeRole->permissions()->detach(
            Permission::query()->where('name', 'vouchers.print')->firstOrFail(),
        );
        $voucher = Voucher::factory()->create();

        $this->actingAs($employee)
            ->post(route('vouchers.print.store'), ['voucher_ids' => [$voucher->id]])
            ->assertForbidden();

        $this->assertDatabaseCount('voucher_revisions', 0);
    }

    public function test_voucher_pdf_download_requires_voucher_view_permission(): void
    {
        Storage::fake('local');
        $this->seed();
        $employee = User::factory()->create();
        $employee->roles()->attach(Role::query()->where('name', 'employee')->firstOrFail());
        $employee->roles()->firstOrFail()->permissions()->detach(
            Permission::query()->where('name', 'vouchers.view')->firstOrFail(),
        );
        $voucher = Voucher::factory()->create();
        Storage::disk('local')->put('vouchers/revisions/0001.pdf', '%PDF-1.4');
        $revision = VoucherRevision::factory()->for($voucher)->create([
            'generated_pdf_path' => 'vouchers/revisions/0001.pdf',
        ]);

        $this->actingAs($employee)
            ->get(route('vouchers.revisions.pdf', [$voucher, $revision]))
            ->assertForbidden();
    }

    public function test_generated_pdf_does_not_include_expense_category_in_project_scope(): void
    {
        Storage::fake('local');
        $employee = $this->employeeWithPrintPermission();
        $voucher = Voucher::factory()->create([
            'project_name_snapshot' => 'West Wing',
            'scope_of_work' => 'Replace lighting',
            'expense_category' => 'Legacy category',
        ]);
        $pdf = \Mockery::mock(\Barryvdh\DomPDF\PDF::class);
        $pdf->shouldReceive('setPaper')->once()->with('letter', 'portrait')->andReturnSelf();
        $pdf->shouldReceive('output')->once()->andReturn('%PDF-1.4 test');
        $printedDocuments = [];

        Pdf::shouldReceive('loadView')
            ->once()
            ->withArgs(function (string $viewName, array $viewData) use (&$printedDocuments): bool {
                $printedDocuments = $viewData['sheets'][0]['documents'];

                return $viewName === 'vouchers.print';
            })
            ->andReturn($pdf);

        $response = $this->actingAs($employee)
            ->post(route('vouchers.print.store'), ['voucher_ids' => [$voucher->id]]);

        $response->assertOk()
            ->assertHeader('content-type', 'application/pdf');
        $this->assertSame(
            $voucher->project_name_snapshot.' - Replace lighting',
            $printedDocuments[0]['project_scope_label'],
        );
    }

    public function test_printing_a_heading_keeps_its_amount_blank_and_uses_ordered_snapshot_remarks(): void
    {
        Storage::fake('local');
        $employee = $this->employeeWithPrintPermission();
        $voucher = Voucher::factory()->create();
        $voucher->items()->create([
            'description' => 'Electrical work',
            'amount' => null,
            'line_type' => 'heading',
            'sort_order' => 0,
        ]);
        $voucher->items()->create([
            'description' => 'Desk lamp',
            'amount' => '25.00',
            'line_type' => 'expense',
            'sort_order' => 1,
        ]);
        $voucher->remarks()->create([
            'text' => 'Check packaging',
            'color' => 'black',
            'sort_order' => 0,
            'created_by' => $employee->id,
        ]);
        $voucher->remarks()->create([
            'text' => 'Deliver today',
            'color' => 'red',
            'sort_order' => 1,
            'created_by' => $employee->id,
        ]);

        $pdf = \Mockery::mock(\Barryvdh\DomPDF\PDF::class);
        $pdf->shouldReceive('setPaper')->once()->with('letter', 'portrait')->andReturnSelf();
        $pdf->shouldReceive('output')->once()->andReturn('%PDF-1.4 test');
        $printedDocument = [];
        Pdf::shouldReceive('loadView')
            ->once()
            ->withArgs(function (string $viewName, array $viewData) use (&$printedDocument): bool {
                $printedDocument = $viewData['sheets'][0]['documents'][0];

                return $viewName === 'vouchers.print';
            })
            ->andReturn($pdf);

        $this->actingAs($employee)
            ->post(route('vouchers.print.store'), ['voucher_ids' => [$voucher->id]])
            ->assertOk();

        $this->assertSame('', $printedDocument['items'][0]['amount_label']);
        $this->assertSame('25.00', $printedDocument['items'][1]['amount_label']);
        $this->assertSame(
            ['Check packaging', 'Deliver today'],
            array_column($printedDocument['remarks'], 'text'),
        );
        $this->assertSame(['black', 'red'], array_column($printedDocument['remarks'], 'color'));
    }

    public function test_multiline_remark_that_exceeds_the_half_sheet_row_height_uses_a_full_sheet(): void
    {
        Storage::fake('local');
        $employee = $this->employeeWithPrintPermission();
        $voucher = Voucher::factory()->create();
        $voucher->items()->create([
            'description' => 'Desk lamp',
            'amount' => '25.00',
            'line_type' => 'expense',
            'sort_order' => 0,
        ]);
        $voucher->remarks()->create([
            'text' => implode("\n", array_fill(0, 7, 'Review this note')),
            'color' => 'red',
            'sort_order' => 0,
            'created_by' => $employee->id,
        ]);

        $pdf = \Mockery::mock(\Barryvdh\DomPDF\PDF::class);
        $pdf->shouldReceive('setPaper')->once()->with('letter', 'portrait')->andReturnSelf();
        $pdf->shouldReceive('output')->once()->andReturn('%PDF-1.4 test');
        $sheetTypes = [];
        Pdf::shouldReceive('loadView')
            ->once()
            ->withArgs(function (string $viewName, array $viewData) use (&$sheetTypes): bool {
                $sheetTypes = array_column($viewData['sheets'], 'type');

                return $viewName === 'vouchers.print';
            })
            ->andReturn($pdf);

        $this->actingAs($employee)
            ->post(route('vouchers.print.store'), ['voucher_ids' => [$voucher->id]])
            ->assertOk();

        $this->assertSame(['full'], $sheetTypes);
    }

    public function test_printed_particulars_show_one_voucher_number_and_match_the_reference_column_widths(): void
    {
        $html = view('vouchers.partials.document', [
            'size' => 'half',
            'document' => [
                'voucher_number' => 'DV-2026-0001',
                'payee' => 'Office supplies',
                'voucher_date_label' => 'November 30, 2026',
                'project_scope_label' => 'Office - Supplies',
                'items' => [[
                    'description' => 'Paper',
                    'line_type' => 'expense',
                    'amount_label' => '25.00',
                ]],
                'total_label' => '25.00',
                'prepared_by' => 'Prepared By',
                'recommended_by' => null,
                'noted_by' => null,
                'checked_by' => null,
                'approved_by' => null,
                'received_by' => null,
            ],
            'settings' => [
                'company_name' => 'Mar-vel',
                'form_number' => 'MCS-OP-ACC-01F3',
                'effective_date' => null,
                'template_revision' => '1',
                'procedural_notices' => '',
            ],
        ])->render();

        $this->assertSame(1, substr_count($html, 'Voucher No. DV-2026-0001'));
        $this->assertStringContainsString(
            '<colgroup><col style="width: 80%"><col style="width: 20%"></colgroup>',
            $html,
        );
        $this->assertSame(2, preg_match_all('/<td\s+[^>]*style="height: 108pt"/', $html));
    }

    public function test_eight_particulars_share_the_default_half_sheet_table_height(): void
    {
        $html = view('vouchers.partials.document', [
            'size' => 'half',
            'document' => [
                'voucher_number' => 'DV-2026-0001',
                'payee' => 'Office supplies',
                'voucher_date_label' => 'November 30, 2026',
                'project_scope_label' => 'Office - Supplies',
                'items' => array_fill(0, 8, [
                    'description' => 'Paper',
                    'line_type' => 'expense',
                    'amount_label' => '25.00',
                ]),
                'total_label' => '200.00',
                'prepared_by' => 'Prepared By',
                'recommended_by' => null,
                'noted_by' => null,
                'checked_by' => null,
                'approved_by' => null,
                'received_by' => null,
            ],
            'settings' => [
                'company_name' => 'Mar-vel',
                'form_number' => 'MCS-OP-ACC-01F3',
                'effective_date' => null,
                'template_revision' => '1',
                'procedural_notices' => '',
            ],
        ])->render();

        $this->assertSame(16, preg_match_all('/<td\s+[^>]*style="height: 11.75pt"/', $html));
    }

    public function test_printed_payment_wording_is_fixed_for_legacy_payment_values(): void
    {
        $html = view('vouchers.partials.document', [
            'size' => 'half',
            'document' => [
                'voucher_number' => 'DV-2026-0001',
                'payee' => 'Office supplies',
                'voucher_date_label' => 'November 30, 2026',
                'project_scope_label' => 'Office - Supplies',
                'items' => [],
                'total_label' => '0.00',
                'payment_type_label' => 'partial',
                'prepared_by' => 'Prepared By',
                'recommended_by' => null,
                'noted_by' => null,
                'checked_by' => null,
                'approved_by' => null,
                'received_by' => null,
            ],
            'settings' => [
                'company_name' => 'Mar-vel',
                'form_number' => 'MCS-OP-ACC-01F3',
                'effective_date' => null,
                'template_revision' => '1',
                'procedural_notices' => '',
            ],
        ])->render();

        $this->assertStringContainsString(
            'in <strong>full/partial</strong> payment of amount described above.',
            $html,
        );
    }

    public function test_printed_signature_cells_include_escaped_optional_names(): void
    {
        $signatories = [
            'recommended_by' => 'Recommended <Manager>',
            'noted_by' => 'Noted <Manager>',
            'checked_by' => 'Checked <Manager>',
            'approved_by' => 'Approved <Manager>',
            'received_by' => 'Received <Manager>',
        ];
        $html = view('vouchers.partials.document', [
            'size' => 'half',
            'document' => array_merge([
                'voucher_number' => 'DV-2026-0001',
                'payee' => 'Office supplies',
                'voucher_date_label' => 'November 30, 2026',
                'project_scope_label' => 'Office - Supplies',
                'items' => [],
                'total_label' => '0.00',
                'payment_type_label' => 'full',
                'prepared_by' => 'Prepared By',
            ], $signatories),
            'settings' => [
                'company_name' => 'Mar-vel',
                'form_number' => 'MCS-OP-ACC-01F3',
                'effective_date' => null,
                'template_revision' => '1',
                'procedural_notices' => '',
            ],
        ])->render();

        foreach ([
            '<td><div class="signature-name">Prepared By</div><div class="signature-label">PREPARED BY:</div></td>',
            '<td><div class="signature-name">Recommended &lt;Manager&gt;</div><div class="signature-label">RECOMMENDED BY:</div></td>',
            '<td><div class="signature-name">Noted &lt;Manager&gt;</div><div class="signature-label">NOTED BY:</div></td>',
            '<td><div class="signature-name">Checked &lt;Manager&gt;</div><div class="signature-label">CHECKED BY:</div></td>',
            '<td><div class="signature-name">Approved &lt;Manager&gt;</div><div class="signature-label">APPROVED BY:</div></td>',
            '<td><div class="signature-name">Received &lt;Manager&gt;</div><div class="signature-label">RECEIVED BY:</div></td>',
        ] as $signatureCell) {
            $this->assertStringContainsString($signatureCell, $html);
        }
    }

    private function employeeWithPrintPermission(): User
    {
        $this->seed();
        $employee = User::factory()->create();
        $role = Role::query()->where('name', 'employee')->firstOrFail();
        $employee->roles()->attach($role);
        $role->permissions()->syncWithoutDetaching([
            Permission::query()->where('name', 'vouchers.print')->value('id'),
        ]);

        return $employee;
    }
}
