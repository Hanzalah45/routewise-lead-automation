<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // When a person asks for their data to be erased, the lead row stays (so counts, reply times and reports stay true) but everything that
        // identifies them is removed. This marks it, so the lead page can say so.
        Schema::table('leads', function (Blueprint $table) {
            $table->timestamp('erased_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('leads', function (Blueprint $table) {
            $table->dropColumn('erased_at');
        });
    }
};
