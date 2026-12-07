<?php

namespace App\Console\Commands;

use App\Services\Whatsapp\AccountExpiryReminder;
use Illuminate\Console\Command;

class CheckWhatsappAccount extends Command
{
    protected $signature = 'whatsapp:check-account';

    protected $description = 'Remind admins one day before the Fonnte (WhatsApp) package expires';

    public function handle(AccountExpiryReminder $reminder): int
    {
        $this->info($reminder->run());

        return self::SUCCESS;
    }
}
