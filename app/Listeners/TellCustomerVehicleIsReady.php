<?php

namespace App\Listeners;

use App\Enums\JobStatus;
use App\Events\JobStatusChanged;
use App\Messaging\CustomerUpdates;

class TellCustomerVehicleIsReady
{
    public function __construct(private readonly CustomerUpdates $updates) {}

    public function handle(JobStatusChanged $event): void
    {
        if ($event->to === JobStatus::Ready) {
            $this->updates->readyForPickup($event->jobCard->loadMissing(['vehicle', 'customer']));
        }
    }
}
