<?php

namespace Tests\Feature;

use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use App\Models\Voucher;
use App\Models\VoucherRevision;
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
        $voucher = Voucher::factory()->create();
        $voucher->items()->create([
            'description' => 'Fuel for equipment',
            'amount' => '1250.00',
            'line_type' => 'expense',
            'sort_order' => 0,
        ]);

        $response = $this->actingAs($employee)
            ->post(route('vouchers.print.store'), ['voucher_ids' => [$voucher->id]]);

        $response->assertOk()
            ->assertHeader('content-type', 'application/pdf');

        $revision = $voucher->revisions()->sole();
        $this->assertNotNull($revision->generated_pdf_path);
        Storage::disk('local')->assertExists($revision->generated_pdf_path);
        $this->assertSame('printed', $voucher->fresh()->status);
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

    public function test_employees_without_print_permission_cannot_generate_voucher_pdfs(): void
    {
        $this->seed();
        $employee = User::factory()->create();
        $employee->roles()->attach(Role::query()->where('name', 'employee')->firstOrFail());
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
