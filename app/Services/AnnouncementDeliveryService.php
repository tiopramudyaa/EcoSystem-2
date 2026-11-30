<?php

namespace App\Services;

use App\Models\Announcement;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class AnnouncementDeliveryService
{
    public function activeEmployeeId(?array $user): ?int
    {
        $employeeId = (int) ($user['id'] ?? 0);
        if (($user['type'] ?? null) !== 'employee' || $employeeId < 1) {
            return null;
        }

        return $this->eligibleEmployees()->where('employee.employee_id', $employeeId)->exists()
            ? $employeeId
            : null;
    }

    public function syncForSession(?array $user): void
    {
        if (($user['type'] ?? null) !== 'employee') {
            return;
        }

        $missing = Announcement::onAir()
            ->whereNotExists(function (Builder $query) use ($user) {
                $query->selectRaw('1')->from('announcement_deliveries')
                    ->whereColumn('announcement_id', 'announcements.id')
                    ->where('employee_id', $user['id'] ?? 0);
            })->pluck('id');

        if ($missing->isEmpty()) {
            return;
        }

        $employeeId = $this->activeEmployeeId($user);
        if ($employeeId !== null) {
            foreach ($missing as $announcementId) {
                $this->deliver($announcementId, collect([$employeeId]));
            }
        }
    }

    public function broadcast(int $announcementId): void
    {
        if (!Announcement::onAir()->whereKey($announcementId)->exists()) {
            return;
        }

        $this->eligibleEmployees()->select('employee.employee_id')
            ->chunkById(200, function (Collection $employees) use ($announcementId) {
                $this->deliver($announcementId, $employees->pluck('employee_id'));
            }, 'employee.employee_id', 'employee_id');
    }

    public function pending(int $employeeId): Collection
    {
        return Announcement::onAir()->select([
            'announcements.id', 'title', 'content', 'popup_duration_seconds', 'starts_at', 'ends_at',
        ])->join('announcement_deliveries as delivery', 'delivery.announcement_id', '=', 'announcements.id')
            ->where('delivery.employee_id', $employeeId)
            ->whereNull('delivery.dismissed_at')
            ->orderByRaw('COALESCE(starts_at, announcements.created_at) DESC')
            ->orderByDesc('announcements.id')
            ->get();
    }

    public function dismiss(int $employeeId, array $ids): void
    {
        DB::table('announcement_deliveries')->where('employee_id', $employeeId)
            ->whereIn('announcement_id', $ids)->whereNull('dismissed_at')
            ->update(['dismissed_at' => now()]);
    }

    private function eligibleEmployees(): Builder
    {
        return DB::table('employee')->where('employee.is_active', true)
            ->whereExists(function (Builder $query) {
                $query->selectRaw('1')->from('auth_users')
                    ->whereColumn('auth_users.employee_id', 'employee.employee_id')
                    ->where('auth_users.is_active', true);
            });
    }

    private function deliver(int $announcementId, Collection $employeeIds): void
    {
        DB::transaction(function () use ($announcementId, $employeeIds) {
            // Serializes delivery with other deliveries and with updates/deletes of this announcement.
            $announcement = Announcement::onAir()->lockForUpdate()->find($announcementId);
            if ($announcement === null) {
                return;
            }

            $existing = DB::table('announcement_deliveries')->where('announcement_id', $announcementId)
                ->whereIn('employee_id', $employeeIds)->pluck('employee_id');
            $recipients = $employeeIds->diff($existing);
            if ($recipients->isEmpty()) {
                return;
            }

            $now = now();
            DB::table('announcement_deliveries')->insert($recipients->map(fn (int $employeeId) => [
                'announcement_id' => $announcementId,
                'employee_id' => $employeeId,
            ])->all());

            // Announcements are in-app notifications, like in the source application.
            DB::table('notifications')->insert($recipients->map(fn (int $employeeId) => [
                'employee_id' => $employeeId,
                'type' => 'announcement',
                'preview' => $announcement->title,
                'link' => route('notifications.index', [], false),
                'is_read' => false,
                'created_at' => $now,
                'updated_at' => $now,
            ])->all());
        }, 3);
    }
}
