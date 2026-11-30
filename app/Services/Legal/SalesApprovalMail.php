<?php

namespace App\Services\Legal;

use App\Services\Recruitment\OfferMailer;

class SalesApprovalMail extends OfferMailer
{
    public function sendApproval(string $recipient, string $number, string $message, string $pdf): void
    {
        $sender = config('services.microsoft_graph.sender_email');
        if (!$sender) {
            throw new \RuntimeException('Microsoft Graph sender is missing.');
        }

        $this->send($sender, [
            'subject' => 'Sales Approval · ' . $number,
            'body' => ['contentType' => 'Text', 'content' => $message],
            'toRecipients' => [['emailAddress' => ['address' => $recipient]]],
            'attachments' => [[
                '@odata.type' => '#microsoft.graph.fileAttachment',
                'name' => $number . '.pdf',
                'contentType' => 'application/pdf',
                'contentBytes' => base64_encode($pdf),
            ]],
        ], 'Failed to send sales approval email');
    }
}
