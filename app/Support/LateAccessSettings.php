<?php

namespace App\Support;

use App\Models\AppConfig;
use Carbon\Carbon;

/**
 * Pengaturan Late Access (Closed Period dan Back Date): lama akses setelah disetujui RPMO,
 * catatan saat menyetujui, dan pengingat mengisi timesheet untuk pemohon.
 */
class LateAccessSettings
{
    public const KEY = 'late_access.settings';

    /** Jam kantor: pengingat "beberapa jam setelah disetujui" hanya dikirim di rentang ini. */
    public const OFFICE_START = 8;
    public const OFFICE_END   = 17;

    public const MAX_DAYS      = 30;
    public const MAX_REMINDERS = 5;

    /** Pilihan isian catatan (saat menyetujui) dan alasan (saat mengajukan). */
    public const FIELD_MODES = ['required', 'optional', 'off'];

    /** Alasan dan catatan di daftar persetujuan: kolom, tautan View reason, atau tidak tampil. */
    public const SHOW_MODES = ['show', 'link', 'hide'];

    /**
     * Jenis pengingat: after = n jam setelah disetujui, same = hari yang sama pada jam at,
     * next = n hari kemudian pada jam at.
     */
    public const DEFAULTS = [
        'mode'      => 'days', // days | date
        'days'      => 2,
        'deadline'  => null,   // Y-m-d\TH:i, dipakai bila mode = date
        'reason'    => 'required', // alasan pemohon: required | optional | off
        'notes'     => 'off',      // catatan saat menyetujui: required | optional | off
        'show'      => 'link',     // alasan dan catatan di daftar persetujuan: show | link | hide
        'remind'    => true,
        'reminders' => [
            ['type' => 'after', 'n' => 2, 'at' => null],
            ['type' => 'same', 'n' => null, 'at' => '17:30'],
            ['type' => 'next', 'n' => 1, 'at' => '09:00'],
        ],
    ];

    public static function get(): array
    {
        $s = array_merge(self::DEFAULTS, array_intersect_key(AppConfig::getJson(self::KEY), self::DEFAULTS));
        // Simpanan lama: centang wajib atau tidak.
        if (is_bool($s['notes'])) {
            $s['notes'] = $s['notes'] ? 'required' : 'off';
        }

        return $s;
    }

    /** Aturan validasi alasan pemohon saat mengajukan. */
    public static function reasonRule(): string
    {
        return (self::get()['reason'] === 'required' ? 'required' : 'nullable') . '|string|max:1000';
    }

    /** @param array $data sudah divalidasi dengan rules() */
    public static function save(array $data): array
    {
        $reminders = array_map(fn (array $r) => [
            'type' => $r['type'],
            'n'    => $r['type'] === 'same' ? null : (int) $r['n'],
            'at'   => $r['type'] === 'after' ? null : $r['at'],
        ], array_values($data['reminders'] ?? []));

        AppConfig::setJson(self::KEY, [
            'mode'      => $data['mode'],
            'days'      => (int) $data['days'],
            'deadline'  => $data['mode'] === 'date' ? $data['deadline'] : null,
            'reason'    => $data['reason'],
            'notes'     => $data['notes'],
            'show'      => $data['show'],
            'remind'    => (bool) $data['remind'],
            'reminders' => $reminders,
        ], 'Late Access');

        return self::get();
    }

    public static function rules(): array
    {
        return [
            'mode'             => 'required|in:days,date',
            'days'             => 'required|integer|min:1|max:' . self::MAX_DAYS,
            'deadline'         => 'exclude_if:mode,days|required|date_format:Y-m-d\TH:i|after:now',
            'reason'           => 'required|in:' . implode(',', self::FIELD_MODES),
            'notes'            => 'required|in:' . implode(',', self::FIELD_MODES),
            'show'             => 'required|in:' . implode(',', self::SHOW_MODES),
            'remind'           => 'required|boolean',
            'reminders'        => 'present|array|max:' . self::MAX_REMINDERS,
            'reminders.*.type' => 'required|in:after,same,next',
            'reminders.*.n'    => 'nullable|required_unless:reminders.*.type,same|integer|min:1|max:' . self::MAX_DAYS,
            'reminders.*.at'   => 'nullable|required_unless:reminders.*.type,after|date_format:H:i',
        ];
    }

    public static function messages(): array
    {
        return [
            'days.*'                        => 'The access duration must be between 1 and ' . self::MAX_DAYS . ' days.',
            'deadline.after'                => 'The fixed deadline must be later than the current time.',
            'deadline.*'                    => 'Please set the fixed deadline.',
            'reminders.max'                 => 'At most ' . self::MAX_REMINDERS . ' reminders can be set.',
            'reminders.*.n.*'               => 'Please enter a valid number for every reminder.',
            'reminders.*.at.*'              => 'Please set the time of every reminder.',
        ];
    }

    /** Batas akses untuk persetujuan saat ini. Deadline tetap yang sudah lewat diganti jumlah hari. */
    public static function expiry(?Carbon $from = null): Carbon
    {
        $s    = self::get();
        $from = $from ? $from->copy() : now();

        if ($s['mode'] === 'date' && $s['deadline']) {
            $deadline = Carbon::parse($s['deadline'], config('app.timezone'));
            if ($deadline->gt($from)) {
                return $deadline;
            }
        }

        return $from->addDays((int) $s['days']);
    }

    /** "for 2 days after approval" atau "until 21 Dec 2026, 17:00", untuk kalimat di form pemohon. */
    public static function durationLabel(): string
    {
        $s     = self::get();
        $until = self::expiry();

        return $s['mode'] === 'date' && $s['deadline'] && $until->eq(Carbon::parse($s['deadline'], config('app.timezone')))
            ? 'until ' . $until->format('d M Y, H:i')
            : 'for ' . $s['days'] . ($s['days'] === 1 ? ' day' : ' days') . ' after approval';
    }

    /**
     * Waktu pengingat untuk akses yang disetujui pada $approved, urut dan selalu sebelum akses berakhir.
     *
     * @return Carbon[]
     */
    public static function reminderTimes(Carbon $approved, Carbon $expires): array
    {
        $s = self::get();
        if (!$s['remind']) {
            return [];
        }

        $times = [];
        foreach ($s['reminders'] as $r) {
            if ($r['type'] === 'after') {
                $at = $approved->copy()->addHours((int) $r['n']);
                // Di luar jam kantor dilewati: pengingat hari yang sama atau besoknya yang berlaku.
                if (!$at->isSameDay($approved) || $at->hour < self::OFFICE_START || $at->gt($at->copy()->setTime(self::OFFICE_END, 0))) {
                    continue;
                }
            } else {
                $at = $approved->copy()->addDays($r['type'] === 'next' ? (int) $r['n'] : 0)->setTimeFromTimeString($r['at']);
            }
            if ($at->gt($approved) && $at->lt($expires)) {
                $times[$at->getTimestamp()] = $at;
            }
        }
        ksort($times);

        return array_values($times);
    }
}
