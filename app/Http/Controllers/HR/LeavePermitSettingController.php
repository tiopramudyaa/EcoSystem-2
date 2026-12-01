<?php

namespace App\Http\Controllers\HR;

use App\Http\Controllers\Controller;
use App\Http\Controllers\HR_General\Concerns\SyncsApprovalWorkflow;
use App\Models\LeavePermitApprovalStep;
use App\Models\LeavePermitSetting;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

/**
 * Leave & Permit Settings: how much notice a request needs (standard, minimum, urgent exception) and who approves, in which order.
 * The workflow is real: a new step applies to the next application; applications in progress keep the steps they were created with.
 */
class LeavePermitSettingController extends Controller
{
    use SyncsApprovalWorkflow;

    /** The settings are the last tab of the Leave & Permit page; the old URL leads there. */
    public function edit()
    {
        return redirect()->route('hr-general.leave-permit', ['tab' => 'settings']);
    }

    /** Everything the Settings tab needs (settings row, steps, positions and people for the editor). */
    public function panelData(): array
    {
        return [
            'settings' => LeavePermitSetting::current(),
            'steps'    => LeavePermitApprovalStep::forLeavePermit()->with('role')->orderBy('order_seq')->get(),
            ...$this->workflowLookups(),
        ];
    }

    public function update(Request $request)
    {
        $data = $request->validate([
            'standard_notice_days'    => ['required', 'integer', 'between:0,365'],
            'min_notice_days'         => ['required', 'integer', 'between:0,365', 'lte:standard_notice_days'],
            'justification_min_chars' => ['required', 'integer', 'between:0,500'],
        ], [
            'min_notice_days.lte' => 'The minimum notice cannot be longer than the standard notice.',
        ]);
        $data['allow_urgent_exception'] = $request->boolean('allow_urgent_exception');
        $data['updated_by'] = session('user.id');

        $settings = LeavePermitSetting::current();
        $before = $settings->only(array_keys($data));
        $settings->update($data);

        Log::info('Leave & Permit settings updated.', ['actor_id' => session('user.id'), 'before' => $before, 'after' => $settings->only(array_keys($before))]);

        return redirect()->route('hr-general.leave-permit', ['tab' => 'settings'])->with('success', 'Leave & Permit rules saved. They apply to new requests from now on.');
    }

    public function syncSteps(Request $request)
    {
        return $this->syncWorkflow(
            $request,
            LeavePermitApprovalStep::class,
            LeavePermitApprovalStep::MODULE,
            ['name' => true, 'dynamic' => ['supervisor' => LeavePermitApprovalStep::TYPE_DIRECT_MANAGER]],
            'hr-general.leave-permit',
            documents: 'requests',
        );
    }
}
