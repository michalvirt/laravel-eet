<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Domain\Eet\Eet2SubmissionService;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class SendEetSubmissionJob implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public int $uniqueFor = 300;

    public function __construct(
        public string $submissionId,
        public bool $manual = false,
        public ?string $userId = null,
        public string $source = 'worker',
    ) {
        $this->onQueue('eet');
    }

    /**
     * A waiting automatic job must not swallow an administrator's request.
     */
    public function uniqueId(): string
    {
        return $this->submissionId.($this->manual ? ':manual' : '');
    }

    public function handle(Eet2SubmissionService $service): void
    {
        $service->attempt($this->submissionId, $this->manual, $this->userId, $this->source);
    }
}
