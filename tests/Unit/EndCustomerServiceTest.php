<?php

namespace Tests\Unit;

use App\Models\Ticket;
use App\Services\EndCustomerService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * Aturan End Customer: customer yang punya anak wajib punya end customer dan
 * end customer harus anak dari customer tiket itu; customer tanpa anak selalu
 * tanpa end customer. Dipakai approve Staging, Create Ticket, edit, dan massal.
 */
class EndCustomerServiceTest extends TestCase
{
    private const PARENT      = 103; // "Sinergi (Induk)"
    private const CHILD_SELF  = 142; // anak yang mewakili induk
    private const CHILD_OTHER = 135; // anak lain (mis. INALUM)
    private const OTHER_PARENT = 141;
    private const OTHER_CHILD  = 64;
    private const STANDALONE  = 50;  // customer tanpa anak

    private EndCustomerService $service;

    protected function setUp(): void
    {
        parent::setUp();

        if (!extension_loaded('pdo_sqlite')) {
            $this->markTestSkipped('pdo_sqlite is not available.');
        }
        // Tes ini drop & create tabel: jangan pernah jalan di database sungguhan.
        if (DB::getDriverName() !== 'sqlite') {
            $this->markTestSkipped('Runs only on the SQLite test database.');
        }

        foreach (['ticket', 'customer'] as $t) {
            Schema::dropIfExists($t);
        }
        Schema::create('customer', function ($t) {
            $t->unsignedBigInteger('customer_id')->primary();
            $t->string('customer_code')->nullable();
            $t->unsignedBigInteger('parent_customer_id')->nullable();
            $t->string('type')->default('Customer');
            $t->boolean('is_active')->default(true);
            $t->timestamps();
        });
        Schema::create('ticket', function ($t) {
            $t->id('ticket_id');
            $t->string('ticket_number')->nullable();
            $t->unsignedBigInteger('customer_id')->nullable();
            $t->unsignedBigInteger('end_customer_id')->nullable();
            $t->string('status')->nullable();
            $t->boolean('is_hidden')->nullable();
            $t->softDeletes();
            $t->timestamps();
        });

        DB::table('customer')->insert([
            ['customer_id' => self::PARENT,       'customer_code' => 'SML',     'parent_customer_id' => null],
            ['customer_id' => self::CHILD_SELF,   'customer_code' => 'SINERGI', 'parent_customer_id' => self::PARENT],
            ['customer_id' => self::CHILD_OTHER,  'customer_code' => 'INALUM',  'parent_customer_id' => self::PARENT],
            ['customer_id' => self::OTHER_PARENT, 'customer_code' => 'GHALDIN', 'parent_customer_id' => null],
            ['customer_id' => self::OTHER_CHILD,  'customer_code' => 'HALDIN',  'parent_customer_id' => self::OTHER_PARENT],
            ['customer_id' => self::STANDALONE,   'customer_code' => 'ALONE',   'parent_customer_id' => null],
        ]);

        $this->service = app(EndCustomerService::class);
    }

    private function ticket(int $customerId, ?int $endCustomerId = null): Ticket
    {
        $id = DB::table('ticket')->insertGetId([
            'ticket_number'   => 'T-' . uniqid(),
            'customer_id'     => $customerId,
            'end_customer_id' => $endCustomerId,
            'status'          => 'closed',
        ]);

        return Ticket::findOrFail($id);
    }

    public function test_parent_with_children_requires_end_customer(): void
    {
        $this->assertTrue($this->service->requiresEndCustomer(self::PARENT));

        [$id, $error] = $this->service->check(self::PARENT, null);
        $this->assertNull($id);
        $this->assertStringContainsString('required', $error);

        [$id, $error] = $this->service->check(self::PARENT, '');
        $this->assertNotNull($error);
    }

    public function test_child_representing_parent_is_accepted(): void
    {
        [$id, $error] = $this->service->check(self::PARENT, (string) self::CHILD_SELF);

        $this->assertNull($error);
        $this->assertSame(self::CHILD_SELF, $id);
    }

    public function test_end_customer_of_another_parent_is_rejected(): void
    {
        [$id, $error] = $this->service->check(self::PARENT, self::OTHER_CHILD);

        $this->assertNull($id);
        $this->assertStringContainsString('does not belong', $error);
    }

    public function test_customer_without_children_never_gets_end_customer(): void
    {
        $this->assertFalse($this->service->requiresEndCustomer(self::STANDALONE));
        $this->assertSame([null, null], $this->service->check(self::STANDALONE, null));
        // Nilai yang dikirim diabaikan, bukan disimpan.
        $this->assertSame([null, null], $this->service->check(self::STANDALONE, self::CHILD_OTHER));
        // Customer yang dipilih langsung anak (tidak punya anak sendiri) juga tanpa end customer.
        $this->assertSame([null, null], $this->service->check(self::OTHER_CHILD, null));
    }

    public function test_assign_updates_ticket_including_closed_ones(): void
    {
        $ticket = $this->ticket(self::PARENT);

        $this->assertNull($this->service->assign($ticket, self::CHILD_OTHER));
        $this->assertSame(self::CHILD_OTHER, (int) $ticket->fresh()->end_customer_id);

        // Boleh diganti ke anak lain.
        $this->assertNull($this->service->assign($ticket->fresh(), self::CHILD_SELF));
        $this->assertSame(self::CHILD_SELF, (int) $ticket->fresh()->end_customer_id);
    }

    public function test_assign_rejects_invalid_values(): void
    {
        $ticket = $this->ticket(self::PARENT, self::CHILD_OTHER);
        $this->assertNotNull($this->service->assign($ticket, self::OTHER_CHILD));
        $this->assertSame(self::CHILD_OTHER, (int) $ticket->fresh()->end_customer_id);

        $standalone = $this->ticket(self::STANDALONE);
        $this->assertNotNull($this->service->assign($standalone, self::CHILD_OTHER));
        $this->assertNull($standalone->fresh()->end_customer_id);
    }

    public function test_bulk_assign_skips_tickets_of_other_customers(): void
    {
        $a = $this->ticket(self::PARENT);
        $b = $this->ticket(self::PARENT);
        $c = $this->ticket(self::PARENT, self::CHILD_OTHER); // sudah sama, tidak dihitung
        $other = $this->ticket(self::OTHER_PARENT);

        $result = $this->service->bulkAssign(
            [$a->ticket_id, $b->ticket_id, $c->ticket_id, $other->ticket_id, 999999],
            self::CHILD_OTHER
        );

        $this->assertSame(2, $result['updated']);
        $this->assertArrayHasKey($other->ticket_id, $result['skipped']);
        $this->assertArrayHasKey(999999, $result['skipped']);
        $this->assertSame(self::CHILD_OTHER, (int) $a->fresh()->end_customer_id);
        $this->assertSame(self::CHILD_OTHER, (int) $b->fresh()->end_customer_id);
        $this->assertNull($other->fresh()->end_customer_id);
    }
}
