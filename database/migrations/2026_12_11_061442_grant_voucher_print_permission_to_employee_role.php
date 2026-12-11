<?php

use App\Models\Permission;
use App\Models\Role;
use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        $employeeRole = Role::query()
            ->where('name', 'employee')
            ->where('guard_name', 'web')
            ->first();
        $printPermission = Permission::query()
            ->where('name', 'vouchers.print')
            ->where('guard_name', 'web')
            ->first();

        if ($employeeRole !== null && $printPermission !== null) {
            $employeeRole->givePermissionTo($printPermission);
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        $employeeRole = Role::query()
            ->where('name', 'employee')
            ->where('guard_name', 'web')
            ->first();
        $printPermission = Permission::query()
            ->where('name', 'vouchers.print')
            ->where('guard_name', 'web')
            ->first();

        if ($employeeRole !== null && $printPermission !== null) {
            $employeeRole->revokePermissionTo($printPermission);
        }
    }
};
