<x-layouts.app title="All Records" active-nav="records">
    <div class="rounded-xl border border-ordo-line bg-ordo-panel shadow-ordo">
        <x-ordo.page-head title="All Records"
                          subtitle="Master Records Register — all classified and active records.">
            <x-slot:actions>
                <a href="{{ route('records.unclassified') }}">
                    <x-ordo.button variant="default">Unclassified</x-ordo.button>
                </a>
                <x-ordo.button variant="primary" href="{{ route('records.intake.upload') }}">+ Upload Records</x-ordo.button>
            </x-slot:actions>
        </x-ordo.page-head>

        <x-ordo.flash wrapper />

        <div class="px-4 py-4" x-data="recordRegisterFilter(@js(route('records.index')), @js(route('records.export')), @js($filters))">
            <form method="GET" action="{{ route('records.index') }}" x-on:submit.prevent="apply()" class="flex flex-col gap-2 rounded-lg border border-ordo-line bg-[#fbfcfe] px-4 py-3">
                <input type="search" name="q" value="{{ $filters['q'] }}" x-model="filters.q" x-on:input.debounce.250ms="apply()"
                       placeholder="Search Record ID, title, reference, source, or OCR text..."
                       aria-label="Search records"
                       class="w-full rounded-lg border border-ordo-line bg-white px-2.5 py-2 text-[12px] outline-none focus:border-ordo-blue" />

                @foreach (['classification', 'date', 'from', 'to'] as $filter)
                    @if (filled($filters[$filter] ?? null))
                        <input type="hidden" name="{{ $filter }}" value="{{ $filters[$filter] }}" />
                    @endif
                @endforeach

                <div class="flex flex-wrap items-center gap-2">
                    <select name="client" aria-label="Filter by client" x-model="filters.client" x-on:change="$nextTick(() => apply())"
                            class="min-w-0 flex-1 rounded-lg border border-ordo-line bg-white px-2.5 py-2 text-[12px] outline-none focus:border-ordo-blue">
                        <option value="">All Clients</option>
                        @foreach ($clients as $client)
                            <option value="{{ $client->id }}" @selected($filters['client'] === (string) $client->id)>
                                {{ $client->company_name ?: $client->name }}
                            </option>
                        @endforeach
                    </select>

                    <select name="index" aria-label="Filter by index" x-model="filters.index" x-on:change="$nextTick(() => apply())"
                            class="min-w-0 flex-1 rounded-lg border border-ordo-line bg-white px-2.5 py-2 text-[12px] outline-none focus:border-ordo-blue">
                        <option value="">Select index</option>
                        @foreach ($indexes as $index)
                            <option value="{{ $index->code }}" @selected($filters['index'] === $index->code)>
                                {{ $index->code }} — {{ $index->name }}
                            </option>
                        @endforeach
                    </select>

                    <select name="source" aria-label="Filter by source" x-model="filters.source" x-on:change="$nextTick(() => apply())"
                            class="min-w-0 flex-1 rounded-lg border border-ordo-line bg-white px-2.5 py-2 text-[12px] outline-none focus:border-ordo-blue">
                        <option value="">All Sources</option>
                        @foreach ($sources as $source)
                            <option value="{{ $source }}" @selected($filters['source'] === $source)>{{ $source }}</option>
                        @endforeach
                    </select>

                    <noscript><button type="submit" class="shrink-0 rounded-lg bg-[#111827] px-3.5 py-2 text-xs font-semibold text-white">Apply</button></noscript>

                    <a href="{{ route('records.index') }}" class="inline-flex shrink-0 items-center rounded-lg border border-gray-300 bg-white px-3.5 py-2 text-xs font-semibold text-gray-700 shadow-sm hover:bg-gray-50 transition-colors">Reset</a>

                    <a href="{{ route('records.export', array_filter($filters)) }}" x-bind:href="exportUrl()" class="inline-flex shrink-0 items-center rounded-lg border border-gray-300 bg-white px-3.5 py-2 text-xs font-semibold text-gray-700 shadow-sm hover:bg-gray-50 transition-colors">
                        Export CSV
                    </a>
                </div>
            </form>

            <div x-ref="results" data-records-results x-bind:aria-busy="loading">
                <script type="application/json" data-workspace-records>@json($workspaceRecords)</script>
            <div class="overflow-x-auto"
                 x-data="recordRegister(@js($records->pluck('id')->all()))"
                 x-on:ordo:record-open.window="open($event.detail?.id)">
                <table class="w-full border-collapse text-left">
                    <thead>
                        <tr class="bg-[#fbfcfe] text-[10px] font-semibold text-ordo-muted">
                            <th class="px-3 py-2.5">Record ID</th>
                            <th class="px-3 py-2.5">Document Title</th>
                            <th class="px-3 py-2.5">Client</th>
                            <th class="px-3 py-2.5">Classification</th>
                            <th class="px-3 py-2.5">Index</th>
                            <th class="px-3 py-2.5">Source</th>
                            <th class="px-3 py-2.5">Document Date</th>
                            <th class="px-3 py-2.5">Amount</th>
                            <th class="px-3 py-2.5">Origin</th>
                            <th class="px-3 py-2.5">OCR</th>
                            <th class="px-3 py-2.5">Status</th>
                            <th class="px-3 py-2.5"><span class="sr-only">Actions</span></th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($records as $record)
                            @php
                                $master = $record->files->first();
                                $searchable = $record->files->contains(fn ($file) => filled($file->ocr_text));
                            @endphp
                            <tr class="cursor-pointer border-t border-ordo-line text-[11px] text-ordo-blue hover:bg-[#fcfdff]"
                                tabindex="0"
                                x-on:click="open('{{ $record->id }}')"
                                x-on:keydown.enter.self="open('{{ $record->id }}')">
                                <td class="px-3 py-2.5">
                                    <x-ordo.docref :reference="$record->record_number ?: $record->document_reference" />
                                </td>
                                <td class="max-w-[280px] truncate px-3 py-2.5">{{ $record->title }}</td>
                                <td class="px-3 py-2.5 text-ordo-muted">{{ $recordClients[$record->id] ?? '—' }}</td>
                                <td class="px-3 py-2.5">
                                    {{ $record->classification?->code }}
                                    @if ($record->classification)
                                        <span class="text-ordo-muted">&mdash; {{ $record->classification->name }}</span>
                                    @endif
                                </td>
                                <td class="px-3 py-2.5">
                                    {{ $record->index?->code }}
                                    @if ($record->index)
                                        <span class="text-ordo-muted">&mdash; {{ $record->index->name }}</span>
                                    @endif
                                </td>
                                <td class="px-3 py-2.5 text-ordo-muted">{{ $record->source ?: '—' }}</td>
                                <td class="px-3 py-2.5 text-ordo-muted">
                                    {{ $record->document_date?->format('Y-m-d') ?: '—' }}
                                </td>
                                <td class="px-3 py-2.5 text-ordo-muted">
                                    @if ($record->amount !== null)
                                        {{ rtrim(rtrim(number_format((float) $record->amount, 2), '0'), '.') }}
                                        <span class="text-[9px] text-ordo-faint">{{ $record->currency }}</span>
                                    @else
                                        &mdash;
                                    @endif
                                </td>
                                <td class="px-3 py-2.5">
                                    <x-ordo.pill>Uploaded</x-ordo.pill>
                                </td>
                                <td class="px-3 py-2.5">
                                    <x-ordo.pill :tone="$searchable ? 'blue' : 'neutral'">
                                        {{ $searchable ? 'Searchable' : 'Not OCR' }}
                                    </x-ordo.pill>
                                </td>
                                <td class="px-3 py-2.5">
                                    <x-ordo.pill :tone="$record->status->tone()">{{ $record->status->label() }}</x-ordo.pill>
                                </td>
                                <td class="px-3 py-2.5">
                                    <x-ordo.button type="button" x-on:click.stop="open('{{ $record->id }}')">Details</x-ordo.button>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="12">
                                    <x-ordo.empty message="No records match the selected filters." />
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>

            @if ($records->hasPages())
                <div class="mt-2.5">{{ $records->links() }}</div>
            @endif
            </div>
        </div>
    </div>

    @include('records.partials.record-drawer')
</x-layouts.app>
