<?php

namespace Database\Seeders;

use App\Actions\Vouchers\CreateVoucherAction;
use App\Models\Project;
use App\Models\User;
use App\Models\Voucher;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class DemoVouchersSeeder extends Seeder
{
    public function __construct(private CreateVoucherAction $createVoucherAction) {}

    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        if (! app()->environment(['local', 'testing'])) {
            throw new RuntimeException('Demo vouchers can only be seeded in local or testing environments.');
        }

        $vouchers = [
            [
                'voucher_date' => '2026-12-05',
                'payee' => 'Papertrail Office Supply',
                'scope_of_work' => 'Office forms and printer supplies',
                'items' => [
                    ['description' => 'Bond paper and ink cartridges', 'amount' => '184.50', 'line_type' => 'expense'],
                ],
            ],
            [
                'voucher_date' => '2026-12-06',
                'payee' => 'Northstar Facilities Services',
                'scope_of_work' => 'Conference room repairs',
                'items' => [
                    ['description' => 'Door closer replacement', 'amount' => '2450.00', 'line_type' => 'expense'],
                    ['description' => 'Returned unused hardware', 'amount' => '350.00', 'line_type' => 'deduction'],
                ],
                'remarks' => [
                    ['text' => 'Deduction for returned hardware', 'color' => 'red'],
                ],
            ],
            [
                'voucher_date' => '2026-11-18',
                'payee' => 'Metro Utility Services',
                'scope_of_work' => 'November water service',
                'items' => [
                    ['description' => 'Monthly utility charges', 'line_type' => 'heading'],
                    ['description' => 'Water service charge', 'amount' => '8250.00', 'line_type' => 'expense'],
                ],
            ],
            [
                'voucher_date' => '2026-12-08',
                'payee' => 'Harbor Fleet Services',
                'scope_of_work' => 'Delivery vehicle maintenance',
                'items' => [
                    ['description' => 'Preventive maintenance', 'amount' => '6800.00', 'line_type' => 'expense'],
                ],
                'remarks' => [
                    ['text' => 'Service completed', 'color' => 'black'],
                ],
            ],
            [
                'voucher_date' => '2026-10-17',
                'payee' => 'Summit Electrical Works',
                'scope_of_work' => 'Lighting upgrades',
                'prepared_by' => 'Sample Prepared Name',
                'recommended_by' => 'Riley Sample',
                'noted_by' => 'Jordan Sample',
                'checked_by' => 'Casey Sample',
                'approved_by' => 'Morgan Sample',
                'received_by' => 'Taylor Sample',
                'items' => [
                    ['description' => 'LED fixtures and installation', 'amount' => '12350.00', 'line_type' => 'expense'],
                ],
            ],
        ];

        DB::transaction(function () use ($vouchers): void {
            if (Voucher::query()->exists()) {
                throw new RuntimeException('Sample vouchers can only be seeded when the voucher table is empty.');
            }

            $creator = User::query()
                ->where('is_active', true)
                ->orderBy('id')
                ->first();

            if ($creator === null) {
                throw new RuntimeException('Sample vouchers require an active user.');
            }

            $project = Project::query()
                ->whereNull('merged_into_id')
                ->orderBy('id')
                ->first();

            if ($project === null) {
                throw new RuntimeException('Sample vouchers require an active project.');
            }

            foreach ($vouchers as $voucher) {
                $this->createVoucherAction->handle($creator, [
                    ...$voucher,
                    'project_id' => (int) $project->id,
                ]);
            }
        });
    }
}
