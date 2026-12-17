<?php

namespace App\Services;

use App\Exceptions\AccommodationException;
use App\Models\AccommodationAttachment;
use App\Models\AccommodationItem;
use App\Models\AccommodationMessage;
use App\Models\AccommodationReplyLink;
use App\Models\AccommodationRequest;
use App\Models\DeliveryProject;
use App\Models\Employee;
use App\Models\Notification;
use App\Models\Ticket;
use App\Models\TicketMessage;
use App\Support\MenuRegistrar;
use Carbon\Carbon;
use Illuminate\Database\QueryException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Aturan Accommodation. Satu-satunya tempat yang memutuskan boleh atau tidaknya sebuah
 * permintaan dibuat, diubah, diajukan, diputuskan, dibatalkan, atau dikirim ulang.
 *
 *   draft -> submitted -> approved | rejected | cancelled
 *
 * Draft hanya milik pembuatnya: boleh diedit, diajukan, atau dihapus. Mengajukan LANGSUNG mengirim
 * email lewat Microsoft Graph ke penerima To, berisi tombol Approve dan Reject. Penerima memutuskan
 * lewat halaman publik bertoken (tanpa login): keputusan pertama yang masuk berlaku. Setelah diajukan
 * isinya tidak berubah lagi; pembuat atau pemegang fungsi manage boleh membatalkannya selama belum
 * diputuskan. Kegagalan kirim tidak membatalkan pengajuan: email_status menjadi failed dan email bisa
 * dikirim ulang (juga bila tautannya sudah kedaluwarsa).
 */
class AccommodationService
{
    public const APPROVE_SLUG = 'accommodation.approve';

    /** Nomor permintaan RA-YYMMXXXX: tahun, bulan, lalu urutan empat digit yang mulai dari 0001 tiap bulan. */
    public const MAX_PER_MONTH = 9999;

    public const MAX_FILES       = 5;
    public const MAX_FILE_KB     = 2048;   // per berkas
    public const MAX_TOTAL_BYTES = 2621440; // 2,5 MB: dikirim sebagai satu panggilan Graph (base64 menambah sekitar sepertiga)
    public const DECISION_DAYS   = 14;   // tautan Approve/Reject berlaku sekian hari sejak email dikirim
    public const MAX_TO          = 10;
    public const MAX_CC          = 10;
    public const MAX_BCC         = 10;
    public const MAX_ITEMS       = 30;   // baris karyawan per permintaan
    public const MAX_MESSAGE     = 2000; // panjang satu pesan chat (teks tanpa format)
    public const MAX_MESSAGE_HTML = 30000; // batas HTML dari editor, setelah disaring
    public const NOTE_EDIT_MINUTES = 10;   // note boleh diedit atau dihapus pembuatnya selama ini
    public const PENDING_STALE_MINUTES = 10; // an email still "being sent" after this long is treated as failed
    public const REMIND_AFTER_DAYS   = 3;  // approvers are reminded once when nobody answered after this many days
    public const EXPIRY_WARNING_DAYS = 2;  // and once more when the links are about to stop working

    /** Statuses after a decision: the only email left to send then is the decision email. */
    public const DECIDED_STATUSES = ['approved', 'rejected', 'cancelled'];

    /** Ticket berstatus ini tidak bisa dijadikan tujuan permintaan. */
    public const CLOSED_TICKET_STATUSES = ['closed', 'cancelled'];

    /** @var string[] */
    public const ALLOWED_EXTENSIONS = ['pdf', 'png', 'jpg', 'jpeg', 'doc', 'docx', 'xls', 'xlsx'];

    /**
     * Simpan permintaan baru sebagai draft, atau langsung diajukan bila $submit true.
     *
     * @param  array{type:string, ticket_id?:?int, delivery_project_id?:?int, description:string, notes?:?string,
     *               to_emails:array<int,string>, cc_emails?:array<int,string>, bcc_emails?:array<int,string>,
     *               items:array<int,array{employee_id:int, accommodation_type:string, start_date:string,
     *               finish_date:string, leave_from?:?string, destination:string, notes?:?string}>}  $data
     * @param  UploadedFile[]  $files
     *
     * @throws AccommodationException
     */
    public function create(int $requesterId, array $data, array $files = [], bool $submit = false): AccommodationRequest
    {
        $clean = $this->validated($data, $requesterId);
        $this->assertFilesAllowed($files);

        $request = $this->withNumberRetry(function () use ($requesterId, $clean, $files, $submit) {
            return DB::transaction(function () use ($requesterId, $clean, $files, $submit) {
                // Serialkan permintaan untuk karyawan yang sama supaya pemeriksaan tumpang tindih akurat.
                $this->lockEmployees($clean['items']);

                if ($submit) {
                    $this->assertNoHotelOverlap($clean['items']);
                }

                $request = AccommodationRequest::create($clean['attributes'] + [
                    'request_number' => $this->nextNumber(),
                    'requester_id'   => $requesterId,
                    'status'         => $submit ? 'submitted' : 'draft',
                    'email_status'   => 'pending',
                ]);

                $this->replaceItems($request, $clean['items']);

                foreach ($files as $file) {
                    $this->storeFile($request, $file);
                }

                if ($submit) {
                    $this->logEvent($request, 'submitted the request.', $requesterId);
                }

                return $request;
            });
        });

        // Diajukan = email langsung dikirim. Dilakukan setelah transaksi selesai supaya kegagalan
        // kirim tidak membatalkan pengajuan.
        if (!$submit) {
            return $request;
        }

        return $this->sendSubmitted($request, (int) $requesterId);
    }

    /** Right after a request is submitted: tell the people on it, then send the email (after the page has its answer). */
    private function sendSubmitted(AccommodationRequest $request, int $actorId): AccommodationRequest
    {
        $this->notifySubmitted($request, $actorId);
        $this->later(function () use ($request, $actorId) {
            $delivered = $this->deliver($request, $actorId);
            $this->noteOnTicket($delivered, self::personName($actorId), $actorId, 'submitted');
        });

        return $request->fresh();
    }

    /**
     * Runs the slow part of an action (the emails) after the response has been sent, so the person is not kept waiting
     * and a long list of recipients does not run into the page's time limit. It runs in the same PHP process, so no
     * queue worker is needed. While it runs the request shows email_status "pending".
     */
    private function later(\Closure $work): void
    {
        if (!config('services.accommodation.send_after_response', true)) {
            $work();

            return;
        }
        dispatch(function () use ($work) {
            ignore_user_abort(true);
            @set_time_limit(300);
            try {
                $work();
            } catch (\Throwable $e) {
                Log::error('Accommodation email after response failed: ' . $e->getMessage());
            }
        })->afterResponse();
    }

    /**
     * Ubah draft. Hanya pembuatnya, hanya selama masih draft.
     *
     * @param  array<int,int>  $removeAttachmentIds  lampiran lama yang dibuang
     * @param  UploadedFile[]  $files                lampiran baru
     *
     * @throws AccommodationException
     */
    public function update(AccommodationRequest $request, int $actorId, array $data, array $files = [], array $removeAttachmentIds = []): AccommodationRequest
    {
        $clean = $this->validated($data, $actorId);

        return DB::transaction(function () use ($request, $actorId, $clean, $files, $removeAttachmentIds) {
            $locked = $this->lockOwnDraft($request, $actorId, 'edited');

            $keep = $locked->attachments()->whereNotIn('id', $removeAttachmentIds)->get();
            $this->assertFilesAllowed($files, $keep->count(), (int) $keep->sum('size'));

            foreach ($locked->attachments()->whereIn('id', $removeAttachmentIds)->get() as $gone) {
                Storage::disk('local')->delete($gone->path);
                $gone->delete();
            }

            $locked->update($clean['attributes']);
            $this->replaceItems($locked, $clean['items']);

            foreach ($files as $file) {
                $this->storeFile($locked, $file);
            }

            return $locked->fresh();
        });
    }

    /**
     * Ajukan draft: status menjadi submitted dan emailnya langsung dikirim. Aturan tanggal dan tujuan
     * diperiksa lagi karena draft bisa lama tersimpan.
     *
     * @throws AccommodationException
     */
    public function submit(AccommodationRequest $request, int $actorId): AccommodationRequest
    {
        $submitted = DB::transaction(function () use ($request, $actorId) {
            $locked = $this->lockOwnDraft($request, $actorId, 'submitted');

            // Lock the employees before anything is read, so a request submitted at the same moment for the same
            // person and dates is seen by the overlap check below (a plain read first would fix an older snapshot).
            $this->lockEmployees(AccommodationItem::where('accommodation_request_id', $locked->id)->lockForUpdate()->get(['employee_id'])->all());

            $clean = $this->validated([
                'type'                => $locked->type,
                'ticket_id'           => $locked->ticket_id,
                'delivery_project_id' => $locked->delivery_project_id,
                'description'         => $locked->description,
                'notes'               => $locked->notes,
                'to_emails'           => $locked->to_emails ?? [],
                'cc_emails'           => $locked->cc_emails ?? [],
                'bcc_emails'          => $locked->bcc_emails ?? [],
                'items'               => $locked->items->map(fn (AccommodationItem $i) => [
                    'employee_id'        => $i->employee_id,
                    'accommodation_type' => $i->accommodation_type,
                    'start_date'         => $i->start_date->toDateString(),
                    'finish_date'        => $i->finish_date->toDateString(),
                    'leave_from'         => $i->leave_from,
                    'destination'        => $i->destination,
                    'notes'              => $i->notes,
                ])->all(),
            ], $actorId);

            $this->lockEmployees($clean['items']);
            $this->assertNoHotelOverlap($clean['items'], $locked->id);

            $locked->update(['status' => 'submitted']);
            $this->logEvent($locked, 'submitted the request.', $actorId);

            return $locked->fresh();
        });

        return $this->sendSubmitted($submitted, $actorId);
    }

    /**
     * Hapus draft beserta lampirannya. Permintaan yang sudah diajukan tidak bisa dihapus.
     *
     * @throws AccommodationException
     */
    public function delete(AccommodationRequest $request, int $actorId): void
    {
        DB::transaction(function () use ($request, $actorId) {
            $locked = $this->lockOwnDraft($request, $actorId, 'deleted');

            foreach ($locked->attachments()->get() as $file) {
                Storage::disk('local')->delete($file->path);
                $file->delete();
            }
            $locked->messages()->delete();
            $locked->items()->delete();

            $locked->delete();
        });
    }

    /**
     * Keputusan penerima email lewat tautan bertoken. Tidak butuh login. Tiap penerima di To punya tautan
     * sendiri, jadi yang membalas dikenali dari alamat emailnya. Keputusan pertama berlaku: setelah itu
     * tautan mana pun hanya menampilkan hasilnya.
     *
     * @param  string  $decision  approve | reject
     * @param  string|null  $text  the reason when rejecting (required), the optional note when approving
     * @throws AccommodationException
     */
    public function decideByLink(string $token, string $decision, ?string $text = null): AccommodationRequest
    {
        $text = $this->decisionText($decision, $text);

        $name = '';
        $decided = DB::transaction(function () use ($token, $decision, $text, &$name) {
            $link = $this->linkByToken($token);
            if (!$link) {
                throw new AccommodationException('This link is not valid.');
            }
            $locked = AccommodationRequest::whereKey($link->accommodation_request_id)->lockForUpdate()->first();
            if (!$locked) {
                throw new AccommodationException('This link is not valid.');
            }
            if ($locked->status !== 'submitted') {
                throw new AccommodationException($this->decidedText($locked));
            }
            if ($this->linkExpired($locked)) {
                throw new AccommodationException('This link has expired. Ask the requester to send the email again.');
            }
            // The web page never lets the maker decide their own request; a link sent to the maker's own address must not either.
            // The same goes for an employee the trip is for. (An address that belongs to nobody in the system cannot be told apart.)
            if ($blocked = $this->blockedReason($locked, $link->email)) {
                throw new AccommodationException($blocked);
            }

            $name    = $link->email;
            $approve = $decision === 'approve';
            $locked->update([
                'status'           => $approve ? 'approved' : 'rejected',
                'rejection_reason' => $approve ? null : $text,
                'approval_note'    => $approve ? ($text ?: null) : null,
                'decided_by'       => null,
                'decided_by_name'  => $name,
                'decided_via'      => 'link',
                'decided_at'       => now(),
                'email_status'     => 'pending', // the decision email goes out now
                'email_error'      => null,
            ]);
            $this->logEvent(
                $locked,
                $approve
                    ? "{$name} approved the request from the email link." . ($text !== '' ? " Note: {$text}" : '')
                    : "{$name} rejected the request from the email link. Reason: {$text}"
            );

            return $locked->fresh();
        });

        $replierId = $this->employeeIdsByEmail([$name])[0] ?? null;
        $this->notifyRequester($decided, $name, $replierId);
        $this->sendDecision($decided, $replierId ? self::personName($replierId) : $name, $replierId);

        return $decided->fresh();
    }

    /**
     * Batalkan permintaan yang masih menunggu jawaban atau sudah disetujui (pembuat atau pemegang fungsi
     * manage; siapa yang boleh diperiksa pemanggil). Tautan di email ikut tidak berlaku lagi.
     *
     * @throws AccommodationException
     */
    public function cancel(AccommodationRequest $request, int $actorId, string $reason): AccommodationRequest
    {
        $reason = trim($reason);
        if ($reason === '') {
            throw new AccommodationException('Write the reason for cancelling.');
        }
        if (mb_strlen($reason) > 1000) {
            throw new AccommodationException('The reason can hold at most 1000 characters.');
        }

        $cancelled = DB::transaction(function () use ($request, $actorId, $reason) {
            $locked = AccommodationRequest::whereKey($request->id)->lockForUpdate()->firstOrFail();

            // An approved request can be cancelled too (the trip does not happen): its hotel nights are free again.
            if (!in_array($locked->status, ['submitted', 'approved'], true)) {
                throw new AccommodationException('Only a request that is waiting for a reply or approved can be cancelled.');
            }

            $locked->update([
                'status'           => 'cancelled',
                'rejection_reason' => $reason,
                'decided_by'       => $actorId,
                'decided_by_name'  => null,
                'decided_via'      => 'staff',
                'decided_at'       => now(),
                'email_status'     => 'pending',
                'email_error'      => null,
            ]);
            $this->logEvent($locked, 'cancelled the request. Reason: ' . $reason, $actorId);

            return $locked->fresh();
        });

        // Everyone involved hears about it, also when the maker cancels; the canceller is left out.
        $this->notifyRequester($cancelled, self::personName($actorId), $actorId);
        $this->sendDecision($cancelled, self::personName($actorId), $actorId);

        return $cancelled->fresh();
    }

    /** The decision email and its trace on the ticket, after the response. */
    private function sendDecision(AccommodationRequest $request, string $byName, ?int $actorId): void
    {
        $this->later(function () use ($request, $byName, $actorId) {
            $this->mailOutcome($request, $byName);
            $this->noteOnTicket($request, $byName, $actorId);
        });
    }

    // ── Siapa melihat dan memutuskan ──────────────────────────────────────────

    /**
     * Alamat email seorang karyawan (email login dan email di data alamatnya), huruf kecil. Dipakai untuk
     * mengenali karyawan yang menjadi penerima di To.
     *
     * @return array<int,string>
     */
    public function emailsOf(int $employeeId): array
    {
        $emails = DB::table('auth_users')->where('employee_id', $employeeId)->pluck('email')
            ->merge(DB::table('employee_address')->where('employee_id', $employeeId)->pluck('email_work'))
            ->merge(DB::table('employee_address')->where('employee_id', $employeeId)->pluck('email_personal'));

        return $emails->map(fn ($e) => strtolower(trim((string) $e)))->filter(fn ($e) => $e !== '')->unique()->values()->all();
    }

    /** Apakah karyawan ini salah satu alamat di To (yang diminta memutuskan). */
    public function isRecipient(AccommodationRequest $request, int $employeeId): bool
    {
        $to = array_map('strtolower', (array) ($request->to_emails ?? []));

        return $to !== [] && array_intersect($to, $this->emailsOf($employeeId)) !== [];
    }

    /** Apakah karyawan ini penerima email permintaan: di To, CC, atau BCC. */
    public function isAddressed(AccommodationRequest $request, int $employeeId): bool
    {
        $all = array_map('strtolower', array_merge((array) ($request->to_emails ?? []), (array) ($request->cc_emails ?? []), (array) ($request->bcc_emails ?? [])));

        return $all !== [] && array_intersect($all, $this->emailsOf($employeeId)) !== [];
    }

    /**
     * Id karyawan yang memiliki salah satu alamat ini (email login atau email di data alamat).
     *
     * @param  array<int,string>  $emails
     * @return array<int,int>
     */
    public function employeeIdsByEmail(array $emails): array
    {
        $emails = array_values(array_unique(array_filter(array_map(fn ($e) => strtolower(trim((string) $e)), $emails))));
        if ($emails === []) {
            return [];
        }

        return DB::table('auth_users')->whereNotNull('employee_id')->whereIn(DB::raw('LOWER(email)'), $emails)->pluck('employee_id')
            ->merge(DB::table('employee_address')->whereIn(DB::raw('LOWER(email_work)'), $emails)->pluck('employee_id'))
            ->merge(DB::table('employee_address')->whereIn(DB::raw('LOWER(email_personal)'), $emails)->pluck('employee_id'))
            ->map(fn ($id) => (int) $id)->unique()->values()->all();
    }

    /**
     * Semua orang yang terlibat: pembuat, karyawan di barisnya, dan pemilik alamat di To, CC, atau BCC.
     * Mereka melihat permintaan ini dan menerima notifikasinya.
     *
     * @return array<int,int>
     */
    public function participantIds(AccommodationRequest $request): array
    {
        $addressed = $this->employeeIdsByEmail(array_merge((array) ($request->to_emails ?? []), (array) ($request->cc_emails ?? []), (array) ($request->bcc_emails ?? [])));
        $members   = $request->items()->pluck('employee_id')->map(fn ($id) => (int) $id)->all();

        return array_values(array_unique(array_merge([(int) $request->requester_id], $members, $addressed)));
    }

    /** Apakah karyawan ini ada di salah satu baris permintaan (yang akan menginap atau bepergian). */
    public function isMember(AccommodationRequest $request, int $employeeId): bool
    {
        return $request->items()->where('employee_id', $employeeId)->exists();
    }

    /**
     * Boleh membuka permintaan: pembuatnya; pemegang fungsi manage (semua yang sudah diajukan); karyawan
     * yang ada di salah satu barisnya; atau yang dituju di To, CC, atau BCC. Draft hanya untuk pembuatnya.
     */
    public function canView(AccommodationRequest $request, int $actorId, bool $manager): bool
    {
        if ((int) $request->requester_id === $actorId) {
            return true;
        }
        if ($request->status === 'draft') {
            return false;
        }

        return $manager || $this->isMember($request, $actorId) || $this->isAddressed($request, $actorId);
    }

    /** Batasi query daftar dengan aturan yang sama seperti canView. */
    public function limitToVisible($query, int $actorId, bool $manager): void
    {
        $emails = $manager ? [] : $this->emailsOf($actorId);

        $query->where(function ($q) use ($actorId, $manager, $emails) {
            $q->where('requester_id', $actorId);
            if ($manager) {
                $q->orWhere('status', '!=', 'draft');

                return;
            }
            $q->orWhere(function ($q) use ($actorId, $emails) {
                $q->where('status', '!=', 'draft')->where(function ($q) use ($actorId, $emails) {
                    $q->whereHas('items', fn ($i) => $i->where('employee_id', $actorId));
                    foreach ($emails as $email) {
                        $q->orWhereJsonContains('to_emails', $email)
                            ->orWhereJsonContains('cc_emails', $email)
                            ->orWhereJsonContains('bcc_emails', $email);
                    }
                });
            });
        });
    }

    /**
     * Boleh menyetujui atau menolak dari web: yang dituju di To atau pemegang fungsi manage, bukan pembuatnya
     * sendiri dan bukan orang yang ada di baris perjalanan.
     */
    public function canDecide(AccommodationRequest $request, int $actorId, bool $manager): bool
    {
        return $request->status === 'submitted'
            && (int) $request->requester_id !== $actorId
            && !$request->items()->where('employee_id', $actorId)->exists()
            && ($manager || $this->isRecipient($request, $actorId));
    }

    /**
     * Keputusan dari halaman permintaan (tanpa tautan email). Keputusan pertama berlaku, sama seperti lewat
     * tautan: setelah itu tautan di email hanya menampilkan hasilnya.
     *
     * @param  string  $decision  approve | reject
     * @param  string|null  $text  the reason when rejecting (required), the optional note when approving
     * @throws AccommodationException
     */
    public function decideInApp(AccommodationRequest $request, int $actorId, bool $manager, string $decision, ?string $text = null): AccommodationRequest
    {
        $text = $this->decisionText($decision, $text);

        $decided = DB::transaction(function () use ($request, $actorId, $manager, $decision, $text) {
            $locked = AccommodationRequest::whereKey($request->id)->lockForUpdate()->firstOrFail();

            if ((int) $locked->requester_id === $actorId) {
                throw new AccommodationException('You cannot approve or reject your own request.', 403);
            }
            // Same rule as canDecide and the email link: hiding the button is not enough, the endpoint can be called directly.
            if ($this->isMember($locked, $actorId)) {
                throw new AccommodationException('You cannot approve or reject a trip that is for you.', 403);
            }
            if (!$manager && !$this->isRecipient($locked, $actorId)) {
                throw new AccommodationException('Only the people the email was sent to, or someone who manages all requests, can decide.', 403);
            }
            if ($locked->status !== 'submitted') {
                throw new AccommodationException($this->decidedText($locked));
            }

            $approve = $decision === 'approve';
            $locked->update([
                'status'           => $approve ? 'approved' : 'rejected',
                'rejection_reason' => $approve ? null : $text,
                'approval_note'    => $approve ? ($text ?: null) : null,
                'decided_by'       => $actorId,
                'decided_by_name'  => null,
                'decided_via'      => 'web',
                'decided_at'       => now(),
                'email_status'     => 'pending',
                'email_error'      => null,
            ]);
            $this->logEvent(
                $locked,
                $approve ? 'approved the request.' . ($text !== '' ? ' Note: ' . $text : '') : 'rejected the request. Reason: ' . $text,
                $actorId
            );

            return $locked->fresh();
        });

        $this->notifyRequester($decided, self::personName($actorId), $actorId);
        $this->sendDecision($decided, self::personName($actorId), $actorId);

        return $decided->fresh();
    }

    /**
     * The checks on a decision and what was written with it: a reason is required to reject, a note is optional
     * when approving.
     *
     * @throws AccommodationException
     */
    private function decisionText(string $decision, ?string $text): string
    {
        $text = trim((string) $text);

        if (!in_array($decision, ['approve', 'reject'], true)) {
            throw new AccommodationException('Choose Approve or Reject.');
        }
        if ($decision === 'reject' && $text === '') {
            throw new AccommodationException('Write the reason for rejecting.');
        }
        if (mb_strlen($text) > 1000) {
            throw new AccommodationException('The ' . ($decision === 'approve' ? 'note' : 'reason') . ' can hold at most 1000 characters.');
        }

        return $text;
    }

    /** Tautan (dan lewat itu penerima dan permintaannya) di balik token, atau null. */
    public function linkByToken(string $token): ?AccommodationReplyLink
    {
        return strlen($token) >= 20
            ? AccommodationReplyLink::where('token_hash', hash('sha256', $token))->first()
            : null;
    }

    public function linkExpired(AccommodationRequest $request): bool
    {
        return $request->decision_expires_at !== null && $request->decision_expires_at->isPast();
    }

    /** Kalimat untuk tautan yang permintaannya sudah tidak menunggu. */
    public function decidedText(AccommodationRequest $request): string
    {
        if ($request->status === 'cancelled') {
            return 'This request was cancelled by the requester.';
        }

        return 'This request was already ' . $request->status . '.';
    }

    /**
     * Whether the email of this request can be sent again now (who may do it is checked by the caller).
     * Waiting for a reply: the request email, unless it is being sent right now. Already decided: the decision
     * email, only when it failed or bounced, so a delivered decision is not sent twice.
     */
    public function canResend(AccommodationRequest $request): bool
    {
        // A send that never finished (the process died) must not block the request for ever.
        $stale = $request->email_status === 'pending' && $request->updated_at !== null
            && $request->updated_at->lt(now()->subMinutes(self::PENDING_STALE_MINUTES));

        if ($request->status === 'submitted') {
            return $stale || in_array($request->email_status, ['failed', 'sent'], true);
        }

        return in_array($request->status, self::DECIDED_STATUSES, true) && ($stale || $request->email_status === 'failed');
    }

    /**
     * Kirim ulang email. Selama permintaan masih menunggu jawaban: email permintaan, kapan saja (gagal,
     * terkirim, atau tautan kedaluwarsa); tautan baru dibuat dan yang lama langsung mati, jadi tidak ada dua
     * tautan yang sama-sama berlaku. Sesudah diputuskan: email keputusan, hanya bila gagal atau mental.
     * Alamat tujuan boleh dikoreksi di sini, karena permintaan yang sudah diajukan tidak bisa diedit.
     *
     * @param  array<int,string>|null  $cc  null = biarkan CC apa adanya
     * @throws AccommodationException
     */
    public function resend(AccommodationRequest $request, ?array $toEmails = null, ?array $cc = null, ?array $bcc = null, ?int $actorId = null): AccommodationRequest
    {
        // null = keep To as it is; a list replaces it (and must hold at least one valid address).
        $to = $toEmails !== null ? $this->cleanTo($toEmails) : null;
        if ($to !== null && $to != ($request->to_emails ?? [])) {
            $this->assertDeciders($to);
        }

        $claimed = DB::transaction(function () use ($request, $to, $cc, $bcc) {
            $locked = AccommodationRequest::whereKey($request->id)->lockForUpdate()->firstOrFail();

            if (!$this->canResend($locked)) {
                throw new AccommodationException(match (true) {
                    $locked->status === 'draft'          => 'Submit the request first. A draft has no email to send again.',
                    $locked->email_status === 'pending' => 'The email is being sent right now. Try again in a moment.',
                    default                              => 'The decision email was delivered. It can only be sent again after it fails.',
                });
            }

            $finalTo = $to ?? ($locked->to_emails ?? []);
            $changes = ['email_status' => 'pending']; // selama mengirim, supaya klik ganda tidak mengirim dua kali

            // After a send that failed halfway (or a bounce), only the addresses that did not get it are sent to; the others
            // keep their link. A corrected or added address in To counts as one that did not get it.
            $sentTo = $locked->email_status === 'failed'
                ? array_values(array_intersect((array) $locked->email_sent_to, array_merge($finalTo, ['copy'])))
                : [];
            $onlyUnsent = $sentTo !== [];

            if ($to !== null) {
                $changes['to_emails'] = $finalTo;
            }
            if ($cc !== null || $bcc !== null || $to !== null) {
                $finalCc  = $this->cleanCc($cc ?? ($locked->cc_emails ?? []), $finalTo);
                $finalBcc = $this->cleanBcc($bcc ?? ($locked->bcc_emails ?? []), $finalTo, $finalCc);
                if ($finalCc != ($locked->cc_emails ?? []) || $finalBcc != ($locked->bcc_emails ?? [])) {
                    $sentTo = array_values(array_diff($sentTo, ['copy'])); // the copy goes out again to the new CC and BCC
                }
                $changes['cc_emails']  = $finalCc ?: null;
                $changes['bcc_emails'] = $finalBcc ?: null;
            }
            $changes['email_sent_to'] = $onlyUnsent ? array_values($sentTo) : null;
            $changes['email_error']   = null;

            $locked->update($changes);

            return $locked;
        });

        if (in_array($claimed->status, self::DECIDED_STATUSES, true)) {
            $this->later(fn () => $this->resendOutcome($claimed, $actorId ?: (int) $claimed->requester_id));

            return $claimed->fresh();
        }

        $this->later(fn () => $this->resendRequest($claimed, $actorId));

        return $claimed->fresh();
    }

    private function resendRequest(AccommodationRequest $request, ?int $actorId): void
    {
        $result = $this->deliver($request, $actorId, !empty($request->email_sent_to));
        $by     = $this->personName($actorId ?: (int) $result->requester_id);
        $this->emailNoteOnTicket(
            $result,
            ["Accommodation request {$result->number()}: the email was sent again by {$by}.",
                $result->email_status === 'sent' ? 'Email: ' . $this->recipientsLine($result) : 'Email: could not be sent, it can be sent again from the request.'],
            $by,
            $actorId
        );
    }

    /** Send the decision email again, after it failed or bounced. It is still signed by whoever decided. */
    private function resendOutcome(AccommodationRequest $request, int $actorId): void
    {
        $by = self::personName($actorId);
        $this->logEvent($request, 'sent the decision email again.', $actorId);
        $this->mailOutcome($request, $this->deciderName($request));

        $request->refresh();
        $sentTo = $this->mailThread ? implode(', ', array_merge($this->mailThread['to'], $this->mailThread['cc'])) : null;
        $this->emailNoteOnTicket(
            $request,
            ["Accommodation request {$request->number()}: the decision email was sent again by {$by}.",
                $request->email_status === 'sent'
                    ? ($sentTo ? "Email: sent to {$sentTo}." : 'Email: sent.')
                    : 'Email: could not be sent, it can be sent again from the request.'],
            $by,
            $actorId
        );
    }

    /** Who decided or cancelled, as a name: the employee, or the address that answered from the email link. */
    private function deciderName(AccommodationRequest $request): string
    {
        if ($request->decided_by) {
            return self::personName((int) $request->decided_by);
        }
        $address = (string) $request->decided_by_name;
        if ($address === '') {
            return 'EcoSystem';
        }
        $id = $this->employeeIdsByEmail([$address])[0] ?? null;

        return $id ? self::personName((int) $id) : $address;
    }

    /**
     * Kirim email permintaan (dengan tombol Approve dan Reject) dan catat hasilnya. Tiap penerima di To
     * mendapat email dan tautan sendiri. Hanya hash token yang disimpan, token asli hanya ada di email.
     *
     * Tautan lama sebuah alamat baru dihapus SESUDAH email barunya diterima Graph: kalau pengiriman gagal,
     * tautan yang sudah dipegang approver tetap berfungsi. Alamat yang dikeluarkan dari To kehilangan
     * tautannya saat itu juga. Kemajuan disimpan per email, supaya kirim ulang tidak mengulang yang sudah sampai.
     */
    private function deliver(AccommodationRequest $request, ?int $actorId = null, bool $onlyUnsent = false): AccommodationRequest
    {
        // A request cancelled or decided while this was starting gets no email.
        if (AccommodationRequest::whereKey($request->id)->value('status') !== 'submitted') {
            return $request->fresh();
        }
        $request->refresh();

        $to      = (array) ($request->to_emails ?? []);
        $maker   = $this->primaryEmailOf((int) $request->requester_id);
        $already = $onlyUnsent ? array_values((array) $request->email_sent_to) : [];
        // Nothing left to send (the only address that was missing has been taken off): send to everybody again.
        $hasCopy = $maker || !empty($request->cc_emails) || !empty($request->bcc_emails);
        if ($already && array_diff($to, $already) === [] && (in_array('copy', $already, true) || !$hasCopy)) {
            $already = [];
        }

        $request->replyLinks()->whereNotIn('email', $to ?: [''])->delete();
        $links   = [];
        $linkIds = [];
        foreach ($to as $address) {
            if (in_array($address, $already, true)) {
                continue;
            }
            $token             = Str::random(48);
            $linkIds[$address] = $request->replyLinks()->create(['email' => $address, 'token_hash' => hash('sha256', $token)])->id;
            $links[$address]   = $this->replyUrl($token);
        }
        $request->update(['decision_expires_at' => now()->addDays(self::DECISION_DAYS)]);

        $done   = $already;
        $only   = $already ? array_values(array_merge(array_keys($links), in_array('copy', $already, true) ? [] : ['copy'])) : null;
        $result = AccommodationMailer::send(
            $request,
            $links,
            $this->personName($actorId ?: (int) $request->requester_id),
            $only,
            function (string $label) use ($request, $linkIds, &$done) {
                if (isset($linkIds[$label])) {
                    $request->replyLinks()->where('email', $label)->where('id', '!=', $linkIds[$label])->delete();
                }
                $done[] = $label;
                AccommodationRequest::whereKey($request->id)->where('status', 'submitted')
                    ->update(['email_sent_to' => json_encode(array_values(array_unique($done)))]);
            },
            $maker
        );
        $this->rememberMailThread($result['thread'] ?? null, (array) $request->to_emails, (array) $request->cc_emails);

        $changes = ['email_attempts' => $request->email_attempts + 1];
        // Decided or cancelled while the emails were going out: the Email column now speaks about the decision email.
        if (AccommodationRequest::whereKey($request->id)->value('status') === 'submitted') {
            $changes += [
                'email_status'  => $result['ok'] ? 'sent' : 'failed',
                'email_error'   => $result['ok'] ? null : $result['error'],
                'email_sent_to' => array_values(array_unique(array_merge($already, $result['sent'] ?? []))),
                'email_sent_at' => $result['ok'] ? now() : $request->email_sent_at,
            ];
            if ($result['ok']) {
                // A new request email starts the reminders again.
                $changes += ['reminder_sent_at' => null, 'expiry_reminder_sent_at' => null];
            }
        }
        $request->update($changes);

        $this->logEvent(
            $request,
            $result['ok']
                ? 'Email sent to ' . implode(', ', $request->to_emails ?? []) . '. Waiting for a reply.'
                : 'The email could not be sent. Reason: ' . Str::limit((string) $result['error'], 300),
            $actorId
        );

        return $request->fresh();
    }

    /**
     * Why the owner of this address may not decide the request (it is their own, or the trip is for them), or null.
     * An address that belongs to nobody in the system cannot be told apart and is not blocked.
     */
    public function blockedReason(AccommodationRequest $request, string $email): ?string
    {
        $people = $this->employeeIdsByEmail([$email]);
        if (in_array((int) $request->requester_id, $people, true)) {
            return 'You cannot approve or reject your own request.';
        }
        if (array_intersect($people, $request->items()->pluck('employee_id')->map(fn ($id) => (int) $id)->all())) {
            return 'You cannot approve or reject a trip that is for you.';
        }

        return null;
    }

    /** Of the given addresses, the ones that are a work or personal address of an employee. */
    private function knownWorkAddresses(array $emails): array
    {
        return DB::table('employee_address')->whereIn(DB::raw('LOWER(email_work)'), $emails)->pluck('email_work')
            ->merge(DB::table('employee_address')->whereIn(DB::raw('LOWER(email_personal)'), $emails)->pluck('email_personal'))
            ->map(fn ($e) => strtolower((string) $e))->all();
    }

    /**
     * The address of a person's reply page. It is built from APP_URL, not from the request's Host header, so a forged
     * header cannot send the link (and its token) to another site.
     */
    private function replyUrl(string $token): string
    {
        $base = rtrim((string) config('app.url'), '/');

        return $base !== '' ? $base . route('accommodation.reply', ['token' => $token], false) : route('accommodation.reply', ['token' => $token]);
    }

    /**
     * Beri tahu pembuat dan semua yang terlibat (baris, To, CC, BCC) bahwa permintaan diputuskan atau dibatalkan,
     * kecuali orang yang memutuskannya. Gagal notifikasi tidak membatalkan apa pun.
     */
    private function notifyRequester(AccommodationRequest $request, string $byName, ?int $actorId = null): void
    {
        try {
            $approved = $request->status === 'approved';
            $cancel   = $request->status === 'cancelled';
            $what     = $approved ? 'approved' : ($cancel ? 'cancelled' : 'rejected');
            $tail     = " by {$byName}."
                . (!$approved && $request->rejection_reason ? ' Reason: ' . $request->rejection_reason : '')
                . ($approved && $request->approval_note ? ' Note: ' . $request->approval_note : '');

            foreach (array_diff($this->participantIds($request), [(int) $actorId]) as $employeeId) {
                $own  = $employeeId === (int) $request->requester_id;
                $text = ($own ? 'Your accommodation request' : 'Accommodation request') . " {$request->number()} ({$request->description}) was {$what}" . $tail;

                Notification::create([
                    'employee_id'      => $employeeId,
                    'type'             => $approved ? 'accommodation_approved' : ($cancel ? 'accommodation_cancelled' : 'accommodation_rejected'),
                    'from_employee_id' => $actorId,
                    'from_name'        => $byName,
                    'preview'          => Str::limit($text, 250),
                    'link'             => '/accommodation/' . $request->id,
                    'is_read'          => false,
                ]);
            }
        } catch (\Throwable $e) {
            Log::error('Accommodation notification to requester failed: ' . $e->getMessage());
        }
    }

    /**
     * What the last email left in the ticket's email conversation (its Message-ID, the conversation and who got it).
     * Set by the code that sends an email, used by the ticket entry written right after it, so the email and its
     * trace are one entry in the thread and not two.
     */
    private ?array $mailThread = null;

    /**
     * @param array<string,mixed>|null  $thread  the 'thread' of a mailer result (null when nothing was sent)
     * @param array<int,string>  $to
     * @param array<int,string>  $cc  BCC is never passed: it is not written down
     */
    private function rememberMailThread(?array $thread, array $to, array $cc = []): void
    {
        $clean = fn (array $list) => array_values(array_unique(array_map(fn ($a) => strtolower(trim((string) $a)), $list)));
        $to    = $clean($to);
        $cc    = array_values(array_diff($clean($cc), $to));

        $this->mailThread = $thread ? array_replace($thread, ['to' => $to, 'cc' => $cc]) : null;
    }

    /**
     * An internal note in the ticket's conversation whenever a Support request is submitted, approved, rejected
     * or cancelled, so the people working the ticket see it without opening Accommodation. It is never emailed
     * (internal notes are not) and a failure here never undoes the request.
     */
    private function noteOnTicket(AccommodationRequest $request, string $byName, ?int $actorId, ?string $as = null): void
    {
        if ($request->type !== 'support' || !$request->ticket_id) {
            return;
        }

        try {
            // $as names the step being written down, for when the request moved on while its email was going out.
            $is = $as ?? $request->status;
            $status = match ($is) {
                'approved'  => 'Approved',
                'rejected'  => 'Rejected',
                'cancelled' => 'Cancelled',
                default     => 'Submitted',
            };
            $verb = match ($is) {
                'approved'  => 'approved by',
                'rejected'  => 'rejected by',
                'cancelled' => 'cancelled by',
                default     => 'submitted by',
            };
            $rows   = $request->items()->count();
            $people = $request->items()->distinct()->count('employee_id');
            $reason = in_array($is, ['rejected', 'cancelled'], true) && $request->rejection_reason
                ? 'Reason: ' . $request->rejection_reason
                : null;

            $mail = null;
            if ($is === 'submitted' && $request->email_status === 'sent') {
                $mail = 'Email: ' . $this->recipientsLine($request);
            } elseif ($is === 'submitted' && $request->email_status === 'failed') {
                $mail = 'Email: could not be sent, it can be sent again from the request.';
            } elseif ($is !== 'submitted' && $this->mailThread) {
                $mail = 'Email: sent to ' . implode(', ', array_merge($this->mailThread['to'], $this->mailThread['cc'])) . '.';
            }

            $lines = array_values(array_filter([
                "Accommodation request {$request->number()} {$verb} {$byName}.",
                'Description: ' . $request->description,
                'Rows: ' . $rows . ' (' . $people . ' ' . ($people === 1 ? 'employee' : 'employees') . ')',
                'Status: ' . $status,
                $mail,
                $reason,
                $is === 'approved' && $request->approval_note ? 'Approval note: ' . $request->approval_note : null,
            ]));
            $this->postTicketNote($request, $lines, $byName, $actorId);
        } catch (\Throwable $e) {
            Log::error('Accommodation note on the ticket failed: ' . $e->getMessage());
        }
    }

    /** "sent to a@x, b@y (CC c@z)": who got the email of a request, for the ticket's chat. BCC is left out on purpose. */
    private function recipientsLine(AccommodationRequest $request): string
    {
        $line = 'sent to ' . implode(', ', (array) $request->to_emails);
        if (!empty($request->cc_emails)) {
            $line .= ' (CC ' . implode(', ', (array) $request->cc_emails) . ')';
        }

        return $line . '.';
    }

    /**
     * A Support request writes what it emailed into the room chat of its ticket, as an internal note: the staff on the
     * ticket see the trace, the customer never does. $lines are plain text lines; a link back to the request is added.
     */
    private function emailNoteOnTicket(AccommodationRequest $request, array $lines, string $byName, ?int $actorId): void
    {
        if ($request->type !== 'support' || !$request->ticket_id) {
            return;
        }
        try {
            $this->postTicketNote($request, $lines, $byName, $actorId);
        } catch (\Throwable $e) {
            Log::error('Accommodation email note on the ticket failed: ' . $e->getMessage());
        }
    }

    /**
     * One entry in the ticket's chat, staff only. When the step sent an email (whether inside the ticket's email
     * conversation or on its own) the entry IS that email: channel email, who got it, the email as sent (without
     * the personal decision links) and its Message-ID, so the ticket's next reply continues from it. It stays an
     * internal entry (the customer never sees it) and the ticket keeps pointing at the conversation it joined.
     * A step with no email (or one that failed) leaves a plain internal note.
     */
    private function postTicketNote(AccommodationRequest $request, array $lines, string $byName, ?int $actorId): void
    {
        $thread           = $this->mailThread;
        $this->mailThread = null;

        // An email entry shows only the email (the request itself is already on the ticket); a plain note has the lines.
        $html = $thread && !empty($thread['html'])
            ? $thread['html']
            : collect($lines)->map(fn ($l) => e($l))->implode('<br>') . '<br><a href="' . e(url('/accommodation/' . $request->id)) . '">Open the request</a>';

        TicketMessage::create([
            'ticket_id'           => $request->ticket_id,
            'sender_type'         => $actorId ? 'employee' : 'system',
            'sender_id'           => $actorId,
            'sender_name'         => $byName,
            'message'             => implode("\n", $lines),
            'message_html'        => $html,
            'is_internal_note'    => true,
            'channel'             => $thread ? 'email' : 'web',
            'email_message_id'    => $thread['message_id'] ?? null,
            'email_recipients'    => $thread ? array_values(array_unique(array_merge($thread['to'] ?? [], $thread['cc'] ?? []))) : null,
            'cc_emails'           => $thread && !empty($thread['cc']) ? $thread['cc'] : null,
            'is_read_by_customer' => false,
            'is_read_by_agent'    => true,
        ]);

        if (!empty($thread['conversation_id'])) {
            Ticket::where('ticket_id', $request->ticket_id)
                ->where(fn ($q) => $q->whereNull('email_thread_id')->orWhere('email_thread_id', '!=', $thread['conversation_id']))
                ->update(['email_thread_id' => $thread['conversation_id']]);
        }
    }

    /** Alamat email utama seorang karyawan: email kerja (cadangan email login), lalu email pribadi. */
    public function primaryEmailOf(int $employeeId): ?string
    {
        // Same choice as the CC copy for members (work email first), so nobody gets two different addresses.
        if ($work = ($this->workEmailsFor([$employeeId])[$employeeId] ?? null)) {
            return $work;
        }

        return DB::table('auth_users')->where('employee_id', $employeeId)->pluck('email')
            ->merge(DB::table('employee_address')->where('employee_id', $employeeId)->pluck('email_work'))
            ->merge(DB::table('employee_address')->where('employee_id', $employeeId)->pluck('email_personal'))
            ->map(fn ($e) => strtolower(trim((string) $e)))->first(fn ($e) => $e !== '');
    }

    /**
     * Kirim email keputusan (disetujui, ditolak, atau dibatalkan) dengan templat tetap. Penerima: pembuat dan
     * karyawan di baris; To dan CC asli disalin; BCC tetap BCC. Gagal kirim tidak membatalkan keputusan: hasilnya
     * dicatat di percakapan dan di email_status, supaya bisa dikirim ulang.
     */
    private function mailOutcome(AccommodationRequest $request, string $byName): void
    {
        $this->mailThread = null;
        try {
            $request->loadMissing('items');
            $outcome = self::outcomeOf($request, $byName);

            $own = collect([(int) $request->requester_id])->merge($request->items->pluck('employee_id')->map(fn ($id) => (int) $id))
                ->unique()->map(fn ($id) => $this->primaryEmailOf($id))->filter()->unique()->values()->all();
            $to  = (array) ($request->to_emails ?? []);
            $cc  = (array) ($request->cc_emails ?? []);
            $bcc = (array) ($request->bcc_emails ?? []);

            // Graph needs at least one To. A maker without an email falls back to the original recipients.
            if ($own === []) {
                $own = $to;
                $to  = [];
            }
            $ccAll  = array_values(array_diff(array_unique(array_merge($to, $cc)), $own));
            $bccAll = array_values(array_diff($bcc, $own, $ccAll));

            $result = AccommodationMailer::sendOutcome($request, $outcome, $byName, $own, $ccAll, $bccAll);
            $this->rememberMailThread($result['thread'] ?? null, $own, $ccAll);

            // The Email column now speaks about this email: failed is what offers Resend Email.
            $request->update([
                'email_status'   => $result['ok'] ? 'sent' : 'failed',
                'email_error'    => $result['ok'] ? null : $result['error'],
                'email_sent_to'  => null,
                'email_sent_at'  => $result['ok'] ? now() : $request->email_sent_at,
                'email_attempts' => $request->email_attempts + 1,
            ]);

            $this->logEvent(
                $request,
                $result['ok']
                    ? 'Decision email (' . strtolower($outcome['label']) . ') sent to ' . implode(', ', array_merge($own, $ccAll)) . '.'
                    : 'The decision email could not be sent. Reason: ' . Str::limit((string) $result['error'], 300),
                null,
                // What the email said is kept with the event, so the chat draws it as sent even after the status changes.
                $result['ok']
                    ? ['to' => $own, 'cc' => $ccAll, 'bcc' => $bccAll, 'outcome' => $outcome + ['by_id' => $request->decided_by]]
                    : null
            );
        } catch (\Throwable $e) {
            Log::error('Accommodation decision email failed: ' . $e->getMessage());
            $request->update(['email_status' => 'failed', 'email_error' => Str::limit($e->getMessage(), 300)]);
        }
    }

    /**
     * Beri tahu saat permintaan diajukan: yang ada di To diminta memutuskan, sisanya (karyawan di baris,
     * CC, BCC) hanya diberi tahu bahwa permintaan ini dibagikan ke mereka. Pembuatnya sendiri tidak diberi tahu.
     */
    private function notifySubmitted(AccommodationRequest $request, int $actorId): void
    {
        try {
            $by       = self::personName($actorId);
            $deciders = $this->employeeIdsByEmail((array) ($request->to_emails ?? []));
            $everyone = array_diff($this->participantIds($request), [$actorId]);

            foreach ($everyone as $employeeId) {
                $decides = in_array($employeeId, $deciders, true);
                $text    = "{$by} " . ($decides ? 'requested accommodation' : 'submitted accommodation request')
                    . " {$request->number()} ({$request->description})." . ($decides ? ' Waiting for your approval.' : ' It was shared with you.');

                Notification::create([
                    'employee_id'      => $employeeId,
                    'type'             => $decides ? 'accommodation_submitted' : 'accommodation_info',
                    'from_employee_id' => $actorId,
                    'from_name'        => $by,
                    'preview'          => Str::limit($text, 250),
                    'link'             => '/accommodation/' . $request->id,
                    'is_read'          => false,
                ]);
            }
        } catch (\Throwable $e) {
            Log::error('Accommodation submit notification failed: ' . $e->getMessage());
        }
    }

    // ── Percakapan ────────────────────────────────────────────────────────────

    /**
     * A reply that arrived by email to one of our accommodation emails. The email is matched by the reference
     * ("ACC-" and the request number) that every accommodation email carries, which a reply quotes back. It is
     * added to the request's conversation as a message from whoever sent it, and everyone involved is notified.
     *
     * Only people on the request count: the maker, the employees on the rows, and the addresses in To, CC and
     * BCC. Anyone else who writes the reference is ignored, so the conversation cannot be filled from outside.
     * The same email is never added twice (the inbox is read more than once).
     *
     * The request is found, in this order, by the Message-ID the reply answers (emails sent inside a ticket's
     * conversation), by the reference in the subject, and by the reference in the body.
     *
     * @param  string  $rawBody  the whole email, quoted part included (the reference sits there)
     * @param  string  $replyHtml  only what the sender wrote
     * @param  array<int,?string>  $repliedIds  the Message-IDs this email answers (In-Reply-To, References)
     * @return AccommodationRequest|null  the request it belongs to, or null when it is not a reply to one
     */
    public function recordEmailReply(string $rawBody, string $fromEmail, ?string $fromName, string $replyHtml, ?string $messageId, string $subject = '', array $repliedIds = []): ?AccommodationRequest
    {
        $from = strtolower(trim($fromEmail));
        $replyHtml = self::withoutDecisionLinks($replyHtml);
        $text = html_entity_decode(strip_tags($rawBody), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        // Our own emails come back to the mailbox when it is one of the recipients: they are not replies.
        if ($from === '' || $from === strtolower((string) config('services.microsoft_graph.sender_email'))) {
            return null;
        }
        $candidates = collect($this->mailsAnswered($repliedIds))->pluck('accommodation_request_id')
            ->map(fn ($id) => AccommodationRequest::where('status', '!=', 'draft')->find($id))
            ->merge(collect(array_merge(
                self::referencesIn($subject),
                array_reverse(self::referencesIn($text))
            ))->map(fn ($reference) => $this->byReference($reference)))
            ->filter()
            ->unique('id')
            ->values();
        if ($candidates->isEmpty()) {
            return null;
        }

        // The email may quote other requests too: the one the sender is a part of wins, newest quote first.
        $request  = null;
        $senderId = null;
        $employees = $this->employeeIdsByEmail([$from]);
        foreach ($candidates as $candidate) {
            $addresses = array_map('strtolower', array_merge((array) $candidate->to_emails, (array) $candidate->cc_emails, (array) $candidate->bcc_emails));
            $participants = $this->participantIds($candidate);
            $candidateSender = collect($employees)->first(fn ($id) => in_array($id, $participants, true));
            if (in_array($from, $addresses, true) || $candidateSender !== null) {
                $request  = $candidate;
                $senderId = $candidateSender;
                break;
            }
        }
        if (!$request) {
            return null;
        }

        if ($messageId && AccommodationMessage::where('accommodation_request_id', $request->id)->where('email_message_id', $messageId)->exists()) {
            return $request;
        }

        $plain = self::plainText($replyHtml);
        if ($plain === '') {
            return null; // nothing was written (for example only a picture or an out-of-office shell)
        }
        try {
            [$plain, $clean] = $this->prepareMessage($request, $plain, $replyHtml);
        } catch (AccommodationException $e) {
            $plain = Str::limit($plain, self::MAX_MESSAGE, '');
            $clean = null;
        }

        $name = trim((string) $fromName) !== '' ? Str::limit(trim((string) $fromName), 150, '') : $from;
        if ($senderId) {
            $name = self::personName((int) $senderId);
        }

        AccommodationMessage::create([
            'accommodation_request_id' => $request->id,
            'sender_id'                => $senderId,
            'sender_name'              => $name,
            'sender_email'             => Str::limit($from, 190, ''),
            'email_message_id'         => $messageId ? Str::limit($messageId, 255, '') : null,
            'kind'                     => 'message',
            'body'                     => $plain,
            'body_html'                => $clean,
        ]);

        try {
            foreach (array_diff($this->participantIds($request), [(int) $senderId]) as $employeeId) {
                Notification::create([
                    'employee_id'      => $employeeId,
                    'type'             => 'accommodation_message',
                    'from_employee_id' => $senderId,
                    'from_name'        => $name,
                    'preview'          => Str::limit("{$name} replied by email on accommodation {$request->number()}: " . $plain, 250),
                    'link'             => '/accommodation/' . $request->id,
                    'is_read'          => false,
                ]);
            }
        } catch (\Throwable $e) {
            Log::error('Accommodation email reply notification failed: ' . $e->getMessage());
        }

        return $request;
    }

    /**
     * The accommodation emails these Message-IDs belong to, in the order the ids are given.
     *
     * @param  array<int,?string>  $messageIds
     * @return array<int,object{accommodation_request_id:int, kind:string}>
     */
    private function mailsAnswered(array $messageIds): array
    {
        $ids = array_values(array_unique(array_filter(array_map(fn ($id) => trim((string) $id), $messageIds))));
        if ($ids === []) {
            return [];
        }
        $rows = DB::table('accommodation_mail_ids')->whereIn('message_id', $ids)->get(['message_id', 'accommodation_request_id', 'kind']);

        return collect($ids)->map(fn ($id) => $rows->firstWhere('message_id', $id))->filter()->values()->all();
    }

    /**
     * Whether an email answers one of our accommodation emails: the Message-ID it replies to is one we sent, or is a
     * staff only email entry of a ticket (an accommodation email, or an earlier reply to one). Such a reply from a
     * colleague stays out of the chat the customer sees.
     */
    public function answersStaffMail(?string $inReplyTo): bool
    {
        if (!$inReplyTo) {
            return false;
        }

        return $this->mailsAnswered([$inReplyTo]) !== []
            || TicketMessage::where('email_message_id', $inReplyTo)->where('is_internal_note', true)->where('channel', 'email')->exists();
    }

    /**
     * The request references written in a text, in order, without repeats: "RA-YYMMXXXX", and "ACC-number" as
     * emails carried before the number changed.
     *
     * @return array<int,string>
     */
    private static function referencesIn(string $text): array
    {
        preg_match_all('/\b(?:RA-\d{8}|ACC-\d{4,12})\b/', $text, $found);

        return array_values(array_unique($found[0]));
    }

    /** The submitted or decided request a reference points to. An old reference also matches the number before renumbering. */
    private function byReference(string $reference): ?AccommodationRequest
    {
        [$prefix, $number] = explode('-', $reference, 2);

        return AccommodationRequest::where('status', '!=', 'draft')
            ->where(function ($q) use ($prefix, $number) {
                $q->where('request_number', $number);
                if ($prefix === 'ACC') {
                    $q->orWhere('legacy_number', $number);
                }
            })
            ->first();
    }

    /**
     * A reply usually quotes the email it answers, and that email holds its reader's personal Approve and Reject
     * link. The link must not reach a conversation other people read. Also catches a link a mail scanner rewrote
     * with the address percent encoded inside it.
     */
    public static function withoutDecisionLinks(string $html): string
    {
        return preg_replace('~https?://[^\s"\'<>]*accommodation(?:/|%2F)reply(?:/|%2F)[^\s"\'<>]*~i', '[decision link removed]', $html) ?? '';
    }

    /**
     * A bounce report (the mail system saying an address could not be reached) for an accommodation email: the request is
     * marked as failed so the maker sees it and can resend with the right address (the request email while it waits for a
     * reply, the decision email afterwards). When the report names an address of the request, only that one is sent to
     * again and the links already delivered keep working. A bounced chat message does not fail the request.
     * Returns the request, or null when the report does not belong to one.
     *
     * @param  string|null  $inReplyTo  the Message-ID the report is about, when it says
     * @param  array<int,string>  $failedHeader  addresses of the X-Failed-Recipients header
     */
    public function markEmailBounced(string $rawBody, string $subject = '', ?string $inReplyTo = null, array $failedHeader = []): ?AccommodationRequest
    {
        $text = html_entity_decode(strip_tags($rawBody), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $mail = $this->mailsAnswered([$inReplyTo])[0] ?? null;

        $request = $mail ? AccommodationRequest::where('status', '!=', 'draft')->find($mail->accommodation_request_id) : null;
        if (!$request) {
            foreach (array_merge(self::referencesIn($subject), self::referencesIn($text)) as $reference) {
                if ($request = $this->byReference($reference)) {
                    break;
                }
            }
        }
        if (!$request) {
            return null;
        }

        $lower = fn (array $list) => array_values(array_filter(array_map(fn ($a) => strtolower(trim((string) $a)), $list)));
        $to    = $lower((array) $request->to_emails);
        $maker = $this->primaryEmailOf((int) $request->requester_id);
        $copy  = $lower(array_merge((array) $request->cc_emails, (array) $request->bcc_emails, [$maker]));
        $known = array_values(array_unique(array_merge($to, $copy)));
        $bad   = $this->bouncedAddresses($text, $known, $lower($failedHeader));

        if ($mail && $mail->kind === 'chat') {
            $this->logEvent($request, 'A chat email could not be delivered' . ($bad ? ' to ' . implode(', ', $bad) : '') . '.');

            return $request;
        }

        $sentTo = null; // unknown which address bounced: a resend goes to everyone
        if ($bad !== [] && $request->status === 'submitted') {
            $before = $request->email_sent_to ?: array_merge($to, ['copy']);
            $sentTo = array_values(array_filter($before, fn ($label) => $label === 'copy'
                ? array_intersect($bad, $copy) === []
                : !in_array(strtolower((string) $label), $bad, true)));
        }
        $request->update([
            'email_status'  => 'failed',
            'email_error'   => $bad !== []
                ? Str::limit('The mail system could not deliver to ' . implode(', ', $bad) . '. Correct the address if needed and resend.', 300)
                : 'The mail system reported that an address could not be reached. Check the addresses and resend.',
            'email_sent_to' => $sentTo,
        ]);

        return $request;
    }

    /**
     * Which of the request's addresses a bounce report is about: the X-Failed-Recipients header, else the addresses the
     * report names as failed, else every address of the request it mentions.
     *
     * @param  array<int,string>  $known
     * @param  array<int,string>  $failedHeader
     * @return array<int,string>
     */
    private function bouncedAddresses(string $text, array $known, array $failedHeader): array
    {
        if ($bad = array_values(array_intersect($failedHeader, $known))) {
            return $bad;
        }
        $text = strtolower($text);
        preg_match_all('/(?:your message to|delivery has failed to these recipients[^@]{0,120}?|final-recipient:\s*rfc822;)\s*<?([a-z0-9._%+\-]+@[a-z0-9.\-]+\.[a-z]{2,})/', $text, $named);
        if ($bad = array_values(array_unique(array_intersect($named[1], $known)))) {
            return $bad;
        }

        return array_values(array_filter($known, fn ($address) => (bool) preg_match(
            '/(?<![a-z0-9._%+\-])' . preg_quote($address, '/') . '(?![a-z0-9\-]|\.[a-z])/',
            $text
        )));
    }

    // ── Pengingat ─────────────────────────────────────────────────────────────

    /**
     * Remind the approvers of requests that are still waiting: once when nobody answered for REMIND_AFTER_DAYS days, and
     * once more when the links stop working within EXPIRY_WARNING_DAYS days. Run daily (accommodation:remind). A request
     * whose email failed, or whose links already expired, is left to the maker. Returns how many reminders were sent.
     */
    public function remindWaiting(): int
    {
        $waiting = AccommodationRequest::where('status', 'submitted')
            ->where('email_status', 'sent')
            ->whereNotNull('email_sent_at')
            ->where('decision_expires_at', '>', now())
            ->orderBy('id')
            ->get();

        $sent = 0;
        foreach ($waiting as $request) {
            $expiring = $request->expiry_reminder_sent_at === null
                && $request->decision_expires_at->lte(now()->addDays(self::EXPIRY_WARNING_DAYS));
            $quiet = !$expiring
                && $request->reminder_sent_at === null && $request->expiry_reminder_sent_at === null
                && $request->email_sent_at->lte(now()->subDays(self::REMIND_AFTER_DAYS));
            if (!$expiring && !$quiet) {
                continue;
            }

            // Claimed first, so two runs at once never send the same reminder twice.
            $column  = $expiring ? 'expiry_reminder_sent_at' : 'reminder_sent_at';
            $claimed = AccommodationRequest::whereKey($request->id)->where('status', 'submitted')->whereNull($column)->update([$column => now()]);
            if (!$claimed) {
                continue;
            }
            try {
                $ok = $this->sendReminder($request->fresh(), $expiring);
            } catch (\Throwable $e) {
                Log::error('Accommodation reminder failed: ' . $e->getMessage(), ['accommodation_request_id' => $request->id]);
                $ok = false;
            }
            if ($ok) {
                $sent++;
            } else {
                AccommodationRequest::whereKey($request->id)->update([$column => null]); // tried again on the next run
            }
        }

        return $sent;
    }

    /** One reminder email to everybody in To who can still decide, each with a new link; the links sent before keep working. */
    private function sendReminder(AccommodationRequest $request, bool $expiring): bool
    {
        $links   = [];
        $linkIds = [];
        foreach ((array) $request->to_emails as $address) {
            if ($this->blockedReason($request, $address)) {
                continue;
            }
            $token             = Str::random(48);
            $linkIds[$address] = $request->replyLinks()->create(['email' => $address, 'token_hash' => hash('sha256', $token)])->id;
            $links[$address]   = $this->replyUrl($token);
        }
        if ($links === []) {
            return false;
        }

        $until  = $request->decision_expires_at->format('d M Y');
        $note   = $expiring
            ? "Reminder: this request is still waiting for your reply and the Approve and Reject link stops working on {$until}."
            : "Reminder: this request is still waiting for your reply. The link works until {$until}.";
        $byName = self::personName((int) $request->requester_id);
        $result = AccommodationMailer::send($request, $links, $byName, array_keys($links), null, null, $note);

        foreach (array_diff(array_keys($linkIds), $result['sent'] ?? []) as $unsent) {
            $request->replyLinks()->whereKey($linkIds[$unsent])->delete();
        }
        if (empty($result['sent'])) {
            return false;
        }
        $this->rememberMailThread($result['thread'] ?? null, array_keys($links));
        $this->logEvent($request, ($expiring ? 'Link expiry reminder sent to ' : 'Reminder sent to ') . implode(', ', $result['sent']) . '.');
        $this->notifyReminder($request, $result['sent'], $expiring, $until);
        $this->emailNoteOnTicket(
            $request,
            ["Accommodation request {$request->number()}: a reminder was sent to " . implode(', ', $result['sent']) . '.'],
            'EcoSystem',
            null
        );

        return true;
    }

    /** In the app: the approvers are asked again, and the maker hears when the links are about to stop working. */
    private function notifyReminder(AccommodationRequest $request, array $addresses, bool $expiring, string $until): void
    {
        try {
            $people = array_values(array_unique($this->employeeIdsByEmail($addresses)));
            $text   = "Accommodation request {$request->number()} ({$request->description}) is still waiting for your approval. The link in the email works until {$until}.";
            $rows   = array_map(fn ($id) => [$id, 'accommodation_submitted', $text], $people);
            if ($expiring && !in_array((int) $request->requester_id, $people, true)) {
                $rows[] = [(int) $request->requester_id, 'accommodation_info',
                    "Your accommodation request {$request->number()} ({$request->description}) has no reply yet. The link in the email stops working on {$until}."];
            }

            foreach ($rows as [$employeeId, $type, $preview]) {
                Notification::create([
                    'employee_id'      => $employeeId,
                    'type'             => $type,
                    'from_employee_id' => null,
                    'from_name'        => 'EcoSystem',
                    'preview'          => Str::limit($preview, 250),
                    'link'             => '/accommodation/' . $request->id,
                    'is_read'          => false,
                ]);
            }
        } catch (\Throwable $e) {
            Log::error('Accommodation reminder notification failed: ' . $e->getMessage());
        }
    }

    /**
     * Tulis pesan atau internal note pada permintaan. Pemohon dan manager boleh menulis setelah permintaan
     * diajukan, juga sesudah diputuskan. Draft belum punya percakapan. Siapa yang boleh membuka permintaan
     * diperiksa oleh pemanggil.
     *
     * Pesan boleh berformat: $html adalah HTML dari editor. Ia disaring di sini (browser tidak dipercaya),
     * lalu versi teks biasanya disimpan di body untuk notifikasi dan batas panjang. Tanpa $html, $body
     * dipakai apa adanya sebagai teks biasa.
     *
     * @param  string  $kind  message (pesan biasa, tanpa email) atau note (internal note)
     * @throws AccommodationException
     */
    public function postMessage(AccommodationRequest $request, int $senderId, string $body, ?string $html = null, string $kind = 'message', ?int $replyToId = null): AccommodationMessage
    {
        if (!in_array($kind, ['message', 'note'], true)) {
            throw new AccommodationException('Unknown message type.');
        }
        [$plain, $clean] = $this->prepareMessage($request, $body, $html);
        $reply = $this->replyTarget($request, $replyToId);

        $message = AccommodationMessage::create([
            'accommodation_request_id' => $request->id,
            'sender_id'                => $senderId,
            'reply_to_id'              => $reply?->id,
            'kind'                     => $kind,
            'body'                     => $plain,
            'body_html'                => $clean,
        ]);

        if ($kind === 'note') {
            $this->copyNoteToTicket($request, $message);
        }

        return $message;
    }

    /**
     * An internal note of a Support request is also an internal note on its ticket (staff only, never the
     * customer). The copy is remembered so editing or deleting the note does the same there. A failure never
     * undoes the note.
     */
    private function copyNoteToTicket(AccommodationRequest $request, AccommodationMessage $note): void
    {
        if ($request->type !== 'support' || !$request->ticket_id) {
            return;
        }
        try {
            $copy = TicketMessage::create([
                'ticket_id'           => $request->ticket_id,
                'sender_type'         => 'employee',
                'sender_id'           => $note->sender_id,
                'sender_name'         => self::personName((int) $note->sender_id),
                'is_internal_note'    => true,
                'channel'             => 'web',
                'is_read_by_customer' => false,
                'is_read_by_agent'    => true,
            ] + $this->noteCopyContent($request, $note));

            $note->update(['ticket_message_id' => $copy->id]);
        } catch (\Throwable $e) {
            Log::error('Accommodation internal note could not be copied to the ticket: ' . $e->getMessage());
        }
    }

    /** @return array{message:string,message_html:string} the words of the ticket copy of a note */
    private function noteCopyContent(AccommodationRequest $request, AccommodationMessage $note): array
    {
        $title = "Accommodation request {$request->number()}, internal note";

        return [
            'message'      => $title . ":\n" . $note->body,
            'message_html' => '<p><a href="' . e(url('/accommodation/' . $request->id)) . '">' . e($title) . '</a></p>'
                . ($note->body_html ?: '<p>' . nl2br(e($note->body), false) . '</p>'),
        ];
    }

    /** The ticket copy of a note, if it has one. */
    private function ticketCopyOf(AccommodationRequest $request, AccommodationMessage $note): ?TicketMessage
    {
        return $note->ticket_message_id && $request->ticket_id
            ? TicketMessage::where('ticket_id', $request->ticket_id)->find($note->ticket_message_id)
            : null;
    }

    /**
     * Kirim pesan lewat email ke To, CC, dan BCC (seperti Send via Email di ticket), lalu simpan di
     * percakapan. Email dikirim lebih dulu: bila gagal, tidak ada pesan yang tersimpan, jadi pengirim
     * tahu dan bisa mencoba lagi. Alamat yang tidak diberikan memakai alamat permintaan.
     *
     * @param  array<int,string>|null  $to
     * @param  array<int,string>|null  $cc
     * @param  array<int,string>|null  $bcc
     * @throws AccommodationException
     */
    public function postEmailMessage(AccommodationRequest $request, int $senderId, string $senderName, string $body, ?string $html, ?array $to, ?array $cc, ?array $bcc, ?int $replyToId = null): AccommodationMessage
    {
        [$plain, $clean] = $this->prepareMessage($request, $body, $html);
        $reply = $this->replyTarget($request, $replyToId);

        $finalTo  = $this->cleanTo($to ?? ($request->to_emails ?? []));
        $finalCc  = $this->cleanCc($cc ?? ($request->cc_emails ?? []), $finalTo);
        $finalBcc = $this->cleanBcc($bcc ?? ($request->bcc_emails ?? []), $finalTo, $finalCc);

        // The shared mailbox is not an open relay: an address must already be on the request or belong to someone in the system.
        $known   = array_map('strtolower', array_merge((array) $request->to_emails, (array) $request->cc_emails, (array) $request->bcc_emails));
        $unknown = array_values(array_filter(array_merge($finalTo, $finalCc, $finalBcc), fn ($a) => !in_array($a, $known, true)));
        if ($unknown) {
            $inSystem = DB::table('auth_users')->whereIn(DB::raw('LOWER(email)'), $unknown)->pluck('email')->map(fn ($e) => strtolower($e))->all();
            $outside  = array_values(array_diff($unknown, $inSystem, $this->knownWorkAddresses($unknown)));
            if ($outside) {
                throw new AccommodationException('You can only email addresses that are already on this request or belong to a user of the system: ' . implode(', ', $outside) . '.');
            }
        }

        $quoted = null;
        if ($reply) {
            $reply->loadMissing('sender.basicData');
            $quoted = [
                'name' => $reply->sender?->basicData?->full_name ?? ($reply->sender_id ? 'EMP#' . $reply->sender_id : 'System'),
                'text' => Str::limit($reply->body, 200),
            ];
        }

        $result = AccommodationMailer::sendMessage($request, $senderName, $clean ?? nl2br(e($plain)), $finalTo, $finalCc, $finalBcc, $quoted);
        $this->rememberMailThread($result['thread'] ?? null, $finalTo, $finalCc);
        if (!$result['ok']) {
            throw new AccommodationException('The email could not be sent, so the message was not added. ' . $result['error']);
        }

        $message = AccommodationMessage::create([
            'accommodation_request_id' => $request->id,
            'sender_id'                => $senderId,
            'reply_to_id'              => $reply?->id,
            'kind'                     => 'message',
            'body'                     => $plain,
            'body_html'                => $clean,
            'recipients'               => ['to' => $finalTo, 'cc' => $finalCc, 'bcc' => $finalBcc],
        ]);

        // On a Support request the email also lands in the ticket's room chat (staff only), with the words that were sent.
        $this->emailNoteOnTicket($request, array_merge(
            ["Accommodation request {$request->number()}: email from {$senderName} to " . implode(', ', $finalTo) . ($finalCc ? ' (CC ' . implode(', ', $finalCc) . ')' : '') . '.'],
            preg_split('/\R/u', Str::limit($plain, 1000)) ?: []
        ), $senderName, $senderId);

        return $message;
    }

    /**
     * Ubah isi internal note sendiri. Seperti di ticket: hanya note (pesan email sudah terkirim), hanya
     * pembuatnya, dan hanya dalam NOTE_EDIT_MINUTES menit.
     *
     * @throws AccommodationException
     */
    public function editNote(AccommodationRequest $request, int $messageId, int $actorId, string $body, ?string $html): AccommodationMessage
    {
        $note = $this->noteOf($request, $messageId);
        if ((int) $note->sender_id !== $actorId) {
            throw new AccommodationException('You can only edit your own notes.', 403);
        }
        if ($this->noteWindowClosed($note)) {
            throw new AccommodationException('Notes can only be edited within ' . self::NOTE_EDIT_MINUTES . ' minutes of posting.', 403);
        }

        [$plain, $clean] = $this->prepareMessage($request, $body, $html);
        $note->update(['body' => $plain, 'body_html' => $clean, 'edited_at' => now()]);
        try {
            $this->ticketCopyOf($request, $note)?->update($this->noteCopyContent($request, $note) + ['edited_at' => now()]);
        } catch (\Throwable $e) {
            Log::error('Accommodation note edit did not reach the ticket: ' . $e->getMessage());
        }

        return $note;
    }

    /**
     * Hapus internal note: pembuatnya dalam NOTE_EDIT_MINUTES menit, atau manager kapan saja. Barisnya
     * tetap ada dengan isi disembunyikan, supaya balasan yang mengutipnya tetap masuk akal.
     *
     * @throws AccommodationException
     */
    public function deleteNote(AccommodationRequest $request, int $messageId, int $actorId, bool $manager): AccommodationMessage
    {
        $note = $this->noteOf($request, $messageId);
        $own  = (int) $note->sender_id === $actorId;
        if (!$manager && !$own) {
            throw new AccommodationException('You can only delete your own notes.', 403);
        }
        if (!$manager && $this->noteWindowClosed($note)) {
            throw new AccommodationException('Notes can only be deleted within ' . self::NOTE_EDIT_MINUTES . ' minutes of posting.', 403);
        }

        $note->update(['is_deleted' => true]);
        try {
            $this->ticketCopyOf($request, $note)?->update(['is_deleted' => true]);
        } catch (\Throwable $e) {
            Log::error('Accommodation note delete did not reach the ticket: ' . $e->getMessage());
        }

        return $note;
    }

    /** True once the edit and delete window of a note has passed. */
    public function noteWindowClosed(AccommodationMessage $note): bool
    {
        return $note->created_at === null || $note->created_at->copy()->addMinutes(self::NOTE_EDIT_MINUTES)->isPast();
    }

    /** @throws AccommodationException */
    private function noteOf(AccommodationRequest $request, int $messageId): AccommodationMessage
    {
        $note = AccommodationMessage::where('accommodation_request_id', $request->id)
            ->where('kind', 'note')
            ->find($messageId);
        if (!$note) {
            throw new AccommodationException('Note not found.', 404);
        }
        if ($note->is_deleted) {
            throw new AccommodationException('This note was deleted.', 422);
        }

        return $note;
    }

    /** The message a new one replies to: same request, a person's message or note, not deleted. */
    private function replyTarget(AccommodationRequest $request, ?int $replyToId): ?AccommodationMessage
    {
        if (!$replyToId) {
            return null;
        }
        $target = AccommodationMessage::where('accommodation_request_id', $request->id)
            ->whereIn('kind', ['message', 'note'])
            ->where('is_deleted', false)
            ->find($replyToId);
        if (!$target) {
            throw new AccommodationException('The message you reply to is not available.');
        }

        return $target;
    }

    /**
     * Teks biasa dan HTML bersih dari apa yang dikirim editor, dengan semua aturan pesan.
     *
     * @return array{0: string, 1: ?string}
     * @throws AccommodationException
     */
    private function prepareMessage(AccommodationRequest $request, string $body, ?string $html): array
    {
        $cleanHtml = null;
        if ($html !== null && trim($html) !== '') {
            // A chat message has no pictures (they would only bloat it): drop them before cleaning.
            $cleanHtml = trim(MessageHtmlSanitizerService::sanitize(preg_replace(['~<p>\s*<img\b[^>]*>\s*</p>~i', '~<img\b[^>]*>~i'], '', $html) ?? $html));
            $body      = self::plainText($cleanHtml);
            if (mb_strlen($cleanHtml) > self::MAX_MESSAGE_HTML) {
                throw new AccommodationException('This message is too long.');
            }
            if ($body === '') {
                $cleanHtml = null; // only empty tags or an image: nothing to say
            }
        }

        $body = trim($body);
        if ($body === '') {
            throw new AccommodationException('Write a message first.');
        }
        if (mb_strlen($body) > self::MAX_MESSAGE) {
            throw new AccommodationException('A message can hold at most ' . self::MAX_MESSAGE . ' characters.');
        }
        if ($request->status === 'draft') {
            throw new AccommodationException('Submit the request first. A draft has no conversation.');
        }

        return [$body, $cleanHtml];
    }

    /** Teks biasa dari HTML editor: tiap paragraf, baris, dan butir daftar jadi satu baris. */
    public static function plainText(string $html): string
    {
        $text = preg_replace('~<\s*br\s*/?>|</\s*(p|div|li|h[1-6]|blockquote|tr)\s*>~i', "\n", $html) ?? $html;
        $text = html_entity_decode(strip_tags($text), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $text = preg_replace('/[ \t\x{00A0}]+/u', ' ', $text) ?? $text;
        $text = preg_replace("/\n{3,}/", "\n\n", $text) ?? $text;

        return trim($text);
    }

    /** Catatan sistem pada percakapan. $actorId kosong untuk kejadian yang bukan perbuatan orang. */
    /** Full name for an email closing line; the id itself if the employee has no name on file. */
    public static function personName(int $employeeId): string
    {
        return Employee::with('basicData')->find($employeeId)?->basicData?->full_name ?? ('EMP#' . $employeeId);
    }

    /** @param array<string,mixed>|null $recipients  who got the email this event is about: to, cc, bcc and, for a decision email, its outcome */
    private function logEvent(AccommodationRequest $request, string $text, ?int $actorId = null, ?array $recipients = null): void
    {
        AccommodationMessage::create([
            'accommodation_request_id' => $request->id,
            'sender_id'                => $actorId,
            'kind'                     => 'event',
            'body'                     => $text,
            'recipients'               => $recipients,
        ]);
    }

    /**
     * The words of the decision email (approved, rejected or cancelled): the title, who did it, when and why.
     * The email and the Accommodation chat both draw it, so they always say the same.
     *
     * @return array{label:string,tone:string,by:string,at:string,reason:?string,note:?string}
     */
    public static function outcomeOf(AccommodationRequest $request, string $byName, ?Carbon $at = null): array
    {
        $approved = $request->status === 'approved';
        $cancel   = $request->status === 'cancelled';

        return [
            'label'  => $approved ? 'Approved' : ($cancel ? 'Cancelled' : 'Rejected'),
            'tone'   => $approved ? 'ok' : 'bad',
            'by'     => $byName,
            'at'     => ($request->decided_at ?? $at ?? now())->format('d M Y, H:i'),
            'reason' => $approved ? null : $request->rejection_reason,
            'note'   => $approved ? $request->approval_note : null,
        ];
    }

    /**
     * What a "Decision email (...)" event really sent. It is kept with the event, so cancelling an approved request
     * later adds a second email to the chat and leaves the approval one alone. Events written before it was kept are
     * worked out from the history: the only status a decided request can still change from is approved to cancelled.
     *
     * @return array{label:string,tone:string,by:string,at:string,reason:?string,note:?string,by_id:?int}
     */
    public function sentOutcome(AccommodationRequest $request, AccommodationMessage $event): array
    {
        if (!empty($event->recipients['outcome'])) {
            return $event->recipients['outcome'];
        }

        if ($request->status !== 'cancelled' || !str_starts_with($event->body, 'Decision email (approved)')) {
            return self::outcomeOf($request, $this->deciderName($request), $event->created_at) + ['by_id' => $request->decided_by];
        }

        $approval = $request->messages()->where('kind', 'event')->where('id', '<', $event->id)
            ->where(fn ($q) => $q->where('body', 'like', 'approved the request%')
                ->orWhere('body', 'like', '% approved the request from the email link%'))
            ->orderByDesc('id')->first();

        $byId = $approval?->sender_id;
        $by   = 'EcoSystem';
        if ($byId) {
            $by = self::personName((int) $byId);
        } elseif ($approval) {
            $address = Str::before($approval->body, ' approved the request');
            $known   = $this->employeeIdsByEmail([$address])[0] ?? null;
            $by      = $known ? self::personName((int) $known) : $address;
        }

        return [
            'label'  => 'Approved',
            'tone'   => 'ok',
            'by'     => $by,
            'at'     => ($approval?->created_at ?? $event->created_at)->format('d M Y, H:i'),
            'reason' => null,
            'note'   => $request->approval_note,
            'by_id'  => $byId,
        ];
    }

    // ── Approver ──────────────────────────────────────────────────────────────

    /**
     * Karyawan aktif yang memegang accommodation.approve lewat Menu Access.
     * EC Administrator selalu punya semua izin, jadi hanya dipakai bila tidak ada role lain.
     *
     * @return Collection<int, Employee>
     */
    public function approvers(): Collection
    {
        $adminRoleId = MenuRegistrar::adminRoleId();

        $roleIds = DB::table('role_menu')
            ->join('menu', 'menu.id', '=', 'role_menu.menu_id')
            ->where('menu.slug', self::APPROVE_SLUG)
            ->where('menu.is_active', true)
            ->where('role_menu.can_view', true)
            ->pluck('role_menu.role_id')
            ->map(fn ($id) => (int) $id);

        $others = $roleIds->reject(fn ($id) => $id === $adminRoleId)->values()->all();
        $use    = $others ?: $roleIds->all();

        if (empty($use)) {
            return collect();
        }

        return Employee::withAnyRole($use)->where('is_active', true)->get();
    }

    // ── Validasi isi ──────────────────────────────────────────────────────────

    /**
     * Karyawan yang ada di baris permintaan otomatis masuk CC dengan email kerjanya (cadangan: email login),
     * kecuali pembuatnya sendiri, alamat yang sudah ada di To atau BCC, dan yang tidak punya email. Hanya
     * ditambahkan selama CC masih muat; sisanya tetap diberi notifikasi dan email keputusan sebagai member.
     *
     * @param  array<int,string>  $cc
     * @param  array<int,string>  $to
     * @param  array<int,string>  $rawBcc
     * @param  array<int,array<string,mixed>>  $items
     * @return array<int,string>
     */
    private function withMemberCopies(array $cc, array $to, array $rawBcc, array $items, ?int $requesterId): array
    {
        $ids = collect($items)->pluck('employee_id')->map(fn ($id) => (int) $id)->unique()
            ->reject(fn ($id) => $id === (int) $requesterId)->values()->all();
        if ($ids === []) {
            return $cc;
        }

        $taken = collect(array_merge($to, $cc, $rawBcc))->map(fn ($e) => strtolower(trim((string) $e)))->all();
        foreach ($this->workEmailsFor($ids) as $email) {
            if (count($cc) >= self::MAX_CC) {
                break;
            }
            if (!in_array($email, $taken, true)) {
                $cc[]    = $email;
                $taken[] = $email;
            }
        }

        return $cc;
    }

    /**
     * Email kerja tiap karyawan (alamat primary lebih dulu), cadangannya email login. Karyawan tanpa email dilewati.
     *
     * @param  array<int,int>  $employeeIds
     * @return array<int,string>  employee id => email huruf kecil, mengikuti urutan $employeeIds
     */
    public function workEmailsFor(array $employeeIds): array
    {
        $work = DB::table('employee_address')->whereIn('employee_id', $employeeIds)->orderByDesc('is_primary')->orderBy('address_id')
            ->get(['employee_id', 'email_work'])->groupBy('employee_id')
            ->map(fn ($rows) => $rows->pluck('email_work')->map(fn ($e) => strtolower(trim((string) $e)))->first(fn ($e) => $e !== ''));
        $login = DB::table('auth_users')->whereIn('employee_id', $employeeIds)->get(['employee_id', 'email'])->groupBy('employee_id')
            ->map(fn ($rows) => $rows->pluck('email')->map(fn ($e) => strtolower(trim((string) $e)))->first(fn ($e) => $e !== ''));

        $out = [];
        foreach ($employeeIds as $id) {
            $email = $work->get($id) ?: $login->get($id);
            if ($email && filter_var($email, FILTER_VALIDATE_EMAIL)) {
                $out[$id] = $email;
            }
        }

        return $out;
    }

    /**
     * Periksa isi permintaan dan kembalikan nilai yang sudah dirapikan.
     *
     * @return array{items:array<int,array<string,mixed>>, attributes:array<string,mixed>}
     * @throws AccommodationException
     */
    private function validated(array $data, ?int $requesterId = null): array
    {
        $items = $this->cleanItems($data['items'] ?? []);

        $type = $data['type'] ?? '';
        if (!in_array($type, ['support', 'project'], true)) {
            throw new AccommodationException('Choose a type: support or project.');
        }

        $ticketId  = null;
        $projectId = null;
        if ($type === 'support') {
            $ticket = isset($data['ticket_id']) ? Ticket::find($data['ticket_id']) : null;
            if (!$ticket) {
                throw new AccommodationException('The selected ticket was not found.');
            }
            if (in_array($ticket->status, self::CLOSED_TICKET_STATUSES, true)) {
                throw new AccommodationException('The selected ticket is closed or cancelled.');
            }
            $ticketId = (int) $ticket->ticket_id;
        } else {
            $project = isset($data['delivery_project_id']) ? DeliveryProject::find($data['delivery_project_id']) : null;
            if (!$project) {
                throw new AccommodationException('The selected project was not found.');
            }
            if ($project->is_closed || $project->category === 'Closed') {
                throw new AccommodationException('The selected project is closed.');
            }
            $projectId = (int) $project->id;
        }

        $to  = $this->cleanTo((array) ($data['to_emails'] ?? []));
        $this->assertDeciders($to);
        $cc  = $this->cleanCc($data['cc_emails'] ?? [], $to);
        $cc  = $this->withMemberCopies($cc, $to, (array) ($data['bcc_emails'] ?? []), $items, $requesterId);
        $bcc = $this->cleanBcc($data['bcc_emails'] ?? [], $to, $cc);

        $description = trim((string) preg_replace('/\s+/u', ' ', (string) ($data['description'] ?? '')));
        if ($description === '') {
            throw new AccommodationException('Description is required.');
        }

        return [
            'items'      => $items,
            'attributes' => [
                'type'                => $type,
                'ticket_id'           => $ticketId,
                'delivery_project_id' => $projectId,
                'description'         => Str::limit($description, 200, ''),
                'notes'               => trim((string) ($data['notes'] ?? '')) ?: null,
                'to_emails'           => $to,
                'cc_emails'           => $cc ?: null,
                'bcc_emails'          => $bcc ?: null,
            ],
        ];
    }

    /**
     * Rapikan dan periksa baris karyawan. Tiap baris: satu karyawan, satu jenis.
     *
     * - plane dan train butuh asal (leave from) dan tujuan; tanggal selesai boleh sama dengan mulai.
     * - hotel tidak punya asal; tanggal selesai harus setelah mulai (minimal satu malam).
     * - tanggal mulai tidak boleh sudah lewat.
     *
     * @param  array<int,array<string,mixed>>  $rows
     * @return array<int,array<string,mixed>>
     *
     * @throws AccommodationException
     */
    private function cleanItems(array $rows): array
    {
        $rows = array_values($rows);
        if (!$rows) {
            throw new AccommodationException('Add at least one employee row.');
        }
        if (count($rows) > self::MAX_ITEMS) {
            throw new AccommodationException('A request can hold at most ' . self::MAX_ITEMS . ' rows.');
        }

        $active = Employee::whereIn('employee_id', collect($rows)->pluck('employee_id')->filter()->map(fn ($v) => (int) $v)->unique()->all())
            ->where('is_active', true)
            ->pluck('employee_id')
            ->map(fn ($v) => (int) $v)
            ->all();
        $today = now()->startOfDay();

        $clean = [];
        foreach ($rows as $i => $row) {
            $n    = $i + 1;
            $type = (string) ($row['accommodation_type'] ?? '');

            if (!isset(AccommodationItem::TYPES[$type])) {
                throw new AccommodationException("Row {$n}: choose plane, train or hotel.");
            }
            $employeeId = (int) ($row['employee_id'] ?? 0);
            if (!in_array($employeeId, $active, true)) {
                throw new AccommodationException("Row {$n}: the selected employee was not found or is not active.");
            }

            $start  = Carbon::parse($row['start_date'])->startOfDay();
            $finish = Carbon::parse($row['finish_date'])->startOfDay();
            if ($start->lt($today)) {
                throw new AccommodationException("Row {$n}: start date cannot be in the past.");
            }
            if ($start->gt($today->copy()->addYears(2)) || $finish->gt($start->copy()->addYear())) {
                throw new AccommodationException("Row {$n}: the dates are too far ahead, or the stay is longer than one year.");
            }
            if ($type === 'hotel' && $finish->lte($start)) {
                throw new AccommodationException("Row {$n}: finish date must be after start date, so a hotel stay covers at least one night.");
            }
            if ($type !== 'hotel' && $finish->lt($start)) {
                throw new AccommodationException("Row {$n}: finish date cannot be before start date.");
            }

            $destination = trim((string) ($row['destination'] ?? ''));
            if ($destination === '') {
                throw new AccommodationException("Row {$n}: destination is required.");
            }
            $leaveFrom = trim((string) ($row['leave_from'] ?? ''));
            if ($type !== 'hotel' && $leaveFrom === '') {
                throw new AccommodationException("Row {$n}: leave from is required for plane and train.");
            }

            $clean[] = [
                'employee_id'        => $employeeId,
                'accommodation_type' => $type,
                'start'              => $start,
                'finish'             => $finish,
                'attributes'         => [
                    'employee_id'        => $employeeId,
                    'accommodation_type' => $type,
                    'start_date'         => $start->toDateString(),
                    'finish_date'        => $finish->toDateString(),
                    'leave_from'         => $type === 'hotel' ? null : Str::limit($leaveFrom, 200, ''),
                    'destination'        => Str::limit($destination, 200, ''),
                    'notes'              => Str::limit(trim((string) ($row['notes'] ?? '')), 500, '') ?: null,
                ],
            ];
        }

        return $clean;
    }

    /** Ganti seluruh baris permintaan dengan yang baru (dipakai saat membuat dan mengedit draft). */
    private function replaceItems(AccommodationRequest $request, array $items): void
    {
        $request->items()->delete();
        foreach ($items as $item) {
            $request->items()->create($item['attributes']);
        }
    }

    /** Kunci baris karyawan yang terlibat (urut, supaya dua permintaan bersamaan tidak saling menunggu). */
    private function lockEmployees(array $items): void
    {
        $ids = collect($items)->pluck('employee_id')->unique()->sort()->values()->all();
        Employee::whereIn('employee_id', $ids)->orderBy('employee_id')->lockForUpdate()->get();
    }

    /**
     * Malam hotel yang tumpang tindih untuk karyawan yang sama: di antara baris permintaan ini sendiri,
     * dan dengan permintaan lain yang diajukan atau disetujui. Draft dan yang ditolak tidak dihitung.
     * Pesawat dan kereta tidak diperiksa.
     *
     * @param  array<int,array<string,mixed>>  $items  hasil cleanItems()
     *
     * @throws AccommodationException
     */
    private function assertNoHotelOverlap(array $items, ?int $exceptRequestId = null): void
    {
        $hotels = array_values(array_filter($items, fn ($i) => $i['accommodation_type'] === 'hotel'));

        foreach ($hotels as $a => $first) {
            foreach (array_slice($hotels, $a + 1, null, true) as $second) {
                if ($first['employee_id'] === $second['employee_id'] && $first['start']->lt($second['finish']) && $first['finish']->gt($second['start'])) {
                    throw new AccommodationException('Two hotel rows of the same employee overlap in this request.');
                }
            }

            $overlap = AccommodationItem::where('employee_id', $first['employee_id'])
                ->where('accommodation_type', 'hotel')
                ->whereHas('request', function ($q) use ($exceptRequestId) {
                    $q->whereIn('status', ['submitted', 'approved'])
                        ->when($exceptRequestId, fn ($q2) => $q2->where('id', '!=', $exceptRequestId));
                })
                ->whereDate('start_date', '<', $first['finish'])
                ->whereDate('finish_date', '>', $first['start'])
                ->exists();

            if ($overlap) {
                throw new AccommodationException(
                    'An employee already has a hotel request that overlaps these dates (waiting or approved).'
                );
            }
        }
    }

    /**
     * Kunci permintaan dan pastikan ini draft milik $actorId.
     *
     * @throws AccommodationException
     */
    private function lockOwnDraft(AccommodationRequest $request, int $actorId, string $verb): AccommodationRequest
    {
        $locked = AccommodationRequest::whereKey($request->id)->lockForUpdate()->firstOrFail();

        if ((int) $locked->requester_id !== $actorId) {
            throw new AccommodationException("Only the person who made a draft can have it {$verb}.");
        }
        if ($locked->status !== 'draft') {
            throw new AccommodationException("Only a draft can be {$verb}.");
        }

        return $locked;
    }

    // ── Nomor ─────────────────────────────────────────────────────────────────

    private function nextNumber(): int
    {
        $base = ((int) now()->format('ym')) * 10000;
        $max  = AccommodationRequest::withTrashed()->whereBetween('request_number', [$base + 1, $base + self::MAX_PER_MONTH])->max('request_number');
        $next = $max ? ((int) $max) + 1 : $base + 1;

        if ($next > $base + self::MAX_PER_MONTH) {
            throw new AccommodationException('This month has run out of request numbers.');
        }

        return $next;
    }

    /** Dua permintaan yang dibuat bersamaan bisa mendapat nomor sama: kolomnya unik, jadi coba lagi. */
    private function withNumberRetry(callable $callback): AccommodationRequest
    {
        for ($attempt = 1; ; $attempt++) {
            try {
                return $callback();
            } catch (QueryException $e) {
                $duplicate = str_contains($e->getMessage(), 'request_number') && $attempt < 4;
                if (!$duplicate) {
                    throw $e;
                }
            }
        }
    }

    // ── Lampiran ──────────────────────────────────────────────────────────────

    /**
     * @param UploadedFile[] $files       lampiran baru
     * @param int            $keptCount   lampiran lama yang tetap ada
     * @param int            $keptBytes   ukuran lampiran lama yang tetap ada
     */
    private function assertFilesAllowed(array $files, int $keptCount = 0, int $keptBytes = 0): void
    {
        if (count($files) + $keptCount > self::MAX_FILES) {
            throw new AccommodationException('You can attach at most ' . self::MAX_FILES . ' files.');
        }

        $total = $keptBytes;
        foreach ($files as $file) {
            $ext = strtolower((string) $file->getClientOriginalExtension());
            if (!in_array($ext, self::ALLOWED_EXTENSIONS, true)) {
                throw new AccommodationException(
                    'File type ".' . $ext . '" is not allowed. Allowed: ' . implode(', ', self::ALLOWED_EXTENSIONS) . '.'
                );
            }
            if ($file->getSize() > self::MAX_FILE_KB * 1024) {
                throw new AccommodationException('Each file must be ' . (self::MAX_FILE_KB / 1024) . ' MB or smaller.');
            }
            // The extension is typed by the sender; the real content must not be a page or a program.
            $mime = strtolower((string) $file->getMimeType());
            if ($mime !== '' && (str_contains($mime, 'html') || str_contains($mime, 'php') || str_contains($mime, 'javascript') || str_contains($mime, 'x-msdownload') || str_contains($mime, 'x-sh') || $mime === 'image/svg+xml')) {
                throw new AccommodationException('The file "' . Str::limit(basename($file->getClientOriginalName()), 60, '') . '" does not look like its file type and was not accepted.');
            }
            $total += $file->getSize();
        }

        if ($total > self::MAX_TOTAL_BYTES) {
            throw new AccommodationException('The attachments together must be 2.5 MB or smaller.');
        }
    }

    private function storeFile(AccommodationRequest $request, UploadedFile $file): void
    {
        $ext  = strtolower((string) $file->getClientOriginalExtension());
        $path = $file->storeAs('accommodation/' . $request->id, Str::uuid() . '.' . $ext, 'local');

        AccommodationAttachment::create([
            'accommodation_request_id' => $request->id,
            'original_name'            => Str::limit(basename($file->getClientOriginalName()), 250, ''),
            'path'                     => $path,
            'mime'                     => $file->getMimeType(),
            'size'                     => $file->getSize(),
        ]);
    }

    // ── Email ─────────────────────────────────────────────────────────────────

    /**
     * Rapikan daftar To: wajib ada minimal satu, huruf kecil, tanpa duplikat, semuanya alamat valid.
     *
     * @param  array<int,string>  $to
     * @return string[]
     * @throws AccommodationException
     */
    private function cleanTo(array $to): array
    {
        $clean = collect($to)
            ->map(fn ($address) => strtolower(trim((string) $address)))
            ->filter()
            ->unique()
            ->values();

        if ($clean->isEmpty()) {
            throw new AccommodationException('To needs at least one email address.');
        }
        foreach ($clean as $address) {
            if (!filter_var($address, FILTER_VALIDATE_EMAIL)) {
                throw new AccommodationException("\"{$address}\" is not a valid email address.");
            }
        }
        if ($clean->count() > self::MAX_TO) {
            throw new AccommodationException('You can add at most ' . self::MAX_TO . ' To addresses.');
        }

        return $clean->all();
    }

    /**
     * Every To address gets the Approve and Reject buttons, so it must belong to an active employee who may decide
     * (holds accommodation.approve). An outside address could not be told apart from the maker, who could then approve
     * their own request. CC, BCC and Send via Email stay open to anyone.
     *
     * @param  array<int,string>  $to
     * @throws AccommodationException
     */
    private function assertDeciders(array $to): void
    {
        $refused = [];
        foreach ($to as $address) {
            $ids = $this->employeeIdsByEmail([$address]);
            $ok  = $ids !== [] && Employee::withMenuPermission(self::APPROVE_SLUG)->where('is_active', true)->whereIn('employee_id', $ids)->exists();
            if (!$ok) {
                $refused[] = $address;
            }
        }
        if ($refused) {
            throw new AccommodationException('To must be people who can approve accommodation requests. Not allowed: ' . implode(', ', $refused) . '. Use CC or BCC to keep others informed.');
        }
    }

    /**
     * Rapikan daftar CC: huruf kecil, buang duplikat dan alamat yang sama dengan To.
     *
     * @param  array<int,string>  $cc
     * @return string[]
     * @throws AccommodationException
     */
    private function cleanCc(array $cc, array $to): array
    {
        $clean = collect($cc)
            ->map(fn ($address) => strtolower(trim((string) $address)))
            ->filter()
            ->reject(fn ($address) => in_array($address, $to, true))
            ->unique()
            ->values();

        foreach ($clean as $address) {
            if (!filter_var($address, FILTER_VALIDATE_EMAIL)) {
                throw new AccommodationException("\"{$address}\" is not a valid CC email address.");
            }
        }
        if ($clean->count() > self::MAX_CC) {
            throw new AccommodationException('You can add at most ' . self::MAX_CC . ' CC addresses.');
        }

        return $clean->all();
    }

    /** BCC: sama seperti CC, dan tidak boleh berulang dengan To atau CC. */
    private function cleanBcc(array $bcc, array $to, array $cc): array
    {
        $clean = collect($bcc)
            ->map(fn ($address) => strtolower(trim((string) $address)))
            ->filter()
            ->reject(fn ($address) => in_array($address, $to, true) || in_array($address, $cc, true))
            ->unique()
            ->values();

        foreach ($clean as $address) {
            if (!filter_var($address, FILTER_VALIDATE_EMAIL)) {
                throw new AccommodationException("\"{$address}\" is not a valid BCC email address.");
            }
        }
        if ($clean->count() > self::MAX_BCC) {
            throw new AccommodationException('You can add at most ' . self::MAX_BCC . ' BCC addresses.');
        }

        return $clean->all();
    }
}
