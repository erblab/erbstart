@extends('start.layout')

@section('unit')
    @if ($canChoose)
        <a class="unit" href="/?choose" title="{{ __('Choose another unit') }}">{{ $unit->name }}</a>
    @else
        <span class="unit">{{ $unit->name }}</span>
    @endif
@endsection

@section('search')
    <div class="search" id="search" role="search" hidden>
        <i class="bi bi-search" aria-hidden="true"></i>
        <input type="search" placeholder="{{ __('Search… (Ctrl+K)') }}" aria-label="{{ __('Search') }}" autocomplete="off" spellcheck="false" maxlength="100">
        <button type="button" title="{{ __('Clear the search') }}" aria-label="{{ __('Clear the search') }}" hidden><i class="bi bi-x-lg" aria-hidden="true"></i></button>
    </div>
@endsection

@section('content')
    @foreach ($messages as $message)
        <div class="message {{ $message->severity->value }}" role="alert" data-message="{{ $message->id }}" @if ($file && $message->ends_on) data-until="{{ $message->ends_on }}" @endif>
            <i class="bi bi-{{ $message->severity->icon() }}" aria-hidden="true"></i>
            <p><strong>{{ $message->title }}</strong>@if ($message->body) <span>{{ $message->body }}</span>@endif</p>
            <button type="button" title="{{ __('Close') }}" aria-label="{{ __('Close') }}" hidden><i class="bi bi-x-lg" aria-hidden="true"></i></button>
        </div>
    @endforeach

    @if ($quickLinks->isNotEmpty())
        <nav class="quick" aria-label="{{ __('Quick links') }}">
            @foreach ($quickLinks as $quick)
                <a href="{{ $quick->url }}" {{ $target($quick->url) }} data-quick="{{ $quick->id }}"><i class="bi bi-{{ $quick->icon ?: 'link-45deg' }}" aria-hidden="true"></i>{{ $quick->label }}</a>
            @endforeach
        </nav>
    @endif

    <div class="columns">
        @foreach ($columns as $categories)
            <div>
                @foreach ($categories as $category)
                    <section class="card" data-category="{{ $category->id }}">
                        <h2>@if ($category->icon)<i class="bi bi-{{ $category->icon }}" aria-hidden="true"></i>@endif{{ $category->title }}</h2>
                        <ul>
                            @foreach ($category->links as $link)
                                @include('start.link')
                            @endforeach
                        </ul>
                    </section>
                @endforeach
            </div>
        @endforeach
    </div>

    @if ($columns->isEmpty())
        <p class="empty">{{ __('There is nothing here yet.') }}</p>
    @endif
    <p class="empty" id="no-match" role="status" hidden>{{ __('Nothing found. Try another word.') }}</p>
@endsection

@section('footer')
    @foreach ($footerLinks as $footer)
        <a href="{{ $footer->url }}" {{ $target($footer->url) }} data-footer="{{ $footer->id }}">@if ($footer->icon)<i class="bi bi-{{ $footer->icon }}" aria-hidden="true"></i>@endif{{ $footer->label }}</a>
    @endforeach
@endsection
