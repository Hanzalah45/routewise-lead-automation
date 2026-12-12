<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The next thing someone promised to do about a lead, with an exact time. due_at is stored in UTC and shown in the workspace's time zone.
 * reminded_at and escalated_at make the reminder and the manager alert happen once each, however often the scheduler runs.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('follow_ups', function (Blueprint $table) {
            $table->id();
            $table->foreignId('workspace_id')->nullable()->index()->constrained('workspaces')->cascadeOnDelete();
            $table->string('uuid', 36)->unique();
            $table->foreignId('lead_id')->constrained('leads')->cascadeOnDelete();
            $table->foreignId('owner_id')->nullable()->constrained('owners')->nullOnDelete();   // who has to do it
            $table->unsignedBigInteger('created_by')->nullable();
            $table->string('kind', 10);                      // call, email, whatsapp, task
            $table->timestamp('due_at');
            $table->string('note', 300)->nullable();
            $table->string('status', 10)->default('open');   // open, done, cancelled
            $table->timestamp('completed_at')->nullable();
            $table->unsignedBigInteger('completed_by')->nullable();
            $table->string('outcome', 300)->nullable();
            $table->unsignedSmallInteger('reschedules')->default(0);
            $table->timestamp('reminded_at')->nullable();
            $table->timestamp('escalated_at')->nullable();
            $table->timestamps();
            $table->index(['workspace_id', 'status', 'due_at']);
            $table->index(['lead_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('follow_ups');
    }
};
