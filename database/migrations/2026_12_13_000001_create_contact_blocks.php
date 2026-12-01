<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // The do-not-contact list: an email address or phone number that asked not to be contacted. A new enquiry from the same address or number is kept
        // but held (not routed, not messaged), exactly like a lead that did not consent.
        Schema::create('contact_blocks', function (Blueprint $table) {
            $table->id();
            $table->foreignId('workspace_id')->constrained()->cascadeOnDelete();
            $table->string('kind', 10);                 // email or phone
            $table->string('value');                    // the normalised email, or the phone in E.164
            $table->string('reason', 200)->nullable();
            $table->string('created_by', 100)->nullable();
            $table->timestamp('created_at')->useCurrent();
            $table->unique(['workspace_id', 'kind', 'value']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('contact_blocks');
    }
};
