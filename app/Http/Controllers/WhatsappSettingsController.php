<?php

namespace App\Http\Controllers;

use App\Models\AppConfig;
use App\Models\AuditLog;
use App\Models\Customer;
use App\Models\WhatsappOutbox;
use App\Services\Whatsapp\CardRenderer;
use App\Services\Whatsapp\EmailCard;
use App\Services\Whatsapp\FonnteClient;
use App\Services\Whatsapp\HelpdeskWhatsappService;
use App\Support\FonnteSettings;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;

/**
 * Control Center → WhatsApp Settings (integrasi Fonnte).
 * Akses lewat slug `control-center.whatsapp`.
 */
class WhatsappSettingsController extends Controller
{
    private const MAX_GROUPS = 20;

    /** Batas pesan gagal yang ditampilkan; "Retry all failed" tetap mencakup semuanya. */
    private const MAX_FAILED_SHOWN = 200;

    public function __construct(
        private readonly FonnteClient $fonnte,
        private readonly EmailCard $cards,
        private readonly CardRenderer $renderer,
    ) {}

    /** Pratinjau gambar lampiran dengan data karangan. */
    public function cardPreview(Request $request): Response
    {
        abort_unless($this->renderer->isAvailable(), 404);

        $event = $request->query('kind') === 'reply' ? WhatsappOutbox::EVENT_EMAIL_REPLY : WhatsappOutbox::EVENT_VALIDATION;

        return response($this->renderer->render($this->cards->sample($event)), 200, ['Content-Type' => 'image/png']);
    }

    public function index()
    {
        $settings = FonnteSettings::all();

        $customers = Customer::with('basicData:customer_id,name_1')
            ->where('type', Customer::TYPE_CUSTOMER)
            ->whereNull('parent_customer_id')
            ->get(['customer_id', 'customer_code', 'email'])
            ->map(fn (Customer $c) => [
                'id'   => (int) $c->customer_id,
                'code' => $c->customer_code,
                'name' => $c->display_name,
            ])
            ->sortBy('name', SORT_NATURAL | SORT_FLAG_CASE)
            ->values();

        $childCounts = Customer::whereNotNull('parent_customer_id')
            ->selectRaw('parent_customer_id, COUNT(*) as total')
            ->groupBy('parent_customer_id')
            ->pluck('total', 'parent_customer_id');

        // 20 terbaru DITAMBAH semua yang gagal: yang lama harus tetap bisa di-Retry.
        $recent = WhatsappOutbox::orderByDesc('id')->limit(20)->get()
            ->concat(WhatsappOutbox::where('status', WhatsappOutbox::FAILED)->orderByDesc('id')->limit(self::MAX_FAILED_SHOWN)->get())
            ->unique('id')
            ->sortByDesc('id')
            ->values();

        return view('admin.whatsapp-settings', [
            'settings'        => $settings,
            'hasToken'        => FonnteSettings::token($settings) !== null,
            'isReady'         => FonnteSettings::isReady($settings),
            'customers'       => $customers,
            'childCounts'     => $childCounts,
            'recent'          => $recent,
            'failedTotal'     => $this->retryableFailed()->count(),
            'recentLinks'     => $this->linksFor($recent),
            'defaultTemplate' => FonnteSettings::DEFAULT_TEMPLATE,
            'defaultReplyTemplate' => FonnteSettings::DEFAULT_REPLY_TEMPLATE,
            'defaultCaptionTemplate' => FonnteSettings::DEFAULT_CAPTION_SINERGI,
            'maxGroups'       => self::MAX_GROUPS,
            'canImage'        => $this->renderer->isAvailable(),
            'appUrl'          => rtrim((string) config('app.url'), '/'),
            'localAppUrl'     => in_array(parse_url((string) config('app.url'), PHP_URL_HOST), ['localhost', '127.0.0.1', null], true),
        ]);
    }

    /** Link "Open" per baris riwayat: [outbox id => path]. */
    private function linksFor($rows): array
    {
        $ticketIds = DB::table('ticket_message')
            ->whereIn('id', $rows->where('event_type', WhatsappOutbox::EVENT_EMAIL_REPLY)->pluck('source_id'))
            ->pluck('ticket_id', 'id');

        $links = [];
        foreach ($rows as $row) {
            if ($row->event_type === WhatsappOutbox::EVENT_ADMIN_ALERT) {
                continue;
            }
            if ($row->event_type === WhatsappOutbox::EVENT_VALIDATION) {
                $links[$row->id] = '/staging-tickets?open=' . $row->source_id;
            } elseif (isset($ticketIds[$row->source_id])) {
                $links[$row->id] = '/ticket/' . $ticketIds[$row->source_id];
            }
        }

        return $links;
    }

    public function update(Request $request, HelpdeskWhatsappService $service): RedirectResponse
    {
        // Browser mengirim CRLF; samakan SEBELUM menghitung batas 2000 karakter.
        foreach (['template', 'reply_template', 'caption_template'] as $field) {
            if (is_string($request->input($field))) {
                $request->merge([$field => str_replace("\r\n", "\n", $request->input($field))]);
            }
        }

        $data = $request->validate([
            'fonnte_token'            => ['nullable', 'string', 'max:200', 'regex:/^\s*[\x21-\x7E]+\s*$/'],
            'remove_token'            => 'nullable|boolean',
            'routes'                  => 'nullable|array|max:' . self::MAX_GROUPS,
            'routes.*.group_id'       => ['nullable', 'distinct', 'string', 'max:100', 'regex:/^[0-9\-]+@g\.us$/'],
            'routes.*.group_name'     => 'nullable|string|max:150',
            'routes.*.mode'           => 'required|in:' . FonnteSettings::MODE_ONLY . ',' . FonnteSettings::MODE_EXCEPT,
            'routes.*.customer_ids'   => 'nullable|array',
            'routes.*.customer_ids.*' => 'integer|exists:customer,customer_id',
            'routes.*.attach_image'   => 'nullable|boolean',
            'routes.*.send_validation' => 'nullable|boolean',
            'routes.*.send_reply'     => 'nullable|boolean',
            'routes.*.kinds_set'      => 'nullable|boolean',
            'routes.*.message_template' => 'nullable|in:' . FonnteSettings::TEMPLATE_STANDARD . ',' . FonnteSettings::TEMPLATE_CAPTION_SINERGI,
            'admin_group_id'          => ['nullable', 'string', 'max:100', 'regex:/^[0-9\-]+@g\.us$/'],
            'admin_group_name'        => 'nullable|string|max:150',
            'template'                => 'required|string|max:2000',
            'reply_template'          => 'required|string|max:2000',
            // Halaman lama (sebelum ada Caption Sinergi) tidak mengirimnya: yang tersimpan tetap.
            'caption_template'        => 'sometimes|required|string|max:2000',
        ], [
            'fonnte_token.regex'       => 'The token contains characters that a Fonnte token cannot have. Copy it again.',
            'routes.max'               => 'Up to ' . self::MAX_GROUPS . ' groups can be set up.',
            'admin_group_id.regex'     => 'The admin group ID must look like 120363000000000000@g.us.',
            'routes.*.group_id.regex'  => 'The group ID must look like 120363000000000000@g.us.',
            'routes.*.group_id.distinct' => 'The same group is listed twice. Put all its customers in one group card.',
        ]);

        $before = FonnteSettings::all();

        // {link} dan {ticket_number} opsional: pesan boleh tanpa link.
        $templates = [
            'template'         => $data['template'],
            'reply_template'   => $data['reply_template'],
            'caption_template' => $data['caption_template'] ?? $before['caption_template'],
        ];

        $token = $before['token'];
        if ($request->boolean('remove_token')) {
            $token = null;
        } elseif (!empty($data['fonnte_token'])) {
            $token = FonnteSettings::encryptToken(trim($data['fonnte_token']));
        }

        $routes = array_values(array_map(fn (array $route) => [
            'group_id'     => $route['group_id'] ?? '',
            'group_name'   => $route['group_name'] ?? '',
            'mode'         => $route['mode'],
            'customer_ids' => array_values(array_map('intval', $route['customer_ids'] ?? [])),
            'attach_image' => !empty($route['attach_image']),
            // Tanpa penanda kinds_set (halaman lama yang belum dimuat ulang): keduanya tetap menerima.
            'send_validation' => empty($route['kinds_set']) || !empty($route['send_validation']),
            'send_reply'   => empty($route['kinds_set']) || !empty($route['send_reply']),
            'message_template' => ($route['message_template'] ?? '') === FonnteSettings::TEMPLATE_CAPTION_SINERGI
                ? FonnteSettings::TEMPLATE_CAPTION_SINERGI
                : FonnteSettings::TEMPLATE_STANDARD,
        ], $data['routes'] ?? []));

        $settings = array_merge($before, [
            'enabled' => $request->boolean('enabled'),
            'token'   => $token,
            'routes'  => $routes,
            'admin_group_id'   => (string) ($data['admin_group_id'] ?? ''),
            'admin_group_name' => empty($data['admin_group_id']) ? '' : (string) ($data['admin_group_name'] ?? ''),
        ], $templates);

        if ($settings['enabled']) {
            $missing = [];
            if (FonnteSettings::token($settings) === null) {
                $missing['fonnte_token'] = 'A Fonnte token is required to turn the integration on.';
            }
            if (!$routes) {
                $missing['routes'] = 'Add at least one WhatsApp group before turning the integration on.';
            }
            foreach ($routes as $i => $route) {
                if (!FonnteSettings::routeIsComplete($route)) {
                    $name = $route['group_name'] ?: 'Group ' . ($i + 1);
                    $noKind = !$route['send_validation'] && !$route['send_reply'];
                    $missing["routes.{$i}"] = $route['group_id'] === ''
                        ? "{$name}: choose the WhatsApp group before turning the integration on."
                        : ($noKind
                            ? "{$name}: tick at least one kind of message (New requests or Customer replies)."
                            : "{$name}: choose at least one customer, or use All customers except.");
                }
            }
            if ($missing) {
                throw ValidationException::withMessages($missing);
            }
        }

        // Antrekan dulu kejadian yang sudah ada di bawah pengaturan lama, baru
        // geser batas: yang lama tidak hilang, yang sebelum aktif tidak terkirim.
        // Batas diambil SEBELUM memindai agar kejadian di sela keduanya tidak hilang.
        $baseline = [
            'baseline_staging_id' => (int) DB::table('staging_tickets')->max('id'),
            'baseline_message_id' => (int) DB::table('ticket_message')->max('id'),
        ];
        try {
            // Saat mematikan, tidak ada yang perlu diantrekan; mematikan harus selalu bisa.
            if ($before['enabled'] && $settings['enabled']) {
                // Menyala tetapi tidak bisa mengirim (mis. token tidak terbaca): belum ada
                // yang dipindai, jadi batas lama dipertahankan sampai token ditempel ulang.
                if (!FonnteSettings::isReady($before)) {
                    $baseline = [];
                }
                $service->collect();
            }
            $settings = array_merge($settings, $baseline);
        } catch (\Throwable $e) {
            // Batas lama dipertahankan supaya tidak ada kejadian yang terlewat.
            Log::warning('WhatsappSettingsController: could not queue events before saving', ['error' => $e->getMessage()]);
        }

        if (!$before['enabled'] && $settings['enabled']) {
            WhatsappOutbox::where('status', WhatsappOutbox::PENDING)
                ->update(['status' => WhatsappOutbox::SKIPPED, 'last_error' => 'Queued before the integration was turned off.']);
        }

        FonnteSettings::save($settings);

        $this->audit('updated', 'updated WhatsApp (Fonnte) settings', $this->forAudit($before), $this->forAudit($settings) + [
            'token_changed' => $before['token'] !== $settings['token'],
        ]);

        return redirect()->route('admin.whatsapp-settings')->with('success', $settings['enabled']
            ? 'WhatsApp settings saved. New events are sent to the groups within about a minute.'
            : 'WhatsApp settings saved. The integration is off, so nothing is sent.');
    }

    public function device(): JsonResponse
    {
        return $this->withToken(function (string $token) {
            $res = $this->fonnte->device($token);

            return response()->json([
                'success' => $res['ok'],
                'message' => $res['error'],
                'data'    => array_intersect_key($res['data'], array_flip(['device', 'device_status', 'name', 'package', 'quota', 'expired'])),
            ]);
        });
    }

    public function groups(Request $request): JsonResponse
    {
        return $this->withToken(function (string $token) use ($request) {
            if ($request->boolean('sync')) {
                $sync = $this->fonnte->syncGroups($token);
                if (!$sync['ok']) {
                    return response()->json(['success' => false, 'message' => $sync['error']]);
                }
            }

            $res = $this->fonnte->groups($token);
            $groups = collect($res['data']['data'] ?? [])
                ->map(fn ($g) => ['id' => (string) ($g['id'] ?? ''), 'name' => (string) ($g['name'] ?? '')])
                ->filter(fn ($g) => $g['id'] !== '')
                ->values();

            return response()->json(['success' => $res['ok'], 'message' => $res['error'], 'data' => $groups]);
        });
    }

    /** Mengirim kedua pesan tersimpan (dengan link contoh) ke salah satu grup tersimpan. */
    public function test(Request $request): RedirectResponse
    {
        $settings = FonnteSettings::all();
        $token = FonnteSettings::token($settings);
        if ($request->boolean('admin')) {
            return $this->testAdminGroup($settings, $token);
        }
        $route = collect($settings['routes'])->firstWhere('group_id', (string) $request->input('group_id'));

        if ($token === null || !$route || $route['group_id'] === '') {
            return redirect()->route('admin.whatsapp-settings')->with('error', 'Save a token and the group first.');
        }

        $wantsImage = !empty($route['attach_image']);
        $canImage = $wantsImage && $this->renderer->isAvailable();
        $base = rtrim((string) config('app.url'), '/');

        $res = ['ok' => true, 'error' => null];
        $sentCount = 0;
        // Caption Sinergi adalah satu pesan untuk kedua jenis: satu pesan uji cukup.
        $caption = FonnteSettings::routeUsesCaption($route);
        foreach ([
            [WhatsappOutbox::EVENT_VALIDATION, 'template', "{$base}/staging-tickets"],
            [WhatsappOutbox::EVENT_EMAIL_REPLY, 'reply_template', "{$base}/ticket"],
        ] as [$event, $field, $link]) {
            // Hanya jenis pesan yang memang diterima grup ini.
            if (!FonnteSettings::routeSends($route, $event)) {
                continue;
            }
            $sentCount++;
            $sample = $this->cards->sample($event);
            $details = \App\Support\MessageDetails::sample();
            if ($caption) {
                $details['{subject}'] = $sample['subject'];
            }
            $message = "[TEST]\n" . FonnteSettings::render($caption ? $settings['caption_template'] : $settings[$field], $link, '35640', $details, true);
            $png = $canImage ? $this->renderer->render($sample) : null;
            $res = $this->fonnte->send($token, $route['group_id'], $message, $png);
            if (!$res['ok'] || $caption) {
                break;
            }
        }

        $this->audit('created', 'sent WhatsApp test messages', [], ['group_id' => $route['group_id'], 'group_name' => $route['group_name'], 'image' => $canImage, 'ok' => $res['ok']]);

        $name = $route['group_name'] ?: $route['group_id'];
        $what = ($sentCount === 1 ? 'One test message' : 'Two test messages') . ($canImage ? ' with sample images' : '');
        $note = $wantsImage && !$canImage ? ' This server cannot create images, so none was attached.' : '';

        return redirect()->route('admin.whatsapp-settings')->with(
            $res['ok'] ? 'success' : 'error',
            $res['ok'] ? "{$what} to {$name} accepted by Fonnte. Check the WhatsApp group.{$note}" : "Test to {$name} failed: {$res['error']}"
        );
    }

    private function testAdminGroup(array $settings, ?string $token): RedirectResponse
    {
        $back = redirect()->route('admin.whatsapp-settings');
        if ($token === null || $settings['admin_group_id'] === '') {
            return $back->with('error', 'Save a token and the admin group first.');
        }

        $res = $this->fonnte->send($token, $settings['admin_group_id'],
            "[TEST]\n*EcoSystem: peringatan WhatsApp*\nGrup ini menerima peringatan gangguan pengiriman dan pengingat masa aktif Fonnte.");

        $this->audit('created', 'sent a WhatsApp test message to the admin group', [], ['group_id' => $settings['admin_group_id'], 'ok' => $res['ok']]);

        $name = $settings['admin_group_name'] ?: $settings['admin_group_id'];

        return $back->with(
            $res['ok'] ? 'success' : 'error',
            $res['ok'] ? "Test message to {$name} accepted by Fonnte. Check the WhatsApp group." : "Test to {$name} failed: {$res['error']}"
        );
    }

    public function retry(int $id): RedirectResponse
    {
        return $this->requeue($id);
    }

    public function retryAll(): RedirectResponse
    {
        return $this->requeue(null);
    }

    /** Kembalikan pesan gagal ke antrean: satu ($id) atau semuanya (null). */
    private function requeue(?int $id): RedirectResponse
    {
        $back = redirect()->route('admin.whatsapp-settings');

        if (!FonnteSettings::isReady()) {
            return $back->with('error', 'Turn the integration on before retrying; nothing is sent while it is off.');
        }

        $query = $id === null
            ? $this->retryableFailed()
            : WhatsappOutbox::whereKey($id)->where('status', WhatsappOutbox::FAILED);
        $updated = $query
            ->update(['status' => WhatsappOutbox::PENDING, 'attempts' => 0, 'next_attempt_at' => null, 'last_error' => null]);

        if (!$updated) {
            return $back->with('error', 'Only a failed message can be retried.');
        }

        $this->audit('updated', 'queued failed WhatsApp messages again', [], ['messages' => $updated, 'outbox_id' => $id]);

        return $back->with('success', $updated === 1
            ? 'The message will be sent again within about a minute.'
            : "{$updated} messages will be sent again, about 20 per minute.");
    }

    /**
     * Yang boleh dikirim ulang sekaligus. Baris "Interrupted" harus dicek satu per
     * satu, dan peringatan admin yang lama sudah basi.
     */
    private function retryableFailed()
    {
        return WhatsappOutbox::where('status', WhatsappOutbox::FAILED)
            ->where('event_type', '!=', WhatsappOutbox::EVENT_ADMIN_ALERT)
            ->where(fn ($q) => $q->whereNull('last_error')->orWhere('last_error', '!=', HelpdeskWhatsappService::INTERRUPTED));
    }

    private function withToken(callable $callback): JsonResponse
    {
        $token = FonnteSettings::token();

        return $token === null
            ? response()->json(['success' => false, 'message' => 'Save a Fonnte token first.'])
            : $callback($token);
    }

    /** Token tidak pernah masuk audit log. */
    private function forAudit(array $settings): array
    {
        $ids = collect($settings['routes'])->pluck('customer_ids')->flatten()->unique()->all();
        $codes = Customer::whereIn('customer_id', $ids)->pluck('customer_code', 'customer_id');

        // Satu baris terbaca per grup, bukan array bersarang berisi id.
        $groups = collect($settings['routes'])->map(function (array $route) use ($codes) {
            $rule = $route['mode'] === FonnteSettings::MODE_EXCEPT ? 'all except' : 'only';
            $list = collect($route['customer_ids'])->map(fn ($id) => $codes[$id] ?? "#{$id}")->implode(', ');

            return ($route['group_name'] ?: 'Unnamed') . " ({$route['group_id']}): {$rule} " . ($list ?: 'none')
                . (empty($route['attach_image']) ? '' : ', with image')
                . (($route['send_validation'] ?? true) ? '' : ', no new requests')
                . (($route['send_reply'] ?? true) ? '' : ', no customer replies')
                . (FonnteSettings::routeUsesCaption($route) ? ', Caption Sinergi' : '');
        })->implode(' | ');

        return [
            'enabled' => $settings['enabled'], 'groups' => $groups,
            'admin_group' => $settings['admin_group_id'] === '' ? 'none' : trim("{$settings['admin_group_name']} ({$settings['admin_group_id']})"),
            'template' => $settings['template'], 'reply_template' => $settings['reply_template'],
            'caption_template' => $settings['caption_template'],
        ];
    }

    private function audit(string $event, string $description, array $old, array $new): void
    {
        AuditLog::recordAction(
            module: 'WhatsApp Settings',
            auditableType: 'AppConfig',
            auditableId: AppConfig::where('key', FonnteSettings::KEY)->value('id') ?? 0,
            event: $event,
            recordLabel: 'Fonnte integration',
            description: $description,
            old: $old,
            new: $new,
        );
    }
}
