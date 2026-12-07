@php($user = auth()->user())
@if ($user instanceof \App\Models\User && $user->isActive() && $user->isReadOnly())
    <div class="fo-read-only-notice" role="status" style="padding-top: 1rem; margin-bottom: 1rem">
        <x-filament::section compact icon="heroicon-o-eye">
            <x-slot name="heading">{{ __('users.read_only.title') }}</x-slot>
            {{ __('users.read_only.body') }}
        </x-filament::section>
    </div>
@endif
