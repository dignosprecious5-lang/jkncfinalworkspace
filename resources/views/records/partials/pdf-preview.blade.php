@once
    @push('styles')
        <style>
            .records-document-viewer {
                display: flex; flex-direction: column; width: 100%; height: 100%;
                min-height: 0; min-width: 0; overflow: hidden; background: #eef3f8;
            }
            .records-document-viewer:fullscreen { width: 100%; height: 100%; }
            .records-viewer-toolbar {
                display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between;
                gap: 4px 10px; flex: 0 0 auto; padding: 5px 8px;
                border-bottom: 1px solid #dbe3ed; background: #fff; color: #475569;
                font-size: .8125rem;
            }
            .records-viewer-controls { display: flex; flex-wrap: wrap; align-items: center; gap: 5px; }
            .records-viewer-toolbar button, .records-viewer-toolbar input {
                min-height: 27px; padding: 2px 7px; border: 1px solid #dbe3ed;
                border-radius: 5px; background: #fff; color: #374151;
            }
            .records-viewer-toolbar button:hover:not(:disabled) { background: #f0f6ff; color: #1d4ed8; }
            .records-viewer-toolbar button:disabled { opacity: .5; }
            .records-viewer-toolbar input { width: 48px; text-align: center; }
            .records-viewer-toolbar :focus-visible { outline: 2px solid #2563eb; outline-offset: 2px; }
            .records-viewer-viewport {
                position: relative; display: flex; flex: 1 1 0; min-height: 0; min-width: 0;
                overflow: hidden; padding: 8px; align-items: center; justify-content: center;
            }
            .records-viewer-viewport.is-zoomed { overflow: auto; align-items: flex-start; }
            .records-viewer-paper {
                flex: none; margin: auto; background: #fff;
                box-shadow: 0 0 0 1px #cbd5e1, 0 3px 12px rgb(15 23 42 / 8%);
            }
            .records-viewer-paper canvas, .records-viewer-paper img { display: block; width: 100%; height: 100%; object-fit: contain; }
            .records-viewer-message { margin: auto; padding: 8px; text-align: center; color: #475569; }
        </style>
    @endpush
@endonce

<div class="records-document-viewer" x-show="supported" x-cloak
     x-data="recordsDocumentViewer(@js(asset('vendor/pdfjs/3.11.174/pdf.min.js')), @js(asset('vendor/pdfjs/3.11.174/pdf.worker.min.js')))"
     x-effect="load(({{ $viewerActive }}) ? ({{ $viewerFile }}) : null)"
     x-on:fullscreenchange.document="updateFullscreen()">
    <div class="records-viewer-toolbar" aria-label="Document viewer controls">
        <div class="records-viewer-controls">
            <button type="button" aria-label="Previous Page" x-bind:disabled="page <= 1" x-on:click="goTo(page - 1)">&lsaquo;</button>
            <label>Page
                <input type="number" aria-label="Page number" min="1" step="1" inputmode="numeric"
                       x-bind:max="totalPages || 1" x-bind:value="page" x-bind:disabled="totalPages < 2"
                       x-on:change="goToInput($event.target)" x-on:keydown.enter.prevent="goToInput($event.target)" />
            </label>
            <span x-text="'of ' + (totalPages || '—')" aria-live="polite"></span>
            <button type="button" aria-label="Next Page" x-bind:disabled="page >= totalPages" x-on:click="goTo(page + 1)">&rsaquo;</button>
        </div>
        <div class="records-viewer-controls">
            <button type="button" aria-label="Zoom Out" x-bind:disabled="!totalPages || zoom <= minZoom" x-on:click="changeZoom(-1)">−</button>
            <button type="button" aria-label="Zoom In" x-bind:disabled="!totalPages || zoom >= maxZoom" x-on:click="changeZoom(1)">+</button>
            <button type="button" x-bind:disabled="!totalPages" x-on:click="fit()">Fit to Page</button>
            <button type="button" x-bind:aria-pressed="fullscreen" x-on:click="toggleFullscreen()"
                    x-text="fullscreen ? 'Exit Fullscreen' : 'Fullscreen Preview'"></button>
        </div>
    </div>
    <p class="records-viewer-message" x-show="fullscreenError" role="status">Fullscreen is unavailable in this browser.</p>
    <div class="records-viewer-viewport" x-ref="viewport" x-bind:class="{ 'is-zoomed': zoom > 1 }" x-bind:aria-busy="state === 'loading'">
        <p class="records-viewer-message" x-show="state === 'loading'" role="status">Loading document page…</p>
        <p class="records-viewer-message" x-show="state === 'error'" x-cloak role="status">
            Preview is unavailable. <a x-show="fileUrl" class="text-ordo-blue underline" x-bind:href="fileUrl" target="_blank" rel="noopener">Open original file</a>
        </p>
        <div class="records-viewer-paper" x-ref="paper" hidden></div>
    </div>
</div>
