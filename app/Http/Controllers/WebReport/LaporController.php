<?php

namespace App\Http\Controllers\WebReport;

use App\Http\Controllers\Controller;
use App\Models\WebReport;
use App\Services\WebReport\WebReportIntake;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Validator;
use Throwable;

class LaporController extends Controller
{
    public function form(Request $request)
    {
        return $this->render($request, $request->session()->pull('lapor_sent') ? 'msg_success' : '');
    }

    public function submit(Request $request, WebReportIntake $intake)
    {
        $challenge = $request->session()->pull('lapor_captcha');
        $answer = $request->input('captcha');
        $token = $request->input('captcha_token');
        $fields = array_filter(
            $request->only('nama_pelapor', 'kontak', 'nama_terlapor', 'kronologi'),
            'is_string',
        );
        if (!is_array($challenge) || !is_string($answer) || !is_string($token)
            || !hash_equals($challenge['token'], $token) || !hash_equals($challenge['answer'], $answer)) {
            return $this->render($request, 'msg_captcha', $fields, 422);
        }

        $validator = Validator::make($request->all(), [
            'nama_pelapor' => 'nullable|string|max:100',
            'kontak' => 'nullable|string|max:150',
            'nama_terlapor' => 'required|string|max:150',
            'kronologi' => 'required|string|max:20000',
            'bukti' => 'nullable|file|max:' . config('web-report.evidence_max_kb'),
        ]);
        if ($validator->fails()) {
            $failed = $validator->failed();
            $message = match (true) {
                isset($failed['bukti']['Max']) => 'msg_filesize',
                isset($failed['bukti']) => 'msg_upload',
                isset($failed['nama_terlapor']['Required']), isset($failed['kronologi']['Required']) => 'msg_required',
                default => 'msg_invalid',
            };

            return $this->render($request, $message, $fields, 422);
        }

        $data = $validator->validated();
        try {
            $intake->create([
                'reporter_name' => $data['nama_pelapor'] ?? null,
                'reporter_contact' => $data['kontak'] ?? null,
                'reported_name' => $data['nama_terlapor'],
                'chronology' => $data['kronologi'],
            ], $request->file('bukti'), $this->language($request), laporOrigin: WebReport::LAPOR_PUBLIC);
        } catch (Throwable $e) {
            Log::error('LAPOR submission could not be stored.', ['exception_type' => $e::class]);

            return $this->render($request, 'msg_error', $fields, 503);
        }

        return redirect()->route('lapor.form')->with('lapor_sent', true);
    }

    private function render(Request $request, string $message, array $fields = [], int $status = 200)
    {
        $lang = $this->language($request);
        $T = config("lapor.{$lang}");
        $captcha = (string) random_int(1000, 9999);
        $token = bin2hex(random_bytes(16));
        $request->session()->put('lapor_captcha', ['answer' => $captcha, 'token' => $token]);

        return response()->view('web-report.lapor', [
            'T' => $T,
            'lang' => $lang,
            'captcha' => $captcha,
            'captchaToken' => $token,
            'fields' => $fields,
            'switch_url' => '?lang=' . $T['switch_lang'],
            'msg' => $T[$message] ?? '',
            'mtype' => $message === 'msg_success' ? 'success' : 'error',
        ], $status)->header('Cache-Control', 'no-store, private');
    }

    private function language(Request $request): string
    {
        $lang = $request->query('lang');
        if (in_array($lang, ['en', 'id'], true)) {
            $request->session()->put('lapor_lang', $lang);
        }

        return $request->session()->get('lapor_lang', 'en');
    }
}
