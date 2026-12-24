{{-- The logo in use, and a way to take it away. --}}
<x-dynamic-component :component="$getFieldWrapperView()" :field="$field">
    <div class="logo-in-use">
        <img src="{{ value($picture) }}" alt="{{ __('Logo') }}">
        <span>{{ $getState() }}</span>
        <x-filament::link tag="button" color="danger" size="sm" wire:click="$set('{{ $getStatePath() }}', null)">{{ __('Remove') }}</x-filament::link>
    </div>
</x-dynamic-component>
