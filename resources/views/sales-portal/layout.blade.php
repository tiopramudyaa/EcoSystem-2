<!doctype html>
<html lang="{{ app()->getLocale() }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>@yield('title') · Eclectic</title>
    <link rel="stylesheet" href="{{ asset('assets/vendor-portal.css') }}?v=2">
    <link rel="stylesheet" href="{{ asset('assets/sales-portal.css') }}">
</head>
<body class="sales-portal @yield('page-class', 'workspace-page')">
<header class="site-header">
    <div class="site-inner">
        <a class="brand" href="{{ route('sales.login') }}">
            <img src="{{ asset('images/eclectic_logo_nobg.png') }}" alt="Eclectic" width="98">
            <span class="brand-label">{{ __('sales_portal.title') }}</span>
        </a>
        <nav aria-label="{{ __('sales_portal.language') }}" class="locale">
            @foreach(['id' => 'ID', 'en' => 'EN'] as $lang => $label)
                <a href="{{ request()->fullUrlWithQuery(['lang' => $lang]) }}" @if(app()->getLocale() === $lang) aria-current="true" @endif lang="{{ $lang }}">{{ $label }}</a>
            @endforeach
        </nav>
    </div>
</header>
<main class="container @yield('width')">
    @if(session('success'))<div role="status" class="notice success">{{ session('success') }}</div>@endif
    @if($errors->any() || session('error'))
        <div role="alert" class="notice danger">
            @if(session('error'))<div>{{ session('error') }}</div>@endif
            <ul>@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul>
            @if(session('missing'))<ul>@foreach(session('missing') as $item)<li>{{ $item }}</li>@endforeach</ul>@endif
        </div>
    @endif
    @yield('content')
</main>
<footer class="site-footer"><div class="site-inner">© {{ date('Y') }} Eclectic</div></footer>
</body>
</html>
