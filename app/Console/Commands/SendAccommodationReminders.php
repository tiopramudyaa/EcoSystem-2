<?php

namespace App\Console\Commands;

use App\Services\AccommodationService;
use Illuminate\Console\Command;

/** Daily reminder to the approvers of accommodation requests still waiting for a reply. */
class SendAccommodationReminders extends Command
{
    protected $signature = 'accommodation:remind';

    protected $description = 'Remind the approvers of accommodation requests that have no reply yet';

    public function handle(AccommodationService $accommodations): int
    {
        $this->info('Reminders sent: ' . $accommodations->remindWaiting());

        return self::SUCCESS;
    }
}
