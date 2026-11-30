@extends('career.layout')

@section('title', $opening->position_title)

@section('content')
    @php
        $oldText = fn ($key) => is_string(old($key)) ? old($key) : '';
    @endphp
    <header class="career-detail-hero">
        <div class="career-shell">
            <nav aria-label="Breadcrumb" class="career-breadcrumb">
                <a href="{{ route('career.index') }}#lowongan">Job openings</a>
                <span aria-hidden="true">/</span>
                <span aria-current="page">Job details</span>
            </nav>
            <h1>{{ $opening->position_title }}</h1>
            @include('career.job-meta')
            <a class="career-button career-button-accent" href="#lamar">Apply for this role</a>
        </div>
    </header>

    <div class="career-shell career-detail">
        @if($opening->description || $opening->requirements)
            <section class="career-card career-description" aria-label="Job details">
                @if($opening->description)
                    <h2>Job description</h2>
                    <p>{{ $opening->description }}</p>
                @endif
                @if($opening->requirements)
                    <h2>Requirements</h2>
                    <p>{{ $opening->requirements }}</p>
                @endif
            </section>
        @endif

        <section class="career-card career-form" id="lamar" aria-labelledby="judul-lamaran">
            <h2 id="judul-lamaran">Application form</h2>
            <form method="post" action="{{ route('career.apply', $opening->id) }}" enctype="multipart/form-data">
                @csrf
                @if($errors->any())
                    <div class="career-error-summary" role="alert">
                        Review your application and select any files you want to upload again.
                        @error('documents')<p>{{ $message }}</p>@enderror
                        @foreach(array_keys($documents) as $key)
                            @error('documents.' . $key)<p>{{ $message }}</p>@enderror
                        @endforeach
                    </div>
                @endif

                <label for="name">Full name</label>
                <input id="name" name="name" autocomplete="name" maxlength="150" required
                    value="{{ $oldText('name') }}" @if($errors->has('name')) aria-invalid="true" aria-describedby="name-error" @endif>
                @error('name')<p class="career-error" id="name-error">{{ $message }}</p>@enderror

                <label for="email">Email</label>
                <input id="email" name="email" type="email" autocomplete="email" maxlength="150" required
                    value="{{ $oldText('email') }}" @if($errors->has('email')) aria-invalid="true" aria-describedby="email-error" @endif>
                @error('email')<p class="career-error" id="email-error">{{ $message }}</p>@enderror

                <label for="phone">Phone number <span>(optional)</span></label>
                <input id="phone" name="phone" type="tel" autocomplete="tel" maxlength="30"
                    value="{{ $oldText('phone') }}" @if($errors->has('phone')) aria-invalid="true" aria-describedby="phone-error" @endif>
                @error('phone')<p class="career-error" id="phone-error">{{ $message }}</p>@enderror

                @foreach($documents as $key => $document)
                    @php
                        $fileField = 'documents.' . $key . '.file';
                        $linkField = 'documents.' . $key . '.url';
                    @endphp
                    <fieldset class="career-document">
                        <legend>{{ $document['name'] }} <span>({{ $document['required'] ? 'required' : 'optional' }})</span></legend>
                        @if($document['file'] && $document['link'])
                            <p class="career-help">Upload a file or provide a link.</p>
                        @endif
                        @if($document['file'])
                            <label for="file-{{ $key }}">Upload a file</label>
                            <input id="file-{{ $key }}" name="documents[{{ $key }}][file]" type="file"
                                accept="{{ '.' . implode(',.', $document['extensions']) }}"
                                aria-describedby="file-hint-{{ $key }}{{ $errors->has($fileField) ? ' file-error-' . $key : '' }}"
                                @if($errors->has($fileField)) aria-invalid="true" @endif
                                @required($document['required'] && !$document['link'])>
                            <p class="career-help" id="file-hint-{{ $key }}">{{ strtoupper(implode(', ', $document['extensions'])) }}, up to 10 MB.</p>
                            @error($fileField)<p class="career-error" id="file-error-{{ $key }}">{{ $message }}</p>@enderror
                        @endif
                        @if($document['link'])
                            <label for="url-{{ $key }}">Document link</label>
                            <input id="url-{{ $key }}" name="documents[{{ $key }}][url]" type="url" maxlength="500"
                                value="{{ $oldText($linkField) }}" @required($document['required'] && !$document['file'])
                                @if($errors->has($linkField)) aria-invalid="true" aria-describedby="url-error-{{ $key }}" @endif>
                            @error($linkField)<p class="career-error" id="url-error-{{ $key }}">{{ $message }}</p>@enderror
                        @endif
                    </fieldset>
                @endforeach

                <label class="career-consent" for="consent">
                    <input id="consent" name="consent" type="checkbox" value="1" required @checked(old('consent') === '1')
                        @if($errors->has('consent')) aria-invalid="true" aria-describedby="consent-error" @endif>
                    <span>I understand that Eclectic will use this information and these documents to process my application.</span>
                </label>
                @error('consent')<p class="career-error" id="consent-error">{{ $message }}</p>@enderror

                <button class="career-button career-button-primary" type="submit">Submit application</button>
            </form>
        </section>
    </div>
@endsection
