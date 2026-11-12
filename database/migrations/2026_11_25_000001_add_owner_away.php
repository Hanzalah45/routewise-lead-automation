<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('owners', function (Blueprint $table) {
            // While this moment is in the future the person gets no new leads (on leave, off sick). Leads they already hold stay with them.
            $table->timestamp('away_until')->nullable()->after('active');
        });
    }

    public function down(): void
    {
        Schema::table('owners', function (Blueprint $table) {
            $table->dropColumn('away_until');
        });
    }
};
