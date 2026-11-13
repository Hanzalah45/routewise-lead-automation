<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('meetings', function (Blueprint $table) {
            $table->string('booked_via', 12)->nullable()->after('status');          // 'page' when the customer picked the time on the public booking page
            $table->timestamp('customer_reminded_at')->nullable()->after('reminded_at');
            $table->index(['status', 'booked_via', 'starts_at']);
        });
    }

    public function down(): void
    {
        Schema::table('meetings', function (Blueprint $table) {
            $table->dropIndex(['status', 'booked_via', 'starts_at']);
            $table->dropColumn(['booked_via', 'customer_reminded_at']);
        });
    }
};
