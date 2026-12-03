<?php

namespace App\Http\Controllers;

use App\Models\AppConfig;
use App\Models\AuditLog;
use App\Support\EcoSlipIntegration;
use App\Support\EcoSlipWebhook;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\View\View;
use RuntimeException;
use Throwable;

class EcoSlipIntegrationController extends Controller
{
    public function index(): View
    {
        abort_unless(EcoSlipIntegration::canManage(), 403);
        $settings = EcoSlipIntegration::settings();
        $configured = [];
        foreach (EcoSlipIntegration::DATASETS as $dataset) {
            $configured[$dataset] = EcoSlipIntegration::token($dataset) !== '';
        }

        return view('settings.ecoslip-integration', [
            'url' => $settings['url'], 'enabled' => $settings['enabled'], 'revision' => $settings['revision'],
            'secretSaved' => array_key_exists('webhook', $settings['credentials']),
            'configured' => $configured,
            'shared' => EcoSlipIntegration::datasetStates($settings),
            'history' => DB::table('ecoslip_outbox')->latest('id')->limit(50)->get(),
        ]);
    }

    public function save(Request $request): RedirectResponse
    {
        abort_unless(EcoSlipIntegration::canManage(), 403);
        $input = Validator::make($request->post(), [
            'ecoslip_origin' => ['required', 'string', 'max:253'],
            'revision' => ['nullable', 'uuid'],
            'enabled' => ['sometimes', 'boolean'],
            'reuse' => ['sometimes', 'boolean'],
            'share' => ['sometimes', 'array'],
            'share.*' => ['boolean'],
            'employees' => ['nullable', 'string', 'max:1024', 'regex:/\A[!-~]+\z/'],
            'attendance' => ['nullable', 'string', 'max:1024', 'regex:/\A[!-~]+\z/'],
            'internal-timesheets' => ['nullable', 'string', 'max:1024', 'regex:/\A[!-~]+\z/'],
            'webhook' => ['nullable', 'string', 'min:32', 'max:1024', 'regex:/\A[!-~]+\z/'],
        ]);
        if ($input->fails()) {
            return back()->withErrors($input);
        }
        $data = $input->validated();
        $url = EcoSlipIntegration::origin($data['ecoslip_origin']);
        if ($url === null) {
            return back()->withErrors(['ecoslip_origin' => 'Enter an HTTPS base URL without a path, query, or credentials.']);
        }
        try {
            EcoSlipIntegration::publicAddress($url);
        } catch (Throwable) {
            return back()->withErrors(['ecoslip_origin' => 'The EcoSlip URL must resolve to public addresses.']);
        }

        try {
            DB::transaction(function () use ($data, $url): void {
                $row = AppConfig::where('key', EcoSlipIntegration::KEY)->lockForUpdate()->first();
                $current = json_decode($row?->value ?? '[]', true, flags: JSON_THROW_ON_ERROR);
                if (($current['revision'] ?? '') !== ($data['revision'] ?? '')) {
                    throw new RuntimeException('Settings were changed. Reload the page and try again.');
                }

                // Inbound tokens belong to HCM. Only the callback secret is tied to the destination.
                $credentials = $current['credentials'] ?? [];
                if (($current['url'] ?? EcoSlipIntegration::DEFAULT_URL) !== $url && !($data['reuse'] ?? false)) {
                    unset($credentials['webhook']);
                }
                foreach ([...EcoSlipIntegration::DATASETS, 'webhook'] as $key) {
                    if (isset($data[$key])) {
                        $credentials[$key] = Crypt::encryptString($data[$key]);
                    }
                }
                $enabled = (bool) ($data['enabled'] ?? false);
                if ($enabled && !isset($credentials['webhook'])) {
                    throw new RuntimeException('Save a webhook secret before enabling delivery.');
                }

                // Only known datasets are kept; one that is not submitted keeps its current state.
                $before = EcoSlipIntegration::datasetStates($current + ['datasets' => []]);
                $datasets = [];
                foreach (EcoSlipIntegration::DATASETS as $dataset) {
                    $datasets[$dataset] = array_key_exists($dataset, $data['share'] ?? [])
                        ? (bool) $data['share'][$dataset] : $before[$dataset];
                }

                $settings = [
                    'url' => $url, 'enabled' => $enabled,
                    'revision' => (string) Str::uuid(), 'credentials' => $credentials,
                    'datasets' => $datasets,
                ];
                if ($row) {
                    $row->update(['value' => json_encode($settings, JSON_THROW_ON_ERROR)]);
                } else {
                    $row = AppConfig::create([
                        'key' => EcoSlipIntegration::KEY, 'value' => json_encode($settings, JSON_THROW_ON_ERROR),
                        'description' => 'EcoSlip integration settings and encrypted credentials',
                    ]);
                }
                AuditLog::recordAction(
                    module: 'EcoSlip Integration', auditableType: 'AppConfig', auditableId: $row->id,
                    event: 'updated', description: 'Updated the EcoSlip integration',
                    old: ['url' => $current['url'] ?? EcoSlipIntegration::DEFAULT_URL, 'enabled' => $current['enabled'] ?? false, 'datasets' => $before],
                    new: ['url' => $url, 'enabled' => $enabled, 'datasets' => $datasets],
                );
            });
        } catch (\Illuminate\Database\QueryException) {
            return back()->withErrors(['settings' => 'Settings could not be saved. Reload the page and try again.']);
        } catch (RuntimeException $error) {
            return back()->withErrors(['settings' => $error->getMessage()]);
        }
        return back()->with('success', 'EcoSlip integration settings saved.');
    }

    public function test(EcoSlipWebhook $webhook): RedirectResponse
    {
        abort_unless(EcoSlipIntegration::canManage(), 403);
        try {
            $webhook->send(EcoSlipIntegration::settings(), 'ping');
        } catch (RuntimeException $error) {
            return back()->withErrors(['callback' => $error->getMessage()]);
        } catch (Throwable) {
            return back()->withErrors(['callback' => 'Callback test failed.']);
        }
        return back()->with('success', 'EcoSlip accepted the test webhook.');
    }

    public function retry(int $event): RedirectResponse
    {
        abort_unless(EcoSlipIntegration::canManage(), 403);
        $settings = EcoSlipIntegration::settings();
        abort_unless($settings['enabled'], 409);
        $count = DB::table('ecoslip_outbox')->where('id', $event)->where('revision', $settings['revision'])
            ->whereNotNull('error')->whereNotNull('finished_at')
            ->update(['available_at' => now(), 'finished_at' => null, 'attempts' => 0, 'error' => null]);

        return $count === 1 ? back()->with('success', 'Webhook queued for retry.')
            : back()->withErrors(['callback' => 'This webhook is no longer available for retry.']);
    }

    public function connection(Request $request): JsonResponse
    {
        $dataset = $request->query('dataset');
        if (!in_array($dataset, EcoSlipIntegration::DATASETS, true)) {
            return response()->json(['message' => 'Unknown dataset.'], 422, ['Cache-Control' => 'private, no-store']);
        }
        if (!EcoSlipIntegration::accepts($request, $dataset)) {
            return response()->json(['message' => 'Invalid or missing service token.'], 401, ['Cache-Control' => 'private, no-store']);
        }
        if ($disabled = EcoSlipIntegration::disabledResponse($dataset)) {
            return $disabled;
        }
        return response()->json(['dataset' => $dataset], 200, ['Cache-Control' => 'private, no-store']);
    }
}
