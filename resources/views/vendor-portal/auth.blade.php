@extends('vendor-portal.layout')
@section('title', __('vendor_portal.' . $mode))
@section('page-class', 'auth-page')
@section('width', 'auth-container')
@section('content')
<div class="auth-shell">
    <section class="auth-intro" aria-labelledby="portal-intro">
        <div class="intro-content">
            <h2 id="portal-intro">{{ __('vendor_portal.title') }}</h2>
            <p class="intro-copy">{{ __('vendor_portal.subheading') }}</p>
            <ul class="intro-list">
                @foreach(['portal_register', 'portal_documents', 'portal_track'] as $action)
                    <li><span class="intro-marker" aria-hidden="true"></span>{{ __('vendor_portal.' . $action) }}</li>
                @endforeach
            </ul>
        </div>
    </section>
    <section class="auth" aria-labelledby="auth-title">
        <h1 id="auth-title">{{ __('vendor_portal.' . $mode) }}</h1>
        @if($mode === 'login' || $mode === 'register')
            <p class="auth-description">{{ __('vendor_portal.' . $mode . '_hint') }}</p>
        @endif
        @if(in_array($mode, ['verify', 'reset'], true) && !$valid)
            <p>{{ __('vendor_portal.invalid_link') }}</p>
        @else
            <form method="POST" action="{{ route('vendor.' . $mode . '.store', isset($token) ? ['token' => $token] : []) }}">
                @csrf
                @if($mode === 'register')
                    <fieldset class="vendor-type">
                        <legend>{{ __('vendor_portal.type') }}</legend>
                        <div class="type-options">
                            @foreach(['b2b' => 'company', 'personal' => 'individual'] as $type => $label)
                                <label><input type="radio" name="vendor_type" value="{{ $type }}" @checked(old('vendor_type', 'b2b') === $type) required><span>{{ __('vendor_portal.' . $label) }}</span></label>
                            @endforeach
                        </div>
                    </fieldset>
                    <label>{{ __('vendor_portal.name') }}<input name="name" value="{{ old('name') }}" maxlength="255" required></label>
                @endif
                @if(in_array($mode, ['login', 'register', 'forgot'], true))
                    <label>{{ __('vendor_portal.email') }}<input type="email" name="email" value="{{ old('email') }}" autocomplete="email" maxlength="255" required></label>
                @endif
                @if(in_array($mode, ['login', 'register', 'reset'], true))
                    <label>{{ __('vendor_portal.password') }}<input type="password" name="password" autocomplete="{{ $mode === 'login' ? 'current-password' : 'new-password' }}" required></label>
                @endif
                @if(in_array($mode, ['register', 'reset'], true))
                    <label>{{ __('vendor_portal.password_confirmation') }}<input type="password" name="password_confirmation" autocomplete="new-password" required></label>
                @endif
                @if($mode === 'register')
                    <label>{{ __('vendor_portal.challenge', ['sum' => $challenge]) }}<input inputmode="numeric" name="challenge" required></label>
                @elseif($mode === 'verify')
                    <p>{{ __('vendor_portal.verification_prompt') }}</p>
                @endif
                @if($mode === 'login')
                    <div class="auth-recovery"><a href="{{ route('vendor.forgot') }}">{{ __('vendor_portal.forgot') }}</a></div>
                @endif
                <button class="primary">{{ __('vendor_portal.' . ($mode === 'forgot' ? 'send' : $mode)) }}</button>
            </form>
        @endif
        @if($mode === 'login')
            <div class="auth-links">
                <span>{{ __('vendor_portal.new_vendor') }}</span>
                <a href="{{ route('vendor.register') }}">{{ __('vendor_portal.register') }}</a>
            </div>
            <details>
                <summary>{{ __('vendor_portal.resend') }}</summary>
                <form method="POST" action="{{ route('vendor.verify.resend') }}">
                    @csrf
                    <label>{{ __('vendor_portal.email') }}<input type="email" name="email" value="{{ old('email') }}" autocomplete="email" required></label>
                    <button>{{ __('vendor_portal.send') }}</button>
                </form>
            </details>
        @else
            <a class="back-link" href="{{ route('vendor.login') }}">{{ __('vendor_portal.back') }}</a>
        @endif
    </section>
</div>
@endsection
