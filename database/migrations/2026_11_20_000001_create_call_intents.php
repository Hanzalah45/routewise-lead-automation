<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * "Someone pressed Call here on this lead" (the dialer inside Routewise). When the phone system later reports a call to that lead a few minutes
 * after, the call is credited to that person: call_records.placed_by. It is a hint written by Routewise, never proof that the call happened.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('call_intents', function (Blueprint $table) {
            $table->id();
            $table->foreignId('workspace_id')->nullable()->index()->constrained('workspaces')->cascadeOnDelete();
            $table->foreignId('lead_id')->constrained('leads')->cascadeOnDelete();
            $table->unsignedBigInteger('user_id');
            $table->string('number', 40);
            $table->timestamp('created_at')->useCurrent();
            $table->index(['lead_id', 'created_at']);
        });

        Schema::table('call_records', function (Blueprint $table) {
            $table->unsignedBigInteger('placed_by')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('call_records', fn (Blueprint $table) => $table->dropColumn('placed_by'));
        Schema::dropIfExists('call_intents');
    }
};
