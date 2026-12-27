<?php

namespace App\Policies;

use App\Models\JobCard;
use App\Models\User;

class JobCardPolicy
{
    /**
     * Front desk staff can move any job. A technician can only move
     * the jobs assigned to them.
     */
    public function work(User $user, JobCard $jobCard): bool
    {
        return $user->worksFrontDesk() || $jobCard->technician_id === $user->id;
    }
}
