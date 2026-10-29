<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Billing records. Platform-level on purpose (no tenant scope): the people who operate Routewise need to see every workspace's
 * subscription, while customers only ever reach their own through their workspace. No card data is stored anywhere here.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('subscriptions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('workspace_id')->unique()->constrained('workspaces')->cascadeOnDelete();
            $table->string('plan_key', 30);
            $table->string('status', 12)->default('active');            // active, expired, canceled
            $table->string('provider', 30)->default('manual');           // manual: granted by an operator; later: a payment provider
            $table->string('provider_reference', 120)->nullable();       // the provider's own id, never card data
            $table->timestamp('current_period_ends_at')->nullable();
            $table->timestamp('canceled_at')->nullable();
            $table->timestamps();
            $table->index(['status', 'current_period_ends_at']);
        });

        Schema::create('billing_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('workspace_id')->nullable()->index()->constrained('workspaces')->cascadeOnDelete();
            $table->string('type', 40);                                  // plan_granted, subscription_expired, ...
            $table->string('provider_event_id', 120)->nullable()->unique(); // a provider's event id, so a retried webhook is applied once
            $table->json('meta')->nullable();
            $table->timestamp('created_at')->useCurrent();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('billing_events');
        Schema::dropIfExists('subscriptions');
    }
};
