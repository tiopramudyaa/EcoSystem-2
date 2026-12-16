<?php

namespace App\Support;

use App\Models\Customer;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Nilai {subject}, {customer}, {sender}, {received_at} untuk pesan grup helpdesk.
 *
 * Judul dan nama pengirim ditulis oleh pihak luar: dipadatkan jadi satu baris,
 * tanda format chat dibuang, dan nilai setelah kata seperti "password" disamarkan.
 */
class MessageDetails
{
    public const PLACEHOLDERS = ['{subject}', '{customer}', '{sender}', '{received_at}'];

    private const MAX_LENGTH = 150;

    /** @return array<string, string> kosong bila sumbernya sudah tidak ada */
    public static function for(string $eventType, int $sourceId): array
    {
        if ($eventType === 'staging_validation') {
            $row = DB::table('staging_tickets')->where('id', $sourceId)->first([
                'description as subject', 'sender_name', 'submitted_by_email as sender_email',
                'created_at', 'customer_id', 'end_customer_id',
            ]);
        } else {
            $row = DB::table('ticket_message as m')
                ->join('ticket as t', 't.ticket_id', '=', 'm.ticket_id')
                ->where('m.id', $sourceId)
                ->first([
                    't.description as subject', 'm.sender_name', 'm.sender_email',
                    'm.created_at', 't.customer_id', 't.end_customer_id',
                ]);
        }

        if (!$row) {
            return [];
        }

        return [
            '{subject}'     => self::clean($row->subject),
            '{customer}'    => self::customer($row->end_customer_id ?: $row->customer_id),
            '{sender}'      => self::clean($row->sender_name ?: $row->sender_email),
            '{received_at}' => self::date($row->created_at),
        ];
    }

    /** Data karangan untuk pesan tes. */
    public static function sample(): array
    {
        return [
            '{subject}'     => 'Contoh: error saat posting jurnal FI',
            '{customer}'    => 'PT Contoh Sejahtera',
            '{sender}'      => 'Nama Pengirim',
            '{received_at}' => self::date(now()),
        ];
    }

    private static function clean(?string $text): string
    {
        $text = mb_convert_encoding((string) $text, 'UTF-8', 'UTF-8');
        $text = (string) preg_replace('/[\s\p{C}]+/u', ' ', $text);
        $text = str_replace(['*', '~', '`'], '', $text);
        $text = (string) preg_replace('/\b(password|passwd|pwd|kata sandi|sandi|pin|otp|token)\b(\s*[:=]\s*)\S+/iu', '$1$2******', $text);

        return mb_strimwidth(trim($text), 0, self::MAX_LENGTH, '...');
    }

    private static function customer(mixed $id): string
    {
        $customer = $id ? Customer::with('basicData')->find($id) : null;

        return $customer ? self::clean($customer->display_name) : '';
    }

    private static function date(mixed $value): string
    {
        if (!$value) {
            return '';
        }

        $zone = config('app.timezone') === 'Asia/Jakarta' ? ' WIB' : '';

        return Carbon::parse($value)->locale('id')->translatedFormat('j M Y H:i') . $zone;
    }
}
