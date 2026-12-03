<x-ui.modal wire:model="showImportModal" :flush="true" class="max-w-2xl">
    <form wire:submit="importCsv" class="flex min-h-0 flex-1 flex-col">
        <div class="shrink-0 border-b border-zinc-200 px-6 py-4 dark:border-zinc-800">
            <x-ui.heading size="lg">{{ __('Import clients from CSV') }}</x-ui.heading>
            <x-ui.text class="mt-0.5">{{ __('Header columns: type, name (required), legal_name, tax_id, address, billing_address, contact_name, contact_role, email, phone, notes. Max 1,000 rows.') }}</x-ui.text>
        </div>

        <div class="flex-1 space-y-4 overflow-y-auto px-6 py-5">
            <div class="grid gap-2">
                <div class="flex items-center justify-between gap-2">
                    <label class="text-sm font-medium text-zinc-800 dark:text-zinc-200">{{ __('CSV file') }}</label>
                    <a href="{{ route('clients.template') }}" class="inline-flex items-center gap-1.5 text-xs font-medium text-indigo-600 hover:underline dark:text-indigo-400">
                        <x-ui.icon name="download" class="w-3" />
                        <span>{{ __('Download template') }}</span>
                    </a>
                </div>
                <input type="file" wire:model="csvFile" accept=".csv,text/csv" class="block w-full text-sm text-zinc-700 file:mr-3 file:rounded-lg file:border-0 file:bg-zinc-100 file:px-3 file:py-2 file:text-xs file:font-medium file:text-zinc-800 hover:file:bg-zinc-200 dark:text-zinc-300 dark:file:bg-zinc-800 dark:file:text-zinc-200" />
                <p class="text-xs text-zinc-500 dark:text-zinc-400">
                    {{ __('Only name is required. Use commas or semicolons. Clients with an email that already exists are skipped.') }}
                </p>
                @error('csvFile') <p class="text-xs text-red-600 dark:text-red-400">{{ $message }}</p> @enderror
            </div>

            @if ($importPreview !== null)
                <div class="rounded-xl border border-zinc-200 bg-zinc-50 p-4 text-xs dark:border-zinc-800 dark:bg-zinc-800/50">
                    <p class="font-medium text-zinc-900 dark:text-white">
                        {{ __('Found :total rows: :valid valid, :duplicates duplicate email(s), :invalid invalid.', [
                            'total' => $importPreview['total_rows'],
                            'valid' => $importPreview['valid_count'],
                            'duplicates' => $importPreview['duplicate_count'],
                            'invalid' => $importPreview['invalid_count'],
                        ]) }}
                    </p>
                </div>

                <div class="overflow-hidden rounded-xl border border-zinc-200 dark:border-zinc-800">
                    <table class="w-full text-left text-xs">
                        <thead class="border-b border-zinc-200 bg-zinc-50 text-zinc-500 dark:border-zinc-800 dark:bg-zinc-800/40">
                            <tr>
                                <th class="px-3 py-2">{{ __('Row') }}</th>
                                <th class="px-3 py-2">{{ __('Name') }}</th>
                                <th class="px-3 py-2">{{ __('Email') }}</th>
                                <th class="px-3 py-2">{{ __('Status') }}</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-zinc-200 dark:divide-zinc-800">
                            @foreach ($importPreview['preview'] as $row)
                                <tr>
                                    <td class="px-3 py-2 tabular-nums">{{ $row['line'] }}</td>
                                    <td class="px-3 py-2 font-medium">{{ $row['name'] ?: '—' }}</td>
                                    <td class="px-3 py-2">{{ $row['email'] ?: '—' }}</td>
                                    <td class="px-3 py-2">
                                        @if ($row['error'])
                                            <x-ui.badge color="red">{{ $row['error'] }}</x-ui.badge>
                                        @elseif ($row['duplicate'])
                                            <x-ui.badge color="amber">{{ __('Duplicate email (skipped)') }}</x-ui.badge>
                                        @else
                                            <x-ui.badge color="green">{{ __('Ready') }}</x-ui.badge>
                                        @endif
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </div>

        <div class="flex shrink-0 justify-end gap-3 border-t border-zinc-200 bg-zinc-50/80 px-6 py-4 dark:border-zinc-800 dark:bg-zinc-900">
            <x-ui.button variant="ghost" icon="xmark" wire:click="$set('showImportModal', false)">{{ __('Cancel') }}</x-ui.button>
            <x-ui.button variant="primary" icon="upload" type="submit" :disabled="$importPreview === null || $importPreview['valid_count'] === 0">{{ __('Import clients') }}</x-ui.button>
        </div>
    </form>
</x-ui.modal>
