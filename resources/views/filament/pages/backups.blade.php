<x-filament-panels::page>
    {{-- Refreshed on its own while a manual backup is queued or running. --}}
    <div class="space-y-6" @if ($state === \App\Support\Backup\ManualBackup::PENDING || ($restore['state'] ?? null) === \App\Support\Backup\RestoreState::PENDING) wire:poll.10s @endif>
        @if ($restore !== null)
            <x-filament::section>
                <p class="text-sm" role="status">{{ __('backups.restore.state.'.$restore['state']) }} {{ $restore['message'] }}</p>
            </x-filament::section>
        @endif

        @if ($state !== null)
            <x-filament::section>
                <p class="text-sm" role="status">{{ __('backups.state.'.$state) }}</p>
            </x-filament::section>
        @endif

        @if ($unreachable !== [])
            <x-filament::section>
                <p class="text-sm" role="alert">{{ __('backups.unreachable', ['disks' => implode(', ', $unreachable)]) }}</p>
            </x-filament::section>
        @endif

        <x-filament::section>
            @if ($archives === [])
                <p class="fo-empty">{{ __('backups.empty') }}</p>
            @else
                <div class="overflow-x-auto">
                    <table class="w-full text-sm">
                        <thead>
                            <tr class="text-start">
                                @foreach (['date', 'name', 'type', 'location', 'size'] as $column)
                                    <th scope="col" class="p-2 text-start">{{ __('backups.columns.'.$column) }}</th>
                                @endforeach
                                <th scope="col" class="p-2"><span class="sr-only">{{ __('backups.download.action') }}</span></th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($archives as $archive)
                                <tr wire:key="backup-{{ $archive['id'] }}" class="border-t border-gray-200 dark:border-white/10">
                                    <td class="p-2 whitespace-nowrap">{{ $archive['date']->format('d/m/Y H:i') }}</td>
                                    <td class="p-2">{{ $archive['name'] }}</td>
                                    <td class="p-2">{{ __('backups.types.'.($archive['uploaded'] ? 'uploaded' : ($archive['manual'] ? 'manual' : 'automatic'))) }}</td>
                                    <td class="p-2">{{ $archive['disk'] }}</td>
                                    <td class="p-2 whitespace-nowrap">{{ \Illuminate\Support\Number::fileSize($archive['size'], precision: 1) }}</td>
                                    <td class="p-2 text-end whitespace-nowrap">
                                        {{ ($this->downloadAction)(['archive' => $archive['id']]) }}
                                        {{ ($this->restoreAction)(['archive' => $archive['id']]) }}
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </x-filament::section>

        {{-- Chunks of 8 MB, one after the other; a busy or filtering proxy gets a few retries. --}}
        <x-filament::section :heading="__('backups.upload.heading')">
            <div
                x-data="{
                    busy: false,
                    progress: 0,
                    error: '',
                    async send(input) {
                        const file = input.files[0];
                        if (! file) return;
                        this.busy = true;
                        this.error = '';
                        const size = 8 * 1024 * 1024;
                        const upload = crypto.randomUUID();
                        let offset = 0;
                        let tries = 0;
                        while (offset < file.size) {
                            const body = new FormData();
                            body.append('upload', upload);
                            body.append('offset', offset);
                            body.append('last', offset + size >= file.size ? 1 : 0);
                            body.append('chunk', file.slice(offset, offset + size), 'chunk');
                            const response = await fetch(@js(route('backups.upload', [], false)), {
                                method: 'POST',
                                body,
                                headers: { 'X-CSRF-TOKEN': @js(csrf_token()), 'Accept': 'application/json' },
                            }).catch(() => null);
                            if (response?.ok) {
                                offset += size;
                                tries = 0;
                                this.progress = Math.min(100, Math.round(offset * 100 / file.size));
                                continue;
                            }
                            if (response?.status === 409) {
                                offset = (await response.json()).received;
                            }
                            if (response?.status === 422 || ++tries > 5) {
                                this.error = @js(__('backups.upload.failed'));
                                break;
                            }
                            await new Promise((resolve) => setTimeout(resolve, 1000 * tries));
                        }
                        this.busy = false;
                        input.value = '';
                        if (! this.error) $wire.$refresh();
                    },
                }"
                class="space-y-2 text-sm"
            >
                <p>{{ __('backups.upload.help') }}</p>
                <input type="file" accept=".zip,application/zip" aria-label="{{ __('backups.upload.heading') }}" x-bind:disabled="busy" x-on:change="send($event.target)">
                <p x-show="busy" x-cloak role="status"><span x-text="progress"></span> %</p>
                <p x-show="error" x-cloak x-text="error" role="alert"></p>
            </div>
        </x-filament::section>

        <x-filament::section>
            <p class="text-sm">{{ __('backups.about') }}</p>
        </x-filament::section>
    </div>
</x-filament-panels::page>
