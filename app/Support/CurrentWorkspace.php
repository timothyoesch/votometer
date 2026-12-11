<?php

namespace App\Support;

use App\Models\Workspace;

/**
 * The workspace of the current request, set by the ResolveWorkspace middleware.
 *
 * Registered as a scoped binding, so it is reset for every request and job.
 */
class CurrentWorkspace
{
    private ?Workspace $workspace = null;

    public function set(Workspace $workspace): void
    {
        $this->workspace = $workspace;
    }

    public function forget(): void
    {
        $this->workspace = null;
    }

    public function get(): ?Workspace
    {
        return $this->workspace;
    }

    public function id(): ?string
    {
        return $this->workspace?->getKey();
    }

    public function isSet(): bool
    {
        return $this->workspace !== null;
    }
}
