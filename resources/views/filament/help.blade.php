{{-- A handbook with the list of its parts. The text itself is in the docs folder. --}}
<x-filament-panels::page>
    @if (count($titles) > 1)
        <nav class="handbook-choice" aria-label="{{ __('Handbooks') }}">
            @foreach ($titles as $name => $title)
                <a href="?book={{ $name }}" @if ($name === $book) aria-current="page" @endif>{{ $title }}</a>
            @endforeach
        </nav>
    @endif
    <div class="handbook-page">
        <article class="handbook">{!! $handbook->html() !!}</article>
        <nav class="handbook-contents" aria-label="{{ __('Contents') }}">
            <strong>{{ __('Contents') }}</strong>
            @foreach ($handbook->contents() as $anchor => $title)
                <a href="#{{ $anchor }}">{{ $title }}</a>
            @endforeach
        </nav>
    </div>
</x-filament-panels::page>
