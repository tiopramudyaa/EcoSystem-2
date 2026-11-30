<?php

namespace App\Http\Controllers;

use App\Models\Recruitment\Candidate;
use App\Models\Recruitment\JobOpening;
use App\Models\Recruitment\RecruitmentOption;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Throwable;

class CareerController extends Controller
{
    private const FILE_LIMIT_KIB = 10 * 1024;
    private const APPLICATION_LIMIT_BYTES = 40 * 1024 * 1024;

    public function index(Request $request)
    {
        $input = $request->query('q');
        $query = is_string($input) ? mb_substr(trim($input), 0, 120) : '';
        $pattern = '%' . strtr($query, ['!' => '!!', '%' => '!%', '_' => '!_']) . '%';

        $jobs = $this->publishedJobs()
            ->select(['id', 'position_title', 'employment_type_id', 'location', 'closes_at', 'description'])
            ->with('employmentType:id,name')
            ->when($query !== '', fn (Builder $jobs) => $jobs->where(function (Builder $matching) use ($pattern) {
                $matching->whereRaw("position_title LIKE ? ESCAPE '!'", [$pattern])
                    ->orWhereRaw("location LIKE ? ESCAPE '!'", [$pattern]);
            }))
            ->orderByDesc('opens_at')
            ->orderByDesc('id')
            ->paginate(12)
            ->appends($query === '' ? [] : ['q' => $query])
            ->fragment('lowongan');

        return response()->view('career.index', compact('jobs', 'query'))
            ->header('Cache-Control', 'private, no-store');
    }

    public function show(string $job)
    {
        $opening = $this->publishedJobs()->with(['employmentType:id,name', 'requestedDocuments'])->findOrFail($job);
        $documents = $this->documentFields($opening);

        return response()->view('career.show', compact('opening', 'documents'))
            ->header('Cache-Control', 'private, no-store');
    }

    public function apply(Request $request, string $job)
    {
        $disk = Storage::disk('local');
        $paths = [];

        try {
            DB::transaction(function () use ($request, $job, $disk, &$paths) {
                // Check visibility after taking the lock. Updates to the opening also change its document requirements.
                $opening = JobOpening::query()->lockForUpdate()->findOrFail($job);
                abort_unless($opening->publish_to_website && $opening->isOpen(), 404);
                $data = $this->validatedApplication($request, $this->documentFields($opening));
                $email = mb_strtolower($data['email']);

                if ($opening->candidates()->whereRaw('LOWER(email) = ?', [$email])->exists()) {
                    return;
                }

                $candidate = $opening->candidates()->create([
                    'position_id'   => $opening->position_id,
                    'source_detail' => 'Career Website',
                    'name'          => $data['name'],
                    'email'         => $email,
                    'phone'         => $data['phone'] ?? null,
                    'status'        => Candidate::STATUS_APPLICATION_RECEIVED,
                ]);
                $candidate->recordStatus(null, $candidate->status, byEmployee: false);

                foreach ($data['documents'] ?? [] as $key => $document) {
                    $typeId = $key === 'cv'
                        ? RecruitmentOption::ofType(RecruitmentOption::TYPE_DOCUMENT_TYPE)->where('name', 'CV')->value('id')
                        : $key;
                    $attributes = ['document_type_id' => $typeId];

                    if ($file = $document['file'] ?? null) {
                        $directory = "recruitment/candidates/{$candidate->id}";
                        $filename = $file->hashName();
                        $path = "{$directory}/{$filename}";
                        $paths[] = $path;
                        if ($disk->putFileAs($directory, $file, $filename) === false) {
                            throw new RuntimeException('Unable to store a career application document.');
                        }

                        $candidate->documents()->create($attributes + [
                            'original_name' => mb_substr($file->getClientOriginalName(), 0, 255),
                            'disk'          => 'local',
                            'path'          => $path,
                            'mime_type'     => $file->getMimeType(),
                            'size'          => $file->getSize(),
                        ]);
                    } elseif ($url = $document['url'] ?? null) {
                        $candidate->documents()->create($attributes + [
                            'original_name' => mb_substr($url, 0, 255),
                            'url'           => $url,
                        ]);
                    }
                }
            });
        } catch (ValidationException $exception) {
            throw $exception->redirectTo(route('career.show', $job) . '#lamar');
        } catch (Throwable $exception) {
            if ($paths !== []) {
                try {
                    if (!$disk->delete($paths)) {
                        report(new RuntimeException('Unable to remove all rolled-back career application documents.'));
                    }
                } catch (Throwable $cleanupError) {
                    report($cleanupError);
                }
            }

            throw $exception;
        }

        return redirect()->route('career.index')->with('career_application_received', true);
    }

    private function publishedJobs(): Builder
    {
        return JobOpening::query()->where('publish_to_website', true)->open();
    }

    private function documentFields(JobOpening $job): array
    {
        if ($job->requestedDocuments->isEmpty()) {
            return [
                'cv' => ['name' => 'CV', 'required' => true, 'file' => true, 'link' => false, 'extensions' => ['pdf']],
            ];
        }

        return $job->requestedDocuments->mapWithKeys(fn (RecruitmentOption $type) => [
            $type->id => [
                'name'       => $type->name,
                'required'   => (bool) $type->pivot->is_required,
                'file'       => $type->acceptsFile(),
                'link'       => $type->acceptsLink(),
                'extensions' => $type->extensions(),
            ],
        ])->all();
    }

    private function validatedApplication(Request $request, array $documents): array
    {
        $rules = [
            'name'      => ['required', 'string', 'max:150'],
            'email'     => ['required', 'email', 'max:150'],
            'phone'     => ['nullable', 'string', 'max:30'],
            'consent'   => ['accepted'],
            'documents' => ['nullable', 'array:' . implode(',', array_keys($documents))],
        ];
        $attributes = ['name' => 'full name', 'email' => 'email', 'phone' => 'phone number'];

        foreach ($documents as $key => $document) {
            ['name' => $name, 'required' => $required, 'file' => $file, 'link' => $link, 'extensions' => $extensions] = $document;
            $field = "documents.{$key}";
            $rules[$field] = ['array:' . ($file && $link ? 'file,url' : ($file ? 'file' : 'url'))];
            $attributes[$field . '.file'] = $name;
            $attributes[$field . '.url'] = $name;

            if ($file) {
                $formats = implode(',', $extensions);
                $rules[$field . '.file'] = [
                    $required ? ($link ? "required_without:{$field}.url" : 'required') : 'nullable',
                    'nullable', 'file', 'max:' . self::FILE_LIMIT_KIB, "mimes:{$formats}", "extensions:{$formats}",
                ];
            }

            if ($link) {
                $rules[$field . '.url'] = [
                    $required ? ($file ? "required_without:{$field}.file" : 'required') : 'nullable',
                    'nullable', 'url:http,https', 'max:500',
                ];
                if ($file) {
                    $rules[$field . '.url'][] = "prohibits:{$field}.file";
                }
            }
        }

        $validator = Validator::make($request->all(), $rules, [
            'required'         => 'The :attribute field is required.',
            'accepted'         => 'Confirm that we can use your information to process your application.',
            'email'            => 'Enter a valid email address.',
            'string'           => 'The :attribute must be text.',
            'max.string'       => 'The :attribute must be :max characters or fewer.',
            'max.file'         => 'The file for :attribute must be 10 MB or smaller.',
            'uploaded'         => 'The file for :attribute could not be uploaded.',
            'file'             => 'Upload a file for :attribute.',
            'mimes'            => 'Use one of these formats for :attribute: :values.',
            'extensions'       => 'Use one of these file extensions for :attribute: :values.',
            'url'              => 'Enter a valid HTTP or HTTPS link for :attribute.',
            'required_without' => 'Upload a file or provide a link for :attribute.',
            'prohibits'        => 'Choose one submission method for :attribute.',
            'array'            => 'The selected documents do not match the job requirements. Review your application.',
        ], $attributes);

        $validator->after(function ($validator) use ($request, $documents) {
            $totalBytes = 0;
            foreach (array_keys($documents) as $key) {
                $file = $request->file("documents.{$key}.file");
                if ($file instanceof \Illuminate\Http\UploadedFile && $file->isValid()) {
                    $totalBytes += $file->getSize();
                }
            }
            if ($totalBytes > self::APPLICATION_LIMIT_BYTES) {
                $validator->errors()->add('documents', 'The total file size for one application must be 40 MB or smaller.');
            }
        });

        return $validator->validate();
    }
}
