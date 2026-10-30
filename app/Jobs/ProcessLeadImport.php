<?php

namespace App\Jobs;

use App\Models\LeadImport;
use App\Models\Workspace;
use App\Services\Leads\Import\LeadImportRunner;
use App\Support\CurrentWorkspace;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

/** Runs a large confirmed import in the background. It needs a queue worker (php artisan queue:work); small files run straight away. */
class ProcessLeadImport implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 1;

    public int $timeout = 900;

    public function __construct(public readonly int $importId, public readonly int $workspaceId) {}

    public function handle(LeadImportRunner $runner, CurrentWorkspace $current): void
    {
        $workspace = Workspace::find($this->workspaceId);
        if (! $workspace) {
            return;
        }

        $current->runAs($workspace, function () use ($runner) {
            $import = LeadImport::find($this->importId);
            if (! $import || $import->isFinished()) {
                return;
            }
            try {
                $runner->run($import);
            } catch (\Throwable $e) {
                report($e);
                $runner->fail($import, 'The import stopped unexpectedly: '.$e->getMessage());
            }
        });
    }
}
