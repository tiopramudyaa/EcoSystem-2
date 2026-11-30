<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Announcement;
use App\Models\AuditLog;
use App\Models\Employee;
use App\Services\AnnouncementDeliveryService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;
use Throwable;

class AnnouncementController extends Controller
{
    public function index(Request $request): View
    {
        $employee = Employee::findOrFail($request->session()->get('user.id'));

        return view('admin.announcements.index', [
            'announcements' => Announcement::latest()->orderByDesc('id')->paginate(25),
            'canCreate' => $employee->hasMenuPermission('control-center.announcements', 'can_create'),
            'canEdit' => $employee->hasMenuPermission('control-center.announcements', 'can_edit'),
            'canDelete' => $employee->hasMenuPermission('control-center.announcements', 'can_delete'),
        ]);
    }

    public function store(Request $request, AnnouncementDeliveryService $delivery): RedirectResponse
    {
        $data = $this->validated($request);
        $actor = $request->session()->get('user.id');
        $announcement = DB::transaction(function () use ($data, $actor) {
            $announcement = Announcement::create($data + ['created_by' => $actor, 'updated_by' => $actor]);
            $this->audit($announcement, 'created', null, $announcement->getAttributes());

            return $announcement;
        });

        return $this->published($delivery, $announcement, 'created');
    }

    public function update(Request $request, int $announcement, AnnouncementDeliveryService $delivery): RedirectResponse
    {
        $data = $this->validated($request);
        $actor = $request->session()->get('user.id');
        $saved = DB::transaction(function () use ($data, $actor, $announcement) {
            $row = Announcement::lockForUpdate()->findOrFail($announcement);
            $before = $row->getAttributes();
            $row->update($data + ['updated_by' => $actor]);
            $this->audit($row, 'updated', $before, $row->getAttributes());

            return $row;
        });

        return $this->published($delivery, $saved, 'updated');
    }

    public function destroy(int $announcement): RedirectResponse
    {
        DB::transaction(function () use ($announcement) {
            $row = Announcement::lockForUpdate()->findOrFail($announcement);
            $this->audit($row, 'deleted', $row->getAttributes(), null);
            $row->delete();
        });

        return to_route('admin.announcements.index')->with('success', __('announcements.deleted'));
    }

    private function validated(Request $request): array
    {
        $data = $request->validate([
            'title' => ['required', 'string', 'max:255'],
            'content' => ['required', 'string', 'max:16000'],
            'popup_duration_seconds' => ['nullable', 'integer', 'min:0', 'max:2147483'],
            'starts_at' => ['nullable', 'date_format:Y-m-d\TH:i'],
            'ends_at' => ['nullable', 'date_format:Y-m-d\TH:i'],
            'is_active' => ['nullable', 'boolean'],
        ], [], [
            'title' => __('announcements.title'),
            'content' => __('announcements.content'),
            'popup_duration_seconds' => __('announcements.popup_duration'),
            'starts_at' => __('announcements.starts_at'),
            'ends_at' => __('announcements.ends_at'),
            'is_active' => __('announcements.active'),
        ]);

        if (isset($data['starts_at'], $data['ends_at']) && $data['ends_at'] < $data['starts_at']) {
            throw \Illuminate\Validation\ValidationException::withMessages([
                'ends_at' => __('announcements.invalid_period'),
            ]);
        }

        return array_replace([
            'starts_at' => null, 'ends_at' => null,
        ], $data, [
            'popup_duration_seconds' => (int) ($data['popup_duration_seconds'] ?? 0),
            'is_active' => $request->boolean('is_active'),
        ]);
    }

    private function published(AnnouncementDeliveryService $delivery, Announcement $announcement, string $event): RedirectResponse
    {
        try {
            $delivery->broadcast($announcement->id);
        } catch (Throwable $error) {
            report($error);

            return to_route('admin.announcements.index')->with('warning', __('announcements.delivery_delayed'));
        }

        return to_route('admin.announcements.index')->with('success', __("announcements.{$event}"));
    }

    private function audit(Announcement $announcement, string $event, ?array $before, ?array $after): void
    {
        AuditLog::recordAction('Announcements', Announcement::class, $announcement->id, $event,
            $announcement->title, "Announcement {$event}", $before, $after);
    }
}
