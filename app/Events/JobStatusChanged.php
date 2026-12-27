<?php

namespace App\Events;

use App\Enums\JobStatus;
use App\Models\JobCard;
use Illuminate\Foundation\Events\Dispatchable;

class JobStatusChanged
{
    use Dispatchable;

    public function __construct(
        public readonly JobCard $jobCard,
        public readonly JobStatus $from,
        public readonly JobStatus $to,
    ) {}
}
