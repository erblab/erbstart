@extends('start.layout')

@section('content')
    @if ($units->isEmpty())
        <p class="empty">{{ __('There is nothing here yet.') }}</p>
    @else
        <section class="chooser" data-columns="{{ $columns }}">
            <h2>{{ $heading }}</h2>
            <p>{{ $explanation }}</p>
            <ul @class(['detailed' => $hasIcons || $hasDescriptions])>
                @foreach ($units as $choice)
                    @if ($hasIcons || $hasDescriptions)
                        {{-- A unit without an icon keeps the place of it, so that the names are in line. --}}
                        <li><a href="/{{ $choice->slug }}?remember">@if ($hasIcons)<i @class(['bi', "bi-{$choice->icon}" => $choice->icon]) aria-hidden="true"></i>@endif<span>{{ $choice->name }}@if ($choice->description) <small>{{ $choice->description }}</small>@endif</span></a></li>
                    @else
                        <li><a href="/{{ $choice->slug }}?remember">{{ $choice->name }}</a></li>
                    @endif
                @endforeach
            </ul>
        </section>
    @endif
@endsection
