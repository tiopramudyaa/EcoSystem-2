<?php

namespace Tests\Feature\Recruitment;

use App\Http\Controllers\HR_General\RecruitmentCandidateController;
use App\Models\Recruitment\Candidate;
use App\Models\Recruitment\CandidateDocument;
use App\Models\Recruitment\JobOpening;
use App\Models\Recruitment\RecruitmentOption;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Tests\TestCase;

class CareerPortalTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        if (!extension_loaded('pdo_sqlite')) {
            $this->markTestSkipped('PDO SQLite is required.');
        }

        Schema::create('employee', fn (Blueprint $table) => $table->id('employee_id'));
        Schema::create('departments', fn (Blueprint $table) => $table->id());
        Schema::create('positions', fn (Blueprint $table) => $table->id());

        foreach ([
            '2026_09_29_000001_create_recruitment_tables.php',
            '2026_10_07_000002_add_source_detail_to_recruitment_candidates.php',
        ] as $migration) {
            (require database_path('migrations/' . $migration))->up();
        }

        Storage::fake('local');
    }

    public function test_only_published_open_jobs_are_visible_to_guests(): void
    {
        $this->freezeTime();
        $open = $this->opening([
            'position_title' => 'Published Analyst',
            'description' => '<b>Public description</b>',
            'requirements' => 'Public requirements',
            'opens_at' => now(),
        ]);
        $hidden = $this->opening(['position_title' => 'Hidden Engineer', 'publish_to_website' => false]);
        $scheduled = $this->opening(['position_title' => 'Future Designer', 'opens_at' => now()->addSecond()]);
        $closed = $this->opening(['position_title' => 'Closed Tester', 'closes_at' => now()]);

        $this->get('/career')->assertOk()->assertSee('Published Analyst')
            ->assertDontSeeText('Hidden Engineer')->assertDontSeeText('Future Designer')->assertDontSeeText('Closed Tester');
        $this->get("/career/{$open->id}")->assertOk()
            ->assertSee('<b>Public description</b>')->assertDontSee('<b>Public description</b>', false)
            ->assertSee('Public requirements')->assertSee('Submit application')->assertSee('Application deadline')
            ->assertSee('lang="en"', false)->assertDontSee($open->request_number)->assertDontSee('private.example.test');

        foreach ([$hidden, $scheduled, $closed] as $job) {
            $this->get("/career/{$job->id}")->assertNotFound();
            $this->post("/career/{$job->id}/apply", $this->application())->assertNotFound();
        }

        $this->get("/career/{$open->id}")->assertOk();
        $open->update(['closes_at' => now()]);
        $this->post("/career/{$open->id}/apply", $this->application())->assertNotFound();
    }

    public function test_search_matches_published_titles_and_locations_only(): void
    {
        $this->opening(['position_title' => 'SAP Consultant', 'location' => 'Jakarta']);
        $this->opening(['position_title' => 'Finance Analyst', 'location' => 'Bandung']);
        $this->opening(['position_title' => 'Private SAP Opening', 'publish_to_website' => false]);

        $this->get('/career?q=SAP')->assertOk()->assertSee('SAP Consultant')
            ->assertDontSee('Finance Analyst')->assertDontSee('Private SAP Opening');
        $this->get('/career?q=Bandung')->assertOk()->assertSee('Finance Analyst')->assertDontSee('SAP Consultant');
        $this->get('/career?q=%25')->assertOk()->assertSee('No jobs match your search')->assertDontSee('SAP Consultant');
        $this->get('/career?q%5B%5D=SAP')->assertOk()->assertSee('2 open positions');
    }

    public function test_guest_submission_records_candidate_history_and_private_cv_once_per_opening(): void
    {
        $job = $this->opening();
        $otherJob = $this->opening();

        $this->post("/career/{$job->id}/apply", $this->application())
            ->assertRedirect(route('career.index'))->assertSessionHas('career_application_received');
        $this->get('/career')->assertOk()->assertSee('We have received your application');

        $this->post("/career/{$job->id}/apply", $this->application('PELAMAR@example.test'))
            ->assertRedirect(route('career.index'))->assertSessionHas('career_application_received');
        $this->assertDatabaseCount('recruitment_candidates', 1);
        $this->assertDatabaseCount('recruitment_candidate_documents', 1);
        $this->assertDatabaseCount('recruitment_candidate_status_histories', 1);

        $candidate = Candidate::query()->firstOrFail();
        $this->assertSame('pelamar@example.test', $candidate->email);
        $this->assertSame('Career Website', $candidate->source_detail);
        $this->assertSame($job->id, $candidate->job_opening_id);
        $this->assertSame('Lamaran Masuk', $candidate->statusLabel());
        $this->assertTrue($candidate->isActive());
        $this->assertNull($candidate->statusHistories()->sole()->changed_by_employee_id);

        $document = $candidate->documents()->sole();
        $this->assertSame('application/pdf', $document->mime_type);
        $this->assertSame('CV', $document->typeLabel());
        Storage::disk('local')->assertExists($document->path);
        $this->get('/storage/' . $document->path)->assertNotFound();
        $this->getJson(route('general.recruitment.candidates.documents.download', [$candidate, $document]))
            ->assertUnauthorized();

        $this->post("/career/{$otherJob->id}/apply", $this->application())->assertRedirect(route('career.index'));
        $this->assertDatabaseCount('recruitment_candidates', 2);
    }

    public function test_invalid_application_can_be_corrected_without_a_candidate_record(): void
    {
        $job = $this->opening();
        $route = "/career/{$job->id}/apply";
        $this->post($route, ['name' => ['Invalid'], 'email' => 'invalid'])
            ->assertSessionHasErrors(['name', 'email', 'consent', 'documents.cv.file']);
        $this->get("/career/{$job->id}")->assertOk()->assertSee('Review your application');

        $application = $this->application();
        $invalidPdf = UploadedFile::fake()->createWithContent('cv.pdf', 'Wrong content.');
        $application['documents']['cv']['file'] = new UploadedFile($invalidPdf->getPathname(), 'cv.pdf', test: true);
        $this->post($route, $application)->assertSessionHasErrors('documents.cv.file');

        $application['documents']['cv']['file'] = $this->pdf()->size(10241);
        $this->post($route, $application)->assertSessionHasErrors('documents.cv.file');
        $this->assertDatabaseCount('recruitment_candidates', 0);
    }

    public function test_configured_documents_follow_hr_requirements_and_submission_types(): void
    {
        $job = $this->opening();
        $portfolio = RecruitmentOption::where('name', 'Portfolio')->firstOrFail();
        $job->requestedDocuments()->attach($portfolio, ['is_required' => true]);
        $this->get("/career/{$job->id}")->assertOk()->assertSee('Portfolio')->assertDontSee('file-cv');

        $application = $this->application();
        $application['documents'] = [$portfolio->id => ['url' => 'ftp://example.test/work']];
        $this->post("/career/{$job->id}/apply", $application)->assertSessionHasErrors("documents.{$portfolio->id}.url");

        $application['documents'][$portfolio->id] = ['url' => 'https://example.test/work', 'file' => $this->pdf()];
        $this->post("/career/{$job->id}/apply", $application)->assertSessionHasErrors("documents.{$portfolio->id}.url");

        unset($application['documents'][$portfolio->id]['file']);
        $this->post("/career/{$job->id}/apply", $application)->assertRedirect(route('career.index'));
        $document = CandidateDocument::query()->sole();
        $this->assertSame($portfolio->id, $document->document_type_id);
        $this->assertSame('https://example.test/work', $document->url);
    }

    public function test_a_failure_after_upload_rolls_back_and_removes_the_file(): void
    {
        $job = $this->opening();
        CandidateDocument::creating(static function () {
            throw new RuntimeException('Test document database failure.');
        });

        $this->withoutExceptionHandling();
        try {
            $this->post("/career/{$job->id}/apply", $this->application());
            $this->fail('The document write should have failed.');
        } catch (RuntimeException $exception) {
            $this->assertSame('Test document database failure.', $exception->getMessage());
        }
        $this->assertDatabaseCount('recruitment_candidates', 0);
        $this->assertDatabaseCount('recruitment_candidate_status_histories', 0);
        $this->assertSame([], Storage::disk('local')->allFiles('recruitment/candidates'));
    }

    public function test_hr_can_move_an_application_without_a_position_to_interview(): void
    {
        $job = $this->opening();
        $this->post("/career/{$job->id}/apply", $this->application())->assertRedirect(route('career.index'));
        $candidate = Candidate::query()->sole();
        $request = Request::create('/', 'POST', [
            'name' => $candidate->name,
            'email' => $candidate->email,
            'job_opening_id' => $job->id,
            'source_other' => '1',
            'source_detail' => $candidate->source_detail,
            'status' => Candidate::STATUS_HR_INTERVIEW,
        ]);

        app(RecruitmentCandidateController::class)->update($request, $candidate);
        $this->assertNull($candidate->refresh()->position_id);
        $this->assertSame(Candidate::STATUS_HR_INTERVIEW, $candidate->status);
        $this->assertDatabaseHas('recruitment_candidate_status_histories', [
            'candidate_id' => $candidate->id,
            'from_status' => Candidate::STATUS_APPLICATION_RECEIVED,
            'to_status' => Candidate::STATUS_HR_INTERVIEW,
        ]);
    }

    private function opening(array $attributes = []): JobOpening
    {
        return JobOpening::create($attributes + [
            'request_number' => uniqid('CAREER-'),
            'position_title' => 'Analyst',
            'publish_to_website' => true,
            'opens_at' => now()->subDay(),
            'closes_at' => now()->addDay(),
            'posting_url' => 'https://private.example.test/internal',
        ]);
    }

    private function application(string $email = 'pelamar@example.test'): array
    {
        return [
            'name' => 'Pelamar Uji',
            'email' => $email,
            'phone' => '081234567890',
            'consent' => '1',
            'documents' => ['cv' => ['file' => $this->pdf()]],
        ];
    }

    private function pdf(): UploadedFile
    {
        return UploadedFile::fake()->createWithContent('cv.pdf', "%PDF-1.4\n%%EOF");
    }
}
