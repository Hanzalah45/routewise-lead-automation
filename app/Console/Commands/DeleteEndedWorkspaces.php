<?php

namespace App\Console\Commands;

use App\Services\Retention\EndedWorkspaces;
use Illuminate\Console\Command;

class DeleteEndedWorkspaces extends Command
{
    protected $signature = 'workspaces:delete-ended {--dry-run : report only, delete nothing}';

    protected $description = 'Mark workspaces whose trial or paid period ended, warn their owners, and delete their data 30 days after the end (only when ROUTEWISE_AUTO_DELETE=true).';

    public function handle(EndedWorkspaces $ended): int
    {
        $delete = config('routewise.retention.auto_delete') && ! $this->option('dry-run');
        $r = $ended->run($delete);

        $this->line(sprintf('marked %d, cleared %d, warned %d, deleted %d, would delete %d%s', $r['marked'], $r['cleared'], $r['warned'], $r['deleted'], $r['would_delete'],
            $delete ? '' : ' (deleting is off)'));

        return self::SUCCESS;
    }
}
