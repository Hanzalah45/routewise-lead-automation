<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Where a deal's amount came from and how sure it is.
 *
 * amount_cents stays null until a person supplies it ("Not set"); nothing fills it in. amount_status says whether the figure is an
 * estimate or confirmed. Amounts that existed before this migration have no recorded source, so they are marked "estimated"
 * with source "unknown": the system never claims a confirmation nobody gave. Every later change is kept in deal_amount_changes.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('deals', function (Blueprint $table) {
            $table->string('amount_status', 10)->nullable()->after('currency');        // estimated | confirmed; null while the amount is not set
            $table->unsignedBigInteger('amount_set_by')->nullable()->after('amount_status');
            $table->timestamp('amount_set_at')->nullable()->after('amount_set_by');
            $table->string('amount_source', 12)->nullable()->after('amount_set_at');   // manual | unknown (before tracking)
        });

        DB::table('deals')->whereNotNull('amount_cents')->update(['amount_status' => 'estimated', 'amount_source' => 'unknown']);

        Schema::create('deal_amount_changes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('workspace_id')->nullable()->index()->constrained('workspaces')->cascadeOnDelete();
            $table->foreignId('deal_id')->constrained('deals')->cascadeOnDelete();
            $table->unsignedBigInteger('user_id')->nullable();
            $table->unsignedBigInteger('old_amount_cents')->nullable();
            $table->unsignedBigInteger('new_amount_cents')->nullable();
            $table->string('old_currency', 3)->nullable();
            $table->string('new_currency', 3)->nullable();
            $table->string('old_status', 10)->nullable();
            $table->string('new_status', 10)->nullable();
            $table->string('source', 12)->default('manual');
            $table->timestamp('created_at')->useCurrent();
            $table->index(['deal_id', 'id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('deal_amount_changes');
        Schema::table('deals', function (Blueprint $table) {
            $table->dropColumn(['amount_status', 'amount_set_by', 'amount_set_at', 'amount_source']);
        });
    }
};
