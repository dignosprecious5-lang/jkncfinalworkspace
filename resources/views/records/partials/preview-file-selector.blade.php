<template x-if="pane === 'preview' && previewFiles().length > 1">
    <label class="mb-2 flex shrink-0 min-w-0 items-center gap-2 rounded-lg border border-ordo-line bg-white px-2.5 py-1 text-xs text-ordo-muted">
        <span>File</span>
        <select aria-label="Preview file" x-model="previewFileId"
                class="min-w-0 flex-1 rounded border border-gray-200 bg-white px-2 py-1 text-gray-800">
            <template x-for="file in previewFiles()" x-bind:key="file.id">
                <option x-bind:value="String(file.id)" x-text="file.name"></option>
            </template>
        </select>
    </label>
</template>
