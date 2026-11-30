@extends('career.layout')

@section('title', 'Job openings')

@section('content')
    <section class="career-hero">
        <div class="career-shell career-hero-inner">
            <h1>Careers at Eclectic</h1>
            <p>Explore opportunities in consulting and technology and apply directly through the Eclectic careers portal.</p>
        </div>
    </section>

    <div class="career-shell">
        @if(session('career_application_received'))
            <div class="career-success" role="status">
                Thank you. We have received your application.
            </div>
        @endif

        <section class="career-openings" id="lowongan" aria-labelledby="judul-lowongan">
            <div class="career-openings-header">
                <div>
                    <h2 id="judul-lowongan">Job openings</h2>
                    <p class="career-results">{{ $jobs->total() }} {{ $query === '' ? \Illuminate\Support\Str::plural('open position', $jobs->total()) : \Illuminate\Support\Str::plural('search result', $jobs->total()) }}</p>
                </div>
                <form class="career-search" method="get" action="{{ route('career.index') }}#lowongan" role="search">
                    <div class="career-search-field">
                        <label class="career-visually-hidden" for="career-query">Search by job title or location</label>
                        <span class="career-search-icon" aria-hidden="true"></span>
                        <input id="career-query" name="q" type="search" placeholder="Search by job title or location"
                            value="{{ $query }}" maxlength="120">
                    </div>
                    <button class="career-button career-button-primary" type="submit">Search</button>
                </form>
            </div>

            @if($query !== '')
                <div class="career-applied-search">
                    <span>Results for <strong>{{ $query }}</strong></span>
                    <a href="{{ route('career.index') }}#lowongan">Clear search</a>
                </div>
            @endif

            <div class="career-card career-job-list">
                @forelse($jobs as $opening)
                    <article class="career-listing">
                        <div>
                            <h3>{{ $opening->position_title }}</h3>
                            @include('career.job-meta')
                            @if(filled($opening->description))
                                <p class="career-listing-description">{{ \Illuminate\Support\Str::limit(\Illuminate\Support\Str::squish($opening->description), 150, preserveWords: true) }}</p>
                            @endif
                        </div>
                        <a class="career-button career-button-secondary" href="{{ route('career.show', $opening->id) }}"
                            aria-label="View details for {{ $opening->position_title }}">View details</a>
                    </article>
                @empty
                    <p class="career-empty">{{ $query === '' ? 'There are no open positions at the moment.' : 'No jobs match your search. Try a different keyword.' }}</p>
                @endforelse
            </div>

            @if($jobs->hasPages())
                <nav class="career-pagination" aria-label="Job listings pagination">
                    @if($jobs->previousPageUrl())
                        <a href="{{ $jobs->previousPageUrl() }}" rel="prev">Previous</a>
                    @endif
                    <span>Page {{ $jobs->currentPage() }} of {{ $jobs->lastPage() }}</span>
                    @if($jobs->nextPageUrl())
                        <a href="{{ $jobs->nextPageUrl() }}" rel="next">Next</a>
                    @endif
                </nav>
            @endif
        </section>
    </div>
@endsection
