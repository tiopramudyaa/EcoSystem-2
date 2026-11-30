<?php

namespace App\Http\Controllers\SalesPortal;

use App\Http\Controllers\Controller;
use App\Models\Legal\SalesCompliance\SalesAccount;
use App\Models\Legal\SalesCompliance\SalesComplianceAttachment;
use App\Models\Legal\SalesCompliance\SalesComplianceRequest;
use App\Services\Legal\SalesComplianceService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;

class SalesApplicationController extends Controller
{
    public function __construct(private SalesComplianceService $service) {}

    public function index(Request $request)
    {
        return view('sales-portal.dashboard', ['rows' => $this->owned($request)->latest('id')->paginate(20)]);
    }

    public function create(Request $request)
    {
        $result = $this->service->saveDraft(null, [
            'employee_id' => null,
            'sales_account_id' => $request->attributes->get(SalesAccount::class)->id,
            'project_name' => '',
            'customer_name' => '',
            'pic_name' => '',
        ], []);

        return redirect()->route('sales.requests.show', $result['request']->id);
    }

    public function show(Request $request, int $id)
    {
        $deal = $this->owned($request)->with(['attachments', 'logs', 'answers.question', 'approvals'])->findOrFail($id);

        return view('sales-portal.request', [
            'deal' => $deal,
            'questions' => $deal->isEditable() ? $this->service->questions() : collect(),
            'answers' => $deal->answers->keyBy('question_id'),
            'types' => array_keys(SalesComplianceAttachment::TYPES),
        ]);
    }

    public function save(Request $request, int $id)
    {
        $questions = $this->service->questions();
        $rules = [
            'project_name' => 'nullable|string|max:255',
            'customer_name' => 'nullable|string|max:255',
            'pic_name' => 'nullable|string|max:255',
            'has_meeting' => 'required|boolean',
            'meeting_location' => 'nullable|string|max:500',
            'has_hospitality' => 'required|boolean',
            'hospitality_detail' => 'nullable|string|max:5000',
            'documents_received' => 'nullable|string|max:3000',
            'final_price' => 'nullable|numeric|decimal:0,2|min:0|max:999999999999999999',
            'mrp_price' => 'nullable|numeric|decimal:0,2|min:0|max:999999999999999999',
            'price_justification' => 'nullable|string|max:5000',
            'payment_method' => 'nullable|string|max:100',
            'contract_value' => 'nullable|numeric|decimal:0,2|min:0|max:999999999999999999',
            'contract_date' => 'nullable|date_format:Y-m-d',
            'answers' => 'nullable|array',
        ];
        foreach ($questions as $question) {
            $key = 'answers.' . $question->id;
            if ($question->type === 'checkbox') {
                $rules[$key] = ['nullable', 'array'];
                $rules[$key . '.*'] = ['string', Rule::in($question->options ?? [])];
            } elseif ($question->type === 'radio') {
                $rules[$key] = ['nullable', 'string', Rule::in($question->options ?? [])];
            } else {
                $rules[$key] = ['nullable', 'string', 'max:5000'];
            }
        }
        $data = $request->validate($rules);
        $answers = $data['answers'] ?? [];
        unset($data['answers']);
        foreach ($questions as $question) {
            $answers[$question->id] ??= $question->type === 'checkbox' ? [] : '';
        }
        foreach (['project_name', 'customer_name', 'pic_name'] as $field) {
            $data[$field] ??= '';
        }
        $data['documents_received'] = array_values(array_filter(array_map('trim', preg_split('/\R/', $data['documents_received'] ?? ''))));

        return $this->change($request, $id, fn ($deal) => $this->service->saveDraft($deal, $data, $answers));
    }

    public function submit(Request $request, int $id)
    {
        return $this->change($request, $id, fn ($deal) => $this->service->submit($deal, null));
    }

    public function reopen(Request $request, int $id)
    {
        return $this->change($request, $id, fn ($deal) => $this->service->reopen($deal, null));
    }

    public function upload(Request $request, int $id)
    {
        $data = $request->validate([
            'type' => ['required', Rule::in(array_keys(SalesComplianceAttachment::TYPES))],
            'file' => ['required', 'file', 'extensions:pdf,jpg,jpeg,png,webp', 'mimes:pdf,jpg,jpeg,png,webp', 'max:' . SalesComplianceService::ATTACHMENT_MAX_KB],
        ]);

        return $this->change($request, $id, function ($deal) use ($data) {
            abort_unless($deal->isEditable(), 409);
            $this->service->addAttachment($deal, $data['type'], $data['file'], null);
            return ['ok' => true];
        });
    }

    public function download(Request $request, int $id, int $attachment)
    {
        $file = $this->owned($request)->findOrFail($id)->attachments()->findOrFail($attachment);
        $disk = Storage::disk(SalesComplianceService::DISK);
        abort_unless($file->path && $disk->exists($file->path), 404);

        return $disk->download($file->path, str_replace(['/', '\\', "\r", "\n"], '_', $file->original_name), ['X-Content-Type-Options' => 'nosniff']);
    }

    public function deleteAttachment(Request $request, int $id, int $attachment)
    {
        return $this->change($request, $id, function ($deal) use ($attachment) {
            abort_unless($deal->isEditable(), 409);
            $file = $deal->attachments()->findOrFail($attachment);
            $file->delete();
            DB::afterCommit(fn () => Storage::disk(SalesComplianceService::DISK)->delete($file->path));
            return ['ok' => true];
        });
    }

    private function owned(Request $request)
    {
        return SalesComplianceRequest::where('sales_account_id', $request->attributes->get(SalesAccount::class)->id);
    }

    private function change(Request $request, int $id, callable $action)
    {
        $result = DB::transaction(fn () => $action($this->owned($request)->lockForUpdate()->findOrFail($id)));
        $redirect = redirect()->route('sales.requests.show', $id);

        return $result['ok']
            ? $redirect->with('success', __('sales_portal.saved'))
            : $redirect->with('error', $result['reason'])->with('missing', $result['missing'] ?? []);
    }
}
