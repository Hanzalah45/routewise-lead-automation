<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // One row per merge, so a merge can be undone for 30 days: a copy of the lead that was removed and a list of what moved.
        // It holds personal data, so it is deleted after 30 days and by a privacy erase of the person.
        Schema::create('lead_merges', function (Blueprint $table) {
            $table->id();
            $table->foreignId('workspace_id')->constrained()->cascadeOnDelete();
            $table->unsignedBigInteger('survivor_id')->index();   // the lead that stays (no foreign key: it is checked when undoing)
            $table->unsignedBigInteger('merged_lead_id');          // id the removed lead had; it gets the same id back on undo
            $table->string('how', 12)->default('duplicate');       // duplicate (linked at intake) or manual (picked by a person)
            $table->string('merged_by', 100)->nullable();
            $table->string('email_normalized')->nullable()->index();   // so a privacy erase can find the copy
            $table->string('phone_e164', 20)->nullable()->index();
            $table->longText('payload');                           // JSON: the removed lead row and what moved
            $table->timestamp('created_at')->useCurrent()->index();
            $table->timestamp('undone_at')->nullable();
            $table->string('undone_by', 100)->nullable();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('lead_merges');
    }
};
