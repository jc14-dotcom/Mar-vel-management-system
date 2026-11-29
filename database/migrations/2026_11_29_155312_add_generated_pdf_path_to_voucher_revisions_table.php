<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('voucher_revisions', function (Blueprint $table) {
            $table->string('generated_pdf_path')->nullable()->after('snapshot');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('voucher_revisions', function (Blueprint $table) {
            $table->dropColumn('generated_pdf_path');
        });
    }
};
