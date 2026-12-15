<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Domain\Eet\Eet2SubmissionService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class SendEetSubmissionJob implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public function __construct(public string $submissionId)
    {
        $this->onQueue('eet');
    }

    public function handle(Eet2SubmissionService $service): void
    {
        $service->attempt($this->submissionId);
    }
}
