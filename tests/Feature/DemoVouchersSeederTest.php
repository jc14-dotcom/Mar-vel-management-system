<?php

namespace Tests\Feature;

use App\Models\Project;
use App\Models\User;
use App\Models\Voucher;
use Database\Seeders\DemoVouchersSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use RuntimeException;
use Tests\TestCase;

class DemoVouchersSeederTest extends TestCase
{
    use RefreshDatabase;

    public function test_seeding_creates_five_audited_vouchers_with_varied_items(): void
    {
        $this->travelTo('2026-12-11 10:00:00');
        $creator = User::factory()->create(['name' => 'Demo Operator']);
        $project = Project::factory()->create([
            'name' => 'Demo Facilities',
            'normalized_name' => 'demo facilities',
        ]);

        $this->app->make(DemoVouchersSeeder::class)->run();

        $vouchers = Voucher::query()
            ->orderBy('voucher_number')
            ->get(['voucher_number', 'total_amount', 'status', 'created_by', 'prepared_by'])
            ->map(fn (Voucher $voucher): array => [
                'voucher_number' => $voucher->voucher_number,
                'total_amount' => (string) $voucher->total_amount,
                'status' => $voucher->status,
                'created_by' => (int) $voucher->created_by,
                'prepared_by' => $voucher->prepared_by,
            ])
            ->all();

        $this->assertSame([
            ['voucher_number' => 'DV-2026-0001', 'total_amount' => '184.50', 'status' => 'draft', 'created_by' => $creator->id, 'prepared_by' => 'Demo Operator'],
            ['voucher_number' => 'DV-2026-0002', 'total_amount' => '2100.00', 'status' => 'draft', 'created_by' => $creator->id, 'prepared_by' => 'Demo Operator'],
            ['voucher_number' => 'DV-2026-0003', 'total_amount' => '8250.00', 'status' => 'draft', 'created_by' => $creator->id, 'prepared_by' => 'Demo Operator'],
            ['voucher_number' => 'DV-2026-0004', 'total_amount' => '6800.00', 'status' => 'draft', 'created_by' => $creator->id, 'prepared_by' => 'Demo Operator'],
            ['voucher_number' => 'DV-2026-0005', 'total_amount' => '12350.00', 'status' => 'draft', 'created_by' => $creator->id, 'prepared_by' => 'Sample Prepared Name'],
        ], $vouchers);

        $this->assertDatabaseCount('users', 1);
        $this->assertDatabaseCount('projects', 1);
        $this->assertDatabaseCount('vouchers', 5);
        $this->assertDatabaseCount('voucher_items', 7);
        $this->assertDatabaseCount('voucher_remarks', 2);
        $this->assertDatabaseCount('audit_events', 5);
        $this->assertDatabaseHas('voucher_number_sequences', [
            'year' => 2026,
            'last_number' => 5,
        ]);

        $headingVoucherId = Voucher::query()
            ->where('voucher_number', 'DV-2026-0003')
            ->value('id');
        $this->assertDatabaseHas('voucher_items', [
            'voucher_id' => $headingVoucherId,
            'description' => 'Monthly utility charges',
            'amount' => null,
            'line_type' => 'heading',
        ]);

        $deductionVoucherId = Voucher::query()
            ->where('voucher_number', 'DV-2026-0002')
            ->value('id');
        $this->assertDatabaseHas('voucher_items', [
            'voucher_id' => $deductionVoucherId,
            'description' => 'Returned unused hardware',
            'amount' => '350.00',
            'line_type' => 'deduction',
        ]);

        $signatureVoucherId = Voucher::query()
            ->where('voucher_number', 'DV-2026-0005')
            ->value('id');
        $this->assertDatabaseHas('vouchers', [
            'id' => $signatureVoucherId,
            'voucher_date' => '2026-10-17',
            'project_id' => $project->id,
            'project_name_snapshot' => $project->name,
            'created_by' => $creator->id,
            'prepared_by' => 'Sample Prepared Name',
            'recommended_by' => 'Riley Sample',
            'noted_by' => 'Jordan Sample',
            'checked_by' => 'Casey Sample',
            'approved_by' => 'Morgan Sample',
            'received_by' => 'Taylor Sample',
        ]);
    }

    public function test_seeding_refuses_to_add_samples_when_vouchers_already_exist(): void
    {
        $creator = User::factory()->create();
        $project = Project::factory()->create();
        $existingVoucher = Voucher::factory()->create([
            'project_id' => $project->id,
            'project_name_snapshot' => $project->name,
            'created_by' => $creator->id,
        ]);

        try {
            $this->app->make(DemoVouchersSeeder::class)->run();
            $this->fail('The demo seeder should refuse a populated voucher table.');
        } catch (RuntimeException $exception) {
            $this->assertSame(
                'Sample vouchers can only be seeded when the voucher table is empty.',
                $exception->getMessage(),
            );
        }

        $this->assertModelExists($existingVoucher);
        $this->assertDatabaseCount('vouchers', 1);
    }

    public function test_demo_vouchers_cannot_be_seeded_outside_local_or_testing(): void
    {
        app()->detectEnvironment(fn (): string => 'production');

        try {
            $this->expectException(RuntimeException::class);
            $this->expectExceptionMessage('Demo vouchers can only be seeded in local or testing environments.');

            $this->app->make(DemoVouchersSeeder::class)->run();
        } finally {
            app()->detectEnvironment(fn (): string => 'testing');
        }
    }
}
