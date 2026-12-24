{{-- What the trial run of a file has found. --}}
<div class="load-report" role="status">
    @if ($report['problems'])
        <p class="bad"><strong>{{ __('The file has faults, so it cannot be loaded. Nothing has changed.') }}</strong></p>
        <ul>
            @foreach ($report['problems'] as $row)
                <li>@if ($row['place'])<code>{{ $row['place'] }}</code> @endif{{ $row['text'] }}</li>
            @endforeach
            @if ($report['more'])
                <li>{{ __('…and :count more', ['count' => $report['more']]) }}</li>
            @endif
        </ul>
    @else
        <p class="good"><strong>{{ __('The file is good. Nothing has changed yet.') }}</strong></p>
    @endif
    @if ($report['remarks'])
        <p><strong>{{ __('Worth a look') }}</strong></p>
        <ul>
            @foreach ($report['remarks'] as $row)
                <li><code>{{ $row['place'] }}</code> {{ $row['text'] }}</li>
            @endforeach
        </ul>
    @endif
    @if ($report['counts'])
        <table>
            <tr><th>{{ __('What') }}</th><th>{{ __('Now') }}</th><th>{{ __('In the file') }}</th></tr>
            @foreach ($report['counts'] as $what => $count)
                <tr><td>{{ $what }}</td><td>{{ $count['now'] }}</td><td>{{ $count['file'] }}</td></tr>
            @endforeach
        </table>
    @endif
    @if ($report['look'])
        <p>{{ __('The look is in it too.') }}</p>
    @endif
</div>
