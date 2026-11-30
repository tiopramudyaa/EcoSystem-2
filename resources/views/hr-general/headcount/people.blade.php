<ol class="hc-people">
    @foreach($employees as $employee)
        <li>
            <span>{{ $employee['name'] }}</span>
            <small>ID {{ $employee['id'] }} · {{ $employee['title'] }}@if($showSubunit) · {{ $employee['subunit'] }}@endif</small>
        </li>
    @endforeach
</ol>
