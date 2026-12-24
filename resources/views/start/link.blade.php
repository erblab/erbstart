@php($url = $link->urlFor($unit))
@php($note = $link->noteFor($unit))
<li @class(['highlighted' => $link->is_highlighted]) data-link="{{ $link->id }}">
    @if ($url)
        <a class="name" href="{{ $url }}" {{ $target($url) }}>{{ $link->name }}@if ($link->label) <small>({{ $link->label }})</small>@endif</a>
    @else
        <span class="name">{{ $link->name }}@if ($link->label) <small>({{ $link->label }})</small>@endif</span>
    @endif
    @php([$hint, $icon] = $link->helpKind())
    @if ($link->help_text)
        <details data-help>
            <summary class="help" title="{{ __('Help') }}" aria-label="{{ __('Help') }}"><i class="bi bi-question-lg" aria-hidden="true"></i></summary>
            <div class="bubble">{{ $link->help_text }}@if ($link->help_url)<a href="{{ $link->help_url }}" {{ $target($link->help_url) }}><i class="bi bi-{{ $icon }}" aria-hidden="true"></i>{{ $hint }}</a>@endif</div>
        </details>
    @elseif ($link->help_url)
        <a class="help" href="{{ $link->help_url }}" {{ $target($link->help_url) }} title="{{ $hint }}" aria-label="{{ $hint }}" data-help><i class="bi bi-{{ $icon }}" aria-hidden="true"></i></a>
    @endif
    @if ($note)
        <p class="note">{{ $formatted($note) }}</p>
    @endif
    @if ($link->badges->isNotEmpty())
        <p class="badges">
            @foreach ($link->badges as $badge)
                @if ($badge->url)
                    <a href="{{ $badge->url }}" {{ $target($badge->url) }} @if ($badge->hint) title="{{ $badge->hint }}" @endif data-badge>{{ $badge->label }}</a>
                @else
                    <span @if ($badge->hint) title="{{ $badge->hint }}" @endif data-badge>{{ $badge->label }}</span>
                @endif
            @endforeach
        </p>
    @endif
</li>
