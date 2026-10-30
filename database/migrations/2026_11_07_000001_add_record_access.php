<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Record-level access. An "owner" (the person leads are routed to) can be linked to a login, so the app knows which leads
 * belong to the person who is signed in. The link is explicit: nothing is guessed from an email address.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('owners', function (Blueprint $table) {
            $table->unsignedBigInteger('user_id')->nullable()->after('email')->index();
        });
    }

    public function down(): void
    {
        Schema::table('owners', function (Blueprint $table) {
            $table->dropColumn('user_id');
        });
    }
};
