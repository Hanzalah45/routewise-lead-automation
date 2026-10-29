<?php

namespace App\Support;

use App\Models\Workspace;

/**
 * The workspace the code is acting for right now. A request sets it from the signed-in user's membership; a webhook sets it
 * from the lead source it was sent to; a scheduled job sets it once per workspace. Every tenant model reads it through
 * the BelongsToWorkspace scope, and with no workspace set the scope matches nothing: forgetting to set it fails closed.
 */
class CurrentWorkspace
{
    private ?Workspace $workspace = null;

    public function get(): ?Workspace
    {
        return $this->workspace;
    }

    public function id(): ?int
    {
        return $this->workspace?->id;
    }

    public function set(?Workspace $workspace): void
    {
        $this->workspace = $workspace;
    }

    public function require(): Workspace
    {
        return $this->workspace ?? throw new \LogicException('No workspace is selected.');
    }

    /** Runs $callback as that workspace and puts the previous one back afterwards, even if it throws. */
    public function runAs(Workspace|int|null $workspace, callable $callback): mixed
    {
        $previous = $this->workspace;
        $this->workspace = is_int($workspace) ? Workspace::findOrFail($workspace) : $workspace;

        try {
            return $callback();
        } finally {
            $this->workspace = $previous;
        }
    }
}
