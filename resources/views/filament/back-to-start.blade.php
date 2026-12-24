{{-- Under the login: the way back for those who came here by mistake or changed their mind. --}}
@if ($isShown)
    <p class="back-to-start"><a href="/"><i class="bi bi-arrow-left" aria-hidden="true"></i>{{ __('Back to the start page') }}</a></p>
@endif
