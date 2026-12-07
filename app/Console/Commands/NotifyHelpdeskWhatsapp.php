<?php

namespace App\Console\Commands;

use App\Services\Whatsapp\HelpdeskWhatsappService;
use Illuminate\Console\Command;

class NotifyHelpdeskWhatsapp extends Command
{
    protected $signature = 'whatsapp:notify-helpdesk';

    protected $description = 'Send WhatsApp (Fonnte) group messages for new validation requests and customer email replies';

    public function handle(HelpdeskWhatsappService $service): int
    {
        $queued = $service->collect();
        $result = $service->flush();

        $this->info("queued={$queued} sent={$result['sent']} failed={$result['failed']} skipped={$result['skipped']}");

        return self::SUCCESS;
    }
}
