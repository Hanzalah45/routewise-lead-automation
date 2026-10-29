<?php

namespace App\Actions\Workspaces;

use App\Models\AuditLog;
use App\Models\User;
use App\Services\Onboarding\SampleData;

class RemoveSampleData
{
    public function __construct(private readonly SampleData $sample) {}

    public function handle(User $actor): int
    {
        $count = $this->sample->remove();
        AuditLog::record('workspace.sample_data_removed', $actor, null, ['leads' => $count]);

        return $count;
    }
}
