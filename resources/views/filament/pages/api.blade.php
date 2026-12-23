<x-filament-panels::page>
    <div class="space-y-6">
        <x-filament::section>
            <div class="space-y-2 text-sm">
                <p role="status"><strong>{{ __($enabled ? 'api.state.on' : 'api.state.off') }}</strong></p>
                <p>{{ __($shareAll ? 'api.share_all.state' : 'api.share_clients.state') }}</p>
                <p>{{ __('api.daily_limit.state', ['count' => $dailyActions]) }}</p>
                <p>{{ __('api.intro') }}</p>
                <p>{{ __('api.address') }} <code class="break-all">{{ $baseUrl }}</code></p>
                <p>{{ __('api.privacy') }}</p>
            </div>
        </x-filament::section>

        @if ($newToken !== null)
            <x-filament::section :heading="__('api.new.heading')">
                <div class="space-y-3 text-sm">
                    <p role="alert">{{ __('api.new.once') }}</p>
                    <p><code class="break-all select-all">{{ $newToken }}</code></p>
                    <x-filament::button color="gray" wire:click="hideNewToken">{{ __('api.new.hide') }}</x-filament::button>
                </div>
            </x-filament::section>
        @endif

        <x-filament::section :heading="__('api.tokens')">
            @if ($tokens === [])
                <p class="fo-empty">{{ __('api.empty') }}</p>
            @else
                <div class="overflow-x-auto">
                    <table class="w-full text-sm">
                        <thead>
                            <tr>
                                @foreach (['name', 'abilities', 'ips', 'author', 'expires', 'last_used', 'status'] as $column)
                                    <th scope="col" class="p-2 text-start">{{ __('api.columns.'.$column) }}</th>
                                @endforeach
                                <th scope="col" class="p-2"><span class="sr-only">{{ __('api.revoke.action') }}</span></th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($tokens as $row)
                                <tr wire:key="api-token-{{ $row['model']->id }}" class="border-t border-gray-200 dark:border-white/10">
                                    <td class="p-2">{{ $row['model']->name }}</td>
                                    <td class="p-2">{{ $row['abilities'] }}</td>
                                    <td class="p-2">{{ $row['model']->allowed_ips === null ? __('api.any_address') : implode(', ', $row['model']->allowed_ips) }}</td>
                                    <td class="p-2">{{ $row['model']->creator?->name }}</td>
                                    <td class="p-2 whitespace-nowrap">{{ $row['model']->expires_at->format('d/m/Y') }}</td>
                                    <td class="p-2 whitespace-nowrap">{{ $row['model']->last_used_at?->format('d/m/Y H:i') ?? __('api.never_used') }}</td>
                                    <td class="p-2">{{ __('api.status.'.$row['status']) }}</td>
                                    <td class="p-2 text-end">
                                        @if ($row['model']->revoked_at === null)
                                            {{ ($this->revokeAction)(['token' => $row['model']->id]) }}
                                        @endif
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </x-filament::section>
    </div>
</x-filament-panels::page>
