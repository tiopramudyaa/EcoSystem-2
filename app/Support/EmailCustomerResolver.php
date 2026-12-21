<?php

namespace App\Support;

use App\Models\Customer;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Cari customer pemilik sebuah alamat email pengirim.
 *
 * Dipakai bersama oleh poller inbox support@ (EmailController@processInbox) dan
 * endpoint relay email (InboundEmailController), supaya kedua jalur mengenali
 * pengirim dengan aturan yang sama persis.
 *
 * Urutan prioritas:
 *   1. customer.email exact match (email perusahaan langsung)
 *   2. auth_users.email exact match (akun login terdaftar)
 *   3. customer_contact.email_work / email_personal (contact person terdaftar)
 *   4. customer.domain match (semua email dengan domain yang sama)
 *
 * Hanya business partner bertipe Customer yang dikembalikan. Kalau rantai
 * mendarat di Vendor, hasilnya null (diperlakukan sebagai pengirim tak dikenal).
 */
class EmailCustomerResolver
{
    public static function resolve(?string $fromEmail, string $logContext = 'EmailCustomerResolver'): ?Customer
    {
        if (!$fromEmail) {
            return null;
        }

        $customer = Customer::customers()->where('email', $fromEmail)->first();

        if (!$customer) {
            $authCustomerId = DB::table('auth_users')
                ->whereRaw('LOWER(email) = LOWER(?)', [$fromEmail])
                ->whereNotNull('customer_id')
                ->value('customer_id');
            if ($authCustomerId) {
                $customer = Customer::find($authCustomerId);
            }
        }

        // Contact person yang TIDAK punya akun login dan memakai email di luar
        // domain customer (mis. konsultan ber-Gmail). Dicek sebelum domain karena
        // exact email lebih spesifik daripada domain.
        if (!$customer) {
            $contactCustomerId = DB::table('customer_contact')
                ->where(function ($q) use ($fromEmail) {
                    $q->whereRaw('LOWER(email_work) = LOWER(?)', [$fromEmail])
                      ->orWhereRaw('LOWER(email_personal) = LOWER(?)', [$fromEmail]);
                })
                ->whereNotNull('customer_id')
                ->value('customer_id');
            if ($contactCustomerId) {
                $customer = Customer::find($contactCustomerId);
                if ($customer) {
                    Log::info("{$logContext}: customer matched by contact person", [
                        'from'        => $fromEmail,
                        'customer_id' => $customer->customer_id,
                    ]);
                }
            }
        }

        if (!$customer) {
            $emailDomain = Customer::extractEmailDomain($fromEmail); // mis. "@apta.co.id"
            if ($emailDomain) {
                // Prefer top-level customer (parent_customer_id null) jika ada
                // subsidiary yang share domain yang sama (parent + child).
                $customer = Customer::customers()
                    ->whereRaw('LOWER(domain) = ?', [$emailDomain])
                    ->where('is_active', true)
                    ->orderByRaw('parent_customer_id IS NULL DESC')
                    ->orderBy('customer_id', 'asc')
                    ->first();
                if ($customer) {
                    Log::info("{$logContext}: customer matched by domain", [
                        'from'        => $fromEmail,
                        'domain'      => $emailDomain,
                        'customer_id' => $customer->customer_id,
                    ]);
                }
            }
        }

        if ($customer && ($customer->type ?? Customer::TYPE_CUSTOMER) !== Customer::TYPE_CUSTOMER) {
            Log::info("{$logContext}: matched business partner is not a Customer, ignoring match", [
                'from'        => $fromEmail,
                'customer_id' => $customer->customer_id,
                'type'        => $customer->type,
            ]);
            return null;
        }

        return $customer;
    }
}
