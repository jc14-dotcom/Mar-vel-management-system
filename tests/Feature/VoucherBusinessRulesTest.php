<?php

namespace Tests\Feature;

use App\Actions\Vouchers\CalculateVoucherTotal;
use App\Actions\Vouchers\CreateVoucherAction;
use App\Actions\Vouchers\RecordVoucherPrintAction;
use App\Actions\Vouchers\UpdateVoucherAction;
use App\Models\Permission;
use App\Models\Project;
use App\Models\Role;
use App\Models\User;
use App\Models\Voucher;
use App\Models\VoucherRemark;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class VoucherBusinessRulesTest extends TestCase
{
    use RefreshDatabase;

    public function test_employee_creates_a_voucher_using_entry_year_and_server_calculated_total(): void
    {
        $this->travelTo(now()->setDate(2026, 11, 26)->setTime(10, 30));
        $employee = $this->employee();
        $project = $this->project();
        $otherUser = User::factory()->create();

        $this->actingAs($employee)
            ->post('/vouchers', array_merge($this->voucherPayload($project), [
                'recommended_by' => 'Free-text Recommender',
                'noted_by' => 'Free-text Noter',
                'checked_by' => 'Free-text Checker',
                'approved_by' => 'Free-text Approver',
                'received_by' => 'Free-text Receiver',
                'voucher_number' => 'DV-1999-9999',
                'created_by' => $otherUser->id,
                'project_name_snapshot' => 'Forged Project',
                'total_amount' => '0.01',
                'status' => 'cancelled',
            ]))
            ->assertRedirect('/vouchers');

        $voucherId = DB::table('vouchers')
            ->where('voucher_number', 'DV-2026-0001')
            ->value('id');

        $this->assertNotNull($voucherId);
        $voucher = Voucher::query()->findOrFail($voucherId);
        $this->assertSame($voucherId, $project->vouchers()->sole()->id);
        $this->assertSame($voucherId, $employee->createdVouchers()->sole()->id);
        $this->assertSame('voucher.created', $voucher->auditEvents()->sole()->action);
        $this->assertDatabaseHas('vouchers', [
            'voucher_number' => 'DV-2026-0001',
            'voucher_date' => '2021-01-02',
            'payee' => 'Northwind Supplies',
            'project_id' => $project->id,
            'project_name_snapshot' => 'West Wing',
            'scope_of_work' => 'Replace lighting',
            'expense_category' => 'Repairs',
            'payment_type' => 'full/partial',
            'recommended_by' => 'Free-text Recommender',
            'noted_by' => 'Free-text Noter',
            'checked_by' => 'Free-text Checker',
            'approved_by' => 'Free-text Approver',
            'received_by' => 'Free-text Receiver',
            'created_by' => $employee->id,
            'prepared_by' => 'Ada Employee',
            'total_amount' => '74.50',
            'status' => 'draft',
            'created_at' => '2026-11-26 10:30:00',
        ]);
        $auditEvent = $voucher->auditEvents()->sole();
        $this->assertSame($employee->id, $auditEvent->actor_id);
        $this->assertSame([
            'recommended_by' => 'Free-text Recommender',
            'noted_by' => 'Free-text Noter',
            'checked_by' => 'Free-text Checker',
            'approved_by' => 'Free-text Approver',
            'received_by' => 'Free-text Receiver',
        ], array_intersect_key($auditEvent->metadata['after'], array_flip([
            'recommended_by',
            'noted_by',
            'checked_by',
            'approved_by',
            'received_by',
        ])));
        $this->assertDatabaseCount('users', 2);
        $this->assertDatabaseHas('voucher_items', [
            'voucher_id' => $voucherId,
            'description' => 'Light fixtures',
            'amount' => '100.00',
            'line_type' => 'expense',
            'sort_order' => 0,
        ]);
        $this->assertDatabaseHas('voucher_items', [
            'voucher_id' => $voucherId,
            'description' => 'Returned parts',
            'amount' => '25.50',
            'line_type' => 'deduction',
            'sort_order' => 1,
        ]);
        $this->assertDatabaseHas('audit_events', [
            'actor_id' => $employee->id,
            'action' => 'voucher.created',
            'auditable_type' => Voucher::class,
            'auditable_id' => $voucherId,
        ]);
    }

    public function test_voucher_number_sequence_grows_past_four_digits(): void
    {
        $this->travelTo(now()->setDate(2026, 11, 26)->setTime(10, 30));
        $employee = $this->employee();
        $project = $this->project();

        DB::table('voucher_number_sequences')->insert([
            'year' => 2026,
            'last_number' => 9999,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->actingAs($employee)
            ->post('/vouchers', $this->voucherPayload($project))
            ->assertRedirect('/vouchers');

        $this->assertDatabaseHas('vouchers', [
            'voucher_number' => 'DV-2026-10000',
        ]);
    }

    public function test_employee_can_edit_a_draft_without_changing_creator_number_or_project_snapshot(): void
    {
        $this->travelTo(now()->setDate(2026, 11, 26)->setTime(10, 30));
        $employee = $this->employee('Ada Employee');
        $project = $this->project();

        $this->actingAs($employee)
            ->post('/vouchers', $this->voucherPayload($project))
            ->assertRedirect('/vouchers');

        $voucherId = DB::table('vouchers')
            ->where('voucher_number', 'DV-2026-0001')
            ->value('id');
        $project->update(['name' => 'Renamed West Wing', 'normalized_name' => 'renamed west wing']);
        $this->travel(5)->seconds();

        $this->actingAs($employee)
            ->patch("/vouchers/{$voucherId}", array_merge(
                $this->voucherPayload($project, [
                    'payee' => 'Updated Supplies',
                    'prepared_by' => 'Riley Prepared',
                    'items' => [
                        ['description' => 'New fixtures', 'amount' => '60.00', 'line_type' => 'expense'],
                        ['description' => 'Supplier credit', 'amount' => '15.00', 'line_type' => 'deduction'],
                    ],
                ]),
                [
                    'record_version' => 1,
                    'voucher_number' => 'DV-2000-9999',
                    'created_by' => User::factory()->create()->id,
                    'project_name_snapshot' => 'Forged Project',
                    'total_amount' => '0.01',
                    'status' => 'cancelled',
                ],
            ))
            ->assertRedirect('/vouchers');

        $this->assertDatabaseHas('vouchers', [
            'id' => $voucherId,
            'voucher_number' => 'DV-2026-0001',
            'payee' => 'Updated Supplies',
            'project_name_snapshot' => 'West Wing',
            'created_by' => $employee->id,
            'prepared_by' => 'Riley Prepared',
            'total_amount' => '45.00',
            'status' => 'draft',
            'created_at' => '2026-11-26 10:30:00',
            'updated_at' => '2026-11-26 10:30:05',
        ]);
        $this->assertSame(2, (int) Voucher::query()->findOrFail($voucherId)->record_version);
        $this->assertDatabaseHas('voucher_items', [
            'voucher_id' => $voucherId,
            'description' => 'New fixtures',
            'amount' => '60.00',
            'line_type' => 'expense',
            'sort_order' => 0,
        ]);
        $this->assertDatabaseMissing('voucher_items', [
            'voucher_id' => $voucherId,
            'description' => 'Light fixtures',
        ]);
        $this->assertDatabaseHas('audit_events', [
            'actor_id' => $employee->id,
            'action' => 'voucher.updated',
            'auditable_id' => $voucherId,
        ]);
    }

    public function test_post_print_edit_preserves_legacy_payment_and_omitted_category_and_snapshots_signature_names(): void
    {
        $employee = $this->employee();
        $project = $this->project();
        $voucher = Voucher::factory()->create([
            'project_id' => $project->id,
            'project_name_snapshot' => $project->name,
            'created_by' => $employee->id,
            'expense_category' => 'Legacy category',
            'payment_type' => 'partial',
            'recommended_by' => 'Original Recommender',
        ]);
        $voucher->items()->create([
            'description' => 'Original parts',
            'amount' => '100.00',
            'line_type' => 'expense',
            'sort_order' => 0,
        ]);

        app(RecordVoucherPrintAction::class)->handle($employee, $voucher);

        $payload = $this->voucherPayload($project, [
            'record_version' => 2,
            'reason' => 'Updated signature names',
            'payment_type' => 'full',
            'recommended_by' => 'Free-text Recommender',
            'noted_by' => 'Free-text Noter',
            'checked_by' => 'Free-text Checker',
            'approved_by' => 'Free-text Approver',
            'received_by' => 'Free-text Receiver',
        ]);
        unset($payload['expense_category']);

        $this->actingAs($employee)
            ->patch("/vouchers/{$voucher->id}", $payload)
            ->assertRedirect('/vouchers');

        $updatedVoucher = $voucher->fresh();
        $this->assertSame('partial', $updatedVoucher->payment_type);
        $this->assertSame('Legacy category', $updatedVoucher->expense_category);
        $this->assertSame($employee->id, $updatedVoucher->created_by);
        $this->assertSame([
            'recommended_by' => 'Free-text Recommender',
            'noted_by' => 'Free-text Noter',
            'checked_by' => 'Free-text Checker',
            'approved_by' => 'Free-text Approver',
            'received_by' => 'Free-text Receiver',
        ], array_intersect_key(
            $updatedVoucher->getAttributes(),
            array_flip(['recommended_by', 'noted_by', 'checked_by', 'approved_by', 'received_by']),
        ));

        $auditEvent = $updatedVoucher->auditEvents()->latest('id')->firstOrFail();
        $this->assertSame($employee->id, $auditEvent->actor_id);
        $this->assertSame([
            'recommended_by' => 'Original Recommender',
            'noted_by' => null,
            'checked_by' => null,
            'approved_by' => null,
            'received_by' => null,
        ], array_intersect_key($auditEvent->metadata['before'], array_flip([
            'recommended_by',
            'noted_by',
            'checked_by',
            'approved_by',
            'received_by',
        ])));
        $this->assertSame([
            'recommended_by' => 'Free-text Recommender',
            'noted_by' => 'Free-text Noter',
            'checked_by' => 'Free-text Checker',
            'approved_by' => 'Free-text Approver',
            'received_by' => 'Free-text Receiver',
        ], array_intersect_key($auditEvent->metadata['after'], array_flip([
            'recommended_by',
            'noted_by',
            'checked_by',
            'approved_by',
            'received_by',
        ])));

        $revision = $updatedVoucher->revisions()->whereNull('printed_at')->sole();
        $this->assertSame([
            'recommended_by' => 'Free-text Recommender',
            'noted_by' => 'Free-text Noter',
            'checked_by' => 'Free-text Checker',
            'approved_by' => 'Free-text Approver',
            'received_by' => 'Free-text Receiver',
        ], array_intersect_key($revision->snapshot, array_flip([
            'recommended_by',
            'noted_by',
            'checked_by',
            'approved_by',
            'received_by',
        ])));
    }

    public function test_new_vouchers_start_at_record_version_one(): void
    {
        $employee = $this->employee();
        $project = $this->project();

        $this->actingAs($employee)
            ->post('/vouchers', $this->voucherPayload($project))
            ->assertRedirect('/vouchers');

        $voucher = Voucher::query()->firstOrFail();

        $this->assertSame(1, (int) $voucher->record_version);
    }

    public function test_draft_edits_require_a_record_version(): void
    {
        $employee = $this->employee();
        $project = $this->project();

        $this->actingAs($employee)
            ->post('/vouchers', $this->voucherPayload($project))
            ->assertRedirect('/vouchers');

        $voucher = Voucher::query()->firstOrFail();

        $this->actingAs($employee)
            ->patch("/vouchers/{$voucher->id}", $this->voucherPayload($project))
            ->assertSessionHasErrors('record_version');
    }

    public function test_stale_draft_edit_returns_conflict_without_mutating_voucher_or_audit(): void
    {
        $employee = $this->employee();
        $project = $this->project();

        $this->actingAs($employee)
            ->post('/vouchers', $this->voucherPayload($project))
            ->assertRedirect('/vouchers');

        $voucher = Voucher::query()->firstOrFail();
        $firstEdit = $this->voucherPayload($project, [
            'payee' => 'First edit',
            'record_version' => 1,
        ]);

        $this->actingAs($employee)
            ->patch("/vouchers/{$voucher->id}", $firstEdit)
            ->assertRedirect('/vouchers');

        $auditCountAfterFirstEdit = DB::table('audit_events')->count();

        $this->actingAs($employee)
            ->patch("/vouchers/{$voucher->id}", $this->voucherPayload($project, [
                'payee' => 'Stale edit',
                'record_version' => 1,
            ]))
            ->assertConflict();

        $this->assertDatabaseHas('vouchers', [
            'id' => $voucher->id,
            'payee' => 'First edit',
        ]);
        $this->assertSame($auditCountAfterFirstEdit, DB::table('audit_events')->count());
    }

    public function test_voucher_creation_requires_header_fields_and_at_least_one_item(): void
    {
        $employee = $this->employee();

        $this->actingAs($employee)
            ->post('/vouchers', [])
            ->assertSessionHasErrors(['voucher_date', 'payee', 'project_id', 'items'])
            ->assertSessionDoesntHaveErrors('payment_type');

        $this->assertDatabaseCount('vouchers', 0);
        $this->assertDatabaseCount('voucher_number_sequences', 0);
    }

    public function test_voucher_creation_does_not_require_payment_type(): void
    {
        $employee = $this->employee();
        $project = $this->project();
        $payload = $this->voucherPayload($project);
        unset($payload['payment_type']);

        $this->actingAs($employee)
            ->post('/vouchers', $payload)
            ->assertRedirect('/vouchers')
            ->assertSessionHasNoErrors();

        $this->assertDatabaseHas('vouchers', [
            'created_by' => $employee->id,
            'payment_type' => 'full/partial',
        ]);
    }

    public function test_voucher_creation_accepts_null_record_version_from_new_voucher_form(): void
    {
        $employee = $this->employee();
        $project = $this->project();

        $this->actingAs($employee)
            ->post('/vouchers', $this->voucherPayload($project, ['record_version' => null]))
            ->assertRedirect('/vouchers')
            ->assertSessionHasNoErrors();

        $this->assertDatabaseCount('vouchers', 1);
        $this->assertDatabaseCount('voucher_number_sequences', 1);
    }

    public function test_amount_free_heading_rows_do_not_contribute_to_server_calculated_total(): void
    {
        $employee = $this->employee();
        $project = $this->project();

        $this->actingAs($employee)
            ->post('/vouchers', $this->voucherPayload($project, [
                'items' => [
                    ['description' => 'Light fixtures', 'amount' => '100.00', 'line_type' => 'expense'],
                    ['description' => 'Replacement parts', 'amount' => null, 'line_type' => 'heading'],
                    ['description' => 'Returned parts', 'amount' => '25.50', 'line_type' => 'deduction'],
                ],
            ]))
            ->assertRedirect('/vouchers')
            ->assertSessionHasNoErrors();

        $voucher = Voucher::query()->sole();

        $this->assertSame('74.50', $voucher->total_amount);
        $this->assertDatabaseHas('voucher_items', [
            'voucher_id' => $voucher->id,
            'description' => 'Replacement parts',
            'amount' => null,
            'line_type' => 'heading',
            'sort_order' => 1,
        ]);
    }

    public function test_editing_a_voucher_persists_amount_free_heading_rows(): void
    {
        $employee = $this->employee();
        $project = $this->project();

        $this->actingAs($employee)
            ->post('/vouchers', $this->voucherPayload($project))
            ->assertRedirect('/vouchers');

        $voucher = Voucher::query()->sole();

        $this->actingAs($employee)
            ->patch("/vouchers/{$voucher->id}", $this->voucherPayload($project, [
                'record_version' => $voucher->record_version,
                'items' => [
                    ['description' => 'Light fixtures', 'amount' => '100.00', 'line_type' => 'expense'],
                    ['description' => 'Replacement parts', 'line_type' => 'heading'],
                ],
            ]))
            ->assertRedirect('/vouchers')
            ->assertSessionHasNoErrors();

        $this->assertDatabaseHas('voucher_items', [
            'voucher_id' => $voucher->id,
            'description' => 'Replacement parts',
            'amount' => null,
            'line_type' => 'heading',
            'sort_order' => 1,
        ]);
        $this->assertDatabaseHas('vouchers', [
            'id' => $voucher->id,
            'total_amount' => '100.00',
        ]);
    }

    public function test_create_action_stores_null_amount_for_heading_rows(): void
    {
        $employee = $this->employee();
        $project = $this->project();

        $voucher = app(CreateVoucherAction::class)->handle($employee, $this->voucherPayload($project, [
            'items' => [
                ['description' => 'Light fixtures', 'amount' => '100.00', 'line_type' => 'expense'],
                ['description' => 'Replacement parts', 'amount' => '1.00', 'line_type' => 'heading'],
            ],
        ]));

        $this->assertDatabaseHas('voucher_items', [
            'voucher_id' => $voucher->id,
            'description' => 'Replacement parts',
            'amount' => null,
            'line_type' => 'heading',
        ]);
    }

    public function test_update_action_stores_null_amount_for_heading_rows(): void
    {
        $employee = $this->employee();
        $project = $this->project();

        $this->actingAs($employee)
            ->post('/vouchers', $this->voucherPayload($project))
            ->assertRedirect('/vouchers');

        $voucher = Voucher::query()->sole();

        app(UpdateVoucherAction::class)->handle($employee, $voucher, $this->voucherPayload($project, [
            'record_version' => $voucher->record_version,
            'items' => [
                ['description' => 'Light fixtures', 'amount' => '100.00', 'line_type' => 'expense'],
                ['description' => 'Replacement parts', 'amount' => '1.00', 'line_type' => 'heading'],
            ],
        ]));

        $this->assertDatabaseHas('voucher_items', [
            'voucher_id' => $voucher->id,
            'description' => 'Replacement parts',
            'amount' => null,
            'line_type' => 'heading',
        ]);
    }

    public function test_heading_rows_reject_non_empty_amounts(): void
    {
        $employee = $this->employee();
        $project = $this->project();

        $this->actingAs($employee)
            ->post('/vouchers', $this->voucherPayload($project, [
                'items' => [
                    ['description' => 'Heading', 'amount' => '1.00', 'line_type' => 'heading'],
                ],
            ]))
            ->assertSessionHasErrors('items.0.amount');

        $this->assertDatabaseCount('vouchers', 0);
    }

    public function test_voucher_with_only_heading_rows_is_rejected(): void
    {
        $employee = $this->employee();
        $project = $this->project();

        $this->actingAs($employee)
            ->post('/vouchers', $this->voucherPayload($project, [
                'items' => [
                    ['description' => 'Parts', 'line_type' => 'heading'],
                ],
            ]))
            ->assertSessionHasErrors('items');

        $this->assertDatabaseCount('vouchers', 0);
    }

    public function test_heading_migration_refuses_to_make_amounts_required_while_headings_exist(): void
    {
        $voucher = Voucher::factory()->create();
        $voucher->items()->create([
            'description' => 'Parts',
            'amount' => null,
            'line_type' => 'heading',
            'sort_order' => 0,
        ]);
        $migration = require database_path('migrations/2026_12_01_110415_allow_amount_free_voucher_headings.php');

        $this->expectException(\RuntimeException::class);

        $migration->down();
    }

    public function test_remarks_migration_refuses_to_drop_existing_remark_history(): void
    {
        VoucherRemark::factory()->create();
        $migration = require database_path('migrations/2026_12_01_110840_create_voucher_remarks_table.php');

        $this->expectException(\RuntimeException::class);

        $migration->down();
    }

    public function test_total_calculation_rejects_unknown_line_types(): void
    {
        $this->expectException(ValidationException::class);

        app(CalculateVoucherTotal::class)->handle([
            ['amount' => '10.00', 'line_type' => 'unsupported'],
        ]);
    }

    public function test_voucher_remarks_keep_server_authorship_order_and_audit_history(): void
    {
        $this->travelTo('2026-12-01 10:11:12');
        $employee = $this->employee();
        $project = $this->project();

        $this->actingAs($employee)
            ->post('/vouchers', $this->voucherPayload($project, [
                'remarks' => [
                    ['text' => 'Check the first item', 'color' => 'black'],
                    ['text' => 'Urgent delivery', 'color' => 'red'],
                ],
            ]))
            ->assertRedirect('/vouchers')
            ->assertSessionHasNoErrors();

        $voucher = Voucher::query()->sole();
        $after = $voucher->auditEvents()->sole()->metadata['after'];

        $this->assertArrayHasKey('remarks', $after);
        $this->assertDatabaseCount('voucher_remarks', 2);

        $remarks = $voucher->remarks()->get();
        $this->assertSame(['Check the first item', 'Urgent delivery'], $remarks->pluck('text')->all());
        $this->assertSame(['black', 'red'], $remarks->pluck('color')->all());
        $this->assertSame([$employee->id, $employee->id], $remarks->pluck('created_by')->all());
        $this->assertSame(
            ['2026-12-01 10:11:12', '2026-12-01 10:11:12'],
            $remarks->map(fn (VoucherRemark $remark): string => $remark->created_at->format('Y-m-d H:i:s'))->all(),
        );
        $this->assertSame(
            ['Check the first item', 'Urgent delivery'],
            array_column($after['remarks'], 'text'),
        );
    }

    public function test_clients_cannot_set_remark_authorship_or_timestamps(): void
    {
        $employee = $this->employee();
        $project = $this->project();
        $otherUser = User::factory()->create();

        $this->actingAs($employee)
            ->post('/vouchers', $this->voucherPayload($project, [
                'remarks' => [
                    [
                        'text' => 'Forged authorship',
                        'color' => 'red',
                        'created_by' => $otherUser->id,
                        'created_at' => '2000-01-01 00:00:00',
                    ],
                ],
            ]))
            ->assertSessionHasErrors('remarks.0');

        $this->assertDatabaseCount('vouchers', 0);
    }

    public function test_remarks_reject_unapproved_colors(): void
    {
        $employee = $this->employee();
        $project = $this->project();

        $this->actingAs($employee)
            ->post('/vouchers', $this->voucherPayload($project, [
                'remarks' => [
                    ['text' => 'Unsupported color', 'color' => 'blue'],
                ],
            ]))
            ->assertSessionHasErrors('remarks.0.color');

        $this->assertDatabaseCount('vouchers', 0);
    }

    public function test_unowned_remark_ids_are_rejected_without_writes(): void
    {
        $employee = $this->employee();
        $project = $this->project();

        $this->actingAs($employee)
            ->post('/vouchers', $this->voucherPayload($project))
            ->assertRedirect('/vouchers');

        $voucher = Voucher::query()->sole();
        $otherVoucher = Voucher::factory()->create([
            'project_id' => $project->id,
            'created_by' => $employee->id,
        ]);
        $foreignRemarkId = DB::table('voucher_remarks')->insertGetId([
            'voucher_id' => $otherVoucher->id,
            'text' => 'Other voucher remark',
            'color' => 'black',
            'sort_order' => 0,
            'created_by' => $employee->id,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->actingAs($employee)
            ->patch("/vouchers/{$voucher->id}", $this->voucherPayload($project, [
                'record_version' => $voucher->record_version,
                'remarks' => [
                    ['id' => $foreignRemarkId, 'text' => 'Unowned', 'color' => 'black'],
                ],
            ]))
            ->assertSessionHasErrors('remarks.0.id');

        $this->assertDatabaseHas('vouchers', [
            'id' => $voucher->id,
            'record_version' => 1,
        ]);
        $this->assertDatabaseCount('audit_events', 1);
    }

    public function test_omitted_remarks_are_preserved_and_empty_list_clears_them(): void
    {
        $employee = $this->employee();
        $editor = $this->employee('Bea Editor');
        $project = $this->project();

        $this->actingAs($employee)
            ->post('/vouchers', $this->voucherPayload($project, [
                'remarks' => [
                    ['text' => 'Keep this remark', 'color' => 'black'],
                    ['text' => 'Keep this one too', 'color' => 'red'],
                ],
            ]))
            ->assertRedirect('/vouchers');

        $voucher = Voucher::query()->sole();
        $createdAfter = $voucher->auditEvents()->sole()->metadata['after'];
        $this->assertArrayHasKey('remarks', $createdAfter);
        $originalRemarks = $voucher->remarks()->get();

        $this->actingAs($editor)
            ->patch("/vouchers/{$voucher->id}", $this->voucherPayload($project, [
                'record_version' => $voucher->record_version,
            ]))
            ->assertRedirect('/vouchers');

        $voucher->refresh();
        $this->assertSame(['Keep this remark', 'Keep this one too'], $voucher->remarks()->pluck('text')->all());
        $updateEvent = $voucher->auditEvents()->latest('id')->firstOrFail();
        $this->assertSame($editor->id, $updateEvent->actor_id);
        $this->assertSame(
            ['Keep this remark', 'Keep this one too'],
            array_column($updateEvent->metadata['before']['remarks'], 'text'),
        );
        $this->assertSame(
            ['Keep this remark', 'Keep this one too'],
            array_column($updateEvent->metadata['after']['remarks'], 'text'),
        );

        $this->actingAs($editor)
            ->patch("/vouchers/{$voucher->id}", $this->voucherPayload($project, [
                'record_version' => $voucher->fresh()->record_version,
                'remarks' => [
                    [
                        'id' => $originalRemarks[1]->id,
                        'text' => 'Edited second remark',
                        'color' => 'black',
                    ],
                    [
                        'id' => $originalRemarks[0]->id,
                        'text' => 'Edited first remark',
                        'color' => 'red',
                    ],
                ],
            ]))
            ->assertRedirect('/vouchers');

        $updatedRemarks = $voucher->remarks()->get();
        $this->assertSame(['Edited second remark', 'Edited first remark'], $updatedRemarks->pluck('text')->all());
        $this->assertSame([$employee->id, $employee->id], $updatedRemarks->pluck('created_by')->all());
        $this->assertSame(
            $originalRemarks->pluck('created_at')->map(fn ($date): string => $date->toISOString())->sort()->values()->all(),
            $updatedRemarks->pluck('created_at')->map(fn ($date): string => $date->toISOString())->sort()->values()->all(),
        );

        $this->actingAs($editor)
            ->patch("/vouchers/{$voucher->id}", $this->voucherPayload($project, [
                'record_version' => $voucher->fresh()->record_version,
                'remarks' => [],
            ]))
            ->assertRedirect('/vouchers');

        $this->assertDatabaseCount('voucher_remarks', 0);
    }

    #[DataProvider('missingOrBlankMonetaryAmounts')]
    public function test_expense_and_deduction_rows_require_an_amount(
        string $lineType,
        bool $includeAmount,
        ?string $amount,
    ): void {
        $employee = $this->employee();
        $project = $this->project();
        $item = ['description' => 'Missing amount', 'line_type' => $lineType];

        if ($includeAmount) {
            $item['amount'] = $amount;
        }

        $this->actingAs($employee)
            ->post('/vouchers', $this->voucherPayload($project, ['items' => [$item]]))
            ->assertSessionHasErrors('items.0.amount');

        $this->assertDatabaseCount('vouchers', 0);
        $this->assertDatabaseCount('voucher_number_sequences', 0);
    }

    public static function missingOrBlankMonetaryAmounts(): array
    {
        return [
            'missing expense amount' => ['expense', false, null],
            'blank expense amount' => ['expense', true, ''],
            'missing deduction amount' => ['deduction', false, null],
            'blank deduction amount' => ['deduction', true, ''],
        ];
    }

    #[DataProvider('invalidVoucherAmounts')]
    public function test_voucher_items_reject_non_positive_or_non_decimal_amounts(string $amount): void
    {
        $employee = $this->employee();
        $project = $this->project();

        $this->actingAs($employee)
            ->post('/vouchers', $this->voucherPayload($project, [
                'items' => [
                    ['description' => 'Invalid amount', 'amount' => $amount, 'line_type' => 'expense'],
                ],
            ]))
            ->assertSessionHasErrors([
                'items.0.amount' => 'Each amount must be positive with no more than two decimal places.',
            ]);

        $this->assertDatabaseCount('vouchers', 0);
        $this->assertDatabaseCount('voucher_number_sequences', 0);
    }

    public function test_voucher_items_reject_unknown_line_types(): void
    {
        $employee = $this->employee();
        $project = $this->project();

        $this->actingAs($employee)
            ->post('/vouchers', $this->voucherPayload($project, [
                'items' => [
                    ['description' => 'Unsupported line', 'amount' => '1.00', 'line_type' => 'refund'],
                ],
            ]))
            ->assertSessionHasErrors([
                'items.0.line_type' => 'Each line must be an expense, deduction, or heading.',
            ]);

        $this->assertDatabaseCount('vouchers', 0);
    }

    public static function invalidVoucherAmounts(): array
    {
        return [
            'zero' => ['0.00'],
            'negative' => ['-1.00'],
            'fractional cent' => ['1.001'],
            'exponent notation' => ['1e3'],
        ];
    }

    public function test_merged_projects_cannot_be_selected_for_new_vouchers(): void
    {
        $employee = $this->employee();
        $project = $this->project();
        $project->update(['merged_into_id' => $this->project('Main Building')->id]);

        $this->actingAs($employee)
            ->post('/vouchers', $this->voucherPayload($project))
            ->assertSessionHasErrors([
                'project_id' => 'Select an active project.',
            ]);

        $this->assertDatabaseCount('vouchers', 0);
    }

    public function test_users_without_voucher_create_permission_are_forbidden(): void
    {
        $employee = $this->employee();
        $project = $this->project();
        $createPermission = Permission::query()->where('name', 'vouchers.create')->firstOrFail();
        $employee->roles()->firstOrFail()->permissions()->detach($createPermission);

        $this->actingAs($employee)
            ->post('/vouchers', $this->voucherPayload($project))
            ->assertForbidden();

        $this->assertDatabaseCount('vouchers', 0);
    }

    public function test_unauthenticated_users_are_redirected_before_voucher_validation(): void
    {
        $this->post('/vouchers', [])
            ->assertRedirect('/login');

        $this->assertDatabaseCount('vouchers', 0);
    }

    public function test_users_without_voucher_edit_permission_cannot_edit_drafts(): void
    {
        $employee = $this->employee();
        $project = $this->project();
        $voucher = Voucher::factory()->create([
            'project_id' => $project->id,
            'project_name_snapshot' => $project->name,
            'created_by' => $employee->id,
            'payee' => 'Northwind Supplies',
        ]);
        $editPermission = Permission::query()->where('name', 'vouchers.edit')->firstOrFail();
        $employee->roles()->firstOrFail()->permissions()->detach($editPermission);

        $this->actingAs($employee)
            ->patch("/vouchers/{$voucher->id}", $this->voucherPayload($project, [
                'record_version' => 1,
                'payee' => 'Unauthorized change',
            ]))
            ->assertForbidden();

        $this->assertDatabaseHas('vouchers', [
            'id' => $voucher->id,
            'payee' => 'Northwind Supplies',
        ]);
        $this->assertDatabaseCount('audit_events', 0);
    }

    private function employee(string $name = 'Ada Employee'): User
    {
        $this->seed();
        $employee = User::factory()->create(['name' => $name]);
        $employee->roles()->attach(Role::query()->where('name', 'employee')->firstOrFail());

        return $employee;
    }

    private function project(string $name = 'West Wing'): Project
    {
        return Project::create([
            'name' => $name,
            'normalized_name' => strtolower($name),
        ]);
    }

    private function voucherPayload(Project $project, array $overrides = []): array
    {
        return array_replace([
            'voucher_date' => '2021-01-02',
            'payee' => 'Northwind Supplies',
            'project_id' => $project->id,
            'scope_of_work' => 'Replace lighting',
            'expense_category' => 'Repairs',
            'payment_type' => 'partial',
            'items' => [
                ['description' => 'Light fixtures', 'amount' => '100.00', 'line_type' => 'expense'],
                ['description' => 'Returned parts', 'amount' => '25.50', 'line_type' => 'deduction'],
            ],
        ], $overrides);
    }
}
