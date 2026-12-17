@extends('dashboard')

@section('title', 'Menu Management')
@section('page-title', 'Menu Management')

@section('content')
@php
    $tabLabels = ['menu' => ['Menu Settings', 'fas fa-list-check'], 'ess' => ['ESS Settings', 'fas fa-sliders-h']];
@endphp
<div class="space-y-5">
    @if(count($tabs) > 1)
        <div class="bg-white rounded-xl px-3 pt-2 shadow-sm border border-gray-100">
            <div class="flex gap-1" role="tablist">
                @foreach($tabs as $tab)
                    <button type="button" role="tab" data-tab="{{ $tab }}" onclick="switchMenuTab('{{ $tab }}')"
                        class="menu-tab px-4 py-2.5 text-sm font-medium border-b-2 transition-all {{ $activeTab === $tab ? 'border-red-800 text-red-800' : 'border-transparent text-gray-500 hover:text-gray-800' }}">
                        <i class="{{ $tabLabels[$tab][1] }} text-xs mr-1.5"></i>{{ $tabLabels[$tab][0] }}
                    </button>
                @endforeach
            </div>
        </div>
    @endif

    @if(in_array('menu', $tabs, true))
        <div id="tab-menu" class="{{ $activeTab === 'menu' ? '' : 'hidden' }}">
            @include('management.menu-management._menu-settings', ['payload' => $menuPayload])
        </div>
    @endif

    @if(in_array('ess', $tabs, true))
        <div id="tab-ess" class="{{ $activeTab === 'ess' ? '' : 'hidden' }}">
            @include('management.ess-settings._content')
        </div>
    @endif
</div>

<script>
    function switchMenuTab(tab) {
        ['menu', 'ess'].forEach(function (t) {
            var panel = document.getElementById('tab-' + t);
            if (panel) panel.classList.toggle('hidden', t !== tab);
        });
        document.querySelectorAll('.menu-tab').forEach(function (btn) {
            var on = btn.dataset.tab === tab;
            btn.classList.toggle('border-red-800', on);
            btn.classList.toggle('text-red-800', on);
            btn.classList.toggle('border-transparent', !on);
            btn.classList.toggle('text-gray-500', !on);
        });
        if (window.history && history.replaceState) {
            var params = new URLSearchParams(location.search);
            params.set('tab', tab);
            history.replaceState(null, '', '{{ route('management.menu-settings.index') }}?' + params.toString() + location.hash);
        }
    }
</script>
@endsection
