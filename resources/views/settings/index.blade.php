@extends('dashboard')

@section('title', __('ui.settings.title'))
@section('page-title', __('ui.settings.title'))
@section('page-subtitle', __('ui.settings.subtitle'))

@section('content')

@if(session('success'))
<div class="mb-4 px-4 py-3 rounded-xl border border-green-200 bg-green-50 text-sm text-green-800">
    <i class="fas fa-check-circle mr-2"></i>{{ session('success') }}
</div>
@endif
@if(session('error'))
<div class="mb-4 px-4 py-3 rounded-xl border border-red-200 bg-red-50 text-sm text-red-800">
    <i class="fas fa-exclamation-circle mr-2"></i>{{ session('error') }}
</div>
@endif

<div class="flex gap-0 items-start bg-white rounded-2xl border border-gray-200 shadow-sm overflow-hidden min-h-[600px]">

    {{-- ── Left Nav ──────────────────────────────────────────────────────────── --}}
    <aside class="w-48 flex-shrink-0 border-r border-gray-100 py-3">
        <nav>
            @php
            $navItems = [
                ['id'=>'appearance',    'icon'=>'fa-paint-brush', 'label'=>__('ui.settings.nav.appearance')],
                ['id'=>'preferences',   'icon'=>'fa-sliders-h',   'label'=>__('ui.settings.nav.preferences')],
                ['id'=>'notifications', 'icon'=>'fa-bell',        'label'=>__('ui.settings.nav.notifications')],
                ['id'=>'security',      'icon'=>'fa-shield-alt',  'label'=>__('ui.settings.nav.security')],
                ['id'=>'language',      'icon'=>'fa-globe',       'label'=>__('ui.settings.nav.language')],
                ['id'=>'about',         'icon'=>'fa-info-circle', 'label'=>__('ui.settings.nav.about')],
            ];
            @endphp
            <ul class="space-y-0.5 px-2">
                @foreach($navItems as $n)
                <li>
                    <button onclick="switchTab('{{ $n['id'] }}')" data-tab="{{ $n['id'] }}"
                        class="settings-tab w-full flex items-center gap-2.5 px-3 py-2 rounded-lg text-left transition-all text-sm
                               {{ $loop->first
                                  ? 'bg-red-50 text-red-700 font-semibold'
                                  : 'text-gray-600 font-medium hover:bg-gray-50 hover:text-gray-800' }}">
                        <i class="fas {{ $n['icon'] }} w-4 text-center flex-shrink-0 text-xs
                                   {{ $loop->first ? 'text-red-600' : 'text-gray-400' }}"></i>
                        <span class="truncate">{{ $n['label'] }}</span>
                    </button>
                </li>
                @endforeach
                @if(\App\Support\EcoSlipIntegration::canManage())
                    <li>
                        <a href="{{ route('settings.ecoslip.index') }}" class="flex items-center gap-2.5 rounded-lg px-3 py-2 text-sm font-medium text-gray-600 hover:bg-gray-50">
                            <i class="fas fa-link w-4 text-center text-xs" aria-hidden="true"></i>
                            <span>{{ app()->isLocale('id') ? 'Integrasi EcoSlip' : 'EcoSlip Integration' }}</span>
                        </a>
                    </li>
                @endif
            </ul>
        </nav>
    </aside>

    {{-- ── Content ───────────────────────────────────────────────────────────── --}}
    <div class="flex-1 min-w-0">

        {{-- ══════════════════════════════════════════════════════
             APPEARANCE
        ══════════════════════════════════════════════════════ --}}
        <div id="tab-appearance" class="settings-content">

            {{-- Top bar --}}
            <div class="flex items-center justify-between px-8 py-5 border-b border-gray-100">
                <div>
                    <h2 class="text-sm font-semibold text-gray-900">{{ __('ui.settings.appearance.title') }}</h2>
                    <p class="text-xs text-gray-400 mt-0.5">{{ __('ui.settings.appearance.subtitle') }}</p>
                </div>
                <div class="flex items-center gap-2">
                    <button onclick="resetSettings()"
                        class="px-3 py-1.5 text-xs font-medium text-gray-500 border border-gray-200 rounded-lg hover:bg-gray-50 transition">
                        {{ __('ui.settings.reset') }}
                    </button>
                    <button onclick="saveSettings()"
                        class="px-4 py-1.5 text-xs font-semibold text-white bg-red-700 hover:bg-red-800 rounded-lg transition">
                        {{ __('ui.settings.save') }}
                    </button>
                </div>
            </div>

            <div class="divide-y divide-gray-100">

                {{-- Theme Mode --}}
                <div class="px-8 py-6">
                    <div class="flex items-start justify-between gap-8">
                        <div class="w-48 flex-shrink-0">
                            <p class="text-sm font-medium text-gray-800">{{ __('ui.settings.appearance.theme') }}</p>
                            <p class="text-xs text-gray-400 mt-1 leading-relaxed">{{ __('ui.settings.appearance.theme_d') }}</p>
                        </div>
                        <div class="flex items-center gap-3">
                            @foreach(['light'=>[__('ui.settings.appearance.light'),'fa-sun','bg-white border border-gray-200','text-yellow-500'],
                                      'dark' =>[__('ui.settings.appearance.dark'), 'fa-moon','bg-gray-900','text-blue-400'],
                                      'auto' =>[__('ui.settings.appearance.auto'), 'fa-desktop','bg-gradient-to-r from-gray-900 to-white','text-gray-400']]
                                     as $tk=>[$tl,$ti,$tBg,$tiC])
                            <button type="button" onclick="selectTheme('{{ $tk }}')"
                                class="theme-option flex flex-col items-center gap-2 w-24 p-2.5 border-2 rounded-xl transition-all hover:border-red-400
                                       {{ $preferences['theme']===$tk ? 'border-red-600 bg-red-50/50' : 'border-gray-200' }}">
                                <div class="w-full h-8 rounded-lg {{ $tBg }} flex items-center justify-center overflow-hidden">
                                    <i class="fas {{ $ti }} {{ $tiC }}"></i>
                                </div>
                                <span class="text-xs font-medium {{ $preferences['theme']===$tk ? 'text-red-700' : 'text-gray-500' }}">{{ $tl }}</span>
                            </button>
                            @endforeach
                        </div>
                    </div>
                </div>

                {{-- Accent Color --}}
                @php
                    // Tema musiman aktif untuk pengguna ini (Default mengikuti tema global admin) = warna aksen
                    // dikendalikan tema, jadi pilihan warna dikunci dan diberi peringatan. Tanpa query tambahan
                    // (GlobalSeasonalTheme di-memo per request dan dicache AppConfig).
                    $acChoice = $preferences['seasonal_theme'] ?? 'default';
                    $acKey = $acChoice === 'default' ? \App\Support\GlobalSeasonalTheme::active() : $acChoice;
                    $acLocked = $acKey !== 'none' && \App\Support\SeasonalThemes::isValid($acKey);
                    $acPresets = ['#991b1b'=>'Default','#c62828'=>'Red','#1976d2'=>'Blue','#388e3c'=>'Green','#f57c00'=>'Orange',
                                  '#7b1fa2'=>'Purple','#0097a7'=>'Teal','#5d4037'=>'Brown','#455a64'=>'Slate'];
                    $acSaved = strtolower((string) ($preferences['primary_color'] ?? '#991b1b'));
                    $acSaved = preg_match('/^#[0-9a-f]{6}$/', $acSaved) ? $acSaved : '#991b1b';
                    $acIsCustom = !array_key_exists($acSaved, $acPresets);
                @endphp
                <div class="px-8 py-6 {{ $acLocked ? 'is-locked' : '' }}" id="accentRow">
                    <div class="flex items-start justify-between gap-8">
                        <div class="w-48 flex-shrink-0">
                            <p class="text-sm font-medium text-gray-800">{{ __('ui.settings.appearance.accent') }}</p>
                            <p class="text-xs text-gray-400 mt-1 leading-relaxed">{{ __('ui.settings.appearance.accent_d') }}</p>
                        </div>
                        <div style="min-width:0; max-width:26rem;">
                        <div class="flex flex-wrap gap-2.5 justify-end">
                            @foreach($acPresets as $hex=>$label)
                            <button type="button" onclick="selectColor('{{ $hex }}')" title="{{ $label }}"
                                class="color-option w-8 h-8 rounded-lg flex items-center justify-center transition-all hover:scale-110 shadow-sm
                                       {{ $acSaved===$hex ? 'ring-2 ring-offset-2 ring-gray-400 scale-110' : '' }}"
                                style="background:{{ $hex }}">
                                @if($acSaved===$hex)
                                    <i class="fas fa-check text-white text-xs"></i>
                                @endif
                            </button>
                            @endforeach
                            {{-- Warna bebas (color picker). Dibungkus <label> agar kotaknya membuka pemilih warna bawaan peramban;
                                 inputnya sr-only tapi tetap bisa difokus dengan papan ketik. Teks sidebar PUTIH, jadi warna yang
                                 terlalu terang otomatis digelapkan (lihat accentReadable di bawah dan SettingsController). --}}
                            <label id="customColorSwatch" title="{{ __('ui.settings.appearance.custom') }}"
                                class="color-custom w-8 h-8 rounded-lg flex items-center justify-center cursor-pointer transition-all hover:scale-110 shadow-sm focus-within:ring-2 focus-within:ring-offset-2 focus-within:ring-gray-400
                                       {{ $acIsCustom ? 'ring-2 ring-offset-2 ring-gray-400 scale-110' : '' }}"
                                style="background:{{ $acIsCustom ? $acSaved : 'conic-gradient(#e53935,#fb8c00,#fdd835,#43a047,#1e88e5,#8e24aa,#e53935)' }}">
                                <input type="color" id="customColorInput" class="sr-only" value="{{ $acSaved }}" aria-label="{{ __('ui.settings.appearance.custom') }}" onclick="if (accentLocked()) { event.preventDefault(); warnAccentLocked(); }" oninput="pickCustomColor(this.value)">
                                <i id="customColorIcon" class="fas {{ $acIsCustom ? 'fa-check' : 'fa-plus' }} text-white text-xs" style="text-shadow:0 0 3px rgba(0,0,0,.45)"></i>
                            </label>
                            </div>
                            <div class="ac-notice" id="accentLockNotice" role="status" @if(!$acLocked) hidden @endif>
                                <i class="fas fa-triangle-exclamation" aria-hidden="true"></i>
                                <div>
                                    <strong>{{ __('ui.seasonal.accent_locked_title') }}</strong><br>
                                    {{ __('ui.seasonal.accent_locked_body') }}
                                    <div><button type="button" onclick="turnOffSeasonal()">{{ __('ui.seasonal.accent_turn_off') }}</button></div>
                                </div>
                            </div>
                        </div>
                    </div>
                    <p id="customColorNote" class="hidden mt-2 text-xs text-amber-600 text-right">{{ __('ui.settings.appearance.darkened') }}</p>
                </div>
                {{-- Sidebar Style --}}
                <div class="px-8 py-6">
                    <div class="flex items-start justify-between gap-8">
                        <div class="w-48 flex-shrink-0">
                            <p class="text-sm font-medium text-gray-800">{{ __('ui.settings.appearance.sidebar') }}</p>
                            <p class="text-xs text-gray-400 mt-1 leading-relaxed">{{ __('ui.settings.appearance.sidebar_d') }}</p>
                        </div>
                        <div class="flex items-center gap-3">
                            @foreach(['gradient'=>[__('ui.settings.appearance.gradient'),'bg-gradient-to-br from-red-800 to-red-950'],
                                      'solid'   =>[__('ui.settings.appearance.solid'),   'bg-red-800']] as $sk=>[$sl,$sBg])
                            <button type="button" onclick="selectSidebarStyle('{{ $sk }}')"
                                class="flex flex-col items-center gap-2 w-24 p-2.5 border-2 rounded-xl transition-all hover:border-red-400
                                       {{ $preferences['sidebar_style']===$sk ? 'border-red-600 bg-red-50/50' : 'border-gray-200' }}">
                                <div class="w-full h-8 rounded-lg {{ $sBg }}"></div>
                                <span class="text-xs font-medium {{ $preferences['sidebar_style']===$sk ? 'text-red-700' : 'text-gray-500' }}">{{ $sl }}</span>
                            </button>
                            @endforeach
                        </div>
                    </div>
                </div>

                {{-- Sidebar Layout: perangkat ini, sama dengan tombol di dasar sidebar (kunci localStorage yang sama) --}}
                <div class="px-4 sm:px-8 py-6" id="sidebarLayoutRow">
                    <div class="flex flex-col sm:flex-row items-start justify-between gap-4 sm:gap-8">
                        <div class="w-full sm:w-48 flex-shrink-0">
                            <p class="text-sm font-medium text-gray-800">{{ __('ui.settings.appearance.sb_layout') }}</p>
                            <p class="text-xs text-gray-400 mt-1 leading-relaxed">{{ __('ui.settings.appearance.sb_layout_d') }}</p>
                        </div>
                        <div class="flex items-center gap-3" role="radiogroup" aria-label="{{ __('ui.settings.appearance.sb_layout') }}">
                            @foreach(['auto'=>[__('ui.settings.appearance.sb_auto'),'fa-wand-magic-sparkles'],'full'=>[__('ui.settings.appearance.sb_full'),'fa-table-columns'],'rail'=>[__('ui.settings.appearance.sb_rail'),'fa-grip-lines-vertical']] as $lk=>[$ll,$li])
                            <button type="button" role="radio" aria-checked="false" data-sb-layout-choice="{{ $lk }}" onclick="selectSidebarLayout('{{ $lk }}')"
                                class="flex flex-col items-center gap-2 w-24 p-2.5 border-2 rounded-xl transition-all hover:border-red-400 border-gray-200">
                                <div class="w-full h-8 rounded-lg bg-gray-100 text-gray-500 flex items-center justify-center"><i class="fas {{ $li }}"></i></div>
                                <span class="text-xs font-medium text-gray-500">{{ $ll }}</span>
                            </button>
                            @endforeach
                        </div>
                    </div>
                </div>

                {{-- Seasonal Theme --}}
                @php
                    // Tema global admin saat ini (untuk label "Default" dan pratinjau). Layout belum
                    // dirender saat konten ini dibangun, jadi dihitung langsung di sini.
                    $stGlobalKey = \App\Support\GlobalSeasonalTheme::active();
                    $stGlobalLabel = __(\App\Support\SeasonalThemes::get($stGlobalKey)['label_key'] ?? 'ui.seasonal.themes.none');
                    $stCurrent = $preferences['seasonal_theme'] ?? 'default';
                    $stPalettes = collect(\App\Support\SeasonalThemes::catalog())->map(fn ($m) => $m['palette'])->all();
                @endphp
                <div class="px-4 sm:px-8 py-6">
                    <div class="flex flex-col sm:flex-row items-start justify-between gap-4 sm:gap-8">
                        <div class="w-full sm:w-48 flex-shrink-0">
                            <p class="text-sm font-medium text-gray-800">{{ __('ui.seasonal.title') }}</p>
                            <p class="text-xs text-gray-400 mt-1 leading-relaxed">{{ __('ui.seasonal.subtitle') }}</p>
                            <p class="text-xs text-gray-400 mt-2 leading-relaxed">
                                {{ __('ui.seasonal.follows_admin', ['theme' => $stGlobalLabel]) }}
                                {{ __('ui.seasonal.opt_out') }}
                            </p>
                            @if($can('control-center.seasonal-theme'))
                                <a href="{{ route('admin.seasonal-theme') }}"
                                   class="inline-flex items-center gap-1.5 text-xs font-medium text-red-700 hover:text-red-800 hover:underline mt-2">
                                    <i class="fas fa-gear text-[10px]"></i>
                                    {{ __('ui.seasonal.manage') }}
                                </a>
                            @endif
                            @include('partials.seasonal-preview', ['picker' => '#seasonalPicker', 'globalKey' => $stGlobalKey])
                        </div>
                        <div class="flex flex-wrap items-center justify-start sm:justify-end gap-3" id="seasonalPicker">
                    @include('partials.seasonal-icons')
                            {{-- 'default' bukan bagian dari SeasonalThemes (katalog tema yang bisa
                                 dirender): ini pilihan "ikut admin" di level preferensi user,
                                 lihat App\Support\SeasonalThemeResolver. --}}
                            <button type="button" data-season-choice="default" onclick="selectSeasonalTheme('default', this)"
                                style="--st-card-accent:#6b7280"
                                class="st-card flex flex-col items-center gap-2 w-24 p-2.5 border-2 rounded-xl transition-all {{ $stCurrent === 'default' ? 'is-selected' : '' }}">
                                <div class="st-tile w-full h-11 bg-gray-100">
                                    <i class="fas fa-wand-magic-sparkles text-gray-500"></i>
                                </div>
                                <span class="st-card-label text-xs font-medium">{{ __('ui.seasonal.default') }}</span>
                            </button>
                            @foreach(\App\Support\SeasonalThemes::catalog() as $sk => $meta)
                            <button type="button" data-season-choice="{{ $sk }}" onclick="selectSeasonalTheme('{{ $sk }}', this)"
                                style="--st-card-accent:{{ $meta['accent'] }}"
                                class="st-card flex flex-col items-center gap-2 w-24 p-2.5 border-2 rounded-xl transition-all {{ $stCurrent === $sk ? 'is-selected' : '' }}">
                                @if($meta['palette'])
                                    <div class="st-tile relative w-full h-11" style="background:linear-gradient(135deg, {{ $meta['palette']['login_from'] }} 55%, {{ $meta['palette']['login_to'] }} 170%)">
                                        @include('partials.seasonal-icon', ['name' => 'icon-' . $sk, 'theme' => $sk, 'size' => 34])
                                        @include('partials.seasonal-poster', ['theme' => $sk])
                                    </div>
                                @else
                                    <div class="st-tile w-full h-11 bg-gray-100"><i class="fas {{ $meta['icon'] }} text-gray-400"></i></div>
                                @endif
                                <span class="st-card-label text-xs font-medium">{{ __($meta['label_key']) }}</span>
                            </button>
                            @endforeach
                        </div>
                    </div>
                </div>

                {{-- Font Size --}}
                <div class="px-8 py-6">
                    <div class="flex items-start justify-between gap-8">
                        <div class="w-48 flex-shrink-0">
                            <p class="text-sm font-medium text-gray-800">{{ __('ui.settings.appearance.font') }}</p>
                            <p class="text-xs text-gray-400 mt-1 leading-relaxed">{{ __('ui.settings.appearance.font_d') }}</p>
                        </div>
                        <div class="flex items-center gap-3">
                            @foreach(['small'=>[__('ui.settings.appearance.small'),'text-sm'],'medium'=>[__('ui.settings.appearance.medium'),'text-base'],'large'=>[__('ui.settings.appearance.large'),'text-lg']] as $sk=>[$sl,$cls])
                            <button type="button" onclick="selectFontSize('{{ $sk }}')"
                                class="flex flex-col items-center gap-1.5 w-20 p-2.5 border-2 rounded-xl transition-all hover:border-red-400
                                       {{ $preferences['font_size']===$sk ? 'border-red-600 bg-red-50/50' : 'border-gray-200' }}">
                                <span class="{{ $cls }} font-bold {{ $preferences['font_size']===$sk ? 'text-red-700' : 'text-gray-600' }}">Aa</span>
                                <span class="text-[10px] {{ $preferences['font_size']===$sk ? 'text-red-600' : 'text-gray-400' }}">{{ $sl }}</span>
                            </button>
                            @endforeach
                        </div>
                    </div>
                </div>

                {{-- Toggles --}}
                @foreach([
                    ['compactMode',    __('ui.settings.appearance.compact'),    __('ui.settings.appearance.compact_d'),       $preferences['compact_mode']],
                    ['showAnimations', __('ui.settings.appearance.anim'), __('ui.settings.appearance.anim_d'),        $preferences['show_animations']],
                ] as [$id,$title,$desc,$checked])
                <div class="px-8 py-5 flex items-center justify-between">
                    <div>
                        <p class="text-sm font-medium text-gray-800">{{ $title }}</p>
                        <p class="text-xs text-gray-400 mt-0.5">{{ $desc }}</p>
                    </div>
                    <label class="relative inline-flex items-center cursor-pointer flex-shrink-0 ml-8">
                        <input type="checkbox" id="{{ $id }}" class="sr-only peer" {{ $checked ? 'checked' : '' }}>
                        <div class="w-9 h-5 bg-gray-200 rounded-full peer peer-checked:after:translate-x-full peer-checked:after:border-white after:content-[''] after:absolute after:top-[2px] after:left-[2px] after:bg-white after:rounded-full after:h-[17px] after:w-[17px] after:transition-all peer-checked:bg-red-700"></div>
                    </label>
                </div>
                @endforeach

            </div>
        </div>

        {{-- ══════════════════════════════════════════════════════
             PREFERENCES
        ══════════════════════════════════════════════════════ --}}
        <div id="tab-preferences" class="settings-content hidden">
            <div class="flex items-center justify-between px-8 py-5 border-b border-gray-100">
                <div>
                    <h2 class="text-sm font-semibold text-gray-900">{{ __('ui.settings.preferences.title') }}</h2>
                    <p class="text-xs text-gray-400 mt-0.5">{{ __('ui.settings.preferences.subtitle') }}</p>
                </div>
                <button onclick="saveSettings()"
                    class="px-4 py-1.5 text-xs font-semibold text-white bg-red-700 hover:bg-red-800 rounded-lg transition">
                    {{ __('ui.settings.save') }}
                </button>
            </div>
            <div class="divide-y divide-gray-100">
                @foreach([
                    ['autoSave',         'fa-save',    __('ui.settings.preferences.autosave'),          __('ui.settings.preferences.autosave_d'),        true],
                    ['autoRefresh',      'fa-sync-alt',__('ui.settings.preferences.refresh'),       __('ui.settings.preferences.refresh_d'),    false],
                    ['keyboardShortcuts','fa-keyboard',__('ui.settings.preferences.keys'),  __('ui.settings.preferences.keys_d'),        true],
                ] as [$id,$icon,$title,$desc,$checked])
                <div class="px-8 py-5 flex items-center justify-between">
                    <div class="flex items-center gap-3">
                        <i class="fas {{ $icon }} text-gray-300 w-4 text-center text-sm flex-shrink-0"></i>
                        <div>
                            <p class="text-sm font-medium text-gray-800">{{ $title }}</p>
                            <p class="text-xs text-gray-400 mt-0.5">{{ $desc }}</p>
                        </div>
                    </div>
                    <label class="relative inline-flex items-center cursor-pointer flex-shrink-0 ml-8">
                        <input type="checkbox" id="{{ $id }}" class="sr-only peer" {{ $checked ? 'checked' : '' }}>
                        <div class="w-9 h-5 bg-gray-200 rounded-full peer peer-checked:after:translate-x-full peer-checked:after:border-white after:content-[''] after:absolute after:top-[2px] after:left-[2px] after:bg-white after:rounded-full after:h-[17px] after:w-[17px] after:transition-all peer-checked:bg-red-700"></div>
                    </label>
                </div>
                @endforeach
            </div>
        </div>

        {{-- ══════════════════════════════════════════════════════
             NOTIFICATIONS
        ══════════════════════════════════════════════════════ --}}
        <div id="tab-notifications" class="settings-content hidden">
            <div class="flex items-center justify-between px-8 py-5 border-b border-gray-100">
                <div>
                    <h2 class="text-sm font-semibold text-gray-900">{{ __('ui.settings.notifications.title') }}</h2>
                    <p class="text-xs text-gray-400 mt-0.5">{{ __('ui.settings.notifications.subtitle') }}</p>
                </div>
                <button onclick="saveSettings()"
                    class="px-4 py-1.5 text-xs font-semibold text-white bg-red-700 hover:bg-red-800 rounded-lg transition">
                    {{ __('ui.settings.save') }}
                </button>
            </div>
            <div class="divide-y divide-gray-100">

                {{-- Master toggle --}}
                <div class="px-8 py-5 flex items-center justify-between bg-gray-50/60">
                    <div>
                        <p class="text-sm font-semibold text-gray-800">{{ __('ui.settings.notifications.enable') }}</p>
                        <p class="text-xs text-gray-400 mt-0.5">{{ __('ui.settings.notifications.enable_d') }}</p>
                    </div>
                    <label class="relative inline-flex items-center cursor-pointer flex-shrink-0 ml-8">
                        <input type="checkbox" id="notificationsEnabled" class="sr-only peer" {{ $preferences['notifications_enabled'] ? 'checked' : '' }}>
                        <div class="w-9 h-5 bg-gray-200 rounded-full peer peer-checked:after:translate-x-full peer-checked:after:border-white after:content-[''] after:absolute after:top-[2px] after:left-[2px] after:bg-white after:rounded-full after:h-[17px] after:w-[17px] after:transition-all peer-checked:bg-red-700"></div>
                    </label>
                </div>

                @foreach([
                    ['emailNotifications','fa-envelope',   __('ui.settings.notifications.email'),  __('ui.settings.notifications.email_d'),          $preferences['email_notifications']],
                    ['pushNotifications', 'fa-mobile-alt', __('ui.settings.notifications.push'),   __('ui.settings.notifications.push_d'),           $preferences['push_notifications']],
                ] as [$id,$icon,$title,$desc,$checked])
                <div class="px-8 py-5 flex items-center justify-between">
                    <div class="flex items-center gap-3">
                        <i class="fas {{ $icon }} text-gray-300 w-4 text-center text-sm flex-shrink-0"></i>
                        <div>
                            <p class="text-sm font-medium text-gray-800">{{ $title }}</p>
                            <p class="text-xs text-gray-400 mt-0.5">{{ $desc }}</p>
                        </div>
                    </div>
                    <label class="relative inline-flex items-center cursor-pointer flex-shrink-0 ml-8">
                        <input type="checkbox" id="{{ $id }}" class="sr-only peer" {{ $checked ? 'checked' : '' }}>
                        <div class="w-9 h-5 bg-gray-200 rounded-full peer peer-checked:after:translate-x-full peer-checked:after:border-white after:content-[''] after:absolute after:top-[2px] after:left-[2px] after:bg-white after:rounded-full after:h-[17px] after:w-[17px] after:transition-all peer-checked:bg-red-700"></div>
                    </label>
                </div>
                @endforeach

                {{-- Sound divider --}}
                <div class="px-8 pt-6 pb-2">
                    <p class="text-xs font-semibold text-gray-400 uppercase tracking-wider">{{ __('ui.settings.notifications.sounds') }}</p>
                </div>

                @foreach([
                    ['soundWrapStaging','soundPanelStaging','soundLabelStaging','notif_sound_staging',__('ui.settings.notifications.staging'),  __('ui.settings.notifications.staging_d')],
                    ['soundWrapTicket', 'soundPanelTicket', 'soundLabelTicket', 'notif_sound_ticket', __('ui.settings.notifications.general'),       __('ui.settings.notifications.general_d')],
                    ['soundWrapChat',   'soundPanelChat',   'soundLabelChat',   'notif_sound_chat',   __('ui.settings.notifications.reply'),       __('ui.settings.notifications.reply_d')],
                ] as [$wrapId,$panelId,$labelId,$key,$title,$desc])
                <div class="px-8 py-5 flex items-center justify-between gap-4">
                    <div class="min-w-0">
                        <p class="text-sm font-medium text-gray-800">{{ $title }}</p>
                        <p class="text-xs text-gray-400 mt-0.5">{{ $desc }}</p>
                    </div>
                    <div class="flex items-center gap-2 flex-shrink-0">
                        <div class="se-wrap w-44" id="{{ $wrapId }}">
                            <button type="button" class="se-btn w-full flex items-center justify-between px-3 py-2 text-xs border border-gray-200 rounded-lg bg-white hover:border-gray-300 transition text-gray-700"
                                onclick="_soundDDToggle('{{ $wrapId }}')">
                                <span class="se-label is-placeholder truncate" id="{{ $labelId }}">{{ __('ui.settings.notifications.loading') }}</span>
                                <i class="fas fa-chevron-down text-gray-400 text-[10px] se-arrow ml-2 flex-shrink-0"></i>
                            </button>
                            <div class="sound-dd-panel" id="{{ $panelId }}" role="listbox"></div>
                        </div>
                        <button type="button" title="{{ __('ui.settings.notifications.preview') }}"
                            onclick="previewSound(document.getElementById('{{ $wrapId }}').dataset.value)"
                            class="w-8 h-8 flex items-center justify-center border border-gray-200 rounded-lg text-gray-400 hover:text-red-600 hover:border-red-300 hover:bg-red-50 transition">
                            <i class="fas fa-play text-xs"></i>
                        </button>
                    </div>
                </div>
                @endforeach

                <div class="px-8 py-4">
                    <p class="text-xs text-gray-400">
                        <i class="fas fa-info-circle mr-1"></i>
                        {{ __('ui.settings.notifications.sound_note') }}
                    </p>
                </div>
            </div>
        </div>

        {{-- ══════════════════════════════════════════════════════
             SECURITY
        ══════════════════════════════════════════════════════ --}}
        <div id="tab-security" class="settings-content hidden">
            <div class="px-8 py-5 border-b border-gray-100">
                <h2 class="text-sm font-semibold text-gray-900">{{ __('ui.settings.security.title') }}</h2>
                <p class="text-xs text-gray-400 mt-0.5">{{ __('ui.settings.security.subtitle') }}</p>
            </div>
            <div class="divide-y divide-gray-100">

                {{-- Change Password --}}
                <div class="px-8 py-6">
                    <div class="flex items-start gap-8">
                        <div class="w-48 flex-shrink-0">
                            <p class="text-sm font-medium text-gray-800">{{ __('ui.settings.security.password') }}</p>
                            <p class="text-xs text-gray-400 mt-1 leading-relaxed">{{ __('ui.settings.security.password_d') }}</p>
                        </div>
                        <form id="changePasswordForm" onsubmit="changePassword(event)" class="flex-1 max-w-sm space-y-3">
                            <div class="relative">
                                <input type="password" id="newPassword" name="newpassword" autocomplete="new-password" data-lpignore="true" data-1p-ignore
                                    class="w-full px-3 py-2.5 pr-9 border border-gray-200 rounded-lg text-sm bg-gray-50 focus:outline-none focus:ring-2 focus:ring-red-300 focus:bg-white transition"
                                    placeholder="{{ __('ui.settings.security.new_password') }}">
                                <button type="button" onclick="togglePassword('newPassword',this)"
                                    class="absolute right-3 top-1/2 -translate-y-1/2 text-gray-400 hover:text-gray-600 transition">
                                    <i class="fas fa-eye text-xs eye-icon"></i>
                                </button>
                            </div>
                            <div class="relative">
                                <input type="password" id="confirmPassword" name="confirmpassword" autocomplete="new-password" data-lpignore="true" data-1p-ignore
                                    class="w-full px-3 py-2.5 pr-9 border border-gray-200 rounded-lg text-sm bg-gray-50 focus:outline-none focus:ring-2 focus:ring-red-300 focus:bg-white transition"
                                    placeholder="{{ __('ui.settings.security.confirm') }}">
                                <button type="button" onclick="togglePassword('confirmPassword',this)"
                                    class="absolute right-3 top-1/2 -translate-y-1/2 text-gray-400 hover:text-gray-600 transition">
                                    <i class="fas fa-eye text-xs eye-icon"></i>
                                </button>
                            </div>
                            <p id="confirmPasswordError" class="text-xs text-red-500 hidden"></p>
                            <button type="submit" id="changePasswordBtn"
                                class="px-4 py-2 text-xs font-semibold text-white bg-gray-800 hover:bg-gray-900 rounded-lg transition">
                                {{ __('ui.settings.security.update') }}
                            </button>
                        </form>
                    </div>
                </div>

                {{-- Microsoft account --}}
                <div class="px-8 py-6" id="microsoftSection">
                    <div class="flex items-start gap-8">
                        <div class="w-48 flex-shrink-0">
                            <p class="text-sm font-medium text-gray-800">Microsoft account</p>
                            <p class="text-xs text-gray-400 mt-1 leading-relaxed">Connect your work account to sign in without entering your EcoSystem password</p>
                        </div>
                        <div class="flex-1 max-w-xl space-y-4">

                            {{-- Tenant configuration: EC Administrator only. The client secret is never sent to the browser. --}}
                            @if($microsoft['can_manage'])
                            <div class="p-4 bg-blue-50/50 border border-blue-100 rounded-xl">
                                <div class="flex items-center gap-2 mb-1">
                                    <svg class="w-4 h-4" viewBox="0 0 21 21" aria-hidden="true"><rect x="1" y="1" width="9" height="9" fill="#f25022"/><rect x="11" y="1" width="9" height="9" fill="#7fba00"/><rect x="1" y="11" width="9" height="9" fill="#00a4ef"/><rect x="11" y="11" width="9" height="9" fill="#ffb900"/></svg>
                                    <p class="text-xs font-semibold text-gray-800">Microsoft 365 tenant configuration</p>
                                </div>
                                <p class="text-[11px] text-gray-500 mb-3">EC Administrator only. The client secret is encrypted and is never displayed again.</p>

                                <form id="msConfigForm" onsubmit="saveMicrosoftConfig(event)" class="space-y-3" autocomplete="off">
                                    <div class="grid grid-cols-1 gap-3">
                                        <div>
                                            <label for="msTenantId" class="block text-[11px] font-medium text-gray-600 mb-1">Directory (tenant) ID</label>
                                            <input type="text" id="msTenantId" name="ms_tenant_id" autocomplete="off" value="{{ $microsoft['tenant_id'] }}" maxlength="64" spellcheck="false"
                                                class="w-full px-3 py-2 border border-gray-200 rounded-lg text-xs bg-white focus:outline-none focus:ring-2 focus:ring-blue-300 transition">
                                        </div>
                                        <div>
                                            <label for="msClientId" class="block text-[11px] font-medium text-gray-600 mb-1">Application (client) ID</label>
                                            <input type="text" id="msClientId" name="ms_client_id" autocomplete="off" value="{{ $microsoft['client_id'] }}" maxlength="64" spellcheck="false"
                                                class="w-full px-3 py-2 border border-gray-200 rounded-lg text-xs bg-white focus:outline-none focus:ring-2 focus:ring-blue-300 transition">
                                        </div>
                                    </div>
                                    <div>
                                        <label for="msClientSecret" class="block text-[11px] font-medium text-gray-600 mb-1">Client secret value</label>
                                        <input type="password" id="msClientSecret" maxlength="255" autocomplete="new-password" spellcheck="false"
                                            placeholder="{{ $microsoft['has_secret'] ? 'An encrypted secret is stored. Leave blank to keep it.' : 'Paste the client secret value' }}"
                                            class="w-full px-3 py-2 border border-gray-200 rounded-lg text-xs bg-white focus:outline-none focus:ring-2 focus:ring-blue-300 transition">
                                        <p id="msSecretHint" class="text-[10px] text-gray-400 mt-1">{{ $microsoft['has_secret'] ? 'An encrypted secret is stored. Leave blank to keep it.' : 'No secret is stored yet.' }}</p>
                                    </div>
                                    @if($microsoft['env_fallback'])
                                    <p class="text-[10px] text-gray-400">Empty fields use the shared Microsoft app registration of the server, if one is set.</p>
                                    @endif
                                    <div>
                                        <label class="block text-[11px] font-medium text-gray-600 mb-1">Web redirect URI</label>
                                        <div class="flex gap-2">
                                            <input type="text" id="msRedirectUri" readonly value="{{ $microsoft['redirect_uri'] }}"
                                                class="flex-1 px-3 py-2 border border-gray-200 rounded-lg text-xs bg-gray-100 text-gray-600">
                                            <button type="button" onclick="copyMicrosoftRedirectUri()"
                                                class="px-3 py-2 text-xs font-medium text-gray-600 border border-gray-200 rounded-lg bg-white hover:bg-gray-50 transition">Copy</button>
                                        </div>
                                        <p class="text-[10px] text-gray-400 mt-1">Add this exact address as a Web redirect URI in the Microsoft Entra app registration.</p>
                                    </div>
                                    <div class="flex items-center justify-between gap-3 pt-1">
                                        <label class="flex items-center gap-2 text-xs text-gray-700 cursor-pointer select-none">
                                            <input type="checkbox" id="msEnabled" class="rounded border-gray-300 text-blue-600 focus:ring-blue-300" {{ $microsoft['enabled'] ? 'checked' : '' }}>
                                            Enable Microsoft 365 login
                                        </label>
                                        <button type="submit" id="msSaveBtn"
                                            class="px-4 py-2 text-xs font-semibold text-white bg-blue-600 hover:bg-blue-700 rounded-lg transition">
                                            Save M365 configuration
                                        </button>
                                    </div>
                                </form>
                            </div>
                            @endif

                            {{-- This user's own connection --}}
                            <div id="msConnected" class="{{ $microsoft['linked'] ? '' : 'hidden' }} flex items-center justify-between p-3 bg-blue-50/60 border border-blue-100 rounded-xl">
                                <div class="flex items-center gap-3">
                                    <svg class="w-6 h-6" viewBox="0 0 21 21" aria-hidden="true"><rect x="1" y="1" width="9" height="9" fill="#f25022"/><rect x="11" y="1" width="9" height="9" fill="#7fba00"/><rect x="1" y="11" width="9" height="9" fill="#00a4ef"/><rect x="11" y="11" width="9" height="9" fill="#ffb900"/></svg>
                                    <div>
                                        <p class="text-xs font-semibold text-gray-800">Connected to Microsoft</p>
                                        <p id="msConnectedEmail" class="text-[11px] text-gray-500">{{ $microsoft['linked_email'] }}</p>
                                    </div>
                                </div>
                                <div class="flex items-center gap-3">
                                    <span class="flex items-center gap-1 text-[10px] font-semibold text-green-700"><span class="w-1.5 h-1.5 rounded-full bg-green-500"></span>Active</span>
                                    <button type="button" onclick="disconnectMicrosoft()"
                                        class="px-3 py-1.5 text-[11px] font-medium text-red-600 border border-red-200 rounded-lg bg-white hover:bg-red-50 transition">Disconnect</button>
                                </div>
                            </div>

                            <div id="msNotConnected" class="{{ $microsoft['linked'] ? 'hidden' : '' }}">
                                <span class="inline-flex items-center gap-1 text-xs font-medium text-gray-400 bg-gray-100 px-2.5 py-1 rounded-full mb-3">
                                    <span class="w-1.5 h-1.5 rounded-full bg-gray-400"></span>Not connected
                                </span>
                                @if($microsoft['available'] && $microsoft['has_account'])
                                <div>
                                    <a href="{{ route('settings.microsoft.connect') }}" id="msConnectBtn"
                                        class="inline-flex items-center gap-2 px-4 py-2 text-xs font-semibold text-gray-800 bg-white border border-gray-300 hover:bg-gray-50 rounded-lg transition">
                                        <svg class="w-4 h-4" viewBox="0 0 21 21" aria-hidden="true"><rect x="1" y="1" width="9" height="9" fill="#f25022"/><rect x="11" y="1" width="9" height="9" fill="#7fba00"/><rect x="1" y="11" width="9" height="9" fill="#00a4ef"/><rect x="11" y="11" width="9" height="9" fill="#ffb900"/></svg>
                                        Connect Microsoft account
                                    </a>
                                </div>
                                @else
                                <p id="msUnavailable" class="text-[11px] text-gray-400">Sign in with Microsoft is not enabled yet. Ask an EC Administrator to turn it on.</p>
                                @endif
                            </div>

                        </div>
                    </div>
                </div>

                {{-- 2FA --}}
                <div class="px-8 py-6">
                    <div class="flex items-start gap-8">
                        <div class="w-48 flex-shrink-0">
                            <p class="text-sm font-medium text-gray-800">Two-factor authentication</p>
                            <p class="text-xs text-gray-400 mt-1 leading-relaxed">Add an extra layer of security to your account</p>
                        </div>
                        <div class="flex-1 max-w-sm">

                            {{-- Disabled state --}}
                            <div id="twoFactorDisabledState" class="{{ $twoFactorEnabled ? 'hidden' : '' }}">
                                <span class="inline-flex items-center gap-1 text-xs font-medium text-gray-400 bg-gray-100 px-2.5 py-1 rounded-full mb-3">
                                    <span class="w-1.5 h-1.5 rounded-full bg-gray-400"></span>Not configured
                                </span>
                                <div>
                                    <button type="button" onclick="startEnable2fa()" id="enable2faBtn"
                                        class="px-4 py-2 text-xs font-semibold text-white bg-gray-800 hover:bg-gray-900 rounded-lg transition">
                                        Enable 2FA
                                    </button>
                                </div>

                                {{-- Enrollment panel, hidden until "Enable 2FA" is clicked --}}
                                <div id="enroll2faPanel" class="hidden mt-4 p-4 bg-gray-50 border border-gray-200 rounded-lg space-y-3">
                                    <p class="text-xs text-gray-600">Scan this QR code with Google Authenticator, Authy, or a similar app.</p>
                                    <div id="qrCodeContainer" class="bg-white p-3 rounded-lg border border-gray-200 inline-block"></div>
                                    <div>
                                        <p class="text-[11px] text-gray-400 mb-1">Or enter this key manually:</p>
                                        <code id="manualKey" class="text-xs bg-white px-2 py-1 rounded border border-gray-200 break-all"></code>
                                    </div>
                                    <input type="text" id="confirm2faCode" autocomplete="one-time-code" maxlength="6" inputmode="numeric" placeholder="Enter 6-digit code"
                                        class="w-full px-3 py-2.5 border border-gray-200 rounded-lg text-sm bg-white focus:outline-none focus:ring-2 focus:ring-red-300 transition tracking-widest text-center font-semibold">
                                    <div class="flex gap-2">
                                        <button type="button" onclick="confirm2fa()" id="confirm2faBtn"
                                            class="px-4 py-2 text-xs font-semibold text-white bg-red-700 hover:bg-red-800 rounded-lg transition">
                                            Confirm
                                        </button>
                                        <button type="button" onclick="cancelEnroll2fa()"
                                            class="px-4 py-2 text-xs font-medium text-gray-600 border border-gray-200 rounded-lg hover:bg-gray-50 transition">
                                            Cancel
                                        </button>
                                    </div>
                                </div>
                            </div>

                            {{-- Enabled state --}}
                            <div id="twoFactorEnabledState" class="{{ $twoFactorEnabled ? '' : 'hidden' }}">
                                <span class="inline-flex items-center gap-1 text-xs font-medium text-green-700 bg-green-100 px-2.5 py-1 rounded-full mb-3">
                                    <span class="w-1.5 h-1.5 rounded-full bg-green-500"></span>Enabled
                                </span>
                                <div class="flex gap-2 flex-wrap">
                                    <button type="button" onclick="promptRegenerateRecoveryCodes()"
                                        class="px-3 py-2 text-xs font-medium text-gray-700 border border-gray-200 rounded-lg hover:bg-gray-50 transition">
                                        Regenerate recovery codes
                                    </button>
                                    <button type="button" onclick="promptDisable2fa()"
                                        class="px-3 py-2 text-xs font-medium text-red-600 border border-red-200 rounded-lg hover:bg-red-50 transition">
                                        Disable
                                    </button>
                                </div>
                            </div>

                        </div>
                    </div>
                </div>

                {{-- Active Session --}}
                <div class="px-8 py-6">
                    <div class="flex items-start gap-8">
                        <div class="w-48 flex-shrink-0">
                            <p class="text-sm font-medium text-gray-800">{{ __('ui.settings.security.sessions') }}</p>
                            <p class="text-xs text-gray-400 mt-1 leading-relaxed">{{ __('ui.settings.security.sessions_d') }}</p>
                        </div>
                        <div class="flex-1 max-w-sm">
                            <div class="flex items-center justify-between p-3 bg-gray-50 border border-gray-200 rounded-lg mb-3">
                                <div class="flex items-center gap-2.5">
                                    <div class="w-7 h-7 bg-green-100 rounded-lg flex items-center justify-center">
                                        <i class="fas fa-desktop text-green-600 text-xs"></i>
                                    </div>
                                    <div>
                                        <p class="text-xs font-semibold text-gray-700">{{ __('ui.settings.security.current') }}</p>
                                        <p class="text-[10px] text-gray-400">{{ request()->ip() }} &middot; {{ __('ui.settings.security.active_now') }}</p>
                                    </div>
                                </div>
                                <span class="flex items-center gap-1 text-[10px] font-semibold text-green-700">
                                    <span class="w-1.5 h-1.5 rounded-full bg-green-500 animate-pulse"></span>{{ __('ui.settings.security.active') }}
                                </span>
                            </div>
                            @if($can('control-center.sessions'))
                            <a href="{{ route('admin.sessions') }}"
                                class="text-xs font-medium text-gray-500 hover:text-gray-700 underline underline-offset-2 transition">
                                {{ __('ui.settings.security.manage') }}
                            </a>
                            @endif
                        </div>
                    </div>
                </div>

            </div>
        </div>

        {{-- ══════════════════════════════════════════════════════
             LANGUAGE & REGION
        ══════════════════════════════════════════════════════ --}}
        <div id="tab-language" class="settings-content hidden">
            <div class="flex items-center justify-between px-8 py-5 border-b border-gray-100">
                <div>
                    <h2 class="text-sm font-semibold text-gray-900">{{ __('ui.settings.language.title') }}</h2>
                    <p class="text-xs text-gray-400 mt-0.5">{{ __('ui.settings.language.subtitle') }}</p>
                </div>
                <button onclick="saveSettings()"
                    class="px-4 py-1.5 text-xs font-semibold text-white bg-red-700 hover:bg-red-800 rounded-lg transition">
                    {{ __('ui.settings.save') }}
                </button>
            </div>
            <div class="divide-y divide-gray-100">
                @foreach([
                    ['language',   __('ui.settings.language.language'),    __('ui.settings.language.language_d'),
                     [['en','🇬🇧  English'],['id','🇮🇩  Bahasa Indonesia']],  $preferences['language']],
                    ['timezone',   __('ui.settings.language.timezone'),    __('ui.settings.language.timezone_d'),
                     [['Asia/Jakarta','Asia/Jakarta (WIB, UTC+7)'],['Asia/Singapore','Asia/Singapore (SGT, UTC+8)'],['UTC','UTC']], $preferences['timezone']],
                    ['dateFormat', __('ui.settings.language.date'), __('ui.settings.language.date_d'),
                     [['DD/MM/YYYY','DD/MM/YYYY'],['MM/DD/YYYY','MM/DD/YYYY'],['YYYY-MM-DD','YYYY-MM-DD (ISO 8601)']], $preferences['date_format']],
                ] as [$id,$title,$desc,$opts,$current])
                <div class="px-8 py-5 flex items-center justify-between gap-8">
                    <div class="w-48 flex-shrink-0">
                        <p class="text-sm font-medium text-gray-800">{{ $title }}</p>
                        <p class="text-xs text-gray-400 mt-0.5">{{ $desc }}</p>
                    </div>
                    <select id="{{ $id }}"
                        class="w-52 px-3 py-2 border border-gray-200 rounded-lg text-sm text-gray-700 bg-white focus:outline-none focus:ring-2 focus:ring-red-300 transition">
                        @foreach($opts as [$val,$lbl])
                        <option value="{{ $val }}" {{ $current===$val ? 'selected' : '' }}>{{ $lbl }}</option>
                        @endforeach
                    </select>
                </div>
                @endforeach
                <div class="px-8 py-4">
                    <p class="text-xs text-gray-400"><i class="fas fa-info-circle mr-1"></i>{{ __('ui.settings.language.note') }}</p>
                </div>
            </div>
        </div>

        {{-- ══════════════════════════════════════════════════════
             ABOUT
        ══════════════════════════════════════════════════════ --}}
        <div id="tab-about" class="settings-content hidden">

            {{-- Hero --}}
            <div class="bg-gradient-to-br from-red-800 to-red-950 px-8 py-8 flex items-center gap-5">
                <div class="w-14 h-14 bg-white/10 border border-white/20 rounded-2xl flex items-center justify-center overflow-hidden flex-shrink-0">
                    <img src="/images/logo_nobg.png" alt="ECoSystem" class="w-10 h-10 object-contain">
                </div>
                <div>
                    <h1 class="text-xl font-bold text-white">ECoSystem</h1>
                    <p class="text-red-200 text-xs mt-0.5">{{ __('ui.settings.about.tagline') }}</p>
                    <div class="flex items-center gap-2 mt-2.5">
                        <span class="text-xs font-medium px-2.5 py-0.5 bg-white/15 border border-white/20 text-white rounded-full">v1.0.0</span>
                        <span class="text-xs font-medium px-2.5 py-0.5 bg-emerald-500/20 border border-emerald-400/25 text-emerald-300 rounded-full flex items-center gap-1">
                            <span class="w-1.5 h-1.5 bg-emerald-400 rounded-full"></span>{{ __('ui.settings.about.up_to_date') }}
                        </span>
                    </div>
                </div>
            </div>

            <div class="divide-y divide-gray-100">

                {{-- Meta --}}
                @foreach([
                    ['fa-calendar-alt', __('ui.settings.about.release'),  'November 2025'],
                    ['fa-sync-alt', __('ui.settings.about.updated'),  now()->format('d M Y')],
                    ['fa-certificate', __('ui.settings.about.license'),       'Enterprise'],
                    ['fa-code-branch', __('ui.settings.about.build'),         'Production'],
                ] as [$icon,$label,$value])
                <div class="px-8 py-4 flex items-center justify-between">
                    <div class="flex items-center gap-2.5">
                        <i class="fas {{ $icon }} text-gray-300 w-4 text-center text-xs flex-shrink-0"></i>
                        <span class="text-sm text-gray-600">{{ $label }}</span>
                    </div>
                    <span class="text-sm font-medium text-gray-800">{{ $value }}</span>
                </div>
                @endforeach

                {{-- Modules --}}
                <div class="px-8 py-6">
                    <p class="text-xs font-semibold text-gray-400 uppercase tracking-wider mb-4">{{ __('ui.settings.about.modules') }}</p>
                    <div class="grid grid-cols-2 gap-2">
                        @foreach([
                            ['fa-ticket-alt',     'Ticket Management'],
                            ['fa-headset',        'Delivery Support'],
                            ['fa-project-diagram','Delivery Project'],
                            ['fa-clock',          'Timesheet'],
                            ['fa-chart-bar',      'Reporting'],
                            ['fa-users',          'HR & Employees'],
                            ['fa-building',       'Customer Management'],
                            ['fa-stopwatch',      'SLA Management'],
                        ] as [$icon,$mod])
                        <div class="flex items-center gap-2 text-xs text-gray-600 py-1">
                            <i class="fas {{ $icon }} text-gray-300 w-4 text-center text-xs"></i>
                            {{ $mod }}
                        </div>
                        @endforeach
                    </div>
                </div>

                {{-- Footer --}}
                <div class="px-8 py-5 flex items-center justify-between bg-gray-50/50">
                    <div class="flex items-center gap-2 text-xs text-gray-400">
                        <span>{{ __('ui.settings.about.built_by') }}</span>
                        @foreach([['P','Putra'],['N','Natanael']] as [$i,$n])
                        <span class="inline-flex items-center gap-1 px-2 py-0.5 bg-white border border-gray-200 text-gray-600 font-medium rounded-full">
                            <span class="w-4 h-4 bg-red-700 text-white rounded-full flex items-center justify-center text-[9px] font-bold">{{ $i }}</span>
                            {{ $n }}
                        </span>
                        @endforeach
                    </div>
                    <span class="text-xs text-gray-400">&copy; {{ now()->year }} PT Eclectic Consulting</span>
                </div>
            </div>
        </div>

    </div>{{-- end content --}}
</div>{{-- end page --}}

{{-- Recovery codes modal - shown once right after enabling 2FA, or after regenerating --}}
<div id="recoveryCodesModal" class="hidden fixed inset-0 bg-black/40 z-50 flex items-center justify-center p-4">
    <div class="bg-white rounded-xl shadow-2xl max-w-md w-full p-6">
        <h3 class="text-sm font-semibold text-gray-900 mb-2">Save your recovery codes</h3>
        <p class="text-xs text-gray-500 mb-4">Each code can be used once if you lose access to your authenticator app. Store them somewhere safe - they won't be shown again.</p>
        <div id="recoveryCodesList" class="grid grid-cols-2 gap-2 mb-4 font-mono text-xs bg-gray-50 border border-gray-200 rounded-lg p-3"></div>
        <label class="flex items-center gap-2 text-xs text-gray-600 mb-4 cursor-pointer">
            <input type="checkbox" id="recoveryCodesAck" class="rounded border-gray-300 text-red-700 focus:ring-red-400">
            I've saved these recovery codes somewhere safe
        </label>
        <button type="button" id="closeRecoveryCodesBtn" onclick="closeRecoveryCodesModal()" disabled
            class="w-full px-4 py-2 text-xs font-semibold text-white bg-gray-800 hover:bg-gray-900 rounded-lg transition disabled:opacity-50 disabled:cursor-not-allowed">
            Done
        </button>
    </div>
</div>

{{-- Password-confirm modal - reused by Disable 2FA and Regenerate recovery codes --}}
<div id="passwordConfirmModal" class="hidden fixed inset-0 bg-black/40 z-50 flex items-center justify-center p-4">
    <div class="bg-white rounded-xl shadow-2xl max-w-sm w-full p-6">
        <h3 class="text-sm font-semibold text-gray-900 mb-1" id="passwordConfirmTitle">Confirm your password</h3>
        <p class="text-xs text-gray-500 mb-4" id="passwordConfirmSubtitle"></p>
        <div class="relative mb-4">
            <input type="password" id="passwordConfirmInput" name="passwordconfirminput" autocomplete="new-password" data-lpignore="true" data-1p-ignore
                class="w-full px-3 py-2.5 pr-9 border border-gray-200 rounded-lg text-sm bg-gray-50 focus:outline-none focus:ring-2 focus:ring-red-300 focus:bg-white transition"
                placeholder="Current password">
            <button type="button" onclick="togglePassword('passwordConfirmInput',this)"
                class="absolute right-3 top-1/2 -translate-y-1/2 text-gray-400 hover:text-gray-600 transition">
                <i class="fas fa-eye text-xs eye-icon"></i>
            </button>
        </div>
        <div class="flex gap-2">
            <button type="button" id="passwordConfirmSubmitBtn" onclick="submitPasswordConfirm()"
                class="flex-1 px-4 py-2 text-xs font-semibold text-white bg-red-700 hover:bg-red-800 rounded-lg transition">
                Confirm
            </button>
            <button type="button" onclick="closePasswordConfirmModal()"
                class="px-4 py-2 text-xs font-medium text-gray-600 border border-gray-200 rounded-lg hover:bg-gray-50 transition">
                Cancel
            </button>
        </div>
    </div>
</div>

<style>
.st-card { border-color:#e5e7eb; background:transparent; }
#accentRow.is-locked .color-option, #accentRow.is-locked .color-custom { opacity:.45; cursor:not-allowed; }
#accentRow.is-locked .color-option:hover, #accentRow.is-locked .color-custom:hover { transform:none; }
.ac-notice { margin-top:.75rem; padding:.75rem .9rem; border:1px solid #f59e0b; background:rgba(245,158,11,.12); color:var(--text-color,#111827); border-radius:.625rem; font-size:.75rem; line-height:1.45; display:flex; gap:.6rem; align-items:flex-start; text-align:left; }
.ac-notice[hidden] { display:none; }
.ac-notice > i { color:#d97706; margin-top:.15rem; }
.ac-notice button { margin-top:.5rem; border:1px solid rgba(107,114,128,.5); background:transparent; color:inherit; border-radius:.4rem; padding:.3rem .65rem; font-size:.75rem; font-weight:600; cursor:pointer; }
.ac-notice button:hover { background:rgba(107,114,128,.12); }
.ac-notice.is-pulse { animation:ac-pulse .6s ease 1; }
@keyframes ac-pulse { 0%,100% { box-shadow:0 0 0 0 rgba(245,158,11,0); } 40% { box-shadow:0 0 0 4px rgba(245,158,11,.45); } }
@media (prefers-reduced-motion: reduce) { .ac-notice.is-pulse { animation:none; } }
.st-card:hover { border-color:var(--st-card-accent); }
.st-card.is-selected { border-color:var(--st-card-accent); box-shadow:0 0 0 1px var(--st-card-accent); }
/* Warna label mengikuti tema terang/gelap halaman (var(--text-color)), bukan hex tetap. */
.st-card .st-card-label { color:var(--text-color, #111827); opacity:.68; }
.st-card.is-selected .st-card-label { color:var(--text-color, #111827); opacity:1; }
.se-btn { display:flex; align-items:center; }
.se-label.is-placeholder { color:#9ca3af; }
.se-wrap.is-open .se-arrow { transform:rotate(180deg); }
.se-arrow { transition:transform .15s ease; }

.sound-dd-panel {
    display:none; background:#fff; border:1px solid #e5e7eb;
    border-radius:.625rem; box-shadow:0 8px 30px rgba(0,0,0,.12);
    max-height:260px; overflow-y:auto; padding:.25rem 0;
}
.sound-dd-panel.sound-dd-open { display:block; position:fixed; z-index:9999; }
.sound-dd-item {
    display:block; width:100%; padding:.45rem .875rem;
    font-size:.8rem; color:#374151; text-align:left;
    background:transparent; border:0; cursor:pointer;
}
.sound-dd-item:hover   { background:#f9fafb; }
/* Halaman Settings memakai merah tetap untuk keadaan terpilih & tombol utama; ikuti Accent color
   (ditimpa lewat variabel tema, jadi ikut berubah langsung saat warna dipilih). Merah "bahaya"
   (text-red-500/600, hapus) sengaja TIDAK disentuh. */
.border-red-600 { border-color: var(--primary-color) !important; }
.hover\:border-red-400:hover { border-color: rgba(var(--primary-rgb), .55) !important; }
.hover\:border-red-300:hover { border-color: rgba(var(--primary-rgb), .40) !important; }
.bg-red-50\/50 { background-color: rgba(var(--primary-rgb), .06) !important; }
.bg-red-50 { background-color: rgba(var(--primary-rgb), .08) !important; }
.text-red-700 { color: var(--primary-color) !important; }
.bg-red-700, .bg-red-800 { background-color: var(--primary-color) !important; }
.hover\:bg-red-800:hover { background-color: rgb(var(--primary-dark-rgb)) !important; }
.peer:checked ~ .peer-checked\:bg-red-700 { background-color: var(--primary-color) !important; }
.focus\:ring-red-300:focus { --tw-ring-color: rgba(var(--primary-rgb), .35) !important; }
.from-red-800 { --tw-gradient-from: rgb(var(--primary-rgb)) !important; }
.to-red-950 { --tw-gradient-to: rgb(var(--primary-dark-rgb)) !important; }
.sound-dd-item.is-active { background:#fef2f2; color:#991b1b; font-weight:600; }
</style>

<script>
(function(){
'use strict';
let S = @json($preferences);

// ── Tab ───────────────────────────────────────────────────────────────────────
function switchTab(name) {
    document.querySelectorAll('.settings-content').forEach(el => el.classList.add('hidden'));
    document.querySelectorAll('.settings-tab').forEach(btn => {
        btn.classList.remove('bg-red-50','text-red-700','font-semibold');
        btn.classList.add('text-gray-600','font-medium');
        const ic = btn.querySelector('.fas');
        if (ic) { ic.classList.remove('text-red-600'); ic.classList.add('text-gray-400'); }
    });
    document.getElementById('tab-'+name)?.classList.remove('hidden');
    const a = document.querySelector(`[data-tab="${name}"]`);
    if (a) {
        a.classList.add('bg-red-50','text-red-700','font-semibold');
        a.classList.remove('text-gray-600','font-medium');
        const ic = a.querySelector('.fas');
        if (ic) { ic.classList.add('text-red-600'); ic.classList.remove('text-gray-400'); }
    }
}

const requestedTab = window.location.hash.replace('#', '');
if (['appearance','preferences','notifications','security','language','about'].includes(requestedTab)) {
    switchTab(requestedTab);
}

// ── Appearance ────────────────────────────────────────────────────────────────
function selectTheme(theme) {
    S.theme = theme;
    document.querySelectorAll('.theme-option').forEach(o => {
        o.classList.remove('border-red-600','bg-red-50/50');
        o.classList.add('border-gray-200');
        o.querySelector('span')?.classList.replace('text-red-700','text-gray-500');
    });
    const el = event.currentTarget;
    el.classList.add('border-red-600','bg-red-50/50');
    el.classList.remove('border-gray-200');
    el.querySelector('span')?.classList.replace('text-gray-500','text-red-700');
}
// ── Warna aksen: dikunci selama tema musiman aktif ────────────────────────────
const ACCENT_MSG = @json(__('ui.seasonal.accent_toast'));
function accentLocked() {
    const k = S.seasonal_theme === 'default' ? SEASONAL_PREVIEW.globalKey : S.seasonal_theme;
    return !!(k && k !== 'none' && SEASONAL_PREVIEW.palettes[k]);
}
function updateAccentLock() {
    const row = document.getElementById('accentRow');
    if (!row) return;
    const locked = accentLocked();
    row.classList.toggle('is-locked', locked);
    const n = document.getElementById('accentLockNotice');
    if (n) n.hidden = !locked;
    row.querySelectorAll('.color-option, #customColorInput').forEach(e => e.setAttribute('aria-disabled', locked ? 'true' : 'false'));
}
function warnAccentLocked() {
    const n = document.getElementById('accentLockNotice');
    if (n) {
        n.hidden = false;
        n.classList.remove('is-pulse'); void n.offsetWidth; n.classList.add('is-pulse');
        if (n.scrollIntoView) n.scrollIntoView({ block: 'nearest', behavior: 'smooth' });
    }
    if (typeof showNotification === 'function') showNotification(ACCENT_MSG, 'warning');
}
function turnOffSeasonal() {
    const card = document.querySelector('#seasonalPicker [data-season-choice="none"]');
    if (card) selectSeasonalTheme('none', card);
}
function selectColor(hex) {
    if (accentLocked()) { warnAccentLocked(); return; }
    S.primary_color = hex;
    document.querySelectorAll('.color-option').forEach(b => {
        b.classList.remove('ring-2','ring-offset-2','ring-gray-400','scale-110');
        b.innerHTML = '';
    });
    _resetCustomSwatch();
    const el = event.currentTarget;
    el.classList.add('ring-2','ring-offset-2','ring-gray-400','scale-110');
    el.innerHTML = '<i class="fas fa-check text-white text-xs"></i>';
    document.getElementById('customColorNote')?.classList.add('hidden');
    const ci = document.getElementById('customColorInput'); if (ci) ci.value = hex;
    _applyColor(hex);
}

// ── Color picker: warna bebas dengan pengaman keterbacaan ──────────────────────
// Sidebar & tombol memakai teks PUTIH di atas warna ini. Warna yang terlalu terang (kuning, putih, pastel)
// digelapkan otomatis. Ambang & langkahnya SAMA dengan SettingsController::readableAccent() - server tetap
// pihak yang menentukan; fungsi ini hanya agar pratinjau langsung jujur. Orange bawaan (#f57c00) ~0.34, lolos.
function _lum(r, g, b) {
    const c = v => { v /= 255; return v <= 0.03928 ? v / 12.92 : Math.pow((v + 0.055) / 1.055, 2.4); };
    return 0.2126 * c(r) + 0.7152 * c(g) + 0.0722 * c(b);
}
function accentReadable(hex) {
    const m = /^#([a-f\d]{2})([a-f\d]{2})([a-f\d]{2})$/i.exec(hex);
    if (!m) return { hex: hex, adjusted: false };
    const [r, g, b] = [parseInt(m[1], 16), parseInt(m[2], 16), parseInt(m[3], 16)];
    if (_lum(r, g, b) <= 0.40) return { hex: hex.toLowerCase(), adjusted: false };
    let f = 1;
    while (_lum(r * f, g * f, b * f) > 0.34 && f > 0.2) { f -= 0.04; }
    const h = v => Math.round(v * f).toString(16).padStart(2, '0');
    return { hex: '#' + h(r) + h(g) + h(b), adjusted: true };
}
function _resetCustomSwatch() {
    const sw = document.getElementById('customColorSwatch');
    if (!sw) return;
    sw.classList.remove('ring-2','ring-offset-2','ring-gray-400','scale-110');
    sw.style.background = 'conic-gradient(#e53935,#fb8c00,#fdd835,#43a047,#1e88e5,#8e24aa,#e53935)';
    const ic = document.getElementById('customColorIcon');
    if (ic) ic.className = 'fas fa-plus text-white text-xs';
}
function pickCustomColor(raw) {
    if (accentLocked()) {
        warnAccentLocked();
        const inp = document.getElementById('customColorInput'); if (inp) inp.value = S.primary_color;
        return;
    }
    const res = accentReadable(raw);
    S.primary_color = res.hex;
    document.querySelectorAll('.color-option').forEach(b => {
        b.classList.remove('ring-2','ring-offset-2','ring-gray-400','scale-110');
        b.innerHTML = '';
    });
    const sw = document.getElementById('customColorSwatch');
    sw.classList.add('ring-2','ring-offset-2','ring-gray-400','scale-110');
    sw.style.background = res.hex;
    document.getElementById('customColorIcon').className = 'fas fa-check text-white text-xs';
    document.getElementById('customColorNote').classList.toggle('hidden', !res.adjusted);
    _applyColor(res.hex);
}
const SB_LAYOUT_KEY_S = 'ecosystem:sidebar:layout:v1', SB_PIN_KEY_S = 'ecosystem:sidebar:pin-open:v1';
function currentSidebarMode() {
    try {
        if (localStorage.getItem(SB_PIN_KEY_S) === '1') return 'full';
        return localStorage.getItem(SB_LAYOUT_KEY_S) === 'rail' ? 'rail' : 'auto';
    } catch (e) { return 'auto'; }
}
function markSidebarLayout() {
    const mode = currentSidebarMode();
    document.querySelectorAll('[data-sb-layout-choice]').forEach(b => {
        const on = b.dataset.sbLayoutChoice === mode;
        b.setAttribute('aria-checked', on ? 'true' : 'false');
        b.classList.toggle('border-red-600', on); b.classList.toggle('bg-red-50/50', on); b.classList.toggle('border-gray-200', !on);
        b.querySelector('span')?.classList.toggle('text-red-700', on); b.querySelector('span')?.classList.toggle('text-gray-500', !on);
    });
}
// Berlaku langsung dan tersimpan di perangkat ini (tidak ikut tombol Save).
// auto = terbuka, melipat ke ikon setelah membuka halaman; full = selalu terbuka; rail = hanya ikon.
function selectSidebarLayout(mode) {
    try {
        if (mode === 'full') localStorage.setItem(SB_PIN_KEY_S, '1'); else localStorage.removeItem(SB_PIN_KEY_S);
    } catch (e) {}
    if (typeof sbApplyLayout === 'function') sbApplyLayout(mode === 'rail', true);
    markSidebarLayout();
}
document.addEventListener('DOMContentLoaded', markSidebarLayout);
function selectSidebarStyle(style) {
    S.sidebar_style = style;
    document.querySelectorAll('[onclick^="selectSidebarStyle"]').forEach(o => {
        o.classList.remove('border-red-600','bg-red-50/50');
        o.classList.add('border-gray-200');
        o.querySelectorAll('span').forEach(s => { s.classList.replace('text-red-700','text-gray-500'); });
    });
    const el = event.currentTarget;
    el.classList.add('border-red-600','bg-red-50/50');
    el.classList.remove('border-gray-200');
    el.querySelectorAll('span').forEach(s => { s.classList.replace('text-gray-500','text-red-700'); });
    const sb = document.getElementById('sidebar');
    if (sb) { sb.classList.toggle('primary-gradient', style==='gradient'); sb.classList.toggle('primary-solid', style==='solid'); }
}
function selectFontSize(size) {
    S.font_size = size;
    document.querySelectorAll('[onclick^="selectFontSize"]').forEach(o => {
        o.classList.remove('border-red-600','bg-red-50/50');
        o.classList.add('border-gray-200');
    });
    const el = event.currentTarget;
    el.classList.add('border-red-600','bg-red-50/50');
    el.classList.remove('border-gray-200');
    document.documentElement.style.fontSize = {small:'14px',medium:'16px',large:'18px'}[size];
}
// Pratinjau tema musiman: menerapkan palet ke halaman ini tanpa reload. Hanya sementara,
// tersimpan setelah Save (sama seperti pilihan Appearance lainnya).
const SEASONAL_PREVIEW = {
    globalKey: @json($stGlobalKey),
    palettes: @json($stPalettes),
};
function previewSeasonalTheme(theme) {
    const root = document.documentElement;
    const key = theme === 'default' ? SEASONAL_PREVIEW.globalKey : theme;
    const p = SEASONAL_PREVIEW.palettes[key];
    const vars = {
        '--st-primary-rgb': p && p.primary_rgb,
        '--st-primary-dark-rgb': p && p.primary_dark_rgb,
        '--st-accent': p && p.accent,
        '--st-login-from': p && p.login_from,
        '--st-login-to': p && p.login_to,
        '--st-login-mid': p && (p.login_mid || p.login_to),
        '--st-button': p && (p.button || p.login_to),
    };
    // Warna brand (--primary-*) ikut dipratinjau; format koma seperti :root layout.
    const comma = v => v && v.trim().split(/[\s,]+/).join(', ');
    if (!p) {
        root.removeAttribute('data-season');
        Object.keys(vars).forEach(v => root.style.removeProperty(v));
        ['--primary-rgb', '--primary-dark-rgb'].forEach(v => root.style.removeProperty(v));
        // Kembalikan Accent color pilihan pengguna (inline-nya tadi dihapus).
        if (S.primary_color) _applyColor(S.primary_color);
        return;
    }
    root.setAttribute('data-season', key);
    Object.keys(vars).forEach(v => root.style.setProperty(v, vars[v]));
    root.style.setProperty('--primary-rgb', comma(p.primary_rgb));
    root.style.setProperty('--primary-dark-rgb', comma(p.primary_dark_rgb));
    root.style.setProperty('--primary-color', 'rgb(' + comma(p.primary_rgb) + ')');
}
function selectSeasonalTheme(theme, el) {
    S.seasonal_theme = theme;
    document.querySelectorAll('#seasonalPicker .st-card').forEach(o => o.classList.remove('is-selected'));
    if (el) el.classList.add('is-selected');
    previewSeasonalTheme(theme);
    updateAccentLock();
}
function _applyColor(hex) {
    document.documentElement.style.setProperty('--primary-color', hex);
    const m = /^#?([a-f\d]{2})([a-f\d]{2})([a-f\d]{2})$/i.exec(hex);
    if (m) {
        const [r,g,b] = [parseInt(m[1],16),parseInt(m[2],16),parseInt(m[3],16)];
        document.documentElement.style.setProperty('--primary-rgb',`${r},${g},${b}`);
        document.documentElement.style.setProperty('--primary-dark-rgb',`${Math.max(0,r-40)},${Math.max(0,g-40)},${Math.max(0,b-40)}`);
    }
}

// ── Save / Reset ──────────────────────────────────────────────────────────────
async function saveSettings() {
    S.compact_mode          = document.getElementById('compactMode').checked;
    S.show_animations       = document.getElementById('showAnimations').checked;
    S.notifications_enabled = document.getElementById('notificationsEnabled').checked;
    S.email_notifications   = document.getElementById('emailNotifications').checked;
    S.push_notifications    = document.getElementById('pushNotifications').checked;
    S.language              = document.getElementById('language').value;
    S.timezone              = document.getElementById('timezone').value;
    S.date_format           = document.getElementById('dateFormat').value;
    try {
        const r = await fetch('/settings/preferences',{
            method:'POST',
            headers:{'Content-Type':'application/json','Accept':'application/json','X-CSRF-TOKEN':_csrf()},
            body:JSON.stringify(S)
        });
        const d = await r.json();
        d.success ? (showNotification({!! json_encode(__('ui.settings.saved')) !!},'success'), setTimeout(()=>location.reload(),800))
                  : showNotification({!! json_encode(__('ui.settings.save_failed')) !!},'error');
    } catch { showNotification({!! json_encode(__('ui.settings.network')) !!},'error'); }
}
async function resetSettings() {
    if (!await showConfirm('Reset all settings to default values?', 'Reset Settings', 'danger')) return;
    try {
        const r = await fetch('/settings/reset',{method:'POST',headers:{'Content-Type':'application/json','X-CSRF-TOKEN':_csrf()}});
        const d = await r.json();
        d.success ? (showNotification({!! json_encode(__('ui.settings.reset_done')) !!},'success'), setTimeout(()=>location.reload(),800))
                  : showNotification({!! json_encode(__('ui.settings.reset_failed')) !!},'error');
    } catch { showNotification({!! json_encode(__('ui.settings.network')) !!},'error'); }
}

// ── Password ──────────────────────────────────────────────────────────────────
async function changePassword(e) {
    e.preventDefault();
    const nw = document.getElementById('newPassword').value.trim();
    const cf = document.getElementById('confirmPassword').value.trim();
    const errEl = document.getElementById('confirmPasswordError');
    errEl.classList.add('hidden');
    if (!nw||!cf)      { showNotification({!! json_encode(__('ui.settings.security.fill_all')) !!},'warning'); return; }
    if (nw.length < 8) { showNotification({!! json_encode(__('ui.settings.security.min_length')) !!},'warning'); return; }
    if (nw !== cf)     { errEl.textContent = {!! json_encode(__('ui.settings.security.mismatch')) !!}; errEl.classList.remove('hidden'); return; }
    const btn = document.getElementById('changePasswordBtn');
    const orig = btn.innerHTML;
    btn.disabled = true;
    btn.innerHTML = '<i class="fas fa-spinner fa-spin text-xs mr-1"></i>' + {!! json_encode(__('ui.settings.security.updating')) !!};
    try {
        const r = await fetch('/my-profile/change-password',{
            method:'POST',
            headers:{'Content-Type':'application/json','Accept':'application/json','X-CSRF-TOKEN':_csrf()},
            body:JSON.stringify({password:nw,password_confirmation:cf})
        });
        const d = await r.json();
        d.success ? (showNotification({!! json_encode(__('ui.settings.security.updated')) !!},'success'), document.getElementById('changePasswordForm').reset())
                  : showNotification(d.message||{!! json_encode(__('ui.settings.security.failed')) !!},'error');
    } catch { showNotification({!! json_encode(__('ui.settings.network')) !!},'error'); }
    finally { btn.disabled=false; btn.innerHTML=orig; }
}
function togglePassword(id, btn) {
    const inp = document.getElementById(id);
    const hidden = inp.type === 'password';
    inp.type = hidden ? 'text' : 'password';
    const ic = btn.querySelector('.fa');
    if (ic) { ic.classList.toggle('fa-eye',!hidden); ic.classList.toggle('fa-eye-slash',hidden); }
}

// ── Sound picker ──────────────────────────────────────────────────────────────
var _pa = new Audio(), _def = 'mixkit-software-interface-back-2575.wav', _aw = null;
var SC = [
    {key:'notif_sound_staging',wrapId:'soundWrapStaging',panelId:'soundPanelStaging',labelId:'soundLabelStaging'},
    {key:'notif_sound_ticket', wrapId:'soundWrapTicket', panelId:'soundPanelTicket', labelId:'soundLabelTicket'},
    {key:'notif_sound_chat',   wrapId:'soundWrapChat',   panelId:'soundPanelChat',   labelId:'soundLabelChat'},
];
function _gs(key){ var v=localStorage.getItem(key)||localStorage.getItem('notif_sound')||_def; return v.includes('.')?v:_def; }
function selectSound(k,f){ if(!f) return; localStorage.setItem(k,f); previewSound(f); }
function previewSound(f){ if(!f) return; _pa.src='/sounds/'+f; _pa.currentTime=0; _pa.play().catch(()=>{}); }
function _soundDDToggle(wId){
    var w=document.getElementById(wId); if(!w) return;
    if(_aw&&_aw!==w) _sdh(_aw);
    w.classList.contains('is-open')?_sdh(w):_sds(w);
}
function _sds(w){
    var btn=w.querySelector('.se-btn'), p=w._soundPanel; if(!btn||!p) return;
    var r=btn.getBoundingClientRect(), sb=window.innerHeight-r.bottom;
    p.style.left=r.left+'px'; p.style.width=r.width+'px';
    if(sb<264&&r.top>sb){p.style.top='auto';p.style.bottom=(window.innerHeight-r.top+4)+'px';}
    else{p.style.bottom='auto';p.style.top=(r.bottom+4)+'px';}
    document.body.appendChild(p); p.classList.add('sound-dd-open'); w.classList.add('is-open'); _aw=w;
}
function _sdh(w){
    if(!w) return; w.classList.remove('is-open');
    var p=w._soundPanel; if(p){p.classList.remove('sound-dd-open');p.style.cssText='';if(p.parentNode!==w)w.appendChild(p);}
    if(_aw===w) _aw=null;
}
function _sdsel(w,f,t,k){ w.dataset.value=f; var l=w.querySelector('.se-label'); if(l){l.textContent=t;l.classList.remove('is-placeholder');} var p=w._soundPanel; if(p)p.querySelectorAll('.sound-dd-item').forEach(i=>i.classList.toggle('is-active',i.dataset.value===f)); _sdh(w); selectSound(k,f); }
document.addEventListener('click',e=>{if(!_aw||_aw.contains(e.target)||_aw._soundPanel?.contains(e.target))return;_sdh(_aw);});
window.addEventListener('scroll',()=>{if(_aw)_sdh(_aw);},true);
document.addEventListener('keydown',e=>{if(e.key==='Escape'&&_aw)_sdh(_aw);});
async function _loadSounds(){
    try{
        var r=await fetch('/api/notification-sounds',{credentials:'same-origin'});
        var j=await r.json(); if(!j.success||!j.data.length) return;
        var d=j.data.find(s=>s.is_default); if(d)_def=d.filename;
        SC.forEach(ch=>{
            var w=document.getElementById(ch.wrapId),p=document.getElementById(ch.panelId),l=document.getElementById(ch.labelId);
            if(!w||!p||!l) return; w._soundPanel=p;
            var cur=_gs(ch.key); p.innerHTML='';
            j.data.forEach(s=>{
                var it=document.createElement('button'); it.type='button';
                it.className='sound-dd-item'+(s.filename===cur?' is-active':'');
                it.textContent=s.name+(s.is_default?' (Default)':''); it.dataset.value=s.filename;
                it.addEventListener('click',e=>{e.stopPropagation();_sdsel(w,s.filename,it.textContent,ch.key);});
                p.appendChild(it);
            });
            var cs=j.data.find(s=>s.filename===cur)||j.data[0];
            if(cs){w.dataset.value=cs.filename;l.textContent=cs.name+(cs.is_default?' (Default)':'');l.classList.remove('is-placeholder');}
        });
    }catch(e){console.warn('sounds fail',e);}
}
_loadSounds();

function _csrf(){ return document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || ''; }

// ── Two-factor authentication ───────────────────────────────────────────────
async function startEnable2fa() {
    const btn = document.getElementById('enable2faBtn');
    btn.disabled = true;
    try {
        const r = await fetch('/settings/2fa/enable', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': _csrf() },
        });
        const d = await r.json();
        if (!d.success) {
            showNotification(d.message || 'Failed to start enrollment.', 'error');
            btn.disabled = false;
            return;
        }

        document.getElementById('qrCodeContainer').innerHTML = d.data.qr_svg;
        document.getElementById('manualKey').textContent = d.data.secret;
        document.getElementById('enroll2faPanel').classList.remove('hidden');
        btn.classList.add('hidden');
    } catch (e) {
        showNotification('Failed to start enrollment.', 'error');
        btn.disabled = false;
    }
}

async function confirm2fa() {
    const codeEl = document.getElementById('confirm2faCode');
    const code = codeEl.value.trim();
    if (!code) { showNotification('Enter the 6-digit code from your app.', 'warning'); return; }

    const btn = document.getElementById('confirm2faBtn');
    btn.disabled = true;
    try {
        const r = await fetch('/settings/2fa/confirm', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': _csrf() },
            body: JSON.stringify({ code }),
        });
        const d = await r.json();
        if (!d.success) {
            showNotification(d.message || 'Invalid code.', 'error');
            btn.disabled = false;
            return;
        }

        document.getElementById('twoFactorDisabledState').classList.add('hidden');
        document.getElementById('twoFactorEnabledState').classList.remove('hidden');
        codeEl.value = '';
        showRecoveryCodesModal(d.data.recovery_codes);
        showNotification('Two-factor authentication enabled!', 'success');
    } catch (e) {
        showNotification('Failed to confirm code.', 'error');
        btn.disabled = false;
    }
}

function cancelEnroll2fa() {
    document.getElementById('enroll2faPanel').classList.add('hidden');
    document.getElementById('confirm2faCode').value = '';
    const btn = document.getElementById('enable2faBtn');
    btn.classList.remove('hidden');
    btn.disabled = false;
    // The unconfirmed secret set by /enable stays server-side - it's inert
    // (2FA isn't "enabled" until /confirm succeeds) and gets overwritten by
    // the next /enable call, so no separate "cancel" endpoint is needed.
}

async function promptDisable2fa() {
    const ok = await showConfirm('Disabling 2FA removes this extra layer of protection from your account. Continue?', 'Disable two-factor authentication?', 'danger');
    if (!ok) return;

    askPasswordConfirm('Confirm your password', 'Enter your current password to disable two-factor authentication.', async (password) => {
        try {
            const r = await fetch('/settings/2fa/disable', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': _csrf() },
                body: JSON.stringify({ password }),
            });
            const d = await r.json();
            if (!d.success) { showNotification(d.message || 'Failed to disable.', 'error'); return; }

            document.getElementById('twoFactorEnabledState').classList.add('hidden');
            document.getElementById('twoFactorDisabledState').classList.remove('hidden');
            document.getElementById('enroll2faPanel').classList.add('hidden');
            document.getElementById('enable2faBtn').classList.remove('hidden');
            document.getElementById('enable2faBtn').disabled = false;
            showNotification('Two-factor authentication disabled.', 'success');
        } catch (e) {
            showNotification('Failed to disable 2FA.', 'error');
        }
    });
}

async function promptRegenerateRecoveryCodes() {
    const ok = await showConfirm('This replaces your existing recovery codes - old codes will stop working. Continue?', 'Regenerate recovery codes?', 'primary');
    if (!ok) return;

    askPasswordConfirm('Confirm your password', 'Enter your current password to regenerate your recovery codes.', async (password) => {
        try {
            const r = await fetch('/settings/2fa/regenerate-recovery-codes', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': _csrf() },
                body: JSON.stringify({ password }),
            });
            const d = await r.json();
            if (!d.success) { showNotification(d.message || 'Failed to regenerate.', 'error'); return; }
            showRecoveryCodesModal(d.data.recovery_codes);
        } catch (e) {
            showNotification('Failed to regenerate recovery codes.', 'error');
        }
    });
}

function showRecoveryCodesModal(codes) {
    document.getElementById('recoveryCodesList').innerHTML = codes.map(c => `<div>${c}</div>`).join('');
    document.getElementById('recoveryCodesAck').checked = false;
    document.getElementById('closeRecoveryCodesBtn').disabled = true;
    document.getElementById('recoveryCodesModal').classList.remove('hidden');
}

function closeRecoveryCodesModal() {
    document.getElementById('recoveryCodesModal').classList.add('hidden');
}

document.getElementById('recoveryCodesAck')?.addEventListener('change', function () {
    document.getElementById('closeRecoveryCodesBtn').disabled = !this.checked;
});

// ── Shared password-confirm modal (Disable 2FA / Regenerate recovery codes) ──
let _passwordConfirmCallback = null;

function askPasswordConfirm(title, subtitle, callback) {
    document.getElementById('passwordConfirmTitle').textContent = title;
    document.getElementById('passwordConfirmSubtitle').textContent = subtitle;
    document.getElementById('passwordConfirmInput').value = '';
    _passwordConfirmCallback = callback;
    document.getElementById('passwordConfirmModal').classList.remove('hidden');
    setTimeout(() => document.getElementById('passwordConfirmInput').focus(), 50);
}

function closePasswordConfirmModal() {
    document.getElementById('passwordConfirmModal').classList.add('hidden');
    _passwordConfirmCallback = null;
}

async function submitPasswordConfirm() {
    const password = document.getElementById('passwordConfirmInput').value;
    if (!password) { showNotification('Please enter your password.', 'warning'); return; }

    const callback = _passwordConfirmCallback;
    closePasswordConfirmModal();
    if (callback) await callback(password);
}

@if(session('force_2fa_setup'))
    // Deferred to window 'load': this inline script runs at the point
    // @yield('content') sits in dashboard.blade.php, which is BEFORE that
    // layout's own <script> block defines showNotification()/showToast()
    // further down the page. Calling it synchronously here throws a
    // ReferenceError that aborts the rest of this IIFE - including the
    // `window.xxx = xxx` export block below - breaking every button on
    // this page, not just this notification.
    window.addEventListener('load', function () {
        switchTab('security');
        showNotification('Two-factor authentication is required for your role. Please enable it below to continue.', 'warning');
    });
@endif

// ── Microsoft account ─────────────────────────────────────────────────────────
async function saveMicrosoftConfig(e) {
    e.preventDefault();
    const btn = document.getElementById('msSaveBtn');
    btn.disabled = true;
    try {
        const r = await fetch('/settings/microsoft/config', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': _csrf() },
            body: JSON.stringify({
                tenant_id:     document.getElementById('msTenantId').value.trim(),
                client_id:     document.getElementById('msClientId').value.trim(),
                client_secret: document.getElementById('msClientSecret').value,
                enabled:       document.getElementById('msEnabled').checked,
            }),
        });
        const d = await r.json();
        if (!r.ok || !d.success) {
            const first = d.errors ? Object.values(d.errors)[0]?.[0] : null;
            showNotification(d.message || first || 'Failed to save the configuration.', 'error');
            return;
        }
        const secretEl = document.getElementById('msClientSecret');
        secretEl.value = '';
        if (d.data.has_secret) {
            secretEl.placeholder = 'An encrypted secret is stored. Leave blank to keep it.';
            document.getElementById('msSecretHint').textContent = 'An encrypted secret is stored. Leave blank to keep it.';
        }
        showNotification(d.message, 'success');
    } catch (err) {
        showNotification('Failed to save the configuration.', 'error');
    } finally {
        btn.disabled = false;
    }
}

function copyMicrosoftRedirectUri() {
    const v = document.getElementById('msRedirectUri').value;
    (navigator.clipboard ? navigator.clipboard.writeText(v) : Promise.reject())
        .then(() => showNotification('Redirect URI copied.', 'success'))
        .catch(() => { document.getElementById('msRedirectUri').select(); showNotification('Press Ctrl+C to copy the selected address.', 'info'); });
}

async function disconnectMicrosoft() {
    const ok = await showConfirm('You will no longer be able to sign in with this Microsoft account. You can still sign in with your password.', 'Disconnect Microsoft account?', 'danger');
    if (!ok) return;
    try {
        const r = await fetch('/settings/microsoft/disconnect', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': _csrf() },
            body: '{}',
        });
        const d = await r.json();
        if (!d.success) { showNotification(d.message || 'Failed to disconnect.', 'error'); return; }
        window.location.href = '/settings?tab=security';
    } catch (err) {
        showNotification('Failed to disconnect.', 'error');
    }
}

@if(session('ms_flash'))
    // Result of the Microsoft connect flow. Deferred to 'load' for the same
    // reason as the force_2fa_setup block: showNotification() is defined later in the layout.
    window.addEventListener('load', function () {
        switchTab('security');
        showNotification(@json(session('ms_flash.message')), @json(session('ms_flash.type') === 'success' ? 'success' : 'error'));
    });
@elseif(request('tab') === 'security')
    window.addEventListener('load', function () { switchTab('security'); });
@endif

// ── Expose ────────────────────────────────────────────────────────────────────
window.switchTab=switchTab; window.selectTheme=selectTheme; window.selectSidebarLayout=selectSidebarLayout; window.selectColor=selectColor; window.pickCustomColor=pickCustomColor; window.accentReadable=accentReadable; window.accentLocked=accentLocked; window.warnAccentLocked=warnAccentLocked; window.turnOffSeasonal=turnOffSeasonal;
window.selectSidebarStyle=selectSidebarStyle; window.selectFontSize=selectFontSize;
window.selectSeasonalTheme=selectSeasonalTheme;
window.saveSettings=saveSettings; window.resetSettings=resetSettings;
window.changePassword=changePassword; window.togglePassword=togglePassword;
window.selectSound=selectSound; window.previewSound=previewSound; window._soundDDToggle=_soundDDToggle;
window.startEnable2fa=startEnable2fa; window.confirm2fa=confirm2fa; window.cancelEnroll2fa=cancelEnroll2fa;
window.promptDisable2fa=promptDisable2fa; window.promptRegenerateRecoveryCodes=promptRegenerateRecoveryCodes;
window.closeRecoveryCodesModal=closeRecoveryCodesModal; window.closePasswordConfirmModal=closePasswordConfirmModal;
window.submitPasswordConfirm=submitPasswordConfirm;
window.saveMicrosoftConfig=saveMicrosoftConfig; window.copyMicrosoftRedirectUri=copyMicrosoftRedirectUri; window.disconnectMicrosoft=disconnectMicrosoft;
})();
</script>
@endsection
