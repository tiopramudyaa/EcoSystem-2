<?php

namespace Tests\Feature;

use App\Models\Legal\SalesCompliance\SalesAccount;
use App\Models\Legal\SalesCompliance\SalesComplianceQuestion;
use App\Models\Legal\SalesCompliance\SalesComplianceRequest;
use App\Services\Legal\SalesApprovalMail;
use App\Services\Legal\SalesComplianceService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;

class SalesPortalTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->assertSame('sqlite', DB::getDefaultConnection());
        $this->assertSame(':memory:', DB::connection()->getDatabaseName());
        config(['sales-portal.enabled' => true, 'app.url' => 'https://hcm.example.test']);
        config(['services.microsoft_graph' => [
            'tenant_id' => 'testing', 'client_id' => 'client', 'client_secret' => 'testing',
            'sender_email' => 'portal@example.test', 'base_url' => 'https://graph.microsoft.com/v1.0',
        ]]);
        Http::preventStrayRequests();
        Http::fake([
            'https://login.microsoftonline.com/*' => Http::response(['access_token' => 'test-value']),
            'https://graph.microsoft.com/*' => Http::response(null, 202),
        ]);
        Storage::fake('local');

        Schema::create('employee_role', function (Blueprint $table) {
            $table->id();
            $table->string('name');
        });
        Schema::create('employee', fn (Blueprint $table) => $table->id('employee_id'));
        Schema::create('employee_role_assignment', function (Blueprint $table) {
            $table->unsignedBigInteger('employee_id');
            $table->unsignedBigInteger('role_id');
        });
        Schema::create('auth_users', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('employee_id');
            $table->string('email');
            $table->string('microsoft_email')->nullable();
        });
        Schema::create('employee_address', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('employee_id');
            $table->string('email_work')->nullable();
            $table->string('email_personal')->nullable();
        });
        DB::table('employee_role')->insert(['name' => 'HO Legal Head']);
        (require database_path('migrations/2026_11_03_100001_create_sales_compliance_tables.php'))->up();
        (require database_path('migrations/2026_11_29_180000_add_sales_portal_to_compliance.php'))->up();
        SalesComplianceQuestion::query()->update(['is_active' => false]);
    }

    public function test_registration_email_verification_and_password_reset(): void
    {
        $this->get('/sales?lang=en')->assertOk()->assertSee('Sales Approval');
        $response = $this->get('/sales/register')->assertOk();
        $this->assertSame(1, preg_match('/What is (\d+) \+ (\d+)\?/', $response->getContent(), $challenge));
        $credentials = ['email' => 'Sales@example.test', 'password' => 'Original-2026!'];
        $this->post('/sales/register', $credentials + [
            'name' => 'Sales Applicant', 'password_confirmation' => $credentials['password'],
            'challenge' => (int) $challenge[1] + (int) $challenge[2],
        ])->assertRedirect('/sales');
        $this->post('/sales/login', $credentials)->assertSessionHasErrors('email');
        $path = $this->emailPath('verify-email');
        $this->get($path)->assertOk()->assertSee('Verify email');
        $this->post($path)->assertRedirect('/sales');
        $this->post($path)->assertNotFound();
        $this->post('/sales/login', $credentials)->assertRedirect('/sales/dashboard');
        $this->post('/sales/logout')->assertRedirect('/sales');
        $this->post('/sales/forgot-password', ['email' => $credentials['email']])->assertRedirect('/sales');
        $path = $this->emailPath('reset-password');
        $this->post($path, ['password' => 'Replacement-2026!', 'password_confirmation' => 'Replacement-2026!'])->assertRedirect('/sales');
        $account = SalesAccount::firstOrFail();
        $this->assertTrue(password_verify('Replacement-2026!', $account->password));
        $this->assertSame(2, $account->session_version);
    }

    public function test_external_submission_private_files_and_review(): void
    {
        $owner = $this->account('sales@example.test');
        $other = $this->account('other@example.test');
        $this->get('/sales/dashboard')->assertRedirect('/sales');
        $this->withSession(['sales.auth' => ['id' => $owner->id, 'version' => 1]]);
        $this->post('/sales/requests')->assertRedirect();
        $deal = SalesComplianceRequest::firstOrFail();
        $url = '/sales/requests/' . $deal->id;
        $this->get($url)->assertOk();
        $this->post($url . '/submit')->assertSessionHas('error');
        $this->post($url . '/save', [
            'project_name' => 'QA project', 'customer_name' => 'Example', 'pic_name' => 'Customer Contact',
            'has_meeting' => 0, 'has_hospitality' => 0, 'final_price' => '1000.00', 'mrp_price' => '1000.00',
        ])->assertRedirect($url)->assertSessionHasNoErrors();
        foreach (['price', 'mrp'] as $type) {
            $file = UploadedFile::fake()->createWithContent('quote.pdf', "%PDF-1.4\n%%EOF");
            $this->post($url . '/attachments', ['type' => $type, 'file' => $file])->assertRedirect($url)->assertSessionHasNoErrors();
        }
        $file = $deal->attachments()->firstOrFail();
        $this->get($url . '/attachments/' . $file->id)->assertOk();
        $this->post($url . '/submit')->assertRedirect($url)->assertSessionHas('success');
        $this->post($url . '/submit')->assertSessionHas('error');
        $deal->refresh();
        $this->assertSame('in_review', $deal->status);
        $this->assertSame(1, $deal->approvals()->count());
        $this->post($url . '/attachments/' . $file->id . '/delete')->assertConflict();

        $this->withSession(['sales.auth' => ['id' => $other->id, 'version' => 1]]);
        $this->get($url)->assertNotFound();
        $this->get($url . '/attachments/' . $file->id)->assertNotFound();

        DB::table('auth_users')->insert(['employee_id' => 80, 'email' => $owner->email]);
        $service = app(SalesComplianceService::class);
        $this->assertFalse($service->canAct($deal, 80, true)['allowed']);
        $first = $deal->currentApproval();
        $result = $service->decideStep($deal, $first->id, fn ($current) => $service->reject($current, 81, 'Please update', true));
        $this->assertTrue($result['allowed']);
        $this->assertSame('rejected', $deal->fresh()->status);

        $this->withSession(['sales.auth' => ['id' => $owner->id, 'version' => 1]]);
        $this->get($url)->assertSee('Please update');
        $this->post($url . '/reopen')->assertSessionHas('success');
        $this->post($url . '/submit')->assertSessionHas('success');
        $deal->refresh();
        $this->assertSame(2, $deal->round);
        $this->assertFalse($service->decideStep($deal, $first->id, fn () => [])['allowed']);
        $second = $deal->currentApproval();
        $this->assertTrue($service->decideStep($deal, $second->id, fn ($current) => $service->approve($current, 81, null, true))['completed']);
        $this->assertSame('approved', $deal->fresh()->status);
        $this->get($url)->assertOk()->assertSee('Disetujui');
    }

    public function test_approval_email_attaches_the_pdf(): void
    {
        app(SalesApprovalMail::class)->sendApproval('qa@example.test', 'SCA-TEST', 'Test', '%PDF-1.4');
        Http::assertSent(fn ($request) => str_contains($request->url(), 'sendMail')
            && $request['message']['toRecipients'][0]['emailAddress']['address'] === 'qa@example.test'
            && $request['message']['attachments'][0]['contentBytes'] === base64_encode('%PDF-1.4'));
    }

    private function account(string $email): SalesAccount
    {
        return SalesAccount::create([
            'name' => 'Sales Applicant', 'email' => $email,
            'password' => password_hash('Original-2026!', PASSWORD_BCRYPT), 'email_verified_at' => now(),
        ]);
    }

    private function emailPath(string $kind): string
    {
        $mail = Http::recorded(fn ($request) => str_contains($request->url(), 'sendMail'))->last()[0];
        $this->assertSame(1, preg_match('~(/sales/' . $kind . '/[A-Za-z0-9]{64})~', $mail['message']['body']['content'], $match));
        return $match[1];
    }
}
