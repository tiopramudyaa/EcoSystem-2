<?php

namespace App\Http\Controllers\VendorPortal;

use App\Http\Controllers\Controller;
use App\Models\Legal\VendorOnboarding\VendorAccount;
use App\Models\Legal\VendorOnboarding\VendorDocument;
use App\Models\Legal\VendorOnboarding\VendorRegistration;
use App\Services\Legal\VendorApplicationInput;
use App\Services\Legal\VendorOnboardingService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;

class VendorApplicationController extends Controller
{
    public function __construct(private VendorOnboardingService $onboarding) {}

    public function show(Request $request)
    {
        $registration = $this->registration($request)->load('documents.field');
        $answers = $registration->answers()->pluck('answer', 'question_id');
        $questions = $registration->isEditable()
            ? $this->onboarding->questions($registration->vendor_type)
            : $this->onboarding->answeredQuestions($registration);

        return view('vendor-portal.dashboard', [
            'registration' => $registration,
            'history' => $registration->logs()->where('visible_to_vendor', true)->get(),
            'questions' => $questions,
            'answers' => $answers,
            'fields' => $this->onboarding->documentFields($registration->vendor_type),
            'profile' => array_keys($this->onboarding->requiredProfileFields($registration->vendor_type)),
            'documents' => $registration->documents->groupBy('field_id'),
        ]);
    }

    public function save(Request $request)
    {
        $registration = $this->registration($request);
        $profile = VendorApplicationInput::profile($request, true);
        if ($registration->isPersonal()) {
            unset($profile['pic_name'], $profile['pic_phone'], $profile['pic_email']);
        }

        $rules = ['answers' => ['nullable', 'array']];
        foreach ($this->onboarding->questions($registration->vendor_type) as $question) {
            $key = 'answers.' . $question->id;
            if ($question->type === 'checkbox') {
                $rules[$key] = ['present', 'array'];
                $rules[$key . '.*'] = ['nullable', 'string', Rule::in($question->options ?? [])];
            } elseif ($question->type === 'radio') {
                $rules[$key] = ['nullable', 'string', Rule::in($question->options ?? [])];
            } else {
                $rules[$key] = ['nullable', 'string', 'max:5000'];
            }
        }

        $answers = $request->validate($rules)['answers'] ?? [];
        $result = $this->onboarding->saveProfile($registration, $profile, $answers);
        abort_unless($result['ok'], 409, __('vendor_portal.locked'));

        return $this->done('saved');
    }

    public function submit(Request $request)
    {
        $result = $this->onboarding->submit($this->registration($request), null);

        return $result['ok']
            ? $this->done('submitted')
            : redirect()->route('vendor.dashboard')->withErrors(['application' => __('vendor_portal.submit_failed')])
                ->with('missing', $result['missing']);
    }

    public function upload(Request $request)
    {
        $allowed = $this->onboarding->documentFields($this->registration($request)->vendor_type)->keyBy('id');
        $data = $request->validate([
            'field_id' => ['required', 'integer', Rule::in($allowed->keys()->all())],
            'files' => ['required', 'array', 'min:1', 'max:20'],
            'files.*' => array_merge(['required'], array_diff(VendorApplicationInput::fileRules(), ['nullable'])),
        ]);

        $written = [];
        try {
            DB::transaction(function () use ($request, $data, $allowed, &$written) {
                $registration = $this->registration($request, true);
                abort_unless($registration->isEditable(), 409, __('vendor_portal.locked'));
                foreach ($data['files'] as $file) {
                    $document = $this->onboarding->addDocument($registration, $allowed[$data['field_id']], $file, null);
                    $written[] = $document->path;
                }
            });
        } catch (\Throwable $exception) {
            Storage::disk(VendorOnboardingService::DISK)->delete($written);
            throw $exception;
        }

        return $this->done('documents_saved');
    }

    public function download(Request $request, int $document)
    {
        $record = $this->registration($request)->documents()->findOrFail($document);
        $disk = Storage::disk(VendorOnboardingService::DISK);
        abort_unless($record->path && $disk->exists($record->path), 404);
        $name = preg_replace('/[\\\\\/\r\n"]+/', '_', $record->original_name) ?: 'file';
        return $disk->download($record->path, $name, [
            'Content-Type' => 'application/octet-stream', 'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    public function delete(Request $request, int $document)
    {
        $path = DB::transaction(function () use ($request, $document) {
            $registration = $this->registration($request, true);
            abort_unless($registration->isEditable(), 409, __('vendor_portal.locked'));
            $record = $registration->documents()->findOrFail($document);
            abort_if($record->legacy_id && !$record->path, 409, __('vendor_portal.file_missing'));
            $record->delete();

            return $record->path;
        });
        if ($path) {
            Storage::disk(VendorOnboardingService::DISK)->delete($path);
        }

        return $this->done('document_deleted');
    }

    private function registration(Request $request, bool $lock = false): VendorRegistration
    {
        $relation = $request->attributes->get(VendorAccount::class)->registration();
        return $lock ? $relation->lockForUpdate()->firstOrFail() : $relation->firstOrFail();
    }

    private function done(string $message)
    {
        return redirect()->route('vendor.dashboard')->with('success', __('vendor_portal.' . $message));
    }
}
