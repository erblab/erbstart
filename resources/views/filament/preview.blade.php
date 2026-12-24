<div x-data="startPagePreview" data-html="{{ $html }}" data-mark="{{ $mark }}" data-mode="{{ $mode }}">
    @if ($hint)
        <p class="start-preview-hint" role="status">{{ $hint }}</p>
    @endif
    @if ($html === '')
        <p class="start-preview-hint">{{ __('The preview appears when there is a unit.') }}</p>
    @endif
    {{-- No script can run in it, and nothing can be clicked. --}}
    <div wire:ignore>
        <iframe title="{{ __('Preview') }}" sandbox="allow-same-origin" srcdoc="<!DOCTYPE html>" tabindex="-1"></iframe>
    </div>
</div>
