<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** A lead can be closed with a reason, and follow-ups can belong to a "chase" that stops when the customer replies. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('leads', function (Blueprint $table) {
            $table->timestamp('closed_at')->nullable()->index()->after('first_response_channel');
            $table->string('closed_reason', 24)->nullable()->after('closed_at');
            $table->string('closed_by', 80)->nullable()->after('closed_reason');
        });

        Schema::table('follow_ups', function (Blueprint $table) {
            $table->string('chase_id', 36)->nullable()->index()->after('note');   // the follow-ups planned together
            $table->boolean('stops_on_reply')->default(false)->after('chase_id');
        });
    }

    public function down(): void
    {
        Schema::table('follow_ups', fn (Blueprint $table) => $table->dropColumn(['chase_id', 'stops_on_reply']));
        Schema::table('leads', fn (Blueprint $table) => $table->dropColumn(['closed_at', 'closed_reason', 'closed_by']));
    }
};
