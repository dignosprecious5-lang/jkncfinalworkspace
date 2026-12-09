@once
    @push('styles')
        <style>
            .records-document-viewer {
                display: flex; flex-direction: column; width: 100%; height: 100%;
                min-height: 0; min-width: 0; overflow: hidden; background: #eef3f8;
            }
            .records-document-viewer:fullscreen { width: 100%; height: 100%; }
            .records-native-frame {
                display: block; width: 100%; height: 100%; border: 0; background: #fff;
            }
            .records-native-image-stage {
                display: flex; align-items: center; justify-content: center;
                width: 100%; height: 100%; overflow: hidden; padding: 8px; background: #eef3f8;
            }
            .records-native-image-stage img {
                display: block; max-width: 100%; max-height: 100%; object-fit: contain;
                background: #fff; box-shadow: 0 0 0 1px #cbd5e1, 0 3px 12px rgb(15 23 42 / 8%);
            }
        </style>
    @endpush
@endonce

<div class="records-document-viewer"
     x-data="{
         activeFile: null,
         get isSupported() {
             return Boolean(this.activeFile && this.activeFile.previewUrl && (this.activeFile.renderMode === 'pdf' || this.activeFile.renderMode === 'image'));
         },
         get pdfSrc() {
             if (!this.activeFile || this.activeFile.renderMode !== 'pdf' || !this.activeFile.previewUrl) return '';
             return this.activeFile.previewUrl + '#view=Fit&navpanes=0';
         },
         get imageSrc() {
             if (!this.activeFile || this.activeFile.renderMode !== 'image' || !this.activeFile.previewUrl) return '';
             return this.activeFile.previewUrl;
         }
     }"
     x-effect="activeFile = ({{ $viewerActive }}) ? ({{ $viewerFile }}) : null"
     x-show="isSupported" x-cloak>
    <template x-if="activeFile && activeFile.renderMode === 'pdf' && pdfSrc">
        <iframe class="records-native-frame"
                x-bind:src="pdfSrc"
                x-bind:title="activeFile.name || 'Document preview'"></iframe>
    </template>
    <template x-if="activeFile && activeFile.renderMode === 'image' && imageSrc">
        <div class="records-native-image-stage">
            <img x-bind:src="imageSrc"
                 x-bind:alt="activeFile.name || 'Document preview'" />
        </div>
    </template>
</div>
