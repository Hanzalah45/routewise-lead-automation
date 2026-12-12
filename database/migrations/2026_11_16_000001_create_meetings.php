<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Meetings planned with a lead: an exact start and end (UTC), who is meeting them, and what happened. Not a calendar sync: nothing is written to Google or Outlook. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('meetings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('workspace_id')->nullable()->index()->constrained('workspaces')->cascadeOnDelete();
            $table->string('uuid', 36)->unique();
            $table->foreignId('lead_id')->constrained('leads')->cascadeOnDelete();
            $table->foreignId('owner_id')->nullable()->constrained('owners')->nullOnDelete();
            $table->unsignedBigInteger('created_by')->nullable();
            $table->string('title', 150);
            $table->timestamp('starts_at');
            $table->timestamp('ends_at');
            $table->string('location', 190)->nullable();     // a link or a place the person typed
            $table->string('notes', 500)->nullable();
            $table->string('status', 10)->default('scheduled');   // scheduled, done, no_show, cancelled
            $table->string('outcome', 300)->nullable();
            $table->unsignedSmallInteger('reschedules')->default(0);
            $table->timestamp('reminded_at')->nullable();
            $table->timestamps();
            $table->index(['workspace_id', 'status', 'starts_at']);
            $table->index(['owner_id', 'starts_at']);
            $table->index(['lead_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('meetings');
    }
};
