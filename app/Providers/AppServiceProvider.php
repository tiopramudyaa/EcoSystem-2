<?php

namespace App\Providers;

use App\Enums\Division;
use App\Enums\EmployeeGroup;
use App\Enums\EmployeeSubgroup;
use App\Enums\HomeBase;
use App\Enums\PersonnelArea;
use App\Enums\PersonnelSubarea;
use App\Models\DropdownConfig;
use App\Models\Department;
use App\Models\Grade;
use App\Models\Position;
use App\Support\EmployeeDirectoryEmployment;
use App\Support\OrangeHrmDirectory;
use App\Support\SchemaCache;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\DB;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(\App\Services\MenuVisibilityService::class);

        // Fix OpenSSL EC key generation on Windows (required for Web Push VAPID signing)
        if (config('app.openssl_conf') && !getenv('OPENSSL_CONF')) {
            putenv('OPENSSL_CONF=' . config('app.openssl_conf'));
        }

        $this->app->singleton(\Anthropic\Client::class, function () {
            // anthropic-ai/sdk's own `timeout` RequestOption is advisory-only - it is
            // never read by the SDK, enforcement is entirely up to whatever PSR-18
            // client gets auto-discovered (see vendor/anthropic-ai/sdk/src/RequestOptions.php).
            // That auto-discovery resolves to a bare `new GuzzleHttp\Client()`, whose
            // default `timeout`/`connect_timeout` are both 0 (wait forever). A slow or
            // stalled Anthropic response (e.g. the Agent Skills code-execution container
            // path used by AiTicketAnalyzerService) then hangs the PHP process/worker
            // indefinitely instead of failing. Pass an explicit Guzzle transporter with
            // real bounds so a stuck call fails with a catchable exception instead.
            // 600s matches the SDK's own documented "intended default" (see the
            // RequestOptions docblock above) - restoring that intent rather than
            // inventing a shorter arbitrary bound, so existing long-running streaming
            // turns (AiChatService/AiResearchService tool loops) keep the headroom
            // they always assumed they had.
            return new \Anthropic\Client(
                apiKey: config('services.anthropic.api_key'),
                requestOptions: [
                    'transporter' => new \GuzzleHttp\Client([
                        'connect_timeout' => 15,
                        'timeout' => 600,
                    ]),
                ],
            );
        });

        // Sama alasannya dengan binding Anthropic\Client di atas: openai-php/client
        // mengandalkan PSR-18 HTTP Client Discovery bila tidak diberi httpClient
        // eksplisit, yang berujung ke `new GuzzleHttp\Client()` tanpa batas waktu.
        // Server tool web_search & giliran streaming panjang butuh timeout eksplisit
        // supaya panggilan yang macet gagal dengan exception yang bisa ditangkap,
        // bukan menggantung worker PHP selamanya.
        $this->app->singleton(\OpenAI\Client::class, function () {
            return \OpenAI::factory()
                ->withApiKey((string) config('services.openai.api_key'))
                ->withHttpClient(new \GuzzleHttp\Client([
                    'connect_timeout' => 15,
                    'timeout' => 600,
                ]))
                ->make();
        });
    }

    public function boot(): void
    {
        // WhatsApp Settings: tiap route punya jatah sendiri. throttle:N,M polos memakai
        // kunci domain|IP tanpa nama route, sehingga device, groups, card-preview, dan
        // test berbagi satu penghitung dan "Send test" kena 429 setelah halaman dimuat.
        $perUser = fn ($request) => (string) (session('user.id') ?? $request->ip());
        RateLimiter::for('whatsapp-device', fn ($request) => Limit::perMinute(20)->by($perUser($request)));
        RateLimiter::for('whatsapp-groups', fn ($request) => Limit::perMinute(6)->by($perUser($request)));
        RateLimiter::for('whatsapp-card', fn ($request) => Limit::perMinute(20)->by($perUser($request)));
        RateLimiter::for('whatsapp-test', fn ($request) => Limit::perMinute(5)->by($perUser($request))->response(
            fn ($request, array $headers) => redirect()->route('admin.whatsapp-settings')
                ->with('error', 'Too many tests in a short time. Wait ' . ($headers['Retry-After'] ?? 60) . ' seconds, then try again.')
        ));

        // Deteksi N+1 saat development: lazy-load relasi dicatat ke log (tidak melempar
        // exception, jadi halaman tetap jalan). Hanya aktif di local.
        if ($this->app->environment('local')) {
            \Illuminate\Database\Eloquent\Model::preventLazyLoading();
            \Illuminate\Database\Eloquent\Model::handleLazyLoadingViolationUsing(function ($model, $relation) {
                \Illuminate\Support\Facades\Log::channel('single')->warning(
                    'N+1 lazy load: ' . get_class($model) . '::' . $relation
                );
            });
        }


        // Scheme URL dipaksa ke https HANYA bila APP_URL memang https (produksi).
        //
        // Mengandalkan trustProxies + header X-Forwarded-Proto saja tidak cukup:
        // sebagian hosting/reverse proxy TIDAK meneruskan header tsb ke PHP,
        // sehingga Laravel melihat request sebagai HTTP dan route()/url()/asset()
        // menghasilkan http:// -> browser memblokirnya sebagai Mixed Content pada
        // halaman HTTPS (mis. action <form> = http:// -> "form not secure").
        //
        // forceScheme('https') memaksa langsung tanpa bergantung pada header proxy.
        // Digate ke APP_URL agar lokal (http://localhost) TIDAK terpengaruh:
        //   - APP_URL https:// (produksi) -> semua URL absolut jadi https ✅
        //   - APP_URL http://  (lokal)    -> tetap http, kompatibel ✅
        if (str_starts_with((string) config('app.url'), 'https://')) {
            URL::forceScheme('https');
        }

        Gate::define('viewApiDocs', function ($user = null) {
            return \App\Models\Employee::find(session('user.id'))?->hasPermission('control-center.api-docs') ?? false;
        });

        // Tema musiman efektif ($seasonalTheme) untuk dashboard dan semua halaman auth.
        View::composer(['dashboard', 'auth.*'], \App\View\Composers\SeasonalThemeComposer::class);

        // Suntik opsi Home Base, Position, Department & 5 daftar organisasi ke form
        // employee (modal index + section basicdata yang dipakai detail & profile).
        // Sumber utama: tabel positions/departments dan enum organisasi (alnaf_hr).
        // Nilai tambahan yang dulu diisi admin lewat Dropdown Settings (tabel
        // dropdown_config_values, eco_new) digabung agar tidak ada nilai produksi yang
        // hilang dari form. Halaman Dropdown Settings-nya sudah dihapus; tabelnya hanya
        // dibaca di sini.
        // Catatan: Grade TIDAK lagi dipakai di Basic Data - konsepnya pindah ke
        // "Level" pada Employee Qualification (lihat composer di bawah).
        View::composer(
            ['master.employee.index', 'master.employee.sections.basicdata'],
            function ($view) {
                // Guard: hindari error bila tabel belum ada (mis. saat migrate awal).
                $positionOptions = SchemaCache::hasTable('positions') ? Position::options() : [];
                $departmentOptions = SchemaCache::hasTable('departments') ? Department::options() : [];
                if (SchemaCache::hasTable('employee_basic_data') && SchemaCache::hasTable('employee')) {
                    $query = DB::table('employee as e')->join('employee_basic_data as b', 'e.employee_id', '=', 'b.employee_id')
                        ->where(fn ($type) => $type->whereNull('b.employee_type')->orWhere('b.employee_type', '!=', 'External'));
                    if (OrangeHrmDirectory::enabled()) {
                        EmployeeDirectoryEmployment::apply($query, 'all');
                    }
                    $used = $query->distinct()->get(['b.position', 'b.department']);
                    $merge = fn (array $configured, string $field) => collect($configured)
                        ->concat($used->pluck($field)->map(fn ($value) => trim((string) $value))->filter()->sort(SORT_NATURAL | SORT_FLAG_CASE))
                        ->unique(fn (string $value) => mb_strtolower($value))->values()->all();
                    $positionOptions = $merge($positionOptions, 'position');
                    $departmentOptions = $merge($departmentOptions, 'department');
                }

                $legacyCodes = ['position', 'department', 'division', 'personnel_area', 'personnel_subarea', 'employee_group', 'employee_subgroup'];
                $legacyAll   = \App\Support\SchemaCache::hasTable('dropdown_config_values') ? DropdownConfig::optionsForMany($legacyCodes) : [];
                $legacy      = fn (string $code): array => $legacyAll[$code] ?? [];
                $union  = fn (array $base, string $code): array => array_values(array_unique(array_merge($base, $legacy($code))));

                $view->with('homeBaseOptions', HomeBase::options())
                     ->with('positionOptions', $union($positionOptions, 'position'))
                     ->with('departmentOptions', $union($departmentOptions, 'department'))
                     ->with('divisionOptions', $union(Division::options(), 'division'))
                     ->with('personnelAreaOptions', $union(PersonnelArea::options(), 'personnel_area'))
                     ->with('personnelSubareaOptions', $union(PersonnelSubarea::options(), 'personnel_subarea'))
                     ->with('employeeGroupOptions', $union(EmployeeGroup::options(), 'employee_group'))
                     ->with('employeeSubgroupOptions', $union(EmployeeSubgroup::options(), 'employee_subgroup'));
            }
        );

        // Country untuk alamat Business Partner (customer): daftar negara dari
        // dropdown_configs (kode "country"); fallback ['Indonesia'] bila belum diisi.
        View::composer('master.customer.sections.address', function ($view) {
            $countries = \App\Support\SchemaCache::hasTable('dropdown_config_values') ? DropdownConfig::optionsFor('country') : [];
            $view->with('countryOptions', $countries ?: ['Indonesia']);
        });

        // Opsi "Direct Supervision" (dropdown searchable nama / ECI). Nilai yang
        // disimpan = employee_id, sama dengan yang dibaca modul KPI.
        View::composer(
            'master.employee.sections.basicdata',
            function ($view) {
                $supervisorOptions = \App\Support\SchemaCache::hasTable('employee')
                    ? \App\Models\Employee::with('basicData:employee_id,first_name,last_name')
                        ->where('is_active', true)
                        ->get(['employee_id', 'eci'])
                        ->map(fn ($e) => [
                            'id'   => (string) $e->employee_id,
                            'name' => $e->basicData?->full_name ?: $e->eci,
                            'eci'  => $e->eci,
                        ])
                        ->sortBy('name', SORT_NATURAL | SORT_FLAG_CASE)
                        ->values()
                        ->all()
                    : [];
                $view->with('supervisorOptions', $supervisorOptions);
            }
        );

        // Suntik opsi "Level" ke form Employee Qualification (tipe Certification) -
        // dari tabel `grades` yang sama dengan Home Base/Grade lama, tapi nama
        // di-strip suffix " Consultant" (Grade::levelOptions()).
        View::composer(
            'master.employee.sections.qualification',
            function ($view) {
                $levelOptions = \App\Support\SchemaCache::hasTable('grades') ? Grade::levelOptions() : [];
                $view->with('qualificationLevelOptions', $levelOptions);
            }
        );
    }
}
