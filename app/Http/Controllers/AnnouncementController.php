<?php

namespace App\Http\Controllers;

use App\Models\Announcement;
use App\Services\AnnouncementDeliveryService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class AnnouncementController extends Controller
{
    public function pending(Request $request, AnnouncementDeliveryService $delivery): JsonResponse
    {
        $user = $request->session()->get('user');
        $employeeId = $delivery->activeEmployeeId($user);
        abort_if($employeeId === null, 403);

        $delivery->syncForSession($user);
        $announcements = $delivery->pending($employeeId)->map(fn (Announcement $announcement) => [
            'id' => $announcement->id,
            'title' => $announcement->title,
            'content' => $announcement->content,
            'popup_duration_seconds' => $announcement->popup_duration_seconds,
            'starts_at' => $announcement->starts_at?->format('d/m/Y H:i'),
            'ends_at' => $announcement->ends_at?->format('d/m/Y H:i'),
        ]);

        return response()->json(['announcements' => $announcements])->header('Cache-Control', 'no-store');
    }

    public function dismiss(Request $request, AnnouncementDeliveryService $delivery): Response
    {
        $employeeId = $delivery->activeEmployeeId($request->session()->get('user'));
        abort_if($employeeId === null, 403);

        $data = $request->validate([
            'announcement_ids' => ['required', 'array', 'list'],
            'announcement_ids.*' => ['required', 'integer', 'min:1', 'distinct'],
        ]);
        $delivery->dismiss($employeeId, $data['announcement_ids']);

        return response()->noContent();
    }
}
