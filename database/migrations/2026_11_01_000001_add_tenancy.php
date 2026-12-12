<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * Multi-tenancy. Every customer gets a workspace; every row that belongs to a customer carries its workspace_id and is
 * only reachable through the BelongsToWorkspace scope (see App\Models\Concerns\BelongsToWorkspace).
 *
 * workspace_id is nullable at database level because SQLite cannot add a NOT NULL column to a populated table; the model
 * layer refuses to create a row without one and tests assert it. Existing data is moved into one "Default workspace" so an
 * upgrade loses nothing: existing admins become owners, other users become members.
 *
 * Settings and the Mock CRM tables are rebuilt because their unique keys must now be per workspace.
 * This migration is not reversible.
 */
return new class extends Migration
{
    private const TENANT_TABLES = ['lead_sources', 'owners', 'leads', 'webhook_deliveries', 'scoring_rules', 'outbox_messages', 'messages'];

    public function up(): void
    {
        Schema::create('workspaces', function (Blueprint $table) {
            $table->id();
            $table->string('uuid', 36)->unique();
            $table->string('name', 120);
            $table->string('slug', 140)->unique();
            $table->string('country', 2)->nullable();
            $table->string('timezone', 64)->default('UTC');
            $table->string('locale', 12)->default('en');
            $table->string('business_type', 40)->nullable();
            $table->string('team_size', 20)->nullable();
            $table->string('primary_use_case', 40)->nullable();
            $table->string('plan', 20)->default('trial');            // trial, demo, internal; paid plans arrive with billing
            $table->timestamp('trial_ends_at')->nullable();
            $table->string('status', 12)->default('active')->index(); // active, suspended
            $table->boolean('is_demo')->default(false);
            $table->timestamps();
        });

        Schema::create('workspace_user', function (Blueprint $table) {
            $table->id();
            $table->foreignId('workspace_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('role', 12);                              // owner, admin, manager, member, viewer
            $table->string('status', 10)->default('active');         // active, revoked
            $table->foreignId('invited_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['workspace_id', 'user_id']);
        });

        Schema::create('invitations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('workspace_id')->constrained()->cascadeOnDelete();
            $table->string('email');
            $table->string('role', 12);
            $table->string('token_hash', 64)->unique();              // sha256 of the emailed token; the token itself is never stored
            $table->foreignId('invited_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('expires_at');
            $table->timestamp('accepted_at')->nullable();
            $table->timestamp('revoked_at')->nullable();
            $table->timestamps();
            $table->index(['workspace_id', 'email']);
        });

        Schema::create('audit_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('workspace_id')->nullable()->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('action', 60)->index();
            $table->string('subject_type', 40)->nullable();
            $table->unsignedBigInteger('subject_id')->nullable();
            $table->json('meta')->nullable();
            $table->string('ip', 45)->nullable();
            $table->timestamp('created_at')->useCurrent()->index();
        });

        Schema::table('users', function (Blueprint $table) {
            $table->unsignedBigInteger('current_workspace_id')->nullable()->after('password');
        });

        foreach (self::TENANT_TABLES as $name) {
            Schema::table($name, function (Blueprint $table) {
                $table->foreignId('workspace_id')->nullable()->index()->constrained('workspaces')->cascadeOnDelete();
            });
        }

        // Unique keys that were global are per workspace now.
        Schema::table('scoring_rules', function (Blueprint $table) {
            $table->dropUnique(['key']);
            $table->unique(['workspace_id', 'key']);
        });
        Schema::table('owners', function (Blueprint $table) {
            $table->dropUnique(['email']);
            $table->unique(['workspace_id', 'email']);
        });

        $this->rebuildSettingsAndMockCrm();
        $this->moveExistingDataIntoADefaultWorkspace();

        if (Schema::hasColumn('users', 'role')) {
            Schema::table('users', fn (Blueprint $table) => $table->dropColumn('role'));
        }
    }

    public function down(): void
    {
        throw new RuntimeException('The tenancy migration is not reversible. Restore from a backup instead.');
    }

    /** Settings and the Mock CRM hold a handful of rows: read them, rebuild the tables with workspace-aware keys, put them back. */
    private function rebuildSettingsAndMockCrm(): void
    {
        $old = [];
        foreach (['settings', 'mock_crm_contacts', 'mock_crm_deals', 'mock_crm_requests'] as $name) {
            $old[$name] = DB::table($name)->get()->map(fn ($r) => (array) $r)->all();
            Schema::drop($name);
        }

        Schema::create('settings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('workspace_id')->nullable()->constrained('workspaces')->cascadeOnDelete();
            $table->string('key');
            $table->text('value')->nullable();
            $table->unique(['workspace_id', 'key']);
        });

        Schema::create('mock_crm_contacts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('workspace_id')->nullable()->index()->constrained('workspaces')->cascadeOnDelete();
            $table->string('external_id');
            $table->string('email');
            $table->string('first_name')->nullable();
            $table->string('last_name')->nullable();
            $table->string('phone')->nullable();
            $table->string('company')->nullable();
            $table->string('job_title')->nullable();
            $table->string('country', 2)->nullable();
            $table->string('owner_id')->nullable();
            $table->json('properties')->nullable();
            $table->timestamps();
            $table->unique(['workspace_id', 'external_id']);
            $table->unique(['workspace_id', 'email']);
        });

        Schema::create('mock_crm_deals', function (Blueprint $table) {
            $table->id();
            $table->foreignId('workspace_id')->nullable()->index()->constrained('workspaces')->cascadeOnDelete();
            $table->string('external_id');
            $table->string('contact_external_id');
            $table->string('name');
            $table->string('stage')->default('new');
            $table->unsignedInteger('amount')->nullable();
            $table->string('owner_id')->nullable();
            $table->string('idempotency_key');
            $table->timestamps();
            $table->unique(['workspace_id', 'external_id']);
            $table->unique(['workspace_id', 'idempotency_key']);
        });

        Schema::create('mock_crm_requests', function (Blueprint $table) {
            $table->id();
            $table->foreignId('workspace_id')->nullable()->index()->constrained('workspaces')->cascadeOnDelete();
            $table->string('method', 8);
            $table->string('path');
            $table->unsignedSmallInteger('status');
            $table->string('idempotency_key')->nullable();
            $table->string('note')->nullable();
            $table->timestamp('created_at')->useCurrent()->index();
        });

        // Remember the old rows for the data move below (kept in a static so one migration run can reuse them).
        self::$carried = $old;
    }

    /** @var array<string,list<array<string,mixed>>> */
    private static array $carried = [];

    private function moveExistingDataIntoADefaultWorkspace(): void
    {
        $hasData = DB::table('users')->exists() || DB::table('leads')->exists() || DB::table('owners')->exists() || DB::table('lead_sources')->exists()
            || collect(self::$carried)->flatten(1)->isNotEmpty();
        if (! $hasData) {
            return;
        }

        $id = DB::table('workspaces')->insertGetId([
            'uuid' => (string) Str::uuid(), 'name' => 'Default workspace', 'slug' => 'default', 'timezone' => config('app.timezone', 'UTC'),
            'plan' => 'internal', 'status' => 'active', 'is_demo' => false, 'created_at' => now(), 'updated_at' => now(),
        ]);

        foreach (self::TENANT_TABLES as $table) {
            DB::table($table)->update(['workspace_id' => $id]);
        }

        $firstAdmin = true;
        foreach (DB::table('users')->orderBy('id')->get() as $user) {
            $role = ($user->role ?? 'agent') === 'admin' ? ($firstAdmin ? 'owner' : 'admin') : 'member';
            $firstAdmin = $firstAdmin && $role !== 'owner';
            DB::table('workspace_user')->insert(['workspace_id' => $id, 'user_id' => $user->id, 'role' => $role, 'status' => 'active', 'created_at' => now(), 'updated_at' => now()]);
            DB::table('users')->where('id', $user->id)->update(['current_workspace_id' => $id]);
        }

        if (! DB::table('workspace_user')->where('workspace_id', $id)->where('role', 'owner')->exists()
            && ($first = DB::table('workspace_user')->where('workspace_id', $id)->orderBy('id')->first())) {
            DB::table('workspace_user')->where('id', $first->id)->update(['role' => 'owner']);   // a workspace always has an owner
        }

        foreach (self::$carried as $table => $rows) {
            foreach ($rows as $row) {
                unset($row['id']);
                DB::table($table)->insert(['workspace_id' => $id] + $row);
            }
        }
        self::$carried = [];
    }
};
