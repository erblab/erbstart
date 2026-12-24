{{-- The line at the bottom of the start page, on the screens of the editor. --}}
<div class="credit" @if ($version) x-data x-show="$store.sidebar.isOpen" @endif>
    @include('start.credit', ['file' => null])
</div>
