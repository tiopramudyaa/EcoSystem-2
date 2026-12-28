<?php

namespace Tests\Unit;

use App\Support\FonnteSettings;
use Tests\TestCase;

class MessageDetailsTest extends TestCase
{
    public function test_a_message_shows_the_request_details(): void
    {
        $template = "{subject}\n{customer}\n{sender}\n{received_at}\n{ticket_number}\n{link}";
        $message = FonnteSettings::render($template,'https://eco.test/x', '35640', [
            '{subject}'     => 'Error posting',
            '{customer}'    => 'PT Contoh',
            '{sender}'      => 'Budi',
            '{received_at}' => '16 Des 2026 16:50 WIB',
        ]);

        foreach (['Error posting', 'PT Contoh', 'Budi', '16 Des 2026 16:50 WIB', '35640', 'https://eco.test/x'] as $expected) {
            $this->assertStringContainsString($expected, $message);
        }
    }

    public function test_a_line_without_a_value_is_dropped_and_values_are_not_replaced_twice(): void
    {
        $message = FonnteSettings::render("A {subject}\nB {sender}\nC {ticket_number}\n{link}", 'L', null, [
            '{subject}' => 'lihat {link}',
        ]);

        $this->assertSame("A lihat {link}\nL", $message);
    }
}
