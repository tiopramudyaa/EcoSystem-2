<?php

namespace App\Http\Controllers\SalesPortal;

use App\Http\Controllers\Controller;
use App\Models\Legal\SalesCompliance\SalesAccount;
use App\Services\Legal\SalesComplianceService;
use App\Services\Legal\SalesPortalMail;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;

class SalesAccessController extends Controller
{
    // Compare against bcrypt even for unknown addresses to keep login timing comparable.
    private const DUMMY_HASH = '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi';

    public function __construct(private SalesPortalMail $mail) {}

    public function index(Request $request)
    {
        return $request->attributes->get(SalesAccount::class)
            ? redirect()->route('sales.dashboard')
            : $this->page('login');
    }

    public function registration(Request $request)
    {
        $left = random_int(2, 9);
        $right = random_int(2, 9);
        $request->session()->put('sales.challenge', $left + $right);
        return $this->page('register', ['challenge' => "{$left} + {$right}"]);
    }

    public function register(Request $request)
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255'],
            'password' => $this->passwordRules(),
            'challenge' => ['required', 'integer'],
        ]);
        if ((int) $data['challenge'] !== $request->session()->pull('sales.challenge')) {
            throw ValidationException::withMessages(['challenge' => __('sales_portal.invalid_challenge')]);
        }

        $email = SalesAccount::normalizeEmail($data['email']);
        $hash = password_hash($data['password'], PASSWORD_BCRYPT);
        if (SalesAccount::where('email', $email)->exists()) {
            return $this->emailResult('verify_sent');
        }

        try {
            $account = SalesAccount::create(['name' => $data['name'], 'email' => $email, 'password' => $hash]);
        } catch (\Illuminate\Database\UniqueConstraintViolationException $exception) {
            if (SalesAccount::where('email', $email)->exists()) {
                return $this->emailResult('verify_sent');
            }
            throw $exception;
        }

        $this->mail->send($account, 'verify');
        return $this->emailResult('verify_sent');
    }

    public function login(Request $request)
    {
        $data = $request->validate(['email' => ['required', 'email', 'max:255'], 'password' => ['required', 'string', 'max:255']]);
        $email = SalesAccount::normalizeEmail($data['email']);
        $key = 'sales-login:' . hash('sha256', $email . '|' . $request->ip());

        $result = RateLimiter::attempt($key, 5, function () use ($email, $data, $request, $key) {
            $account = SalesAccount::where('email', $email)->first();
            if (!password_verify($data['password'], $account?->password ?? self::DUMMY_HASH) || !$account) {
                return back()->withErrors(['email' => __('sales_portal.invalid_login')])->withInput($request->only('email'));
            }
            if (!$account->email_verified_at) {
                return back()->withErrors(['email' => __('sales_portal.verify_first')])->withInput($request->only('email'));
            }

            $request->session()->regenerate(true);
            $request->session()->put('sales.auth', ['id' => $account->id, 'version' => $account->session_version]);
            RateLimiter::clear($key);
            return redirect()->route('sales.dashboard');
        }, 60);

        return $result ?: back()->withErrors(['email' => __('sales_portal.try_later')]);
    }

    public function logout(Request $request)
    {
        $request->session()->forget('sales.auth');
        $request->session()->regenerate(true);
        return redirect()->route('sales.login');
    }

    public function forgot()
    {
        return $this->page('forgot');
    }

    public function sendReset(Request $request)
    {
        return $this->sendLink($request, 'reset');
    }

    public function resend(Request $request)
    {
        return $this->sendLink($request, 'verify');
    }

    public function verifyForm(string $token)
    {
        return $this->tokenPage('verify', $token);
    }

    public function resetForm(string $token)
    {
        return $this->tokenPage('reset', $token);
    }

    public function verify(string $token)
    {
        $this->consume($token, 'verify', fn (SalesAccount $account) => $account->update(['email_verified_at' => now()]));
        return $this->emailResult('verified_email');
    }

    public function reset(Request $request, string $token)
    {
        $data = $request->validate(['password' => $this->passwordRules()]);
        $this->consume($token, 'reset', function (SalesAccount $account) use ($data) {
            $account->update([
                'password' => password_hash($data['password'], PASSWORD_BCRYPT),
                'session_version' => $account->session_version + 1,
            ]);
        });
        return $this->emailResult('password_changed');
    }

    private function sendLink(Request $request, string $purpose)
    {
        $data = $request->validate(['email' => ['required', 'email', 'max:255']]);
        $email = SalesAccount::normalizeEmail($data['email']);
        RateLimiter::attempt('sales-link:' . $purpose . ':' . hash('sha256', $email), 2, function () use ($email, $purpose) {
            $account = SalesAccount::where('email', $email)->first();
            if ($account && ($purpose === 'reset') === (bool) $account->email_verified_at) {
                $this->mail->send($account, $purpose);
            }
        }, 300);

        return $this->emailResult($purpose . '_sent');
    }

    private function tokenPage(string $purpose, string $token)
    {
        return $this->page($purpose, ['token' => $token, 'valid' => $this->tokenQuery($token, $purpose)->exists()]);
    }

    private function consume(string $token, string $purpose, callable $action): void
    {
        $tokenRow = $this->tokenQuery($token, $purpose)->first();
        abort_unless($tokenRow, 404, __('sales_portal.invalid_link'));

        DB::transaction(function () use ($tokenRow, $token, $purpose, $action) {
            $account = SalesAccount::lockForUpdate()->findOrFail($tokenRow->sales_account_id);
            abort_unless($this->tokenQuery($token, $purpose)->delete(), 404, __('sales_portal.invalid_link'));
            $action($account);
        });
    }

    private function tokenQuery(string $token, string $purpose)
    {
        return DB::table('sales_portal_tokens')->where('purpose', $purpose)->where('digest', hash('sha256', $token))
            ->where('expires_at', '>', now());
    }

    private function passwordRules(): array
    {
        return ['required', 'string', 'min:8', 'confirmed', function ($attribute, $value, $fail) {
            if (strlen($value) > 72 || str_contains($value, "\0")) {
                $fail(__('sales_portal.password_length'));
            }
        }];
    }

    private function page(string $mode, array $data = [])
    {
        return view('sales-portal.auth', ['mode' => $mode] + $data);
    }

    private function emailResult(string $message)
    {
        return redirect()->route('sales.login')->with('success', __('sales_portal.' . $message));
    }
}
