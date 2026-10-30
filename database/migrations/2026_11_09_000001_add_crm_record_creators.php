<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Who typed a CRM record in. A member who sees only their own records must still see what they created, even when it has no owner
 * yet, so contacts, companies and deals remember their creator the way leads do.
 */
return new class extends Migration
{
    public function up(): void
    {
        foreach (['contacts', 'companies', 'deals'] as $table) {
            Schema::table($table, function (Blueprint $t) {
                $t->unsignedBigInteger('created_by')->nullable()->index();
            });
        }
    }

    public function down(): void
    {
        foreach (['contacts', 'companies', 'deals'] as $table) {
            Schema::table($table, function (Blueprint $t) {
                $t->dropColumn('created_by');
            });
        }
    }
};
