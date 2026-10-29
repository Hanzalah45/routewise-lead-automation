<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Messages from the public Contact / Demo form. Platform-level (not tied to a customer workspace) and kept minimal. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('contact_requests', function (Blueprint $table) {
            $table->id();
            $table->string('name', 120);
            $table->string('email', 190)->index();
            $table->string('company', 160)->nullable();
            $table->string('team_size', 20)->nullable();
            $table->string('interest', 20);              // demo, question, paid_plans
            $table->text('message');
            $table->timestamp('consented_at');
            $table->string('ip_hash', 64)->nullable();    // keyed hash, for spotting abuse without storing the address
            $table->timestamp('handled_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('contact_requests');
    }
};
