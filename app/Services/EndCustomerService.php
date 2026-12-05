<?php

namespace App\Services;

use App\Models\Customer;
use App\Models\Ticket;
use Illuminate\Support\Facades\DB;

/**
 * Aturan End Customer pada tiket, dipakai bersama oleh approve Staging Ticket,
 * Create Ticket manual, edit di halaman tiket, dan Set End Customer massal.
 *
 * Model data: ticket.customer_id = customer induk (pemegang kontrak),
 * ticket.end_customer_id = entitas sebenarnya (anak dari induk tersebut).
 *
 *  - Customer yang punya anak WAJIB punya end customer, dan end customer itu
 *    harus anak dari customer tersebut. Tiket untuk induk itu sendiri memakai
 *    anak yang mewakili induk (mis. "Sinergi Mitra Lestari Indonesia" di
 *    bawah "... (Induk)").
 *  - Customer tanpa anak: end customer selalu kosong.
 */
class EndCustomerService
{
    /** Batas jumlah tiket per permintaan Set End Customer massal. */
    public const BULK_LIMIT = 200;

    /** ID anak (end customer) dari sebuah customer. */
    public function childIds(?int $customerId): array
    {
        if (!$customerId) {
            return [];
        }

        return Customer::where('parent_customer_id', $customerId)
            ->pluck('customer_id')
            ->map(fn ($id) => (int) $id)
            ->all();
    }

    public function requiresEndCustomer(?int $customerId): bool
    {
        return !empty($this->childIds($customerId));
    }

    /**
     * Periksa pasangan customer + end customer.
     *
     * @return array{0: ?int, 1: ?string} [end_customer_id ternormalisasi, pesan galat]
     */
    public function check(?int $customerId, $endCustomerId): array
    {
        $children      = $this->childIds($customerId);
        $endCustomerId = ($endCustomerId === null || $endCustomerId === '') ? null : (int) $endCustomerId;

        if (empty($children)) {
            // Customer tanpa anak: end customer tidak berlaku.
            return [null, null];
        }

        if (!$endCustomerId) {
            return [null, 'End Customer is required because this customer has end customers. Choose which end customer this ticket is for.'];
        }

        if (!in_array($endCustomerId, $children, true)) {
            return [null, 'The selected End Customer does not belong to this customer.'];
        }

        return [$endCustomerId, null];
    }

    /**
     * Ubah end customer satu tiket. Disimpan lewat Eloquent supaya tercatat di
     * Timeline (trait Auditable).
     *
     * @return ?string pesan galat, null bila berhasil
     */
    public function assign(Ticket $ticket, $endCustomerId): ?string
    {
        if (!$this->requiresEndCustomer($ticket->customer_id)) {
            return 'This ticket\'s customer has no end customers.';
        }

        [$normalized, $error] = $this->check($ticket->customer_id, $endCustomerId);
        if ($error) {
            return $error;
        }

        if ((int) $ticket->end_customer_id !== $normalized) {
            $ticket->end_customer_id = $normalized;
            $ticket->save();
        }

        return null;
    }

    /**
     * Set end customer untuk banyak tiket sekaligus. Hanya tiket yang
     * customer-nya adalah induk dari end customer terpilih yang diubah; sisanya
     * dilewati dan dilaporkan.
     *
     * @return array{updated: int, skipped: array<int, string>}
     */
    public function bulkAssign(array $ticketIds, int $endCustomerId): array
    {
        $parentId = Customer::where('customer_id', $endCustomerId)->value('parent_customer_id');
        $ticketIds = array_values(array_unique(array_map('intval', $ticketIds)));

        $tickets = Ticket::whereIn('ticket_id', $ticketIds)->get()->keyBy('ticket_id');

        $updated = 0;
        $skipped = [];

        DB::transaction(function () use ($ticketIds, $tickets, $parentId, $endCustomerId, &$updated, &$skipped) {
            foreach ($ticketIds as $id) {
                $ticket = $tickets->get($id);
                if (!$ticket) {
                    $skipped[$id] = 'Ticket not found.';
                    continue;
                }
                if (!$parentId || (int) $ticket->customer_id !== (int) $parentId) {
                    $skipped[$id] = 'The End Customer does not belong to this ticket\'s customer.';
                    continue;
                }
                if ((int) $ticket->end_customer_id === $endCustomerId) {
                    continue; // sudah sama, tidak dihitung sebagai perubahan
                }
                $ticket->end_customer_id = $endCustomerId;
                $ticket->save();
                $updated++;
            }
        });

        return ['updated' => $updated, 'skipped' => $skipped];
    }
}
