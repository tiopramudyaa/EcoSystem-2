<?php

namespace App\Services;

use App\Exceptions\AccommodationException;
use App\Models\AccommodationAttachment;
use App\Models\AccommodationItem;
use App\Models\AccommodationMessage;
use App\Models\AccommodationRequest;
use App\Models\DeliveryProject;
use App\Models\Employee;
use App\Models\Ticket;
use App\Support\MenuRegistrar;
use Carbon\Carbon;
use Illuminate\Database\QueryException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Aturan Accommodation. Satu-satunya tempat yang memutuskan boleh atau tidaknya sebuah
 * permintaan dibuat, diubah, diajukan, disetujui, ditolak, atau dikirim ulang.
 *
 *   draft -> submitted -> approved (email dikirim lewat Microsoft Graph) | rejected
 *
 * Draft hanya milik pembuatnya: boleh diedit, diajukan, atau dihapus. Setelah diajukan, isinya
 * tidak berubah lagi. Email dikirim SETELAH keputusan approve tersimpan. Kegagalan kirim tidak
 * membatalkan approve: email_status menjadi failed dan permintaan bisa dikirim ulang.
 */
class AccommodationService
{
    public const APPROVE_SLUG = 'accommodation.approve';

    public const FIRST_NUMBER = 3000001;

    public const MAX_FILES       = 5;
    public const MAX_FILE_KB     = 2048;   // per berkas
    public const MAX_TOTAL_BYTES = 2621440; // 2,5 MB: dikirim sebagai satu panggilan Graph (base64 menambah sekitar sepertiga)
    public const MAX_CC          = 10;
    public const MAX_BCC         = 10;
    public const MAX_ITEMS       = 30;   // baris karyawan per permintaan
    public const MAX_MESSAGE     = 2000; // panjang satu pesan chat

    /** Ticket berstatus ini tidak bisa dijadikan tujuan permintaan. */
    public const CLOSED_TICKET_STATUSES = ['closed', 'cancelled'];

    /** @var string[] */
    public const ALLOWED_EXTENSIONS = ['pdf', 'png', 'jpg', 'jpeg', 'doc', 'docx', 'xls', 'xlsx'];

    /**
     * Simpan permintaan baru sebagai draft, atau langsung diajukan bila $submit true.
     *
     * @param  array{type:string, ticket_id?:?int, delivery_project_id?:?int, description:string, notes?:?string,
     *               to_email:string, cc_emails?:array<int,string>, bcc_emails?:array<int,string>,
     *               items:array<int,array{employee_id:int, accommodation_type:string, start_date:string,
     *               finish_date:string, leave_from?:?string, destination:string, notes?:?string}>}  $data
     * @param  UploadedFile[]  $files
     *
     * @throws AccommodationException
     */
    public function create(int $requesterId, array $data, array $files = [], bool $submit = false): AccommodationRequest
    {
        $clean = $this->validated($data);
        $this->assertFilesAllowed($files);

        return $this->withNumberRetry(function () use ($requesterId, $clean, $files, $submit) {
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
                    $this->logEvent($request, 'submitted the request for approval.', $requesterId);
                }

                return $request;
            });
        });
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
        $clean = $this->validated($data);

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
     * Ajukan draft ke approver. Aturan tanggal dan tujuan diperiksa lagi karena draft bisa lama
     * tersimpan.
     *
     * @throws AccommodationException
     */
    public function submit(AccommodationRequest $request, int $actorId): AccommodationRequest
    {
        return DB::transaction(function () use ($request, $actorId) {
            $locked = $this->lockOwnDraft($request, $actorId, 'submitted');

            $clean = $this->validated([
                'type'                => $locked->type,
                'ticket_id'           => $locked->ticket_id,
                'delivery_project_id' => $locked->delivery_project_id,
                'description'         => $locked->description,
                'notes'               => $locked->notes,
                'to_email'            => $locked->to_email,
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
            ]);

            $this->lockEmployees($clean['items']);
            $this->assertNoHotelOverlap($clean['items'], $locked->id);

            $locked->update(['status' => 'submitted']);
            $this->logEvent($locked, 'submitted the request for approval.', $actorId);

            return $locked->fresh();
        });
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
     * Setujui lalu kirim email. Pemohon tidak boleh menyetujui permintaannya sendiri.
     *
     * @throws AccommodationException
     */
    public function approve(AccommodationRequest $request, int $actorId): AccommodationRequest
    {
        $approved = DB::transaction(function () use ($request, $actorId) {
            $locked = AccommodationRequest::whereKey($request->id)->lockForUpdate()->firstOrFail();

            if ($locked->status !== 'submitted') {
                throw new AccommodationException('Only submitted requests can be approved.');
            }
            if ((int) $locked->requester_id === $actorId) {
                throw new AccommodationException('You cannot approve your own request.');
            }

            $locked->update([
                'status'     => 'approved',
                'decided_by' => $actorId,
                'decided_at' => now(),
            ]);
            $this->logEvent($locked, 'approved the request.', $actorId);

            return $locked;
        });

        return $this->deliver($approved);
    }

    /** @throws AccommodationException */
    public function reject(AccommodationRequest $request, int $actorId, string $reason): AccommodationRequest
    {
        return DB::transaction(function () use ($request, $actorId, $reason) {
            $locked = AccommodationRequest::whereKey($request->id)->lockForUpdate()->firstOrFail();

            if ($locked->status !== 'submitted') {
                throw new AccommodationException('Only submitted requests can be rejected.');
            }
            if ((int) $locked->requester_id === $actorId) {
                throw new AccommodationException('You cannot reject your own request.');
            }

            $locked->update([
                'status'           => 'rejected',
                'rejection_reason' => trim($reason),
                'decided_by'       => $actorId,
                'decided_at'       => now(),
            ]);
            $this->logEvent($locked, 'rejected the request. Reason: ' . trim($reason), $actorId);

            return $locked->fresh();
        });
    }

    /**
     * Kirim ulang email yang gagal. Hanya untuk permintaan approved yang emailnya failed.
     * Alamat tujuan boleh dikoreksi di sini, karena permintaan yang sudah approved tidak bisa
     * diedit atau ditolak: alamat salah adalah penyebab gagal yang paling umum.
     *
     * @param  array<int,string>|null  $cc  null = biarkan CC apa adanya
     * @throws AccommodationException
     */
    public function resend(AccommodationRequest $request, ?string $toEmail = null, ?array $cc = null, ?array $bcc = null): AccommodationRequest
    {
        $to = $toEmail !== null && trim($toEmail) !== '' ? strtolower(trim($toEmail)) : null;
        if ($to !== null && !filter_var($to, FILTER_VALIDATE_EMAIL)) {
            throw new AccommodationException("\"{$to}\" is not a valid email address.");
        }

        $claimed = DB::transaction(function () use ($request, $to, $cc, $bcc) {
            $locked = AccommodationRequest::whereKey($request->id)->lockForUpdate()->firstOrFail();

            if ($locked->status !== 'approved') {
                throw new AccommodationException('Only approved requests can be sent.');
            }
            if ($locked->email_status !== 'failed') {
                throw new AccommodationException(
                    $locked->email_status === 'sent' ? 'This email was already sent.' : 'This email is not marked as failed.'
                );
            }

            $finalTo = $to ?? $locked->to_email;
            $changes = ['email_status' => 'pending']; // selama mengirim, supaya klik ganda tidak mengirim dua kali

            if ($to !== null) {
                $changes['to_email'] = $finalTo;
            }
            if ($cc !== null || $bcc !== null || $to !== null) {
                $finalCc = $this->cleanCc($cc ?? ($locked->cc_emails ?? []), $finalTo);
                $changes['cc_emails']  = $finalCc ?: null;
                $changes['bcc_emails'] = $this->cleanBcc($bcc ?? ($locked->bcc_emails ?? []), $finalTo, $finalCc) ?: null;
            }

            $locked->update($changes);

            return $locked;
        });

        return $this->deliver($claimed);
    }

    /** Kirim email permintaan approved dan catat hasilnya. */
    private function deliver(AccommodationRequest $request): AccommodationRequest
    {
        $request->refresh();
        $result = AccommodationMailer::send($request);

        $request->update([
            'email_status'   => $result['ok'] ? 'sent' : 'failed',
            'email_error'    => $result['ok'] ? null : $result['error'],
            'email_sent_at'  => $result['ok'] ? now() : $request->email_sent_at,
            'email_attempts' => $request->email_attempts + 1,
        ]);

        $this->logEvent(
            $request,
            $result['ok']
                ? "Email sent to {$request->to_email}."
                : 'The email could not be sent. Reason: ' . Str::limit((string) $result['error'], 300)
        );

        return $request->fresh();
    }

    // ── Percakapan ────────────────────────────────────────────────────────────

    /**
     * Tulis pesan pada permintaan. Pemohon dan approver boleh menulis setelah permintaan diajukan,
     * juga sesudah diputuskan (misalnya untuk menanyakan hasilnya). Draft belum punya percakapan.
     * Siapa yang boleh membuka permintaan diperiksa oleh pemanggil.
     *
     * @throws AccommodationException
     */
    public function postMessage(AccommodationRequest $request, int $senderId, string $body): AccommodationMessage
    {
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

        return AccommodationMessage::create([
            'accommodation_request_id' => $request->id,
            'sender_id'                => $senderId,
            'kind'                     => 'message',
            'body'                     => $body,
        ]);
    }

    /** Catatan sistem pada percakapan. $actorId kosong untuk kejadian yang bukan perbuatan orang. */
    private function logEvent(AccommodationRequest $request, string $text, ?int $actorId = null): void
    {
        AccommodationMessage::create([
            'accommodation_request_id' => $request->id,
            'sender_id'                => $actorId,
            'kind'                     => 'event',
            'body'                     => $text,
        ]);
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
     * Periksa isi permintaan dan kembalikan nilai yang sudah dirapikan.
     *
     * @return array{items:array<int,array<string,mixed>>, attributes:array<string,mixed>}
     * @throws AccommodationException
     */
    private function validated(array $data): array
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

        $to = strtolower(trim((string) ($data['to_email'] ?? '')));
        if (!filter_var($to, FILTER_VALIDATE_EMAIL)) {
            throw new AccommodationException('Send email to must be a valid email address.');
        }
        $cc  = $this->cleanCc($data['cc_emails'] ?? [], $to);
        $bcc = $this->cleanBcc($data['bcc_emails'] ?? [], $to, $cc);

        $description = trim((string) ($data['description'] ?? ''));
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
                'to_email'            => $to,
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
        $max = AccommodationRequest::withTrashed()->max('request_number');

        return $max ? ((int) $max) + 1 : self::FIRST_NUMBER;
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
     * Rapikan daftar CC: huruf kecil, buang duplikat dan alamat yang sama dengan To.
     *
     * @param  array<int,string>  $cc
     * @return string[]
     * @throws AccommodationException
     */
    private function cleanCc(array $cc, string $to): array
    {
        $clean = collect($cc)
            ->map(fn ($address) => strtolower(trim((string) $address)))
            ->filter()
            ->reject(fn ($address) => $address === $to)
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
    private function cleanBcc(array $bcc, string $to, array $cc): array
    {
        $clean = collect($bcc)
            ->map(fn ($address) => strtolower(trim((string) $address)))
            ->filter()
            ->reject(fn ($address) => $address === $to || in_array($address, $cc, true))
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
