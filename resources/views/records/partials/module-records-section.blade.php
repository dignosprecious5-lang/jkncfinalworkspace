@php
    $classificationCodeMap = $moduleClassifications->pluck('code', 'id');
    $moduleIndexOptions = $moduleIndexes->map(fn ($idx) => [
        'code' => $idx->code,
        'name' => $idx->name,
        'classificationCode' => $classificationCodeMap->get($idx->record_classification_id),
    ])->values();
@endphp

<div
    x-data="{
        recordsMap: @js($moduleRecordPayloads),
        indexes: @js($moduleIndexOptions),
        selectedClassification: @js($moduleFilters['record_classification'] ?? ''),
        selectedIndex: @js($moduleFilters['record_index'] ?? ''),
        previewOpen: false,
        detailsOpen: false,
        activeRecord: null,
        activeFileIndex: 0,
        filteredIndexes() {
            if (!this.selectedClassification) return this.indexes;
            return this.indexes.filter(item => item.classificationCode === this.selectedClassification);
        },
        onClassificationChange() {
            if (this.selectedIndex && !this.filteredIndexes().some(item => item.code === this.selectedIndex)) {
                this.selectedIndex = '';
            }
            this.$nextTick(() => this.submitFilters());
        },
        submitFilters() {
            this.$refs.filterForm?.submit();
        },
        openPreview(id) {
            const rec = this.recordsMap[id];
            if (!rec) return;
            this.activeRecord = rec;
            this.activeFileIndex = 0;
            this.previewOpen = true;
            this.detailsOpen = true;
        },
        openDetails(id) {
            const rec = this.recordsMap[id];
            if (!rec) return;
            this.activeRecord = rec;
            this.activeFileIndex = 0;
            this.previewOpen = true;
            this.detailsOpen = true;
        },
        closeModals() {
            this.previewOpen = false;
            this.detailsOpen = false;
            this.activeRecord = null;
            this.activeFileIndex = 0;
        },
        currentFile() {
            if (!this.activeRecord || !Array.isArray(this.activeRecord.files) || !this.activeRecord.files.length) {
                return null;
            }
            return this.activeRecord.files[this.activeFileIndex] || this.activeRecord.files[0];
        }
    }"
    @keydown.escape.window="if (!document.fullscreenElement && (previewOpen || detailsOpen)) closeModals()"
>
    {{-- Filter Bar --}}
    <form x-ref="filterForm" method="GET" action="{{ $baseRoute }}" class="mb-4 rounded-xl border border-gray-200 bg-white p-4 shadow-sm space-y-3">
        @if (empty($lockedCompany))
            <input type="hidden" name="section" value="records">
        @endif

        <div class="relative w-full">
            <i class="fas fa-search absolute left-3.5 top-1/2 -translate-y-1/2 text-xs text-gray-400"></i>
            <input
                type="text"
                name="record_q"
                value="{{ $moduleFilters['record_q'] ?? '' }}"
                @input.debounce.350ms="submitFilters()"
                placeholder="{{ $module === 'transmittal' ? 'Search Record Ref, Transmittal Ref, document title, source...' : 'Search Record Ref, document title, external reference, source...' }}"
                class="h-10 w-full rounded-lg border border-gray-200 bg-white pl-9 pr-3 text-sm text-gray-800 outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100"
            >
        </div>

        <div class="flex flex-wrap items-center gap-3">
            @if (empty($lockedCompany))
                <select
                    name="record_company"
                    @change="submitFilters()"
                    aria-label="Filter by Company"
                    class="h-10 min-w-[200px] flex-1 rounded-lg border border-gray-200 bg-white px-3 text-sm text-gray-700 outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100"
                >
                    <option value="">All Companies</option>
                    @foreach ($moduleCompanies as $comp)
                        <option value="{{ $comp->id }}" @selected(($moduleFilters['record_company'] ?? '') === (string) $comp->id)>
                            {{ $comp->company_name ?: $comp->name }}
                        </option>
                    @endforeach
                </select>
            @endif

            <select
                name="record_classification"
                x-model="selectedClassification"
                @change="onClassificationChange()"
                aria-label="Filter by Classification"
                class="h-10 min-w-[200px] flex-1 rounded-lg border border-gray-200 bg-white px-3 text-sm text-gray-700 outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100"
            >
                <option value="">All Classifications</option>
                @foreach ($moduleClassifications as $cls)
                    <option value="{{ $cls->code }}">{{ $cls->code }} — {{ $cls->name }}</option>
                @endforeach
            </select>

            <select
                name="record_index"
                x-model="selectedIndex"
                @change="submitFilters()"
                aria-label="Filter by Index"
                class="h-10 min-w-[200px] flex-1 rounded-lg border border-gray-200 bg-white px-3 text-sm text-gray-700 outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100"
            >
                <option value="">All Indexes</option>
                <template x-for="idx in filteredIndexes()" :key="idx.code">
                    <option :value="idx.code" :selected="idx.code === selectedIndex" x-text="`${idx.code} — ${idx.name}`"></option>
                </template>
            </select>

            <a
                href="{{ empty($lockedCompany) ? $baseRoute . '?section=records' : $baseRoute }}"
                class="inline-flex h-10 items-center rounded-lg border border-gray-200 bg-white px-4 text-sm font-medium text-gray-700 hover:bg-gray-50 transition"
            >
                Reset
            </a>
        </div>
    </form>

    {{-- Approved Official Records Table --}}
    <div class="overflow-hidden rounded-xl border border-gray-200 bg-white shadow-sm">
        <div class="flex items-center justify-between border-b border-gray-100 px-4 py-3 bg-gray-50/60">
            <div class="text-xs font-medium text-gray-600">
                Showing authorized <strong>Approved Official Records</strong> from the central Records repository ({{ $moduleRecords->total() }} {{ Str::plural('record', $moduleRecords->total()) }}).
            </div>
            <span class="inline-flex items-center rounded-full border border-blue-200 bg-blue-50 px-2.5 py-0.5 text-[11px] font-medium text-blue-700">
                Single Central Repository &middot; 0 Duplicate Files
            </span>
        </div>

        <div class="overflow-x-auto">
            <table class="min-w-full text-sm">
                <thead class="bg-gray-50 text-xs uppercase tracking-wide text-gray-600 border-b border-gray-200">
                    <tr>
                        <th class="px-4 py-3 text-left whitespace-nowrap">Record ID</th>
                        @if ($module === 'transmittal')
                            <th class="px-4 py-3 text-left whitespace-nowrap">Transmittal Ref</th>
                        @endif
                        <th class="px-4 py-3 text-left">Document Title</th>
                        <th class="px-4 py-3 text-left">Company</th>
                        <th class="px-4 py-3 text-left">Classification</th>
                        <th class="px-4 py-3 text-left">Index</th>
                        <th class="px-4 py-3 text-left whitespace-nowrap">Document Date</th>
                        <th class="px-4 py-3 text-left whitespace-nowrap">Status</th>
                        <th class="px-4 py-3 text-left whitespace-nowrap">Actions</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100 bg-white text-gray-700">
                    @forelse ($moduleRecords as $record)
                        @php
                            $payload = $moduleRecordPayloads[(string) $record->id] ?? null;
                            $recordRef = $payload['recordNumber'] ?? ($record->record_number ?: $record->document_reference);
                            $trnRefs = $payload['transmittalRefs'] ?? [];
                        @endphp
                        <tr class="hover:bg-gray-50">
                            <td class="px-4 py-3 whitespace-nowrap">
                                <span class="inline-flex items-center rounded-md border border-blue-200 bg-blue-50 px-2.5 py-1 font-mono text-xs font-semibold text-blue-700">
                                    {{ $recordRef }}
                                </span>
                            </td>

                            @if ($module === 'transmittal')
                                <td class="px-4 py-3 whitespace-nowrap">
                                    @if (count($trnRefs) > 0)
                                        <div class="flex flex-wrap gap-1">
                                            @foreach ($trnRefs as $trn)
                                                <span class="inline-flex items-center rounded-md border border-indigo-200 bg-indigo-50 px-2 py-0.5 font-mono text-xs font-medium text-indigo-700" title="{{ $trn['label'] }}">
                                                    {{ $trn['ref'] }}
                                                </span>
                                            @endforeach
                                        </div>
                                    @else
                                        <span class="text-gray-400">—</span>
                                    @endif
                                </td>
                            @endif

                            <td class="px-4 py-3">
                                <button
                                    type="button"
                                    @click="openDetails('{{ $record->id }}')"
                                    class="text-left font-medium text-gray-900 hover:text-blue-700"
                                >
                                    {{ $record->title }}
                                </button>
                                @if ($record->external_reference_number)
                                    <div class="text-xs text-gray-400">Ext Ref: {{ $record->external_reference_number }}</div>
                                @endif
                            </td>

                            <td class="px-4 py-3 text-gray-800">
                                {{ $payload['companyName'] ?? '—' }}
                            </td>

                            <td class="px-4 py-3 text-gray-600">
                                {{ $payload['classificationLabel'] ?? '—' }}
                            </td>

                            <td class="px-4 py-3 text-gray-600">
                                {{ $payload['indexLabel'] ?? '—' }}
                            </td>

                            <td class="px-4 py-3 whitespace-nowrap text-gray-600">
                                {{ $payload['documentDate'] ?? '—' }}
                            </td>

                            <td class="px-4 py-3 whitespace-nowrap">
                                <span class="inline-flex rounded-full border border-green-200 bg-green-50 px-2.5 py-0.5 text-xs font-medium text-green-700">
                                    Approved
                                </span>
                            </td>

                            <td class="px-4 py-3 whitespace-nowrap">
                                <div class="flex items-center gap-1.5">
                                    @if (!empty($payload['masterPreviewUrl']))
                                        <button
                                            type="button"
                                            @click="openPreview('{{ $record->id }}')"
                                            class="inline-flex h-8 items-center rounded-full border border-gray-200 bg-white px-3 text-xs font-medium text-gray-700 hover:bg-gray-50"
                                        >
                                            Preview
                                        </button>
                                    @endif

                                    <button
                                        type="button"
                                        @click="openDetails('{{ $record->id }}')"
                                        class="inline-flex h-8 items-center rounded-full border border-gray-200 bg-white px-3 text-xs font-medium text-gray-700 hover:bg-gray-50"
                                    >
                                        Details
                                    </button>

                                    @if (!empty($payload['masterDownloadUrl']))
                                        <a
                                            href="{{ $payload['masterDownloadUrl'] }}"
                                            class="inline-flex h-8 items-center rounded-full border border-blue-200 bg-blue-50 px-3 text-xs font-medium text-blue-700 hover:bg-blue-100"
                                        >
                                            Download
                                        </a>
                                    @endif
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="{{ $module === 'transmittal' ? 9 : 8 }}" class="px-4 py-12 text-center text-sm text-gray-500">
                                No authorized Approved Official Records match the selected filters.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        @if ($moduleRecords->hasPages())
            <div class="border-t border-gray-100 px-4 py-3">
                {{ $moduleRecords->links() }}
            </div>
        @endif
    </div>

    {{-- FULL-SCREEN SPLIT DOCUMENT PREVIEW + RECORD DETAILS WORKSPACE (Stays in current module — zero redirect to /records) --}}
    <div
        x-show="(previewOpen || detailsOpen) && activeRecord"
        x-cloak
        class="fixed inset-0 z-50 bg-white"
        role="dialog"
        aria-modal="true"
        aria-label="Document Preview and Record Details"
    >
        <div class="grid h-full w-full min-h-0 grid-cols-1 overflow-hidden bg-white lg:grid-cols-[minmax(0,3fr)_minmax(0,2fr)]">

            {{-- LEFT PANE: FULL PAGE DOCUMENT PREVIEW --}}
            <section class="flex min-h-[320px] min-w-0 flex-col bg-[#eef2f6] lg:min-h-0">
                <div class="flex shrink-0 flex-wrap items-center justify-between gap-2 border-b border-gray-200 bg-white px-5 py-3.5">
                    <div class="flex min-w-0 items-center gap-3">
                        <button
                            type="button"
                            @click="closeModals()"
                            class="inline-flex h-8 shrink-0 items-center gap-1.5 rounded-lg border border-gray-200 bg-white px-3 text-xs font-medium text-gray-700 hover:bg-gray-50"
                        >
                            &larr; Back
                        </button>
                        <div class="min-w-0">
                            <h3 class="m-0 text-sm font-bold text-gray-900">Document Preview</h3>
                            <p class="mt-0.5 mb-0 truncate text-xs text-gray-500" x-text="currentFile()?.name || 'No stored document attached'"></p>
                        </div>
                    </div>
                    <div class="flex shrink-0 items-center gap-2">
                        <a
                            x-show="currentFile()?.previewUrl && currentFile()?.renderMode !== 'download'"
                            :href="currentFile()?.previewUrl"
                            target="_blank"
                            rel="noopener"
                            class="inline-flex h-8 items-center rounded-lg border border-gray-200 bg-white px-3 text-xs font-medium text-gray-700 hover:bg-gray-50"
                        >
                            Open File
                        </a>
                        <a
                            x-show="currentFile()?.downloadUrl"
                            :href="currentFile()?.downloadUrl"
                            class="inline-flex h-8 items-center rounded-lg bg-blue-600 px-3 text-xs font-medium text-white hover:bg-blue-700"
                        >
                            Download
                        </a>
                    </div>
                </div>

                <template x-if="activeRecord && activeRecord.files && activeRecord.files.length > 1">
                    <div class="flex shrink-0 flex-wrap items-center gap-1.5 border-b border-gray-200 bg-gray-50 px-5 py-2">
                        <label class="flex w-full min-w-0 items-center gap-2 text-xs font-medium text-gray-600">
                            Preview file
                            <select x-model.number="activeFileIndex" aria-label="Preview file"
                                    class="min-w-0 flex-1 rounded-md border border-gray-300 bg-white px-2 py-1 text-gray-800">
                                <template x-for="(file, index) in activeRecord.files" :key="file.id">
                                    <option :value="index" x-text="file.name"></option>
                                </template>
                            </select>
                        </label>
                    </div>
                </template>

                <div class="flex min-h-0 flex-1 flex-col overflow-hidden bg-slate-100">
                    @include('records.partials.pdf-preview', ['viewerFile' => 'currentFile()', 'viewerActive' => '(previewOpen || detailsOpen)'])

                    <template x-if="currentFile() && currentFile().renderMode === 'text'">
                        <iframe
                            :src="currentFile().previewUrl"
                            class="mx-auto h-full w-full max-w-[860px] bg-white p-4"
                            title="Text Document Preview"
                        ></iframe>
                    </template>

                    <template x-if="currentFile() && !['pdf', 'image', 'text'].includes(currentFile().renderMode)">
                        <div class="m-auto max-w-md rounded-xl border border-gray-200 bg-white p-6 text-center shadow-sm">
                            <p class="text-sm font-semibold text-gray-900" x-text="currentFile().name"></p>
                            <p class="mt-1 text-xs text-gray-500">
                                <span x-text="currentFile().extension"></span> &middot;
                                <span x-text="currentFile().sizeFormatted"></span> &middot;
                                <span x-text="currentFile().mimeType"></span>
                            </p>
                            <a
                                :href="currentFile().downloadUrl"
                                class="mt-4 inline-flex items-center rounded-lg bg-blue-600 px-4 py-2 text-xs font-medium text-white hover:bg-blue-700"
                            >
                                Open / Download Original
                            </a>
                        </div>
                    </template>

                    <template x-if="!currentFile()">
                        <div class="m-auto max-w-sm rounded-xl border border-gray-200 bg-white p-6 text-center shadow-sm">
                            <p class="text-sm font-semibold text-gray-900">No Previewable Document</p>
                            <p class="mt-1 text-xs text-gray-500">This record has no stored file available for preview.</p>
                        </div>
                    </template>
                </div>
            </section>

            {{-- RIGHT PANE: RECORD DETAILS & STORED FILES --}}
            <section class="flex min-h-0 min-w-0 flex-col border-t border-gray-200 bg-white lg:border-t-0 lg:border-l">
                <div class="flex shrink-0 items-start justify-between border-b border-gray-200 px-6 py-4">
                    <div class="min-w-0 pr-3">
                        <div class="flex flex-wrap items-center gap-2">
                            <span class="rounded border border-blue-200 bg-blue-50 px-2 py-0.5 font-mono text-xs font-semibold text-blue-700" x-text="activeRecord?.recordNumber"></span>
                            <span class="rounded-full border border-green-200 bg-green-50 px-2.5 py-0.5 text-xs font-medium text-green-700" x-text="activeRecord?.statusLabel"></span>
                        </div>
                        <h3 class="mt-2 text-base font-semibold text-gray-900" x-text="activeRecord?.title"></h3>
                    </div>
                    <button
                        type="button"
                        @click="closeModals()"
                        class="inline-flex h-8 w-8 shrink-0 items-center justify-center rounded-full text-gray-400 hover:bg-gray-100 hover:text-gray-700"
                        aria-label="Close workspace"
                    >
                        &times;
                    </button>
                </div>

                <div class="min-h-0 flex-1 overflow-y-auto px-6 py-5 space-y-5">
                    <dl class="grid grid-cols-1 sm:grid-cols-2 gap-x-4 gap-y-4 text-sm">
                        <div>
                            <dt class="text-xs font-medium uppercase tracking-wide text-gray-400">Record ID</dt>
                            <dd class="mt-1 font-mono font-semibold text-gray-900" x-text="activeRecord?.recordNumber"></dd>
                        </div>
                        <div class="sm:col-span-2">
                            <dt class="text-xs font-medium uppercase tracking-wide text-gray-400">Company</dt>
                            <dd class="mt-1 font-medium text-gray-900" x-text="activeRecord?.companyName"></dd>
                        </div>
                        <template x-if="activeRecord && activeRecord.transmittalRefs && activeRecord.transmittalRefs.length > 0">
                            <div class="sm:col-span-2">
                                <dt class="text-xs font-medium uppercase tracking-wide text-gray-400">Associated Transmittal(s)</dt>
                                <dd class="mt-1 flex flex-wrap gap-1.5">
                                    <template x-for="trn in activeRecord.transmittalRefs" :key="trn.ref">
                                        <span class="inline-flex items-center rounded-md border border-indigo-200 bg-indigo-50 px-2.5 py-0.5 font-mono text-xs font-medium text-indigo-700" x-text="trn.label"></span>
                                    </template>
                                </dd>
                            </div>
                        </template>
                        <div>
                            <dt class="text-xs font-medium uppercase tracking-wide text-gray-400">Classification</dt>
                            <dd class="mt-1 text-gray-800" x-text="activeRecord?.classificationLabel"></dd>
                        </div>
                        <div>
                            <dt class="text-xs font-medium uppercase tracking-wide text-gray-400">Index</dt>
                            <dd class="mt-1 text-gray-800" x-text="activeRecord?.indexLabel"></dd>
                        </div>
                        <div>
                            <dt class="text-xs font-medium uppercase tracking-wide text-gray-400">Document Date</dt>
                            <dd class="mt-1 text-gray-800" x-text="activeRecord?.documentDate"></dd>
                        </div>
                        <div>
                            <dt class="text-xs font-medium uppercase tracking-wide text-gray-400">Source</dt>
                            <dd class="mt-1 text-gray-800" x-text="activeRecord?.source"></dd>
                        </div>
                        <div>
                            <dt class="text-xs font-medium uppercase tracking-wide text-gray-400">External Reference</dt>
                            <dd class="mt-1 text-gray-800" x-text="activeRecord?.externalReference"></dd>
                        </div>
                        <div>
                            <dt class="text-xs font-medium uppercase tracking-wide text-gray-400">Storage Size</dt>
                            <dd class="mt-1 text-gray-800" x-text="activeRecord?.storageFormatted"></dd>
                        </div>
                        <div>
                            <dt class="text-xs font-medium uppercase tracking-wide text-gray-400">Classified By</dt>
                            <dd class="mt-1 text-gray-800" x-text="activeRecord?.filedBy"></dd>
                        </div>
                        <div>
                            <dt class="text-xs font-medium uppercase tracking-wide text-gray-400">Filed At</dt>
                            <dd class="mt-1 text-gray-800" x-text="activeRecord?.filedAt"></dd>
                        </div>
                        <div class="sm:col-span-2">
                            <dt class="text-xs font-medium uppercase tracking-wide text-gray-400">Notes</dt>
                            <dd class="mt-1 whitespace-pre-line text-gray-700" x-text="activeRecord?.notes"></dd>
                        </div>
                    </dl>

                    <div class="border-t border-gray-200 pt-4">
                        <h4 class="mb-3 text-xs font-semibold uppercase tracking-wide text-gray-500">Stored Files</h4>
                        <div class="space-y-2">
                            <template x-for="(file, fIdx) in (activeRecord?.files || [])" :key="file.id">
                                <div
                                    class="flex items-center justify-between gap-3 rounded-lg border px-3.5 py-2.5 transition-colors"
                                    :class="activeFileIndex === fIdx ? 'border-blue-300 bg-blue-50/50' : 'border-gray-200 bg-gray-50'"
                                >
                                    <div class="min-w-0">
                                        <div class="truncate text-sm font-medium text-gray-900" x-text="file.name"></div>
                                        <div class="text-xs text-gray-500">
                                            <span x-text="file.role"></span> &middot;
                                            <span x-text="file.extension"></span> &middot;
                                            <span x-text="file.sizeFormatted"></span>
                                        </div>
                                    </div>
                                    <div class="flex shrink-0 items-center gap-1.5">
                                        <button
                                            type="button"
                                            @click="activeFileIndex = fIdx;"
                                            class="rounded-full border px-3 py-1 text-xs font-medium transition-colors"
                                            :class="activeFileIndex === fIdx ? 'border-blue-200 bg-blue-100 text-blue-700' : 'border-gray-200 bg-white text-gray-700 hover:bg-gray-100'"
                                            x-text="activeFileIndex === fIdx ? 'Viewing' : 'Preview'"
                                        ></button>
                                        <a
                                            :href="file.downloadUrl"
                                            class="rounded-full bg-blue-600 px-3 py-1 text-xs font-medium text-white hover:bg-blue-700"
                                        >
                                            Download
                                        </a>
                                    </div>
                                </div>
                            </template>
                        </div>
                    </div>
                </div>

                <div class="flex shrink-0 items-center justify-end gap-2 border-t border-gray-200 bg-gray-50 px-6 py-3.5">
                    <button
                        type="button"
                        @click="closeModals()"
                        class="rounded-lg bg-slate-900 px-4 py-2 text-xs font-medium text-white hover:bg-slate-800"
                    >
                        Close
                    </button>
                </div>
            </section>
        </div>
    </div>
</div>
