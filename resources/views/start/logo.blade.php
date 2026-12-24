@if ($logo)
<img src="{{ $logo }}" alt="{{ $title }}">
@else
@include('start.word-mark')
@endif
@if ($logoText || $logoSubtext)
<span>@if ($logoText)<strong>{{ $logoText }}</strong>@endif @if ($logoSubtext)<small>{{ $logoSubtext }}</small>@endif</span>
@endif
