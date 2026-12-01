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

        <div class="px-4 py-4"
             x-data="recordRegisterFilter(@js(route('records.index')), @js(route('records.export')), @js([
                 'q' => $filters['q'],
                 'client' => $filters['client'] ?? '',
                 'classification' => $filters['classification'],
                 'index' => $filters['index'],
                 'source' => $filters['source'],
                 'source_other' => $filters['source_other'] ?? '',
                 'date' => $filters['date'] ?: ($filters['from'] ?: ''),
             ]))">
            <form method="GET" action="{{ route('records.index') }}"
                  x-on:submit.prevent="apply()"
                  class="flex flex-col gap-2 rounded-lg border border-ordo-line bg-[#fbfcfe] px-3 py-2.5">
                {{-- Row 1: Search bar only --}}
                <div class="w-full">
                    <input type="search" name="q" x-model="filters.q"
                           x-on:input.debounce.250ms="apply()"
                           placeholder="Search Record ID, title, reference, source..."
                           aria-label="Search records"
                           class="w-full rounded-lg border border-ordo-line bg-white px-3 py-2 text-[12px] outline-none focus:border-ordo-blue" />
                </div>

                {{-- Row 2: Dropdown filters, manual Other source, Date, Reset & Export --}}
                <div class="flex flex-wrap items-center gap-2">
                    <select name="client" x-model="filters.client"
                            x-on:change="apply()"
                            aria-label="Filter by client"
                            class="min-w-[140px] flex-1 rounded-lg border border-ordo-line bg-white px-2.5 py-2 text-[12px] outline-none focus:border-ordo-blue">
                        <option value="">All Clients</option>
                        @foreach ($clients as $client)
                            <option value="{{ $client->id }}" @selected(($filters['client'] ?? '') === (string) $client->id)>
                                {{ $client->name }}
                            </option>
                        @endforeach
                    </select>

                    <select name="classification" x-model="filters.classification"
                            x-on:change="apply()"
                            aria-label="Filter by classification"
                            class="min-w-[155px] flex-1 rounded-lg border border-ordo-line bg-white px-2.5 py-2 text-[12px] outline-none focus:border-ordo-blue">
                        <option value="">All Classifications</option>
                        @foreach ($classifications as $classification)
                            <option value="{{ $classification->code }}" @selected($filters['classification'] === $classification->code)>
                                {{ $classification->code }} — {{ $classification->name }}
                            </option>
                        @endforeach
                    </select>

                    <select name="index" x-model="filters.index"
                            x-on:change="apply()"
                            aria-label="Filter by index"
                            class="min-w-[145px] flex-1 rounded-lg border border-ordo-line bg-white px-2.5 py-2 text-[12px] outline-none focus:border-ordo-blue">
                        <option value="">All Index</option>
                        @foreach ($indexes as $index)
                            <option value="{{ $index->code }}" @selected($filters['index'] === $index->code)>
                                {{ $index->code }} — {{ $index->name }}
                            </option>
                        @endforeach
                    </select>

                    <select name="source" x-model="filters.source"
                            x-on:change="if (filters.source !== 'Others') { filters.source_other = ''; apply(); } else { $nextTick(() => $refs.sourceOtherFilter?.focus()); }"
                            aria-label="Filter by source"
                            class="min-w-[135px] flex-1 rounded-lg border border-ordo-line bg-white px-2.5 py-2 text-[12px] outline-none focus:border-ordo-blue">
                        <option value="">All Sources</option>
                        @foreach ($sourceOptions as $source)
                            <option value="{{ $source->name }}" @selected($filters['source'] === $source->name)>{{ $source->name }}</option>
                        @endforeach
                        <option value="Others" @selected($filters['source'] === 'Others' || $filters['source'] === 'Other')>Others (Manual)</option>
                    </select>

                    <input type="text" name="source_other" x-ref="sourceOtherFilter"
                           x-show="filters.source === 'Others'" x-cloak
                           x-model="filters.source_other"
                           x-on:input.debounce.250ms="apply()"
                           placeholder="Type source..."
                           aria-label="Manual source filter"
                           class="min-w-[150px] flex-1 rounded-lg border border-ordo-blue bg-white px-2.5 py-2 text-[12px] outline-none focus:ring-1 focus:ring-ordo-blue" />

                    <input type="date" name="date" x-model="filters.date"
                           x-on:change="apply()"
                           title="Document date"
                           aria-label="Document date"
                           class="shrink-0 rounded-lg border border-ordo-line bg-white px-2.5 py-2 text-[12px] outline-none focus:border-ordo-blue" />

                    <button type="button" x-on:click="reset()"
                            class="inline-flex shrink-0 items-center rounded-lg border border-gray-300 bg-white px-3 py-2 text-xs font-semibold text-gray-700 shadow-sm hover:bg-gray-50 transition-colors">
                        Reset
                    </button>

                    <a x-bind:href="exportUrl()"
                       href="{{ route('records.export', array_filter($filters)) }}"
                       class="inline-flex shrink-0 items-center rounded-lg border border-gray-300 bg-white px-3 py-2 text-xs font-semibold text-gray-700 shadow-sm hover:bg-gray-50 transition-colors">
                        Export CSV
                    </a>
                </div>
            </form>

            <div x-ref="results" data-records-results x-bind:class="loading ? 'opacity-60 transition-opacity' : ''">
                <script type="application/json" data-workspace-records>@json($workspaceRecords)</script>

                <div class="mt-2 overflow-x-auto"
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
                            </tr>
                        </thead>
                        <tbody>
                            @forelse ($records as $record)
                                @php
                                    $master = $record->files->first();
                                    $searchable = $record->files->contains(fn ($file) => filled($file->ocr_text));
                                    $clientName = $record->client_id ? ($clientsById->get((string) $record->client_id)?->name) : null;
                                    $displayRecordId = $record->record_number ?: $record->document_reference;
                                @endphp
                                <tr class="cursor-pointer border-t border-ordo-line text-[11px] text-ordo-blue hover:bg-[#fcfdff]"
                                    tabindex="0"
                                    x-on:click="open('{{ $record->id }}')"
                                    x-on:keydown.enter="open('{{ $record->id }}')">
                                    <td class="whitespace-nowrap px-3 py-2.5">
                                        <span class="inline-flex items-center rounded-[7px] border border-ordo-blue-border bg-[#f4f7ff] px-2 py-1 font-mono text-[11px] font-bold text-[#315fce]">
                                            {{ $displayRecordId }}
                                        </span>
                                    </td>
                                    <td class="max-w-[260px] truncate px-3 py-2.5 font-medium">{{ $record->title }}</td>
                                    <td class="max-w-[180px] truncate px-3 py-2.5 text-ordo-ink">{{ $clientName ?: '—' }}</td>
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
                                    <td class="whitespace-nowrap px-3 py-2.5 text-ordo-muted">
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
                                        @php $originLabel = $record->originLabel(); @endphp
                                        <x-ordo.pill :tone="$originLabel === 'Uploaded' ? 'neutral' : 'blue'">{{ $originLabel }}</x-ordo.pill>
                                    </td>
                                    <td class="px-3 py-2.5">
                                        <x-ordo.pill :tone="$searchable ? 'blue' : 'neutral'">
                                            {{ $searchable ? 'Searchable' : 'Not OCR' }}
                                        </x-ordo.pill>
                                    </td>
                                    <td class="px-3 py-2.5">
                                        <x-ordo.pill :tone="$record->status->tone()">{{ $record->status->label() }}</x-ordo.pill>
                                    </td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="11">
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