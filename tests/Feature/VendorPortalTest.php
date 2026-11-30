<?php

namespace Tests\Feature;

use App\Models\Legal\VendorOnboarding\VendorAccount;
use App\Models\Legal\VendorOnboarding\VendorApprovalStep;
use App\Models\Legal\VendorOnboarding\VendorDocument;
use App\Models\Legal\VendorOnboarding\VendorDocumentField;
use App\Models\Legal\VendorOnboarding\VendorQuestion;
use App\Models\Legal\VendorOnboarding\VendorRegistration;
use App\Services\Legal\VendorOnboardingService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;

class VendorPortalTest extends TestCase
{
    private const PNG = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAAAASUVORK5CYII=';

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertSame('sqlite', DB::getDefaultConnection());
        $this->assertSame(':memory:', DB::connection()->getDatabaseName());
        config(['vendor-portal.enabled' => true, 'app.url' => 'https://hcm.example.test']);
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
        Schema::create('customer', fn (Blueprint $table) => $table->id('customer_id'));
        Schema::create('employee', fn (Blueprint $table) => $table->id('employee_id'));
        Schema::create('employee_role', function (Blueprint $table) {
            $table->id();
            $table->string('name');
        });
        DB::table('employee_role')->insert(['name' => 'HO Legal Head']);
        (require database_path('migrations/2026_11_03_100002_create_vendor_onboarding_tables.php'))->up();
        (require database_path('migrations/2026_11_29_170000_add_vendor_portal_to_onboarding.php'))->up();
        (require database_path('migrations/2026_11_29_170001_store_legacy_vendor_document_filenames.php'))->up();
        VendorDocumentField::query()->update(['is_active' => false]);
        VendorQuestion::query()->update(['is_active' => false]);
    }

    public function test_a_company_registers_verifies_email_and_resets_its_password(): void
    {
        $this->get('/vendor?lang=en')->assertOk()->assertSee('Vendor Portal')->assertSee('Sign in');
        $form = $this->get('/vendor/register')->assertOk();
        preg_match('/What is (\d+) \+ (\d+)\?/', $form->getContent(), $challenge);
        $this->assertCount(3, $challenge);
        $input = [
            'email' => 'Company@example.test', 'name' => 'QA Company', 'vendor_type' => 'b2b',
            'password' => 'Original-2026!', 'password_confirmation' => 'Original-2026!',
            'challenge' => (int) $challenge[1] + (int) $challenge[2],
        ];
        $this->post('/vendor/register', $input)->assertRedirect('/vendor');
        $account = VendorAccount::where('email', 'company@example.test')->firstOrFail();
        $this->assertNull($account->email_verified_at);
        $this->assertSame('portal', $account->registration->source);
        $link = $this->lastMailLink('verify-email');
        $this->get($link)->assertOk()->assertSee('Verify email');
        $this->assertNull($account->fresh()->email_verified_at);
        $this->post($link)->assertRedirect('/vendor');
        $this->post($link)->assertNotFound();
        $this->assertNotNull($account->fresh()->email_verified_at);
        $this->post('/vendor/login', $input)->assertRedirect('/vendor/dashboard');
        $this->get('/vendor/dashboard')->assertOk()->assertSee('QA Company')->assertSee('Company (B2B)');
        $this->post('/vendor/logout')->assertRedirect('/vendor');

        $this->post('/vendor/forgot-password', ['email' => $input['email']])->assertRedirect('/vendor');
        $reset = $this->lastMailLink('reset-password');
        $this->get($reset)->assertOk()->assertSee('Reset password');
        $this->post($reset, ['password' => 'Replacement-2026!', 'password_confirmation' => 'Replacement-2026!'])->assertRedirect('/vendor');
        $this->assertFalse(password_verify($input['password'], $account->fresh()->password));
        $this->assertTrue(password_verify('Replacement-2026!', $account->fresh()->password));
        $this->assertSame(2, $account->fresh()->session_version);
    }

    public function test_a_legacy_individual_uploads_and_submits_through_the_existing_hcm_workflow(): void
    {
        $registration = VendorRegistration::create([
            'source' => 'legacy', 'legacy_vendor_id' => 42, 'reference_no' => 'VND-L-000042',
            'company_name' => 'QA Individual', 'vendor_type' => 'personal',
        ]);
        $account = VendorAccount::create([
            'registration_id' => $registration->id, 'email' => 'individual@example.test',
            'password' => password_hash('Legacy-2026!', PASSWORD_BCRYPT), 'email_verified_at' => now(),
        ]);
        $field = VendorDocumentField::create(['label_en' => 'Required identity', 'vendor_type' => 'personal', 'is_required' => true]);
        $missing = VendorDocument::create([
            'registration_id' => $registration->id, 'field_id' => $field->id, 'legacy_id' => 12,
            'original_name' => 'old.png', 'size' => 1,
        ]);
        $question = VendorQuestion::create([
            'text_en' => 'Select any applicable answers', 'type' => 'checkbox', 'options' => ['Yes', 'Other'],
            'vendor_type' => 'personal', 'is_required' => true,
        ]);

        $this->get('/vendor/dashboard')->assertRedirect('/vendor');
        $this->post('/vendor/login', ['email' => $account->email, 'password' => 'Legacy-2026!'])->assertRedirect('/vendor/dashboard');
        $this->get('/vendor/dashboard?lang=en')->assertOk()->assertSee('File unavailable')->assertSee('Individual');
        $this->get('/vendor/application/documents/' . $missing->id)->assertNotFound();
        $profile = array_fill_keys(array_keys(VendorOnboardingService::REQUIRED_PERSONAL), 'Valid value');
        $profile['company_name'] = 'QA Individual';
        $profile['company_email'] = $account->email;
        $this->post('/vendor/application', $profile + ['answers' => [$question->id => ['', 'Yes']]])
            ->assertRedirect('/vendor/dashboard')->assertSessionHasNoErrors();
        $this->post('/vendor/application/submit')->assertRedirect('/vendor/dashboard')->assertSessionHasErrors('application');
        $this->assertSame('draft', $registration->fresh()->status);
        $this->post('/vendor/application/documents', [
            'field_id' => $field->id,
            'files' => [
                UploadedFile::fake()->createWithContent('one.png', base64_decode(self::PNG)),
                UploadedFile::fake()->createWithContent('two.png', base64_decode(self::PNG)),
            ],
        ])->assertRedirect('/vendor/dashboard')->assertSessionHasNoErrors();
        $document = $registration->documents()->whereNotNull('path')->firstOrFail();
        $this->assertSame(2, $registration->documents()->whereNotNull('path')->count());
        $this->get('/vendor/application/documents/' . $document->id)->assertOk()->assertDownload('one.png');
        $this->post('/vendor/application/submit')->assertRedirect('/vendor/dashboard')->assertSessionHasNoErrors();
        $this->post('/vendor/application/submit')->assertRedirect('/vendor/dashboard')->assertSessionHasErrors('application');
        $this->assertSame('submitted', $registration->fresh()->status);
        $this->assertSame(1, $registration->logs()->where('to_status', 'submitted')->count());

        $service = app(VendorOnboardingService::class);
        $this->assertTrue($service->startReview($registration, 1)['ok']);
        $this->assertSame('in_review', $registration->fresh()->status);
        $this->assertSame(VendorApprovalStep::firstOrFail()->name, $registration->approvals()->firstOrFail()->step_name);
        $this->post('/vendor/application', $profile + ['answers' => [$question->id => ['', 'Other']]])->assertStatus(409);
        $this->post('/vendor/application/documents/' . $document->id . '/delete')->assertStatus(409);

        $other = VendorRegistration::create(['reference_no' => 'VND-OTHER', 'company_name' => 'Other vendor']);
        $otherDoc = VendorDocument::create([
            'registration_id' => $other->id, 'field_id' => $field->id,
            'original_name' => 'other.png', 'path' => $document->path, 'size' => 1,
        ]);
        $this->get('/vendor/application/documents/' . $otherDoc->id)->assertNotFound();
        $this->get('/legal/vendor-onboarding/' . $registration->id . '/print')->assertRedirectContains(route('login'));
        $this->get('/legal/vendor-onboarding/documents/' . $document->id)->assertRedirectContains(route('login'));
    }

    public function test_expired_token_is_rejected_and_a_stale_login_is_removed(): void
    {
        $registration = VendorRegistration::create(['reference_no' => 'VND-EXPIRED', 'company_name' => 'QA Vendor']);
        $account = VendorAccount::create([
            'registration_id' => $registration->id, 'email' => 'expired@example.test',
            'password' => password_hash('Original-2026!', PASSWORD_BCRYPT), 'email_verified_at' => now(),
        ]);
        $token = str_repeat('a', 64);
        DB::table('vendor_portal_tokens')->insert([
            'vendor_account_id' => $account->id, 'purpose' => 'reset', 'digest' => hash('sha256', $token),
            'expires_at' => now()->subMinute(),
        ]);
        $this->get('/vendor/reset-password/' . $token . '?lang=en')->assertOk()->assertSee('This link expired');
        $this->post('/vendor/reset-password/' . $token, [
            'password' => 'Replacement-2026!', 'password_confirmation' => 'Replacement-2026!',
        ])->assertNotFound();
        $account->update(['session_version' => 2]);
        $this->withSession(['vendor.auth' => ['id' => $account->id, 'version' => 1]])
            ->get('/vendor/dashboard')->assertRedirect('/vendor');
    }

    public function test_missing_legacy_file_can_be_recovered_without_source_database(): void
    {
        $registration = VendorRegistration::create(['reference_no' => 'VND-RECOVER', 'company_name' => 'QA Vendor']);
        $field = VendorDocumentField::create(['label_en' => 'Attachment']);
        $image = base64_decode(self::PNG);
        $document = VendorDocument::create([
            'registration_id' => $registration->id, 'field_id' => $field->id, 'legacy_id' => 66,
            'legacy_filename' => 'archived.png', 'original_name' => 'original.png', 'size' => strlen($image),
            'review_status' => 'approved', 'review_note' => 'Review note preserved',
        ]);

        $disk = Storage::disk('local');
        $disk->put('recovery/archived.png', $image);
        $args = ['--repair-files' => true, '--uploads' => [$disk->path('recovery')]];
        $this->artisan('vendors:migrate-portal', $args + ['--dry-run' => true])->assertSuccessful();
        $this->assertNull($document->fresh()->path);

        $this->artisan('vendors:migrate-portal', $args)->expectsOutput('Files restored: 1')->assertSuccessful();
        $document->refresh();
        $this->assertSame(hash('sha256', $image), $document->sha256);
        $this->assertSame($image, $disk->get($document->path));
        $this->assertSame('approved', $document->review_status);
        $this->assertSame('Review note preserved', $document->review_note);
        $this->artisan('vendors:migrate-portal', $args)->expectsOutput('Files restored: 0')->assertSuccessful();
    }

    private function lastMailLink(string $action): string
    {
        $record = Http::recorded(fn ($request) => str_ends_with($request->url(), '/sendMail'))->last();
        $body = $record[0]->data()['message']['body']['content'];
        preg_match('~https://hcm\.example\.test(/vendor/' . $action . '/[A-Za-z0-9]{64}[?]lang=en)~', $body, $match);
        $this->assertCount(2, $match);
        return $match[1];
    }
}
