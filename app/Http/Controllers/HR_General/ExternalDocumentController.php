<?php

namespace App\Http\Controllers\HR_General;

use App\Http\Controllers\Controller;
use App\Http\Controllers\HR_General\Concerns\ChecksExternalAccess;
use App\Http\Controllers\HR_General\Concerns\HandlesRecruitmentTables;
use App\Models\Letters\Letter;
use App\Services\External\ExternalConsultantService;
use App\Services\External\ExternalDocumentService;
use App\Services\Letters\LetterNumberService;
use App\Support\External\ExternalRules;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * External → Assignment Letter / Employment Certificate / Reference Letter (tiga slug, satu controller; jenis dari rute).
 *
 * V daftar arsip + buka/unduh PDF · C buat surat. Surat tercatat di Letter Register sebagai surat keluar (nomor dari urutan
 * surat keluar); membatalkan (void) dan mengubah surat dilakukan di Letter Templates, oleh pemegang izinnya di sana.
 */
class ExternalDocumentController extends Controller
{
    use ChecksExternalAccess;
    use HandlesRecruitmentTables;

    public function __construct(
        private ExternalDocumentService $documents,
        private ExternalConsultantService $consultants,
        private LetterNumberService $numbers,
    ) {}

    public function index(Request $request, string $type)
    {
        $doc = $this->definition($type);
        $filters = ['search' => trim((string) $request->query('search')), 'status' => (string) $request->query('status')];
        $perPage = $this->perPage($request);
        $rows = $this->documents->listing($type, $filters, $perPage);

        $data = [
            'type'           => $type,
            'doc'            => $doc,
            'rows'           => $rows,
            'creators'       => $this->documents->names($rows->getCollection()->pluck('created_by')->all()),
            'filters'        => $filters,
            'perPage'        => $perPage,
            'perPageOptions' => self::PER_PAGE_OPTIONS,
            'filterForm'     => 'extDocFilters',
        ];

        if ($request->ajax()) {
            return view('rpmo.external.documents.components.list-table', $data);
        }

        $internalReference = $type === ExternalRules::INTERNAL_REFERENCE;
        $definitions = $internalReference ? [$type => $doc] : ExternalRules::DOCUMENTS;
        $tabs = array_filter($definitions, fn ($definition) => $this->canView($definition['slug']));
        $creatable = array_filter($tabs, fn ($definition) => $this->employeeCan($definition['slug'], 'create'));
        $canCreate = isset($creatable[$type]);
        $recipients = [];
        if ($canCreate) {
            if (!$internalReference) {
                $recipients = array_map(fn ($person) => [
                    'id' => $person['id'], 'eci' => $person['eci'], 'name' => $person['name'], 'external' => true,
                    'client' => $person['client'], 'start' => $person['start'], 'end' => $person['end'],
                ], $this->consultants->options());
            }
            if ($internalReference || isset($creatable['assignment'])) {
                $internal = $this->documents->internalRecipients(activeOnly: !$internalReference)->with('basicData')->get()->map(fn ($employee) => [
                    'id' => $employee->employee_id, 'eci' => $employee->eci, 'name' => $employee->fullNameLabel(), 'external' => false,
                ])->sortBy('name', SORT_NATURAL | SORT_FLAG_CASE)->values()->all();
                $recipients = [...$internal, ...$recipients];
            }
        }

        return view('rpmo.external.documents.index', $data + [
            'counts'         => $this->documents->counts(array_keys($tabs)),
            'tabs'           => $tabs,
            'canCreate'      => $canCreate,
            'recipients'     => $recipients,
            'contracts'      => $canCreate && !$internalReference ? $this->documents->contractsByConsultant() : [],
            'form'           => $this->documents->formOptions($this->actorId(), $type, $creatable),
            'openConsultant' => (int) $request->query('consultant'),
            'letterTypes'    => $creatable,
        ]);
    }

    public function store(Request $request, string $type)
    {
        $doc = $this->definition($type);
        $input = $request->validate($this->rules($type));

        $employeeId = (int) $input['employee_id'];
        $internal = ($type === 'assignment' || $type === ExternalRules::INTERNAL_REFERENCE)
            && $this->documents->internalRecipients(activeOnly: $type === 'assignment')->whereKey($employeeId)->exists();
        $consultant = $type === ExternalRules::INTERNAL_REFERENCE ? null : $this->consultants->find($employeeId);
        if (!$internal && $consultant === null) {
            $message = match ($type) {
                'assignment' => 'Pick an active employee or an external consultant.',
                ExternalRules::INTERNAL_REFERENCE => 'Pick an internal employee.',
                default => 'Pick an external consultant.',
            };
            throw ValidationException::withMessages(['employee_id' => $message]);
        }
        if (!empty($input['contract_no'])) {
            $owned = $consultant && collect($this->documents->contractsByConsultant()[$employeeId] ?? [])->contains('no', $input['contract_no']);
            if (!$owned) {
                throw ValidationException::withMessages(['contract_no' => 'Pick an external contract that belongs to the selected consultant.']);
            }
        }
        if ($error = ExternalRules::letterPeriodError($input['period_from'] ?? null, $input['period_to'] ?? null, $type === 'assignment')) {
            throw ValidationException::withMessages(['period_to' => $error]);
        }
        $typed = trim((string) ($input['letter_number'] ?? ''));
        if ($typed !== '' && $this->numbers->outgoingNumberUsed($typed)) {
            throw ValidationException::withMessages(['letter_number' => 'That letter number is already used.']);
        }

        $result = $this->documents->create($type, $input + ['sign_now' => $request->boolean('sign_now')], $this->actorId());
        $letter = $result['letter'];

        $redirect = redirect()->route($doc['route'])
            ->with('success', "{$doc['label']} {$letter->letter_number} created and archived" . ($result['signed'] ? ' - signed.' : '.'))
            ->with('openPdf', route('general.external.documents.pdf', $letter));

        return $result['sign_problem'] ? $redirect->with('warning', 'The letter was not signed: ' . $result['sign_problem']) : $redirect;
    }

    /** PDF dengan kop surat. Boleh dibuka siapa pun yang memegang menu jenis surat itu. */
    public function pdf(Letter $letter)
    {
        $key = ExternalRules::portalDocumentKey($letter->template_key, $letter->fields[ExternalRules::PORTAL_FIELD] ?? null);
        abort_if($key === null || $letter->direction !== Letter::DIRECTION_OUTGOING, 404);
        abort_unless($this->canView(ExternalRules::document($key)['slug']), 403, 'You do not have access to this document type.');

        $pdf = $letter->toPdf();

        return request()->boolean('download') ? $pdf->download($letter->fileName()) : $pdf->stream($letter->fileName());
    }

    // ── helpers ───────────────────────────────────────────────────────────

    private function definition(string $type): array
    {
        $definition = ExternalRules::document($type);
        abort_if($definition === null, 404);

        return $definition;
    }

    private function rules(string $type): array
    {
        $assignment = $type === 'assignment';

        return [
            'letter_date'           => 'required|date',
            'letter_number'         => 'nullable|string|max:100',
            'addressed_to'          => 'nullable|string|max:255',
            'purpose'               => [in_array($type, ['reference', ExternalRules::INTERNAL_REFERENCE], true) ? 'nullable' : 'required', 'string', 'max:5000'],
            'employee_id'           => 'required|integer|exists:employee,employee_id',
            'contract_no'           => 'nullable|string|max:100',
            'location'              => [$assignment ? 'required' : 'nullable', 'string', 'max:255'],
            'period_from'           => [$assignment ? 'required' : 'nullable', 'date'],
            'period_to'             => [$assignment ? 'required' : 'nullable', 'date'],
            'signatory_employee_id' => ['required', 'integer', Rule::in($this->documents->signerOptions($type)['options']->pluck('id')->all())],
            'signatory_title'       => 'required|string|max:150',
            'language'              => ['required', Rule::in(array_keys(\App\Models\LetterTypeSetting::LANGUAGES))],
            'notes'                 => 'nullable|string|max:2000',
        ];
    }
}
