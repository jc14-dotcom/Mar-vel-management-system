<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('voucher_items', function (Blueprint $table): void {
            $table->decimal('amount', 12, 2)->nullable()->change();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        if (DB::table('voucher_items')->whereNull('amount')->exists()) {
            throw new RuntimeException('Cannot make voucher item amounts required while amount-free headings exist.');
        }

        Schema::table('voucher_items', function (Blueprint $table): void {
            $table->decimal('amount', 12, 2)->change();
        });
    }
};
