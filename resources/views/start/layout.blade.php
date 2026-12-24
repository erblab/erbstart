<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    @if ($file)
        <meta http-equiv="Content-Security-Policy" content="default-src 'none'; script-src '{{ $file['hash'] }}'; style-src 'unsafe-inline'; font-src data:; img-src data:; base-uri 'none'; form-action 'none'">
    @endif
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $title }}@isset($unit) — {{ $unit->short_name ?: $unit->name }}@endisset</title>
    @if ($file)
        <link rel="icon" href="{{ $file['icon'] }}">
        <style>{!! $file['css'] !!}</style>
        <style>{!! $style !!}</style>
        <script>{!! $file['js'] !!}</script>
    @else
        <link rel="icon" href="/favicon.ico">
        <link rel="stylesheet" href="{{ $asset('/fonts/bootstrap-icons/bootstrap-icons.min.css') }}">
        <link rel="stylesheet" href="{{ $asset("/fonts/{$font}/faces.css") }}">
        <link rel="stylesheet" href="{{ $asset('/css/start.css') }}">
        <style>{!! $style !!}</style>
        {{-- Not deferred: light or dark has to be known before the page appears. --}}
        <script src="{{ $asset('/js/start.js') }}"></script>
    @endif
</head>
<body data-font="{{ $font }}">
    <header class="top">
        <div class="wrap">
            @if ($file)
                <span class="logo">@include('start.logo')</span>
            @else
                <a class="logo" href="/">@include('start.logo')</a>
            @endif
            <div class="heading">
                <h1 @class(['unseen' => $title === config('app.name') && ! $logo])>{{ $title }}</h1>
                @yield('unit')
            </div>
            @yield('search')
        </div>
    </header>
    <main class="wrap">
        @yield('content')
    </main>
    <footer class="bottom">
        <div class="wrap">
            <nav>@yield('footer')</nav>
            @include('start.credit')
            @if ($canSwitchMode)
                <button type="button" class="tool" id="mode" title="{{ __('Light or dark') }}" aria-label="{{ __('Light or dark') }}" hidden><i class="bi bi-circle-half" aria-hidden="true"></i></button>
            @endif
            @if (! $file)
                @if (isset($unit) && $unit->download_enabled)
                    <a class="tool" href="/{{ $unit->slug }}?download" download title="{{ __('Download this page as a file that opens without the internet') }}" aria-label="{{ __('Download this page as a file that opens without the internet') }}"><i class="bi bi-download" aria-hidden="true"></i></a>
                @endif
                <a class="tool login" href="/admin" title="{{ __('Login') }}" aria-label="{{ __('Login') }}"><i class="bi bi-person-lock" aria-hidden="true"></i></a>
            @endif
        </div>
    </footer>
</body>
</html>
