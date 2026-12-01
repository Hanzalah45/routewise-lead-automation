<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // The workspace's own fields (Settings > Your own fields) now also live on contacts and deals, keyed by field id like leads.custom.
        Schema::table('contacts', fn (Blueprint $t) => $t->json('custom')->nullable());
        Schema::table('deals', fn (Blueprint $t) => $t->json('custom')->nullable());
    }

    public function down(): void
    {
        Schema::table('contacts', fn (Blueprint $t) => $t->dropColumn('custom'));
        Schema::table('deals', fn (Blueprint $t) => $t->dropColumn('custom'));
    }
};
