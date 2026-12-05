<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\ChecksMenuAccess;
use App\Models\Customer;
use App\Models\Ticket;
use App\Services\EndCustomerService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

/**
 * Mengisi atau mengubah End Customer pada tiket yang sudah jadi: satu per satu
 * dari halaman tiket, atau massal dari halaman Tickets (tombol Set End Customer).
 * Izin: menu fungsi `ticket.edit-end-customer` (Control Center > Menu Access).
 * Aturan validasi ada di EndCustomerService.
 */
class TicketEndCustomerController extends Controller
{
    use ChecksMenuAccess;

    public const PERMISSION = 'ticket.edit-end-customer';

    public function __construct(private EndCustomerService $service)
    {
    }

    private function forbidden(): JsonResponse
    {
        return response()->json([
            'success' => false,
            'message' => 'You do not have permission to change the end customer.',
        ], 403);
    }

    /** POST /api/tickets/{id}/end-customer */
    public function update(Request $request, $id): JsonResponse
    {
        if (!$this->menuAllowed(self::PERMISSION)) {
            return $this->forbidden();
        }

        $request->validate(['end_customer_id' => 'required|integer']);

        $ticket = Ticket::find($id);
        if (!$ticket) {
            return response()->json(['success' => false, 'message' => 'Ticket not found.'], 404);
        }

        $error = $this->service->assign($ticket, (int) $request->input('end_customer_id'));
        if ($error) {
            return response()->json([
                'success' => false,
                'message' => $error,
                'errors'  => ['end_customer_id' => [$error]],
            ], 422);
        }

        $ticket->load('endCustomer.basicData');

        return response()->json([
            'success' => true,
            'message' => 'End customer updated.',
            'data'    => [
                'end_customer_id'   => $ticket->end_customer_id,
                'end_customer_name' => $ticket->endCustomer?->basicData?->name_1,
            ],
        ]);
    }

    /**
     * GET /api/tickets/end-customer/parents
     * Customer yang punya end customer, beserta jumlah tiket yang belum punya end customer.
     */
    public function parents(): JsonResponse
    {
        if (!$this->menuAllowed(self::PERMISSION)) {
            return $this->forbidden();
        }

        $parents = Customer::with(['basicData', 'endCustomers.basicData'])
            ->whereHas('endCustomers')
            ->get()
            ->map(function (Customer $parent) {
                $missing = Ticket::where('customer_id', $parent->customer_id)
                    ->whereNull('end_customer_id')
                    ->whereNull('is_hidden')
                    ->count();

                return [
                    'id'            => $parent->customer_id,
                    'code'          => $parent->customer_code,
                    'name'          => $parent->basicData->name_1 ?? $parent->customer_code,
                    'missing_count' => $missing,
                    'end_customers' => $parent->endCustomers
                        ->sortBy('customer_id')
                        ->values()
                        ->map(fn (Customer $c) => [
                            'id'   => $c->customer_id,
                            'code' => $c->customer_code,
                            'name' => $c->basicData->name_1 ?? $c->customer_code,
                        ]),
                ];
            })
            ->sortByDesc('missing_count')
            ->values();

        return response()->json(['success' => true, 'data' => $parents]);
    }

    /**
     * GET /api/tickets/end-customer/tickets?customer_id=&scope=missing|all&q=&page=
     * Daftar tiket milik satu customer induk untuk dipilih di Set End Customer.
     */
    public function tickets(Request $request): JsonResponse
    {
        if (!$this->menuAllowed(self::PERMISSION)) {
            return $this->forbidden();
        }

        $request->validate([
            'customer_id' => 'required|integer',
            'scope'       => 'nullable|in:missing,all',
            'q'           => 'nullable|string|max:200',
            'page'        => 'nullable|integer|min:1',
        ]);

        $query = Ticket::with('endCustomer.basicData')
            ->where('customer_id', (int) $request->input('customer_id'))
            ->whereNull('is_hidden');

        if ($request->input('scope', 'missing') === 'missing') {
            $query->whereNull('end_customer_id');
        }

        $term = trim((string) $request->input('q', ''));
        if ($term !== '') {
            $like = '%' . addcslashes($term, '%_\\') . '%';
            $query->where(function ($q) use ($like) {
                $q->where('ticket_number', 'like', $like)
                    ->orWhere('description', 'like', $like);
            });
        }

        $page = $query->orderByDesc('ticket_id')->paginate(50);

        return response()->json([
            'success' => true,
            'data'    => collect($page->items())->map(fn (Ticket $t) => [
                'ticket_id'         => $t->ticket_id,
                'ticket_number'     => $t->ticket_number,
                'description'       => $t->description,
                'status'            => $t->status,
                'created_at'        => $t->created_at,
                'end_customer_name' => $t->endCustomer?->basicData?->name_1,
            ]),
            'meta' => [
                'current_page' => $page->currentPage(),
                'last_page'    => $page->lastPage(),
                'total'        => $page->total(),
            ],
        ]);
    }

    /** POST /api/tickets/end-customer/bulk  {ticket_ids: [], end_customer_id} */
    public function bulk(Request $request): JsonResponse
    {
        if (!$this->menuAllowed(self::PERMISSION)) {
            return $this->forbidden();
        }

        $request->validate([
            'ticket_ids'      => 'required|array|min:1|max:' . EndCustomerService::BULK_LIMIT,
            'ticket_ids.*'    => 'integer',
            'end_customer_id' => 'required|integer|exists:customer,customer_id',
        ]);

        $endCustomerId = (int) $request->input('end_customer_id');
        if (!Customer::where('customer_id', $endCustomerId)->whereNotNull('parent_customer_id')->exists()) {
            return response()->json([
                'success' => false,
                'message' => 'The selected customer is not an end customer.',
            ], 422);
        }

        try {
            $result = $this->service->bulkAssign($request->input('ticket_ids'), $endCustomerId);
        } catch (\Throwable $e) {
            Log::error('TicketEndCustomerController@bulk failed', ['error' => $e->getMessage()]);

            return response()->json(['success' => false, 'message' => 'Failed to update end customer.'], 500);
        }

        $skipped = count($result['skipped']);

        return response()->json([
            'success' => true,
            'message' => "{$result['updated']} ticket(s) updated" . ($skipped ? ", {$skipped} skipped." : '.'),
            'data'    => $result,
        ]);
    }
}
