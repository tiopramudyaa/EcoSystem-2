<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="theme-color" content="#0c2036">
    <title>@yield('title') | Eclectic Careers</title>
    <link rel="stylesheet" href="{{ asset('css/career.css') }}?v=4">
</head>
<body>
    <a class="career-skip" href="#konten">Skip to content</a>
    <header class="career-header">
        <div class="career-shell career-header-inner">
            <a class="career-brand" href="{{ route('career.index') }}" aria-label="Eclectic Careers">
                <img src="{{ asset('images/eclectic_logo_nobg.png') }}" alt="Eclectic" width="132">
                <span>Careers</span>
            </a>
            <nav aria-label="Careers navigation">
                <a class="career-nav-link" href="{{ route('career.index') }}#lowongan">Job openings</a>
            </nav>
        </div>
    </header>
    <main id="konten">
        @yield('content')
    </main>
    <footer class="career-footer">
        <div class="career-shell career-footer-inner">
            <span>© {{ now()->year }} PT Eclectic Consulting</span>
            <a href="{{ route('career.index') }}#lowongan">View job openings</a>
        </div>
    </footer>
</body>
</html>
