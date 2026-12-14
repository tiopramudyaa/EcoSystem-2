<?php

namespace App\Http\Controllers;

use App\Exceptions\AccommodationException;
use App\Models\AccommodationRequest;
use App\Services\AccommodationService;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * Halaman publik tempat penerima email Accommodation menekan Approve atau Reject. Tidak butuh login:
 * token acak di tautan email adalah kuncinya (hanya hash-nya disimpan). Membuka halaman tidak mengubah
 * apa pun; keputusan baru tersimpan lewat POST. Aturan ada di AccommodationService::decideByLink.
 */
class AccommodationDecisionController extends Controller
{
    public function __construct(private AccommodationService $accommodations) {}

    public function show(Request $request, string $token)
    {
        $link = $this->accommodations->linkByToken($token);
        $found = $link?->request;
        if (!$found) {
            return $this->page('accommodation.decision', ['state' => 'invalid'], 404);
        }

        return $this->page('accommodation.decision', $this->context($found, $token, [
            'email'  => $link->email,
            'choice' => in_array($request->query('choice'), ['approve', 'reject'], true) ? $request->query('choice') : null,
        ]));
    }

    public function decide(Request $request, string $token)
    {
        $link = $this->accommodations->linkByToken($token);
        $found = $link?->request;
        if (!$found) {
            return $this->page('accommodation.decision', ['state' => 'invalid'], 404);
        }

        $input = [
            'decision' => (string) $request->input('decision'),
            'reason'   => (string) $request->input('reason'),
        ];

        try {
            $done = $this->accommodations->decideByLink($token, $input['decision'], $input['reason']);
        } catch (AccommodationException $e) {
            // Show the answer on the same page with what the person typed, or the final state if it was decided meanwhile.
            return $this->page('accommodation.decision', $this->context($found->fresh(), $token, [
                'email'  => $link->email,
                'choice' => $input['decision'] ?: null,
                'error'  => $e->getMessage(),
                'old'    => $input,
            ]), 422);
        }

        return $this->page('accommodation.decision', ['state' => 'done', 'decision' => $done->status, 'number' => $done->request_number]);
    }

    /** @param array<string,mixed> $extra */
    private function context(AccommodationRequest $r, string $token, array $extra = []): array
    {
        $r->loadMissing(['items.employee.basicData', 'requester.basicData', 'ticket', 'project', 'attachments']);

        $state = 'open';
        if ($r->status !== 'submitted') {
            $state = 'decided';
        } elseif ($this->accommodations->linkExpired($r)) {
            $state = 'expired';
        }

        $blocked = $state === 'open' && !empty($extra['email']) ? $this->accommodations->blockedReason($r, $extra['email']) : null;
        if ($blocked) {
            $state = 'blocked';
        }

        return $extra + [
            'blocked'     => $blocked,
            'state'       => $state,
            'token'       => $token,
            'request'     => $r,
            'decidedText' => $r->status !== 'submitted' ? $this->accommodations->decidedText($r) : null,
            'by'          => $r->requester?->basicData?->full_name ?? ('EMP#' . $r->requester_id),
        ];
    }

    /** Keep the token out of caches, referrers and search engines. */
    private function page(string $view, array $data, int $status = 200): Response
    {
        return response()
            ->view($view, $data, $status)
            ->header('Cache-Control', 'no-store, private')
            ->header('Referrer-Policy', 'no-referrer')
            ->header('X-Robots-Tag', 'noindex, nofollow');
    }
}
