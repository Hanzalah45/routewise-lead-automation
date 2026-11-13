<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Your own fields: details a business wants on every lead (service type, postcode, budget). The definitions live here; each lead keeps its values
        // in one JSON object keyed by the field's id, so adding a field never rewrites the leads table.
        Schema::create('custom_fields', function (Blueprint $table) {
            $table->id();
            $table->foreignId('workspace_id')->constrained()->cascadeOnDelete();
            $table->string('name', 40);
            $table->string('kind', 10);                 // text | number | date | choice | yes_no
            $table->text('options')->nullable();        // JSON list, for "choice"
            $table->unsignedSmallInteger('position')->default(0);
            $table->timestamps();
            $table->unique(['workspace_id', 'name']);
        });

        Schema::table('leads', function (Blueprint $table) {
            $table->text('custom')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('leads', function (Blueprint $table) {
            $table->dropColumn('custom');
        });
        Schema::dropIfExists('custom_fields');
    }
};
