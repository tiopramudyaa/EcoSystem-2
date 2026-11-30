@if($opening->location || $opening->employmentType || $opening->closes_at)
    <ul class="career-meta" aria-label="Job information">
        @if($opening->location)
            <li>{{ $opening->location }}</li>
        @endif
        @if($opening->employmentType)
            <li>{{ $opening->employmentType->name }}</li>
        @endif
        @if($opening->closes_at)
            <li>
                Application deadline
                <time datetime="{{ $opening->closes_at->toAtomString() }}">{{ $opening->closes_at->format('j F Y, H:i T') }}</time>
            </li>
        @endif
    </ul>
@endif
