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
use App\Services\AccommodationMailer;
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
 * accommodation.create. Melihat semua permintaan, membatalkan, dan kirim ulang: accommodation.approve
 * (namanya "Manage All Accommodation Requests"; keputusan Approve atau Reject diambil penerima email,
 * lihat AccommodationDecisionController). Semuanya diatur di Control Center > Menu Access. Hanya GET
 * dan POST (aturan WAF). Aturan bisnis ada di AccommodationService.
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
     * Daftar. Pemegang fungsi manage melihat semua permintaan yang sudah diajukan. Yang lain melihat
     * permintaan yang ia buat, yang memuat dirinya di salah satu baris, atau yang ditujukan ke emailnya.
     * Draft hanya terlihat oleh pembuatnya.
     */
    public function index(): JsonResponse
    {
        $actorId = $this->actorId();
        if (!$actorId) {
            return $this->forbidden();
        }

        $canApprove = $this->canApprove();

        $query = $this->baseQuery();
        $this->accommodations->limitToVisible($query, $actorId, $canApprove);
        $rows = $query->orderByDesc('id')->get();

        return response()->json([
            'success' => true,
            'data'    => $rows->map(fn ($r) => $this->format($r, $actorId, $canApprove))->values(),
            'meta'    => ['can_approve' => $canApprove, 'can_create' => $this->menuAllowed('accommodation.create')],
        ]);
    }

    /**
     * Permintaan bertipe support untuk satu ticket, dipakai tombol Accommodation di halaman ticket. Hanya yang boleh
     * dilihat pemanggil (aturan yang sama dengan daftar), jadi ticket tanpa permintaan yang boleh dilihatnya
     * mengembalikan daftar kosong.
     */
    public function byTicket(int $ticketId): JsonResponse
    {
        $actorId = $this->actorId();
        if (!$actorId) {
            return $this->forbidden();
        }

        // The same payload as the list and the request page (rows, recipients, who decided, email state), so the
        // window on the ticket page can show the details without opening each request.
        $canApprove = $this->canApprove();
        $query      = $this->baseQuery()->where('type', 'support')->where('ticket_id', $ticketId);
        $this->accommodations->limitToVisible($query, $actorId, $canApprove);

        $rows = $query->orderByDesc('id')->get()->map(fn (AccommodationRequest $r) => $this->format($r, $actorId, $canApprove))->values();

        // The shortcut to make a new one only shows when the form would accept this ticket for this person:
        // the same rules as the ticket picker (open, not hidden, theirs unless they manage all).
        $ticket    = Ticket::find($ticketId);
        $pickable  = $ticket && !in_array($ticket->status, AccommodationService::CLOSED_TICKET_STATUSES, true) && !$ticket->is_hidden
            && ($this->canApprove() || Ticket::assignedTicketIds($actorId)->map(fn ($id) => (int) $id)->contains($ticketId));
        $canCreate = $pickable && $this->menuAllowed('accommodation.create');

        return response()->json(['success' => true, 'data' => $rows, 'meta' => ['can_create' => $canCreate]]);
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

        // body_html comes from the editor; plain body stays for simple callers. The service cleans the HTML
        // and keeps the plain text of it, so the real limits are checked there.
        // type: email = Send via Email (to To, CC and BCC), note = internal note (stays in the app).
        // Without a type it is the plain in-app message of before.
        $data = $http->validate([
            'body'         => 'nullable|string|max:' . AccommodationService::MAX_MESSAGE,
            'body_html'    => 'nullable|string|max:' . (AccommodationService::MAX_MESSAGE_HTML * 2),
            'type'         => 'nullable|in:email,note',
            'reply_to_id'  => 'nullable|integer',
            'to_emails'    => 'nullable|array|max:' . AccommodationService::MAX_TO,
            'to_emails.*'  => 'nullable|string|max:255',
            'cc_emails'    => 'nullable|array|max:' . AccommodationService::MAX_CC,
            'cc_emails.*'  => 'nullable|string|max:255',
            'bcc_emails'   => 'nullable|array|max:' . AccommodationService::MAX_BCC,
            'bcc_emails.*' => 'nullable|string|max:255',
        ]);

        $actorId = $this->actorId();
        $type    = $data['type'] ?? null;
        try {
            if ($type === 'email') {
                $this->accommodations->postEmailMessage(
                    $found,
                    $actorId,
                    $this->nameOf(Employee::with('basicData')->find($actorId), $actorId),
                    (string) ($data['body'] ?? ''),
                    $data['body_html'] ?? null,
                    $data['to_emails'] ?? null,
                    $data['cc_emails'] ?? null,
                    $data['bcc_emails'] ?? null,
                    isset($data['reply_to_id']) ? (int) $data['reply_to_id'] : null
                );
            } else {
                $this->accommodations->postMessage(
                    $found,
                    $actorId,
                    (string) ($data['body'] ?? ''),
                    $data['body_html'] ?? null,
                    $type === 'note' ? 'note' : 'message',
                    isset($data['reply_to_id']) ? (int) $data['reply_to_id'] : null
                );
            }
        } catch (AccommodationException $e) {
            return $this->unprocessable($e);
        }

        $this->notifyMessage($found, $type === 'note');

        return response()->json([
            'success' => true,
            'message' => $type === 'email' ? 'Email sent.' : ($type === 'note' ? 'Note added.' : 'Message sent.'),
            'data'    => $this->messagesOf($found),
        ]);
    }

    /** Edit an internal note of your own (within 10 minutes). */
    public function editMessage(Request $http, int $id, int $messageId): JsonResponse
    {
        $found = $this->visible($id);
        if ($found instanceof JsonResponse) {
            return $found;
        }

        $data = $http->validate([
            'body'      => 'nullable|string|max:' . AccommodationService::MAX_MESSAGE,
            'body_html' => 'nullable|string|max:' . (AccommodationService::MAX_MESSAGE_HTML * 2),
        ]);

        try {
            $this->accommodations->editNote($found, $messageId, $this->actorId(), (string) ($data['body'] ?? ''), $data['body_html'] ?? null);
        } catch (AccommodationException $e) {
            return $this->unprocessable($e);
        }

        return response()->json(['success' => true, 'message' => 'Note updated.', 'data' => $this->messagesOf($found)]);
    }

    /** Delete an internal note: your own within 10 minutes, or any note for a manager. */
    public function deleteMessage(int $id, int $messageId): JsonResponse
    {
        $found = $this->visible($id);
        if ($found instanceof JsonResponse) {
            return $found;
        }

        try {
            $this->accommodations->deleteNote($found, $messageId, $this->actorId(), $this->canApprove());
        } catch (AccommodationException $e) {
            return $this->unprocessable($e);
        }

        return response()->json(['success' => true, 'message' => 'Note deleted.', 'data' => $this->messagesOf($found)]);
    }

    /** Pilihan untuk form: karyawan aktif dan project yang belum ditutup. */
    public function options(): JsonResponse
    {
        if ($denied = $this->creatorDenied()) {
            return $denied;
        }

        $active = Employee::with('basicData')->where('is_active', true)->get();
        // The work email of each employee: picking someone on a row copies it to CC.
        $emails = $this->accommodations->workEmailsFor($active->pluck('employee_id')->map(fn ($id) => (int) $id)->all());

        $employees = $active
            ->map(fn (Employee $e) => [
                'id'         => $e->employee_id,
                'name'       => $e->basicData?->full_name ?? "EMP#{$e->employee_id}",
                'work_email' => $emails[(int) $e->employee_id] ?? null,
            ])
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
                'me_id'     => $this->actorId(),
                'me'        => $this->nameOf(Employee::with('basicData')->find($this->actorId()), (int) $this->actorId()),
                'types'     => AccommodationItem::TYPES,
                'limits'    => [
                    'max_items'     => AccommodationService::MAX_ITEMS,
                    'max_bcc'       => AccommodationService::MAX_BCC,
                    'max_files'     => AccommodationService::MAX_FILES,
                    'max_file_mb'   => AccommodationService::MAX_FILE_KB / 1024,
                    'max_total_mb'  => AccommodationService::MAX_TOTAL_BYTES / 1048576,
                    'max_to'        => AccommodationService::MAX_TO,
                    'max_cc'        => AccommodationService::MAX_CC,
                    'extensions'    => AccommodationService::ALLOWED_EXTENSIONS,
                ],
            ],
        ]);
    }

    /**
     * Daftar ticket untuk request bertipe support. Konsultan melihat ticket yang ditugaskan ke dirinya
     * (Lead, Member aktif, atau punya alokasi mandays) yang belum closed atau cancelled dan tidak
     * disembunyikan. Pemegang fungsi manage (administrator) melihat semua ticket terbuka, karena mereka
     * membuatkan request untuk orang lain. Tanpa kata kunci, yang terbaru ditampilkan supaya bisa dipilih
     * dari dropdown; mengetik menyaring menurut nomor, subjek, dan deskripsi.
     */
    public function tickets(Request $request): JsonResponse
    {
        if ($denied = $this->creatorDenied()) {
            return $denied;
        }

        $q    = trim((string) $request->query('q', ''));
        $like = '%' . str_replace(['%', '_'], ['\%', '\_'], $q) . '%';
        $id   = ctype_digit((string) $request->query('id', '')) ? (int) $request->query('id') : null; // one ticket, for the shortcut from the ticket page
        $all  = $this->canApprove();
        $mine = Ticket::assignedTicketIds($this->actorId())->map(fn ($id) => (int) $id)->all();

        $rows = Ticket::query()
            ->with('customer.basicData')
            ->whereNotIn('status', AccommodationService::CLOSED_TICKET_STATUSES)
            ->where(function ($query) {
                $query->where('is_hidden', false)->orWhereNull('is_hidden');
            })
            ->when(!$all, fn ($query) => $query->whereIn('ticket_id', $mine ?: [0]))
            ->when($id !== null, fn ($query) => $query->where('ticket_id', $id))
            ->when($q !== '', function ($query) use ($like) {
                $query->where(function ($inner) use ($like) {
                    $inner->where('ticket_number', 'like', $like)
                        ->orWhere('subject', 'like', $like)
                        ->orWhere('description', 'like', $like);
                });
            })
            ->orderByDesc('ticket_id')
            ->limit(30)
            ->get(['ticket_id', 'ticket_number', 'subject', 'description', 'status', 'customer_id'])
            ->map(fn ($t) => [
                'id'          => $t->ticket_id,
                'number'      => $t->ticket_number,
                'description' => Str::limit((string) ($t->subject ?: $t->description), 80),
                'customer'    => $t->customer?->display_name,
                'status'      => $t->status,
                'mine'        => in_array((int) $t->ticket_id, $mine, true),
            ])
            ->values();

        return response()->json(['success' => true, 'data' => $rows, 'meta' => ['all' => $all]]);
    }

    /** A support request may only point to a ticket the maker could pick in the list (their own, or any for a manager). */
    private function ticketDenied(array $data): ?JsonResponse
    {
        $ticketId = (int) ($data['ticket_id'] ?? 0);
        if (($data['type'] ?? null) !== 'support' || $ticketId === 0 || $this->canApprove()) {
            return null;
        }
        $mine = Ticket::assignedTicketIds($this->actorId())->map(fn ($id) => (int) $id)->all();

        return in_array($ticketId, $mine, true) ? null : $this->forbidden('You can only make a request for a ticket that is assigned to you.');
    }

    /** Simpan sebagai draft, atau langsung ajukan bila submit = 1. */
    public function store(Request $request): JsonResponse
    {
        if ($denied = $this->creatorDenied()) {
            return $denied;
        }

        $data   = $this->validateBody($request);
        if ($denied = $this->ticketDenied($data)) {
            return $denied;
        }
        $submit = (bool) ($data['submit'] ?? false);

        try {
            $created = $this->accommodations->create($this->actorId(), $data, $request->file('files', []), $submit);
        } catch (AccommodationException $e) {
            return $this->unprocessable($e);
        }

        return response()->json([
            'success' => true,
            'message' => $submit ? $this->submittedText($created) : 'Draft saved.',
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
        if ($denied = $this->ticketDenied($data)) {
            return $denied;
        }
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
            return response()->json(['success' => true, 'message' => $this->submittedText($updated), 'data' => $this->fresh($updated->id)]);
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

        return response()->json(['success' => true, 'message' => $this->submittedText($updated), 'data' => $this->fresh($updated->id)]);
    }

    /** Submitting sends the email at once, so the answer says how that went. */
    private function submittedText(AccommodationRequest $r): string
    {
        return match ($r->email_status) {
            'sent'    => 'Request submitted and the email was sent. Waiting for a reply.',
            'pending' => 'Request submitted. The email is being sent.',
            default   => 'Request submitted, but the email could not be sent. Check the reason and use Resend Email.',
        };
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

    /** Batalkan permintaan yang belum diputuskan. Pembuatnya, atau pemegang fungsi manage. */
    public function cancel(Request $request, int $id): JsonResponse
    {
        $actorId = $this->actorId();
        if (!$actorId) {
            return $this->forbidden();
        }

        $accommodation = AccommodationRequest::find($id);
        if (!$accommodation) {
            return $this->notFound();
        }
        if ((int) $accommodation->requester_id !== $actorId && !$this->canApprove()) {
            return $this->forbidden('You are not authorised to cancel this request.');
        }

        $data = $request->validate(['rejection_reason' => 'required|string|max:1000']);

        try {
            $updated = $this->accommodations->cancel($accommodation, $actorId, $data['rejection_reason']);
        } catch (AccommodationException $e) {
            return $this->unprocessable($e);
        }

        return response()->json(['success' => true, 'message' => 'Request cancelled.', 'data' => $this->fresh($updated->id)]);
    }

    /** Setujui atau tolak dari halaman permintaan: yang dituju di To atau pemegang fungsi manage. */
    public function decide(Request $request, int $id): JsonResponse
    {
        $actorId = $this->actorId();
        if (!$actorId) {
            return $this->forbidden();
        }

        $found = $this->visible($id);
        if ($found instanceof JsonResponse) {
            return $found;
        }

        $data = $request->validate([
            'decision'         => 'required|in:approve,reject',
            'rejection_reason' => 'nullable|string|max:1000',
            'note'             => 'nullable|string|max:1000',
        ]);

        // Rejecting carries a reason, approving an optional note.
        $text = $data['decision'] === 'approve' ? ($data['note'] ?? null) : ($data['rejection_reason'] ?? null);

        try {
            $updated = $this->accommodations->decideInApp($found, $actorId, $this->canApprove(), $data['decision'], $text);
        } catch (AccommodationException $e) {
            return $this->unprocessable($e);
        }

        return response()->json([
            'success' => true,
            'message' => $updated->status === 'approved' ? 'Request approved.' : 'Request rejected.',
            'data'    => $this->fresh($updated->id),
        ]);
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
            'to_emails'   => 'nullable|array|max:' . AccommodationService::MAX_TO,
            'to_emails.*' => 'nullable|string|max:255',
            'cc_emails'   => 'nullable|array|max:' . AccommodationService::MAX_CC,
            'cc_emails.*' => 'nullable|string|max:255',
            'bcc_emails'   => 'nullable|array|max:' . AccommodationService::MAX_BCC,
            'bcc_emails.*' => 'nullable|string|max:255',
        ]);

        try {
            $updated = $this->accommodations->resend(
                $accommodation,
                array_key_exists('to_emails', $data) ? ($data['to_emails'] ?? []) : null,
                array_key_exists('cc_emails', $data) ? ($data['cc_emails'] ?? []) : null,
                array_key_exists('bcc_emails', $data) ? ($data['bcc_emails'] ?? []) : null,
                $actorId
            );
        } catch (AccommodationException $e) {
            return $this->unprocessable($e);
        }

        // "pending": the email goes out right after this answer, and the page shows the result when it is there.
        $sending = $updated->email_status === 'pending';
        $sent    = $updated->email_status === 'sent';
        $done    = match (true) {
            $sending                          => 'The email is being sent. The result shows on this page.',
            $updated->status === 'submitted'  => 'The email was sent again with a new link. The old link no longer works.',
            default                           => 'The decision email was sent again.',
        };

        return response()->json([
            'success' => $sent || $sending,
            'message' => $sent || $sending ? $done : 'The email could not be sent. Check the reason and try again.',
            'data'    => $this->fresh($updated->id),
        ], $sent || $sending ? 200 : 502);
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

        if ($accommodation->status === 'draft' && (int) $accommodation->requester_id !== $actorId) {
            return $this->notFound();
        }
        if (!$this->accommodations->canView($accommodation, $actorId, $this->canApprove())) {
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
            'to_emails'           => 'required|array|min:1|max:' . AccommodationService::MAX_TO,
            'to_emails.*'         => 'required|string|max:255',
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

        if ($request->status === 'draft' && (int) $request->requester_id !== $actorId) {
            return $this->notFound();
        }
        if (!$this->accommodations->canView($request, $actorId, $this->canApprove())) {
            return $this->forbidden('You are not authorised to view this request.');
        }

        return $request;
    }

    /** The recipients of an emailed message, without the BCC for anyone but the sender, the maker and the managers. */
    private function recipientsFor(?array $recipients, AccommodationRequest $request, int $actorId, bool $manager): ?array
    {
        if ($recipients === null || $manager || (int) $request->requester_id === $actorId) {
            return $recipients;
        }
        $recipients['bcc'] = [];

        return $recipients;
    }

    /** @return array<int, array<string, mixed>> */
    private function messagesOf(AccommodationRequest $request): array
    {
        $actorId = $this->actorId();
        $manager = $this->canApprove();
        $person  = fn (?AccommodationMessage $m) => $m ? ($m->sender_id ? $this->nameOf($m->sender, (int) $m->sender_id) : ($m->sender_name ?: null)) : null;

        // The email as it was sent (without the decision links) is shown under the first email event.
        $emailEventId = $request->status === 'draft' ? null : $request->messages()
            ->where('kind', 'event')
            ->where(fn ($q) => $q->where('body', 'like', 'Email sent to %')->orWhere('body', 'like', 'The email could not be sent%'))
            ->orderBy('id')->value('id');

        return $request->messages()->with(['sender.basicData', 'replyTo.sender.basicData'])->orderBy('id')->get()
            ->map(function (AccommodationMessage $m) use ($actorId, $manager, $person, $request, $emailEventId) {
                $chat    = in_array($m->kind, ['message', 'note'], true);
                $deleted = $chat && $m->is_deleted;
                $own     = $chat && (int) $m->sender_id === $actorId;
                // Only notes can be edited or deleted; an emailed message has already gone out.
                $window  = $m->kind === 'note' && !$deleted && !$this->accommodations->noteWindowClosed($m);
                // The email line itself stays unsigned ("Email sent to ..."); the name goes on the email bubble.
                $mailEvent = $m->kind === 'event' && (str_starts_with($m->body, 'Email sent to') || str_starts_with($m->body, 'The email could not be sent'));
                $signer    = $emailEventId === $m->id
                    ? ($m->sender_id ? $person($m) : $this->nameOf($request->requester, (int) $request->requester_id))
                    : null;
                $reply   = $chat && $m->replyTo ? [
                    'id'          => $m->replyTo->id,
                    'sender_name' => $person($m->replyTo) ?? 'System',
                    'text'        => $m->replyTo->is_deleted ? 'This note was deleted.' : Str::limit($m->replyTo->body, 120),
                ] : null;

                $decisionMail = $m->kind === 'event' && str_starts_with($m->body, 'Decision email (');
                // The decision email (approved, rejected, cancelled) is drawn under its own event line, as it was sent.
                $outcome      = $decisionMail ? $this->accommodations->sentOutcome($request, $m) : null;
                $sentTo       = $decisionMail ? ((array) $m->recipients + ['to' => [], 'cc' => [], 'bcc' => []]) : null;

                return [
                    'id'          => $m->id,
                    'kind'        => $m->kind,
                    // A deleted note keeps its row (replies quote it) but not its content.
                    'body'        => $deleted ? '' : $m->body,
                    'body_html'   => $chat && !$deleted ? $m->body_html : null,
                    'is_deleted'  => $deleted,
                    'edited'      => $chat && !$deleted && $m->edited_at !== null,
                    'reply_to'    => $reply,
                    'recipients'  => $m->kind === 'message' ? $this->recipientsFor($m->recipients, $request, $actorId, $manager) : null,
                    'email'       => $decisionMail ? [
                        'subject'     => 'Re: ' . AccommodationMailer::subject($request),
                        'sender_name' => $outcome['by'],
                        'is_mine'     => $outcome['by_id'] !== null && (int) $outcome['by_id'] === $actorId,
                        'to'          => $sentTo['to'],
                        'cc'          => $sentTo['cc'],
                        'bcc'         => ((int) $request->requester_id === $actorId || $manager) ? $sentTo['bcc'] : [],
                        'html'        => AccommodationMailer::body($request, null, null, null, true, $outcome['by'], $outcome),
                    ] : ($emailEventId === $m->id ? [
                        'subject' => AccommodationMailer::subject($request),
                        // Whoever triggered the send; the system log may not name anyone, then it is the maker.
                        'sender_name' => $signer,
                        'is_mine' => (int) ($m->sender_id ?: $request->requester_id) === $actorId,
                        'to'      => $request->to_emails ?? [],
                        'cc'      => $request->cc_emails ?? [],
                        'bcc'     => ((int) $request->requester_id === $actorId || $manager) ? ($request->bcc_emails ?? []) : [],
                        'html'    => AccommodationMailer::body($request, null, null, null, true, $signer),
                    ] : null),
                    'sender_id'   => $m->sender_id,
                    'sender_name' => $mailEvent ? null : $person($m),
                    'is_mine'     => $own,
                    'can_edit'    => $own && $window,
                    'can_delete'  => ($own && $window) || ($manager && $m->kind === 'note' && !$deleted),
                    // Epoch milliseconds when the 10 minutes end, so the page can hide the buttons by itself.
                    'window_ends' => $window ? $m->created_at->copy()->addMinutes(AccommodationService::NOTE_EDIT_MINUTES)->getTimestampMs() : null,
                    'created_at'  => $m->created_at?->format('d M Y, H:i'),
                    // Split out so the chat can group by day and show only the time in a bubble.
                    'date'        => $m->created_at?->format('Y-m-d'),
                    'time'        => $m->created_at?->format('H:i'),
                ];
            })->values()->all();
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
        $status = in_array($e->getCode(), [403, 404], true) ? $e->getCode() : 422;

        return response()->json(['success' => false, 'message' => $e->getMessage()], $status);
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

    /** Judul ticket untuk daftar: description (subject bila kosong), tanpa tag HTML, satu baris. */
    private function ticketTitle(?Ticket $ticket): ?string
    {
        if (!$ticket) {
            return null;
        }
        $text = trim((string) preg_replace('/\s+/u', ' ', strip_tags(html_entity_decode((string) ($ticket->description ?: $ticket->subject)))));

        return $text === '' ? null : Str::limit($text, 120);
    }

    /** @return array<string, mixed> */
    private function format(AccommodationRequest $r, int $actorId, bool $canApprove): array
    {
        $stamp   = fn ($at) => $at?->format('d M Y, H:i');
        $mine    = (int) $r->requester_id === $actorId;
        $creator = $mine && $this->menuAllowed('accommodation.create');
        $decider = $r->decided_by_name
            ?: ($r->decider ? $this->nameOf($r->decider, (int) $r->decided_by) : null);
        $expired = $this->accommodations->linkExpired($r);

        return [
            'id'               => $r->id,
            'request_number'   => $r->number(),
            'type'             => $r->type,
            'request_for'      => $r->requestFor(),
            'ticket_id'        => $r->ticket_id,
            'ticket_description' => $r->type === 'support' ? $this->ticketTitle($r->ticket) : null,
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
            'to_emails'        => $r->to_emails ?? [],
            'cc_emails'        => $r->cc_emails ?? [],
            // BCC is hidden from everyone but the maker and the managers.
            'bcc_emails'       => ($mine || $canApprove) ? ($r->bcc_emails ?? []) : [],
            'status'           => $r->status,
            'rejection_reason' => $r->rejection_reason,
            'approval_note'    => $r->approval_note,
            'decided_by_name'  => $decider,
            'approved_by_name' => $r->status === 'approved' ? $decider : null,
            'decided_via'      => $r->decided_via,
            'decided_at'       => $stamp($r->decided_at),
            'link_expires_at'  => $stamp($r->decision_expires_at),
            'link_expired'     => $expired && $r->status === 'submitted',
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
            // A rejected or cancelled request can be copied into a new draft form.
            'can_copy'         => $creator && in_array($r->status, ['rejected', 'cancelled'], true),
            'can_cancel'       => ($mine || $canApprove) && in_array($r->status, ['submitted', 'approved'], true),
            'can_decide'       => $this->accommodations->canDecide($r, $actorId, $canApprove),
            'can_resend'       => ($mine || $canApprove) && $this->accommodations->canResend($r),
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
    private function notifyMessage(AccommodationRequest $r, bool $note = false): void
    {
        try {
            $actorId = $this->actorId();
            $from    = $this->nameOf(Employee::with('basicData')->find($actorId), $actorId);
            $last    = $r->messages()->whereIn('kind', ['message', 'note'])->orderByDesc('id')->value('body');

            // Everyone involved (maker, people on the rows, To, CC and BCC); managers too when the maker writes.
            $recipients = collect($this->accommodations->participantIds($r));
            if ((int) $r->requester_id === $actorId) {
                $recipients = $recipients->merge($this->accommodations->approvers()->pluck('employee_id'));
            }

            foreach ($recipients->map(fn ($id) => (int) $id)->unique()->reject(fn ($id) => $id === $actorId) as $employeeId) {
                Notification::create([
                    'employee_id'      => $employeeId,
                    'type'             => 'accommodation_message',
                    'from_employee_id' => $actorId,
                    'from_name'        => $from,
                    'preview'          => "{$from} " . ($note ? 'added an internal note on' : 'on') . " accommodation {$r->number()}: " . Str::limit((string) $last, 120),
                    'link'             => '/accommodation/' . $r->id,
                    'is_read'          => false,
                ]);
            }
        } catch (\Throwable $e) {
            Log::error('Accommodation message notification failed: ' . $e->getMessage());
        }
    }
}
