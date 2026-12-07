<?php

namespace App\Http\Controllers;

use App\Exceptions\AccommodationException;
use App\Http\Controllers\Concerns\ChecksMenuAccess;
use App\Models\AccommodationAttachment;
use App\Models\AccommodationItem;
use App\Models\AccommodationMessage;
use App\Models\AccommodationRequest;
use App\Models\DeliveryProject;
use App\Models\Employee;
use App\Models\Notification;
use App\Models\Ticket;
use App\Services\AccommodationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Menu Accommodation (menu level atas).
 *
 * Halaman: accommodation. Membuat, mengubah, mengajukan, dan menghapus draft:
 * accommodation.create. Approve, reject, dan kirim ulang: accommodation.approve. Semuanya diatur di
 * Control Center > Menu Access. Hanya GET dan POST (aturan WAF). Aturan bisnis ada di
 * AccommodationService.
 */
class AccommodationController extends Controller
{
    use ChecksMenuAccess;

    public function __construct(private AccommodationService $accommodations) {}

    /** Halaman. */
    public function page()
    {
        return view('accommodation.index', [
            'canCreate'  => $this->menuAllowed('accommodation.create'),
            'canApprove' => $this->canApprove(),
        ]);
    }

    /**
     * Halaman satu permintaan (detail di kiri, percakapan di kanan). Aturan siapa boleh membuka
     * sama dengan show(): draft orang lain tidak ada, selain pemilik hanya approver yang boleh.
     */
    public function detail(int $id)
    {
        $found = $this->visible($id);
        if ($found instanceof JsonResponse) {
            abort($found->getStatusCode(), $found->getData()->message ?? 'Not found.');
        }

        return view('accommodation.show', ['id' => $found->id]);
    }

    /**
     * Daftar. Approver melihat semua permintaan yang sudah diajukan; yang lain hanya permintaan
     * miliknya. Draft hanya terlihat oleh pembuatnya.
     */
    public function index(): JsonResponse
    {
        $actorId = $this->actorId();
        if (!$actorId) {
            return $this->forbidden();
        }

        $canApprove = $this->canApprove();

        $rows = $this->baseQuery()
            ->where(function ($q) use ($actorId, $canApprove) {
                if ($canApprove) {
                    $q->where('status', '!=', 'draft')->orWhere('requester_id', $actorId);
                } else {
                    $q->where('requester_id', $actorId);
                }
            })
            ->orderByDesc('id')
            ->get();

        return response()->json([
            'success' => true,
            'data'    => $rows->map(fn ($r) => $this->format($r, $actorId, $canApprove))->values(),
            'meta'    => ['can_approve' => $canApprove, 'can_create' => $this->menuAllowed('accommodation.create')],
        ]);
    }

    public function show(int $id): JsonResponse
    {
        $found = $this->visible($id);
        if ($found instanceof JsonResponse) {
            return $found;
        }

        return response()->json(['success' => true, 'data' => $this->format($found, $this->actorId(), $this->canApprove())]);
    }

    /** Percakapan permintaan: tulisan orang dan catatan sistem, dari yang terlama. */
    public function messages(int $id): JsonResponse
    {
        $found = $this->visible($id);
        if ($found instanceof JsonResponse) {
            return $found;
        }

        return response()->json(['success' => true, 'data' => $this->messagesOf($found)]);
    }

    public function postMessage(Request $http, int $id): JsonResponse
    {
        $found = $this->visible($id);
        if ($found instanceof JsonResponse) {
            return $found;
        }

        $data = $http->validate(['body' => 'required|string|max:' . AccommodationService::MAX_MESSAGE]);

        try {
            $this->accommodations->postMessage($found, $this->actorId(), $data['body']);
        } catch (AccommodationException $e) {
            return $this->unprocessable($e);
        }

        $this->notifyMessage($found);

        return response()->json(['success' => true, 'message' => 'Message sent.', 'data' => $this->messagesOf($found)]);
    }

    /** Pilihan untuk form: karyawan aktif dan project yang belum ditutup. */
    public function options(): JsonResponse
    {
        if ($denied = $this->creatorDenied()) {
            return $denied;
        }

        $employees = Employee::with('basicData')
            ->where('is_active', true)
            ->get()
            ->map(fn (Employee $e) => ['id' => $e->employee_id, 'name' => $e->basicData?->full_name ?? "EMP#{$e->employee_id}"])
            ->sortBy('name', SORT_NATURAL | SORT_FLAG_CASE)
            ->values();

        $projects = DeliveryProject::query()
            ->where(fn ($q) => $q->where('is_closed', false)->orWhereNull('is_closed'))
            ->where(fn ($q) => $q->where('category', '!=', 'Closed')->orWhereNull('category'))
            ->orderBy('name')
            ->get(['id', 'name'])
            ->map(fn ($p) => ['id' => $p->id, 'name' => $p->name])
            ->values();

        return response()->json([
            'success' => true,
            'data'    => [
                'employees' => $employees,
                'projects'  => $projects,
                'me'        => $this->nameOf(Employee::with('basicData')->find($this->actorId()), (int) $this->actorId()),
                'types'     => AccommodationItem::TYPES,
                'limits'    => [
                    'max_items'     => AccommodationService::MAX_ITEMS,
                    'max_bcc'       => AccommodationService::MAX_BCC,
                    'max_files'     => AccommodationService::MAX_FILES,
                    'max_file_mb'   => AccommodationService::MAX_FILE_KB / 1024,
                    'max_total_mb'  => AccommodationService::MAX_TOTAL_BYTES / 1048576,
                    'max_cc'        => AccommodationService::MAX_CC,
                    'extensions'    => AccommodationService::ALLOWED_EXTENSIONS,
                ],
            ],
        ]);
    }

    /**
     * Cari ticket untuk request bertipe support. Hanya berdasarkan nomor ticket (minimal 3
     * karakter) supaya isi ticket tidak bisa dijelajahi, dan ticket yang sudah closed atau
     * cancelled tidak ditawarkan.
     */
    public function tickets(Request $request): JsonResponse
    {
        if ($denied = $this->creatorDenied()) {
            return $denied;
        }

        $q = trim((string) $request->query('q', ''));
        if (mb_strlen($q) < 3) {
            return response()->json(['success' => true, 'data' => []]);
        }

        $rows = Ticket::query()
            ->whereNotIn('status', AccommodationService::CLOSED_TICKET_STATUSES)
            ->where('ticket_number', 'like', '%' . str_replace(['%', '_'], ['\\%', '\\_'], $q) . '%')
            ->orderByDesc('ticket_id')
            ->limit(20)
            ->get(['ticket_id', 'ticket_number', 'description'])
            ->map(fn ($t) => [
                'id'          => $t->ticket_id,
                'number'      => $t->ticket_number,
                'description' => Str::limit((string) $t->description, 80),
            ])
            ->values();

        return response()->json(['success' => true, 'data' => $rows]);
    }

    /** Simpan sebagai draft, atau langsung ajukan bila submit = 1. */
    public function store(Request $request): JsonResponse
    {
        if ($denied = $this->creatorDenied()) {
            return $denied;
        }

        $data   = $this->validateBody($request);
        $submit = (bool) ($data['submit'] ?? false);

        try {
            $created = $this->accommodations->create($this->actorId(), $data, $request->file('files', []), $submit);
        } catch (AccommodationException $e) {
            return $this->unprocessable($e);
        }

        if ($submit) {
            $this->notifyApprovers($created);
        }

        return response()->json([
            'success' => true,
            'message' => $submit ? 'Request submitted. Waiting for approval.' : 'Draft saved.',
            'data'    => $this->fresh($created->id),
        ], 201);
    }

    /** Ubah draft sendiri. */
    public function update(Request $request, int $id): JsonResponse
    {
        if ($denied = $this->creatorDenied()) {
            return $denied;
        }

        $accommodation = AccommodationRequest::find($id);
        if (!$accommodation) {
            return $this->notFound();
        }

        $data = $this->validateBody($request);
        $remove = collect($request->input('remove_attachment_ids', []))->map(fn ($v) => (int) $v)->all();

        try {
            $updated = $this->accommodations->update($accommodation, $this->actorId(), $data, $request->file('files', []), $remove);
        } catch (AccommodationException $e) {
            return $this->unprocessable($e);
        }

        // "Submit" dari form edit menyimpan perubahan lalu mengajukannya.
        if (!empty($data['submit'])) {
            try {
                $updated = $this->accommodations->submit($updated, $this->actorId());
            } catch (AccommodationException $e) {
                return response()->json([
                    'success' => false,
                    'message' => 'Your changes were saved as a draft, but it could not be submitted: ' . $e->getMessage(),
                    'data'    => $this->fresh($updated->id),
                ], 422);
            }
            $this->notifyApprovers($updated);

            return response()->json(['success' => true, 'message' => 'Request submitted. Waiting for approval.', 'data' => $this->fresh($updated->id)]);
        }

        return response()->json(['success' => true, 'message' => 'Draft saved.', 'data' => $this->fresh($updated->id)]);
    }

    /** Ajukan draft sendiri ke approver. */
    public function submit(int $id): JsonResponse
    {
        if ($denied = $this->creatorDenied()) {
            return $denied;
        }

        $accommodation = AccommodationRequest::find($id);
        if (!$accommodation) {
            return $this->notFound();
        }

        try {
            $updated = $this->accommodations->submit($accommodation, $this->actorId());
        } catch (AccommodationException $e) {
            return $this->unprocessable($e);
        }

        $this->notifyApprovers($updated);

        return response()->json(['success' => true, 'message' => 'Request submitted. Waiting for approval.', 'data' => $this->fresh($updated->id)]);
    }

    /** Hapus draft sendiri. */
    public function destroy(int $id): JsonResponse
    {
        $actorId = $this->actorId();
        if (!$actorId) {
            return $this->forbidden();
        }

        $accommodation = AccommodationRequest::find($id);
        if (!$accommodation) {
            return $this->notFound();
        }

        try {
            $this->accommodations->delete($accommodation, $actorId);
        } catch (AccommodationException $e) {
            return $this->unprocessable($e);
        }

        return response()->json(['success' => true, 'message' => 'Draft deleted.']);
    }

    public function approve(int $id): JsonResponse
    {
        if (!$this->canApprove()) {
            return $this->forbidden('Unauthorized: you are not allowed to approve requests.');
        }

        $request = AccommodationRequest::find($id);
        if (!$request) {
            return $this->notFound();
        }

        try {
            $updated = $this->accommodations->approve($request, $this->actorId());
        } catch (AccommodationException $e) {
            return $this->unprocessable($e);
        }

        $this->notifyRequester($updated);

        $sent = $updated->email_status === 'sent';

        return response()->json([
            'success' => true,
            'message' => $sent
                ? 'Request approved and the email was sent.'
                : 'Request approved, but the email could not be sent. You can resend it.',
            'data'    => $this->fresh($updated->id),
        ]);
    }

    public function reject(Request $request, int $id): JsonResponse
    {
        if (!$this->canApprove()) {
            return $this->forbidden('Unauthorized: you are not allowed to reject requests.');
        }

        $accommodation = AccommodationRequest::find($id);
        if (!$accommodation) {
            return $this->notFound();
        }

        $data = $request->validate(['rejection_reason' => 'required|string|max:1000']);

        try {
            $updated = $this->accommodations->reject($accommodation, $this->actorId(), $data['rejection_reason']);
        } catch (AccommodationException $e) {
            return $this->unprocessable($e);
        }

        $this->notifyRequester($updated);

        return response()->json(['success' => true, 'message' => 'Request rejected.', 'data' => $this->fresh($updated->id)]);
    }

    /** Kirim ulang email yang gagal, dengan alamat yang boleh dikoreksi. Pemohon atau approver. */
    public function resend(Request $http, int $id): JsonResponse
    {
        $actorId = $this->actorId();
        if (!$actorId) {
            return $this->forbidden();
        }

        $accommodation = AccommodationRequest::find($id);
        if (!$accommodation) {
            return $this->notFound();
        }

        $canApprove = $this->canApprove();
        if ((int) $accommodation->requester_id !== $actorId && !$canApprove) {
            return $this->forbidden('You are not authorised to resend this request.');
        }

        $data = $http->validate([
            'to_email'    => 'nullable|email|max:255',
            'cc_emails'   => 'nullable|array|max:' . AccommodationService::MAX_CC,
            'cc_emails.*' => 'nullable|string|max:255',
            'bcc_emails'   => 'nullable|array|max:' . AccommodationService::MAX_BCC,
            'bcc_emails.*' => 'nullable|string|max:255',
        ]);

        try {
            $updated = $this->accommodations->resend(
                $accommodation,
                $data['to_email'] ?? null,
                array_key_exists('cc_emails', $data) ? ($data['cc_emails'] ?? []) : null,
                array_key_exists('bcc_emails', $data) ? ($data['bcc_emails'] ?? []) : null
            );
        } catch (AccommodationException $e) {
            return $this->unprocessable($e);
        }

        $sent = $updated->email_status === 'sent';

        return response()->json([
            'success' => $sent,
            'message' => $sent ? 'The email was sent.' : 'The email could not be sent. Check the reason and try again.',
            'data'    => $this->fresh($updated->id),
        ], $sent ? 200 : 502);
    }

    /** Unduh lampiran. Hanya pemohon dan approver (draft orang lain tidak terlihat). */
    public function attachment(int $id, int $attachmentId): StreamedResponse|JsonResponse
    {
        $actorId = $this->actorId();
        if (!$actorId) {
            return $this->forbidden();
        }

        $accommodation = AccommodationRequest::find($id);
        $file = $accommodation
            ? AccommodationAttachment::where('accommodation_request_id', $id)->find($attachmentId)
            : null;
        if (!$file) {
            return $this->notFound();
        }

        $mine = (int) $accommodation->requester_id === $actorId;
        if ($accommodation->status === 'draft' && !$mine) {
            return $this->notFound();
        }
        if (!$mine && !$this->canApprove()) {
            return $this->forbidden('You are not authorised to view this attachment.');
        }
        if (!Storage::disk('local')->exists($file->path)) {
            return response()->json(['success' => false, 'message' => 'The file is missing on the server.'], 404);
        }

        return Storage::disk('local')->download($file->path, $file->original_name);
    }

    // ── Input ─────────────────────────────────────────────────────────────────

    /** @return array<string, mixed> */
    private function validateBody(Request $request): array
    {
        return $request->validate([
            'type'                => 'required|in:support,project',
            'ticket_id'           => 'required_if:type,support|nullable|integer',
            'delivery_project_id' => 'required_if:type,project|nullable|integer',
            'description'         => 'required|string|max:200',
            'notes'               => 'nullable|string|max:2000',
            'items'                      => 'required|array|min:1|max:' . AccommodationService::MAX_ITEMS,
            'items.*.employee_id'        => 'required|integer',
            'items.*.accommodation_type' => 'required|in:plane,train,hotel',
            'items.*.start_date'         => 'required|date_format:Y-m-d',
            'items.*.finish_date'        => 'required|date_format:Y-m-d',
            'items.*.leave_from'         => 'nullable|string|max:200',
            'items.*.destination'        => 'required|string|max:200',
            'items.*.notes'              => 'nullable|string|max:500',
            'bcc_emails'          => 'nullable|array|max:' . AccommodationService::MAX_BCC,
            'bcc_emails.*'        => 'nullable|string|max:255',
            'to_email'            => 'required|email|max:255',
            'cc_emails'           => 'nullable|array|max:' . AccommodationService::MAX_CC,
            'cc_emails.*'         => 'nullable|string|max:255',
            'files'               => 'nullable|array|max:' . AccommodationService::MAX_FILES,
            'files.*'             => 'file',
            'remove_attachment_ids'   => 'nullable|array',
            'remove_attachment_ids.*' => 'integer',
            'submit'              => 'nullable|boolean',
        ]);
    }

    // ── Izin ──────────────────────────────────────────────────────────────────

    /**
     * Permintaan yang boleh dibuka orang ini, atau jawaban penolakannya. Draft orang lain tidak
     * terlihat sama sekali, bahkan oleh approver; selain pemilik, hanya approver yang boleh membuka.
     */
    private function visible(int $id): AccommodationRequest|JsonResponse
    {
        $actorId = $this->actorId();
        if (!$actorId) {
            return $this->forbidden();
        }

        $request = $this->baseQuery()->find($id);
        if (!$request) {
            return $this->notFound();
        }

        $mine = (int) $request->requester_id === $actorId;
        if ($request->status === 'draft' && !$mine) {
            return $this->notFound();
        }
        if (!$mine && !$this->canApprove()) {
            return $this->forbidden('You are not authorised to view this request.');
        }

        return $request;
    }

    /** @return array<int, array<string, mixed>> */
    private function messagesOf(AccommodationRequest $request): array
    {
        $actorId = $this->actorId();

        return $request->messages()->with('sender.basicData')->orderBy('id')->get()
            ->map(fn (AccommodationMessage $m) => [
                'id'          => $m->id,
                'kind'        => $m->kind,
                'body'        => $m->body,
                'sender_id'   => $m->sender_id,
                'sender_name' => $m->sender_id ? $this->nameOf($m->sender, (int) $m->sender_id) : null,
                'is_mine'     => $m->kind === 'message' && (int) $m->sender_id === $actorId,
                'created_at'  => $m->created_at?->format('d M Y, H:i'),
                // Split out so the chat can group by day and show only the time in a bubble.
                'date'        => $m->created_at?->format('Y-m-d'),
                'time'        => $m->created_at?->format('H:i'),
            ])->values()->all();
    }

    private function canApprove(): bool
    {
        return $this->menuAllowed(AccommodationService::APPROVE_SLUG);
    }

    private function creatorDenied(): ?JsonResponse
    {
        if (!$this->actorId()) {
            return $this->forbidden();
        }
        if (!$this->menuAllowed('accommodation.create')) {
            return $this->forbidden('You do not have permission to create accommodation requests.');
        }

        return null;
    }

    private function actorId(): int
    {
        return (int) (session('user')['id'] ?? 0);
    }

    private function forbidden(string $message = 'Unauthorized.'): JsonResponse
    {
        return response()->json(['success' => false, 'message' => $message], 403);
    }

    private function notFound(): JsonResponse
    {
        return response()->json(['success' => false, 'message' => 'Request not found.'], 404);
    }

    private function unprocessable(AccommodationException $e): JsonResponse
    {
        return response()->json(['success' => false, 'message' => $e->getMessage()], 422);
    }

    // ── Format ────────────────────────────────────────────────────────────────

    private function baseQuery()
    {
        return AccommodationRequest::with([
            'requester.basicData', 'items.employee.basicData', 'decider.basicData', 'ticket', 'project', 'attachments',
        ]);
    }

    /** @return array<string, mixed> */
    private function fresh(int $id): array
    {
        return $this->format($this->baseQuery()->find($id), $this->actorId(), $this->canApprove());
    }

    private function nameOf(?Employee $employee, int $fallbackId): string
    {
        return $employee?->basicData?->full_name ?? "EMP#{$fallbackId}";
    }

    /** @return array<string, mixed> */
    private function format(AccommodationRequest $r, int $actorId, bool $canApprove): array
    {
        $stamp   = fn ($at) => $at?->format('d M Y, H:i');
        $mine    = (int) $r->requester_id === $actorId;
        $creator = $mine && $this->menuAllowed('accommodation.create');
        $decider = $r->decider ? $this->nameOf($r->decider, (int) $r->decided_by) : null;

        return [
            'id'               => $r->id,
            'request_number'   => $r->request_number,
            'type'             => $r->type,
            'request_for'      => $r->requestFor(),
            'ticket_id'        => $r->ticket_id,
            'ticket_description' => $r->type === 'support' ? Str::limit((string) $r->ticket?->description, 120) : null,
            'project_id'       => $r->delivery_project_id,
            'description'      => $r->description,
            'requester_id'     => $r->requester_id,
            'requester_name'   => $this->nameOf($r->requester, (int) $r->requester_id),
            'is_mine'          => $mine,
            'items'            => $r->items->map(fn (AccommodationItem $i) => [
                'id'                 => $i->id,
                'employee_id'        => $i->employee_id,
                'employee_name'      => $this->nameOf($i->employee, (int) $i->employee_id),
                'accommodation_type' => $i->accommodation_type,
                'type_label'         => $i->typeLabel(),
                'start_date'         => $i->start_date?->format('Y-m-d'),
                'finish_date'        => $i->finish_date?->format('Y-m-d'),
                'leave_from'         => $i->leave_from,
                'destination'        => $i->destination,
                'nights'             => $i->accommodation_type === 'hotel' ? $i->nights() : null,
                'notes'              => $i->notes,
            ])->values(),
            // Nama karyawan tanpa pengulangan, untuk pencarian dan ringkasan.
            'employee_names'   => $r->items->map(fn (AccommodationItem $i) => $this->nameOf($i->employee, (int) $i->employee_id))->unique()->values(),
            'notes'            => $r->notes,
            'to_email'         => $r->to_email,
            'cc_emails'        => $r->cc_emails ?? [],
            'bcc_emails'       => $r->bcc_emails ?? [],
            'status'           => $r->status,
            'rejection_reason' => $r->rejection_reason,
            'decided_by_name'  => $decider,
            'approved_by_name' => $r->status === 'approved' ? $decider : null,
            'decided_at'       => $stamp($r->decided_at),
            'email_status'     => $r->email_status,
            'email_error'      => $r->email_error,
            'email_sent_at'    => $stamp($r->email_sent_at),
            'created_at'       => $stamp($r->created_at),
            'created_date'     => $r->created_at?->format('Y-m-d'),
            'attachments'      => $r->attachments->map(fn (AccommodationAttachment $a) => [
                'id'   => $a->id,
                'name' => $a->original_name,
                'size' => $a->size,
                'url'  => "/api/accommodation-requests/{$r->id}/attachments/{$a->id}",
            ])->values(),
            // Tombol yang boleh tampil. Server memeriksa ulang setiap aksi.
            'can_edit'         => $creator && $r->status === 'draft',
            'can_submit'       => $creator && $r->status === 'draft',
            'can_delete'       => $mine && $r->status === 'draft',
            'can_decide'       => $canApprove && !$mine && $r->status === 'submitted',
            'can_resend'       => ($mine || $canApprove) && $r->status === 'approved' && $r->email_status === 'failed',
        ];
    }

    // ── Notifikasi ────────────────────────────────────────────────────────────

    /** Ringkasan satu baris untuk notifikasi, misalnya "3 rows for 2 employees". */
    private function summaryOf(AccommodationRequest $r): string
    {
        $r->loadMissing('items');
        $rows      = $r->items->count();
        $employees = $r->items->pluck('employee_id')->unique()->count();

        return $rows . ' row' . ($rows === 1 ? '' : 's') . ' for ' . $employees . ' employee' . ($employees === 1 ? '' : 's');
    }

    /** Pesan baru: pemohon menulis ke semua approver, approver menulis ke pemohon. */
    private function notifyMessage(AccommodationRequest $r): void
    {
        try {
            $actorId = $this->actorId();
            $from    = $this->nameOf(Employee::with('basicData')->find($actorId), $actorId);
            $last    = $r->messages()->where('kind', 'message')->orderByDesc('id')->value('body');

            $recipients = (int) $r->requester_id === $actorId
                ? $this->accommodations->approvers()->pluck('employee_id')
                : collect([$r->requester_id]);

            foreach ($recipients->map(fn ($id) => (int) $id)->unique()->reject(fn ($id) => $id === $actorId) as $employeeId) {
                Notification::create([
                    'employee_id'      => $employeeId,
                    'type'             => 'accommodation_message',
                    'from_employee_id' => $actorId,
                    'from_name'        => $from,
                    'preview'          => "{$from} on accommodation #{$r->request_number}: " . Str::limit((string) $last, 120),
                    'link'             => '/accommodation/' . $r->id,
                    'is_read'          => false,
                ]);
            }
        } catch (\Throwable $e) {
            Log::error('Accommodation message notification failed: ' . $e->getMessage());
        }
    }

    /** Beri tahu approver ada permintaan menunggu. Gagal kirim tidak boleh membatalkan permintaan. */
    private function notifyApprovers(AccommodationRequest $r): void
    {
        try {
            $from = $this->nameOf(Employee::with('basicData')->find($r->requester_id), (int) $r->requester_id);
            $what = $this->summaryOf($r);

            foreach ($this->accommodations->approvers() as $approver) {
                if ((int) $approver->employee_id === (int) $r->requester_id) {
                    continue;
                }
                Notification::create([
                    'employee_id'      => $approver->employee_id,
                    'type'             => 'accommodation_submitted',
                    'from_employee_id' => $r->requester_id,
                    'from_name'        => $from,
                    'preview'          => "{$from} requested accommodation #{$r->request_number}: {$r->description} ({$what})",
                    'link'             => '/accommodation/' . $r->id,
                    'is_read'          => false,
                ]);
            }
        } catch (\Throwable $e) {
            Log::error('Accommodation notification to approvers failed: ' . $e->getMessage());
        }
    }

    /** Beri tahu pemohon hasil keputusan, termasuk status email bila disetujui. */
    private function notifyRequester(AccommodationRequest $r): void
    {
        try {
            $approved = $r->status === 'approved';
            $base     = "Your accommodation request #{$r->request_number} ({$r->description}) was "
                . ($approved ? 'approved.' : 'rejected.');

            if ($approved) {
                $base .= $r->email_status === 'sent' ? ' The email was sent.' : ' The email could not be sent yet.';
            } elseif ($r->rejection_reason) {
                $base .= ' Reason: ' . $r->rejection_reason;
            }

            Notification::create([
                'employee_id'      => $r->requester_id,
                'type'             => $approved ? 'accommodation_approved' : 'accommodation_rejected',
                'from_employee_id' => $this->actorId(),
                'from_name'        => $this->nameOf(Employee::with('basicData')->find($this->actorId()), $this->actorId()),
                'preview'          => $base,
                'link'             => '/accommodation/' . $r->id,
                'is_read'          => false,
            ]);
        } catch (\Throwable $e) {
            Log::error('Accommodation notification to requester failed: ' . $e->getMessage());
        }
    }
}
