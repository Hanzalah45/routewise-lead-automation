<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('owners', function (Blueprint $table) {
            // A person's own WhatsApp number for alerts. They only ever get one while consent is recorded: who ticked it, and when.
            $table->string('whatsapp_e164', 20)->nullable()->after('email');
            $table->timestamp('whatsapp_consent_at')->nullable()->after('whatsapp_e164');
            $table->unsignedBigInteger('whatsapp_consent_by')->nullable()->after('whatsapp_consent_at');
            $table->timestamp('whatsapp_opted_out_at')->nullable()->after('whatsapp_consent_by');   // they wrote STOP: no more alerts until allowed again
        });
    }

    public function down(): void
    {
        Schema::table('owners', function (Blueprint $table) {
            $table->dropColumn(['whatsapp_e164', 'whatsapp_consent_at', 'whatsapp_consent_by', 'whatsapp_opted_out_at']);
        });
    }
};
