<?php

namespace App\Jobs;

use App\Models\Website;
use App\Services\TenantSyncOrchestrator;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class PublishWebsiteJob implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public int $uniqueFor = 120;

    public function __construct(
        public Website $website
    ) {}

    public function uniqueId(): string
    {
        return (string) $this->website->id;
    }

    public function handle(TenantSyncOrchestrator $orchestrator): void
    {
        $orchestrator->publishAll($this->website);
    }
}
