<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('connectors', function (Blueprint $table) {
            $table->id();
            $table->foreignId('workspace_id')->constrained('workspaces')->cascadeOnDelete();
            $table->string('uuid', 36)->unique();
            $table->string('kind', 20);                       // hubspot, pipedrive, webhook
            $table->string('name', 80);
            $table->text('credentials');                      // encrypted JSON: token, or address and signing secret
            $table->boolean('active')->default(true);
            $table->timestamp('last_ok_at')->nullable();
            $table->timestamp('last_error_at')->nullable();
            $table->string('last_error', 250)->nullable();
            $table->unsignedBigInteger('created_by')->nullable();
            $table->timestamps();
            $table->index(['workspace_id', 'active']);
        });

        Schema::create('connector_deliveries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('workspace_id')->constrained('workspaces')->cascadeOnDelete();
            $table->foreignId('connector_id')->constrained('connectors')->cascadeOnDelete();
            $table->foreignId('lead_id')->constrained('leads')->cascadeOnDelete();
            $table->string('status', 10)->default('pending');   // pending, sending, sent, dead, skipped
            $table->unsignedSmallInteger('attempts')->default(0);
            $table->timestamp('next_attempt_at')->nullable();
            $table->timestamp('delivered_at')->nullable();
            $table->string('external_id', 120)->nullable();
            $table->unsignedSmallInteger('http_status')->nullable();
            $table->string('error', 250)->nullable();
            $table->timestamps();
            $table->unique(['connector_id', 'lead_id']);       // a lead is copied to a tool once, however many times it is saved
            $table->index(['status', 'next_attempt_at']);
            $table->index(['workspace_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('connector_deliveries');
        Schema::dropIfExists('connectors');
    }
};
