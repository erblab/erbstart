{{-- At the top of the editor: the start page as this computer gets it, and next to it the pages of the units. --}}
@if ($isShown)
    <div class="start-button">
        <a href="/" target="_blank" rel="noopener"><i class="bi bi-box-arrow-up-right" aria-hidden="true"></i>{{ __('Start page') }}</a>
        @if ($units->isNotEmpty() || $canChoose)
            <x-filament::dropdown placement="bottom-end" teleport>
                <x-slot name="trigger">
                    <button type="button" title="{{ __('Pages of the units') }}" aria-label="{{ __('Pages of the units') }}"><i class="bi bi-chevron-down" aria-hidden="true"></i></button>
                </x-slot>
                @if ($units->isNotEmpty())
                    <x-filament::dropdown.header>{{ __('Pages of the units') }}</x-filament::dropdown.header>
                    <x-filament::dropdown.list>
                        @foreach ($units as $unit)
                            <x-filament::dropdown.list.item tag="a" :href="'/'.$unit->slug" target="_blank" rel="noopener">{{ $unit->name }}</x-filament::dropdown.list.item>
                        @endforeach
                    </x-filament::dropdown.list>
                @endif
                @if ($canChoose)
                    <x-filament::dropdown.list>
                        <x-filament::dropdown.list.item tag="a" href="/?choose" target="_blank" rel="noopener">{{ __('Choosing a unit') }}</x-filament::dropdown.list.item>
                    </x-filament::dropdown.list>
                @endif
            </x-filament::dropdown>
        @endif
    </div>
@endif
