<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A record of when a person agreed to be contacted, and when they withdrew. It holds only a one-way fingerprint of their email or phone,
 * never the address itself, so it can stay as proof after the person's data is erased.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('consent_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('workspace_id')->constrained()->cascadeOnDelete();
            $table->string('subject', 64)->index();          // fingerprint of the email or phone, see ConsentLedger::fingerprint
            $table->string('purpose', 40)->default('contact');
            $table->string('action', 12);                    // granted | withdrawn
            $table->string('source', 40);                    // form, import, api, do_not_contact, ...
            $table->unsignedBigInteger('lead_id')->nullable();
            $table->timestamp('created_at')->useCurrent();
            $table->index(['workspace_id', 'subject', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('consent_logs');
    }
};
