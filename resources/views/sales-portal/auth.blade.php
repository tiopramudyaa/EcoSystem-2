@extends('sales-portal.layout')
@section('title', __('sales_portal.' . $mode))
@section('page-class', 'auth-page')
@section('width', 'auth-container')
@section('content')
<div class="auth-shell">
    <section class="auth-intro" aria-labelledby="portal-intro">
        <div class="intro-content">
            <h2 id="portal-intro">{{ __('sales_portal.title') }}</h2>
            <p class="intro-copy">{{ __('sales_portal.subheading') }}</p>
            <ul class="intro-list">
                @foreach(['portal_register', 'portal_documents', 'portal_track'] as $action)
                    <li><span class="intro-marker" aria-hidden="true"></span>{{ __('sales_portal.' . $action) }}</li>
                @endforeach
            </ul>
        </div>
    </section>
    <section class="auth" aria-labelledby="auth-title">
        <h1 id="auth-title">{{ __('sales_portal.' . $mode) }}</h1>
        @if($mode === 'login' || $mode === 'register')
            <p class="auth-description">{{ __('sales_portal.' . $mode . '_hint') }}</p>
        @endif
        @if(in_array($mode, ['verify', 'reset'], true) && !$valid)
            <p>{{ __('sales_portal.invalid_link') }}</p>
        @else
            <form method="POST" action="{{ route('sales.' . $mode . '.store', isset($token) ? ['token' => $token] : []) }}">
                @csrf
                @if($mode === 'register')
                    <label>{{ __('sales_portal.name') }}<input name="name" value="{{ old('name') }}" maxlength="255" required></label>
                @endif
                @if(in_array($mode, ['login', 'register', 'forgot'], true))
                    <label>{{ __('sales_portal.email') }}<input type="email" name="email" value="{{ old('email') }}" autocomplete="email" maxlength="255" required></label>
                @endif
                @if(in_array($mode, ['login', 'register', 'reset'], true))
                    <label>{{ __('sales_portal.password') }}<input type="password" name="password" autocomplete="{{ $mode === 'login' ? 'current-password' : 'new-password' }}" required></label>
                @endif
                @if(in_array($mode, ['register', 'reset'], true))
                    <label>{{ __('sales_portal.password_confirmation') }}<input type="password" name="password_confirmation" autocomplete="new-password" required></label>
                @endif
                @if($mode === 'register')
                    <label>{{ __('sales_portal.challenge', ['sum' => $challenge]) }}<input inputmode="numeric" name="challenge" required></label>
                @elseif($mode === 'verify')
                    <p>{{ __('sales_portal.verification_prompt') }}</p>
                @endif
                @if($mode === 'login')
                    <div class="auth-recovery"><a href="{{ route('sales.forgot') }}">{{ __('sales_portal.forgot') }}</a></div>
                @endif
                <button class="primary">{{ __('sales_portal.' . ($mode === 'forgot' ? 'send' : $mode)) }}</button>
            </form>
        @endif
        @if($mode === 'login')
            <div class="auth-links">
                <span>{{ __('sales_portal.new_vendor') }}</span>
                <a href="{{ route('sales.register') }}">{{ __('sales_portal.register') }}</a>
            </div>
            <details>
                <summary>{{ __('sales_portal.resend') }}</summary>
                <form method="POST" action="{{ route('sales.verify.resend') }}">
                    @csrf
                    <label>{{ __('sales_portal.email') }}<input type="email" name="email" value="{{ old('email') }}" autocomplete="email" required></label>
                    <button>{{ __('sales_portal.send') }}</button>
                </form>
            </details>
        @else
            <a class="back-link" href="{{ route('sales.login') }}">{{ __('sales_portal.back') }}</a>
        @endif
    </section>
</div>
@endsection
