@extends('sales-portal.layout')
@section('title', __('sales_portal.requests'))
@section('content')
<div class="workspace-head">
    <h1>{{ __('sales_portal.requests') }}</h1>
    <form method="post" action="{{ route('sales.logout') }}">@csrf<button>{{ __('sales_portal.logout') }}</button></form>
</div>
<form method="post" action="{{ route('sales.requests.create') }}">@csrf<button class="primary">{{ __('sales_portal.new_request') }}</button></form>
<section class="card">
    @forelse($rows as $deal)
        <p><a href="{{ route('sales.requests.show', $deal) }}">{{ $deal->request_no }} · {{ $deal->project_name ?: __('sales_portal.untitled') }}</a> · {{ __('sales_portal.statuses.' . $deal->status) }}</p>
    @empty
        <p>{{ __('sales_portal.no_requests') }}</p>
    @endforelse
    {{ $rows->links() }}
</section>
@endsection
