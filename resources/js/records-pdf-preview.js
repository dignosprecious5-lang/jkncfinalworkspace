let libraryPromise;

function loadLibrary(scriptUrl, workerUrl) {
    libraryPromise ??= new Promise((resolve, reject) => {
        const script = document.createElement('script');
        script.src = scriptUrl;
        script.onload = () => {
            if (!window.pdfjsLib) {
                reject(new Error('PDF renderer unavailable'));
                return;
            }

            window.pdfjsLib.GlobalWorkerOptions.workerSrc = workerUrl;
            resolve(window.pdfjsLib);
        };
        script.onerror = () => {
            script.remove();
            reject(new Error('PDF renderer could not be loaded'));
        };
        document.head.appendChild(script);
    }).catch(error => {
        libraryPromise = undefined;
        throw error;
    });

    return libraryPromise;
}

const MIN_ZOOM = 0.5;
const MAX_ZOOM = 4;

export function fitPage(width, height, availableWidth, availableHeight, zoom = 1, mode = 'page') {
    const baseScale = mode === 'width'
        ? (availableWidth / width)
        : Math.min(availableWidth / width, availableHeight / height);
    const scale = baseScale * zoom;
    return { width: width * scale, height: height * scale };
}

export function recordsDocumentViewer(scriptUrl, workerUrl) {
    const pageByFile = new Map();
    let activeKey = null;
    let loadingTask;
    let paintTask;
    let pdf;
    let image;
    let resizeObserver;
    let resizeTimer = null;
    let lastStageWidth = 0;
    let lastStageHeight = 0;
    let sourceRevision = 0;
    let paintRevision = 0;

    function releaseDocument() {
        paintRevision++;
        paintTask?.cancel();
        paintTask = null;
        loadingTask?.destroy().catch(() => {});
        loadingTask = null;
        pdf = null;
        image = null;
    }

    return {
        supported: false,
        state: 'idle',
        page: 1,
        totalPages: 0,
        zoom: 1,
        fitMode: 'page',
        minZoom: MIN_ZOOM,
        maxZoom: MAX_ZOOM,
        fileUrl: '',
        fullscreen: false,
        fullscreenError: false,

        init() {
            // Warm up PDF.js in the background so opening the first preview is instant.
            if (scriptUrl && workerUrl) {
                loadLibrary(scriptUrl, workerUrl).catch(() => {});
            }
            this.$nextTick(() => {
                if (!this.$el.isConnected) return;
                resizeObserver = new ResizeObserver(() => {
                    const stage = this.$refs.viewport;
                    if (!stage) return;
                    const rect = stage.getBoundingClientRect();
                    if (
                        this.state === 'ready'
                        && Math.abs(rect.width - lastStageWidth) < 4
                        && Math.abs(rect.height - lastStageHeight) < 4
                    ) {
                        return;
                    }
                    clearTimeout(resizeTimer);
                    resizeTimer = setTimeout(() => this.renderPage(), 50);
                });
                resizeObserver.observe(this.$refs.viewport);
            });
        },

        async load(file) {
            const format = file?.renderMode;
            const source = file?.previewUrl;
            const supported = Boolean(source && (format === 'pdf' || format === 'image'));
            const key = supported ? `${file.id ?? ''}:${source}` : null;
            if (key === activeKey) return;

            activeKey = key;
            lastStageWidth = 0;
            lastStageHeight = 0;
            const revision = ++sourceRevision;
            releaseDocument();
            this.supported = supported;
            this.state = supported ? 'loading' : 'idle';
            this.page = 1;
            this.totalPages = 0;
            this.zoom = 1;
            this.fitMode = 'page';
            this.fileUrl = '';
            this.fullscreenError = false;

            await this.$nextTick();
            if (revision !== sourceRevision) return;
            this.clearPaper();
            if (!supported) return;

            try {
                const url = new URL(source, location.href);
                if (url.origin !== location.origin) throw new Error('Unexpected document origin');
                this.fileUrl = url.href;

                if (format === 'pdf') {
                    const library = await loadLibrary(scriptUrl, workerUrl);
                    if (revision !== sourceRevision) return;

                    loadingTask = library.getDocument({
                        url: url.href,
                        isEvalSupported: false,
                        disableRange: true,
                        disableStream: true,
                    });
                    const document = await loadingTask.promise;
                    if (revision !== sourceRevision) return;

                    pdf = document;
                    this.totalPages = document.numPages;
                } else {
                    const previewImage = new Image();
                    previewImage.alt = file.name || 'Document image';
                    previewImage.src = url.href;
                    await previewImage.decode();
                    if (revision !== sourceRevision) return;

                    image = previewImage;
                    this.totalPages = 1;
                }

                this.page = Math.min(pageByFile.get(key) ?? 1, this.totalPages);
                await this.$nextTick();
                if (revision === sourceRevision) await this.renderPage();
            } catch {
                if (revision === sourceRevision) this.showError();
            }
        },

        clearPaper() {
            this.$refs.paper.replaceChildren();
            this.$refs.paper.hidden = true;
            this.$refs.viewport.scrollTo(0, 0);
        },

        showError() {
            this.state = 'error';
            this.clearPaper();
        },

        async renderPage() {
            if (!pdf && !image) return;

            const stage = this.$refs.viewport;
            const style = getComputedStyle(stage);
            const { width: stageWidth, height: stageHeight } = stage.getBoundingClientRect();
            lastStageWidth = stageWidth;
            lastStageHeight = stageHeight;
            const width = stageWidth - parseFloat(style.paddingLeft) - parseFloat(style.paddingRight);
            const height = stageHeight - parseFloat(style.paddingTop) - parseFloat(style.paddingBottom);
            if (width <= 0 || height <= 0) {
                lastStageWidth = 0;
                lastStageHeight = 0;
                requestAnimationFrame(() => {
                    if (this.state === 'loading' && (pdf || image)) {
                        this.renderPage();
                    }
                });
                return;
            }

            const revision = ++paintRevision;
            paintTask?.cancel();
            paintTask = null;
            const paper = this.$refs.paper;

            try {
                let media = image;
                let size;
                if (pdf) {
                    const page = await pdf.getPage(this.page);
                    if (revision !== paintRevision) return;

                    const native = page.getViewport({ scale: 1 });
                    size = fitPage(native.width, native.height, width, height, this.zoom, this.fitMode);
                    const density = Math.min(window.devicePixelRatio || 1, 2, Math.sqrt(12_000_000 / Math.max(1, size.width * size.height)));
                    const viewport = page.getViewport({ scale: size.width / native.width * density });
                    media = document.createElement('canvas');
                    media.width = Math.ceil(viewport.width);
                    media.height = Math.ceil(viewport.height);
                    media.setAttribute('role', 'img');
                    media.setAttribute('aria-label', `PDF page ${this.page}`);
                    paintTask = page.render({ canvasContext: media.getContext('2d'), viewport, background: '#fff' });
                    await paintTask.promise;
                } else {
                    size = fitPage(image.naturalWidth, image.naturalHeight, width, height, this.zoom, this.fitMode);
                }

                if (revision !== paintRevision) return;
                paintTask = null;
                paper.style.width = `${size.width}px`;
                paper.style.height = `${size.height}px`;
                if (paper.firstChild !== media) paper.replaceChildren(media);
                paper.hidden = false;
                this.state = 'ready';
            } catch (error) {
                if (revision === paintRevision && error?.name !== 'RenderingCancelledException') this.showError();
            }
        },

        goTo(page) {
            const target = Math.trunc(Number(page));
            if (!Number.isFinite(target) || this.totalPages === 0) return;

            const next = Math.min(Math.max(target, 1), this.totalPages);
            if (next === this.page) return;

            this.page = next;
            pageByFile.set(activeKey, next);
            this.$refs.viewport.scrollTo(0, 0);
            this.renderPage();
        },

        goToInput(input) {
            if (input.value !== '') this.goTo(input.value);
            input.value = String(this.page);
        },

        changeZoom(direction) {
            this.zoom = Math.min(MAX_ZOOM, Math.max(MIN_ZOOM, this.zoom * (direction > 0 ? 1.25 : 0.8)));
            this.renderPage();
        },

        fit() {
            this.zoom = 1;
            this.fitMode = 'page';
            this.$refs.viewport.scrollTo(0, 0);
            this.renderPage();
        },

        async toggleFullscreen() {
            this.fullscreenError = false;

            try {
                if (document.fullscreenElement === this.$el) {
                    await document.exitFullscreen();
                } else {
                    await this.$el.requestFullscreen();
                }
            } catch {
                this.fullscreenError = true;
            }
        },

        updateFullscreen() {
            this.fullscreen = document.fullscreenElement === this.$el;
        },

        destroy() {
            sourceRevision++;
            clearTimeout(resizeTimer);
            resizeObserver?.disconnect();
            releaseDocument();
        },
    };
}
