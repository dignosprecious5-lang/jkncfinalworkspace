const tabs = document.querySelectorAll('[data-tab]');
const actionPanel = document.querySelector('[data-action-panel]');
const reopenActionPanel = document.querySelector('[data-reopen-action-panel]');

document.querySelectorAll('[data-close-action-panel]').forEach((button) => button.addEventListener('click', () => {
    if (!actionPanel) return;
    actionPanel.dataset.dismissed = 'true';
    actionPanel.hidden = true;
    if (reopenActionPanel) reopenActionPanel.hidden = false;
    actionPanel.closest('.workspace-tab-layout')?.classList.remove('has-action-center');
}));

reopenActionPanel?.addEventListener('click', () => {
    if (!actionPanel) return;
    actionPanel.dataset.dismissed = 'false';
    actionPanel.hidden = false;
    reopenActionPanel.hidden = true;
    actionPanel.closest('.workspace-tab-layout')?.classList.add('has-action-center');
});

const updateActionPanelOptions = (activeTab) => {
    if (!actionPanel) return;
    const actionElements = actionPanel.querySelectorAll('[data-action-tab]');
    actionElements.forEach((el) => {
        const allowedTabs = (el.dataset.actionTab || '').split(',').map((t) => t.trim());
        const isMatch = allowedTabs.includes(activeTab);
        el.hidden = !isMatch;
    });
};

tabs.forEach((tab) => {
    tab.addEventListener('click', () => {
        tabs.forEach((item) => item.classList.toggle('active', item === tab));
        document.querySelectorAll('.tab-content').forEach((panel) => {
            panel.classList.toggle('active', panel.id === `tab-${tab.dataset.tab}`);
        });
        const currentTab = tab.dataset.tab;
        const actionCenterVisible = ['transmittal', 'receipt', 'proof'].includes(currentTab);
        const dismissed = actionPanel?.dataset.dismissed === 'true';
        if (actionPanel) actionPanel.hidden = !actionCenterVisible || dismissed;
        if (reopenActionPanel) reopenActionPanel.hidden = !actionCenterVisible || !dismissed;
        document.querySelectorAll('.workspace-tab-layout').forEach((layout) => {
            layout.classList.toggle('has-action-center', actionCenterVisible && !dismissed);
        });
        if (actionCenterVisible) {
            updateActionPanelOptions(currentTab);
        }
    });
});

// Initialize on load with the currently active tab
const initialActiveTab = document.querySelector('[data-tab].active')?.dataset.tab || 'draft';
if (['transmittal', 'receipt', 'proof'].includes(initialActiveTab)) {
    const dismissed = actionPanel?.dataset.dismissed === 'true';
    if (actionPanel) actionPanel.hidden = dismissed;
    if (reopenActionPanel) reopenActionPanel.hidden = !dismissed;
    document.querySelectorAll('.workspace-tab-layout').forEach((layout) => {
        layout.classList.toggle('has-action-center', !dismissed);
    });
    updateActionPanelOptions(initialActiveTab);
}

// "Open receipt view" action button switches to receipt tab
document.querySelectorAll('[data-open-receipt-tab]').forEach((btn) => {
    btn.addEventListener('click', () => {
        document.querySelector('[data-tab="receipt"]')?.click();
    });
});

// Attachment browser item selection
document.querySelectorAll('[data-attachment-browser]').forEach((browser) => {
    const stage = browser.querySelector('[data-attachment-stage]');
    const canvasWrapper = browser.querySelector('[data-attachment-canvas-wrapper]');
    const imagePreview = browser.querySelector('[data-attachment-img]');
    const frame = browser.querySelector('[data-attachment-frame]');
    const title = browser.querySelector('[data-attachment-preview-title]');
    const category = browser.querySelector('[data-attachment-preview-category]');
    const unavailable = browser.querySelector('[data-attachment-unavailable]');
    const downloadLink = browser.querySelector('.attachment-preview-actions a');

    function renderDocumentPreview(url, name, previewable) {
        const ext = (name.split('.').pop() || '').toLowerCase();
        const isPdf = ext === 'pdf';
        const isImage = ['png', 'jpg', 'jpeg', 'gif', 'webp'].includes(ext);

        if (canvasWrapper) canvasWrapper.style.display = 'none';
        if (imagePreview) imagePreview.style.display = 'none';
        if (frame) frame.style.display = 'none';
        if (unavailable) unavailable.hidden = previewable;

        if (!previewable) {
            return;
        }

        if (isPdf && window.pdfjsLib && canvasWrapper) {
            canvasWrapper.style.display = 'flex';
            canvasWrapper.innerHTML = '';
            pdfjsLib.GlobalWorkerOptions.workerSrc = 'https://cdnjs.cloudflare.com/ajax/libs/pdf.js/3.11.174/pdf.worker.min.js';

            pdfjsLib.getDocument(url).promise.then((pdf) => {
                for (let pageNum = 1; pageNum <= pdf.numPages; pageNum++) {
                    const pageCanvas = document.createElement('canvas');
                    pageCanvas.className = 'attachment-paper-sheet';
                    canvasWrapper.appendChild(pageCanvas);

                    pdf.getPage(pageNum).then((page) => {
                        const containerWidth = Math.min((stage?.clientWidth || 800) - 48, 800);
                        const targetWidth = containerWidth > 320 ? containerWidth : 800;
                        const unscaledViewport = page.getViewport({ scale: 1 });
                        const scale = targetWidth / unscaledViewport.width;
                        const dpr = window.devicePixelRatio || 1;
                        const viewport = page.getViewport({ scale: scale * dpr });

                        pageCanvas.width = viewport.width;
                        pageCanvas.height = viewport.height;
                        pageCanvas.style.width = `${viewport.width / dpr}px`;
                        pageCanvas.style.height = `${viewport.height / dpr}px`;

                        const ctx = pageCanvas.getContext('2d');
                        page.render({ canvasContext: ctx, viewport: viewport });
                    });
                }
            }).catch((err) => {
                console.warn('PDF.js render failed, falling back to iframe', err);
                if (canvasWrapper) canvasWrapper.style.display = 'none';
                if (frame) {
                    frame.style.display = 'block';
                    frame.hidden = false;
                    frame.src = url;
                }
            });
        } else if (isImage && imagePreview) {
            imagePreview.style.display = 'block';
            imagePreview.src = url;
        } else if (frame) {
            frame.style.display = 'block';
            frame.hidden = false;
            frame.src = url;
        }
    }

    // Auto-render initial attachment if available
    const activeItem = browser.querySelector('[data-attachment-select][aria-pressed="true"]') || browser.querySelector('[data-attachment-select]');
    if (activeItem) {
        const initialUrl = activeItem.dataset.attachmentUrl || '';
        const initialName = activeItem.dataset.attachmentName || '';
        const initialPreviewable = activeItem.dataset.attachmentPreviewable === 'true';
        if (initialUrl && initialPreviewable) {
            renderDocumentPreview(initialUrl, initialName, initialPreviewable);
        }
    }

    browser.querySelectorAll('[data-attachment-select]').forEach((button) => {
        button.addEventListener('click', () => {
            const name = button.dataset.attachmentName || 'Attachment';
            const previewable = button.dataset.attachmentPreviewable === 'true';
            const url = button.dataset.attachmentUrl || '';

            browser.querySelectorAll('[data-attachment-select]').forEach((item) => {
                item.setAttribute('aria-pressed', item === button ? 'true' : 'false');
            });
            if (title) title.textContent = name;
            if (category) category.textContent = button.dataset.attachmentCategory || '';
            if (downloadLink) downloadLink.href = url || '#';
            if (frame) frame.title = name;

            renderDocumentPreview(url, name, previewable);
        });
    });
});

const proofUploadModal = document.querySelector('[data-proof-modal]');

document.querySelectorAll('[data-open-proof-action]').forEach((button) => {
    button.addEventListener('click', () => {
        const proofTab = document.querySelector('[data-tab="proof"]');

        if (proofTab && !proofTab.classList.contains('active')) {
            proofTab.click();
        }

        if (actionPanel) {
            actionPanel.dataset.dismissed = 'false';
            actionPanel.hidden = false;
            if (reopenActionPanel) reopenActionPanel.hidden = true;
            actionPanel.closest('.workspace-tab-layout')?.classList.add('has-action-center');
        }

        const modal = proofUploadModal || document.querySelector('[data-proof-modal]');
        if (modal) {
            resetProofForm();
            modal.hidden = false;
            document.body.classList.add('proof-modal-open');
            modal.querySelector('input:not([type="hidden"]), select')?.focus({ preventScroll: true });
            return;
        }

        const uploadButton = actionPanel?.querySelector('[data-toggle-proof-form]');
        const feedback = actionPanel?.querySelector('[data-action-feedback-message]');
        if (feedback) {
            feedback.textContent = uploadButton?.dataset.actionFeedback
                || 'Proof upload is unavailable for your account or this transmittal status.';
            feedback.hidden = false;
            feedback.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
        }
    });
});

document.querySelectorAll('[data-toggle-proof-form]').forEach((button) => {
    button.addEventListener('click', () => {
        const modal = proofUploadModal || document.querySelector('[data-proof-modal]');
        if (modal) {
            resetProofForm();
            modal.hidden = false;
            document.body.classList.add('proof-modal-open');
            modal.querySelector('input:not([type="hidden"]), select')?.focus({ preventScroll: true });
        } else if (button.dataset.actionFeedback) {
            const feedback = actionPanel?.querySelector('[data-action-feedback-message]');
            if (feedback) {
                feedback.textContent = button.dataset.actionFeedback;
                feedback.hidden = false;
            }
        }
    });
});

document.querySelectorAll('[data-close-proof-modal]').forEach((button) => {
    button.addEventListener('click', () => {
        const modal = button.closest('[data-proof-modal]') || proofUploadModal || document.querySelector('[data-proof-modal]');
        if (modal) modal.hidden = true;
        resetProofForm();
        document.body.classList.remove('proof-modal-open');
    });
});
document.querySelector('#proof-recipient')?.addEventListener('change', (event) => {
    const selected = event.currentTarget.selectedOptions[0];
    const receiver = document.querySelector('#proof-receiver-name');
    if (receiver && selected?.dataset.recipientName) receiver.value = selected.dataset.recipientName;
});
document.addEventListener('keydown', (event) => {
    if (event.key === 'Escape') {
        if (cameraModal && !cameraModal.hidden) stopCamera();
        document.querySelectorAll('[data-proof-modal]:not([hidden])').forEach((modal) => { modal.hidden = true; });
        document.body.classList.remove('proof-modal-open');
    }
});
const cameraModal = document.querySelector('[data-camera-modal]');
const cameraPreview = document.querySelector('#proof-camera-preview');
const cameraCanvas = document.querySelector('#proof-camera-canvas');
const cameraMessage = document.querySelector('#proof-camera-message');
const cameraPhotoButton = document.querySelector('[data-camera-photo]');
const cameraRecordButton = document.querySelector('[data-camera-record]');
const cameraStopButton = document.querySelector('[data-camera-stop]');
const cameraUseButton = document.querySelector('[data-camera-use]');
let cameraStream = null;
let cameraRecorder = null;
let cameraChunks = [];
let cameraFile = null;

const stopCamera = () => {
    cameraStream?.getTracks().forEach((track) => track.stop());
    cameraStream = null;
    if (cameraPreview) cameraPreview.srcObject = null;
    cameraRecorder = null;
    cameraChunks = [];
    if (cameraModal) cameraModal.hidden = true;
    document.body.classList.remove('proof-modal-open');
};

let cameraFacingMode = 'environment';

const startCameraStream = async () => {
    if (cameraStream) {
        cameraStream.getTracks().forEach((track) => track.stop());
        cameraStream = null;
    }
    if (!navigator.mediaDevices?.getUserMedia) {
        if (cameraMessage) {
            cameraMessage.textContent = 'Live camera stream is not supported by your browser or connection. Choose a photo/video file instead.';
        }
        return false;
    }

    try {
        try {
            cameraStream = await navigator.mediaDevices.getUserMedia({
                video: { facingMode: { ideal: cameraFacingMode } },
                audio: true
            });
        } catch {
            cameraStream = await navigator.mediaDevices.getUserMedia({
                video: { facingMode: { ideal: cameraFacingMode } },
                audio: false
            });
        }
        if (cameraPreview) {
            cameraPreview.srcObject = cameraStream;
            await cameraPreview.play();
        }
        if (cameraPhotoButton) cameraPhotoButton.disabled = false;
        if (cameraRecordButton) cameraRecordButton.disabled = !window.MediaRecorder;
        if (cameraMessage) cameraMessage.textContent = 'Capture a photo or record a video, then use it as the proof file.';
        return true;
    } catch (error) {
        console.warn('getUserMedia error:', error);
        if (cameraMessage) {
            cameraMessage.textContent = error.name === 'NotAllowedError'
                ? 'Camera permission was denied. Allow camera access in your browser or choose a file instead.'
                : 'Could not access the camera. Tap "Choose file instead" to capture using your device camera or gallery.';
        }
        return false;
    }
};

document.querySelectorAll('[data-open-proof-file]').forEach((button) => {
    button.addEventListener('click', async () => {
        const panel = button.closest('[data-action-panel]') || document.querySelector('[data-action-panel]');
        const form = panel?.querySelector('#proof-upload-form') || document.querySelector('#proof-upload-form');
        
        if (!cameraModal || !cameraPreview) {
            const feedback = panel?.querySelector('[data-action-feedback-message]');
            if (feedback && button.dataset.actionFeedback) {
                feedback.textContent = button.dataset.actionFeedback;
                feedback.hidden = false;
            }
            return;
        }

        cameraModal.hidden = false;
        document.body.classList.add('proof-modal-open');
        cameraFile = null;
        if (cameraUseButton) cameraUseButton.disabled = true;
        if (cameraPhotoButton) cameraPhotoButton.disabled = true;
        if (cameraRecordButton) cameraRecordButton.disabled = true;
        if (cameraMessage) cameraMessage.textContent = 'Requesting camera access…';

        await startCameraStream();
    });
});

document.querySelector('[data-camera-switch]')?.addEventListener('click', async () => {
    cameraFacingMode = cameraFacingMode === 'environment' ? 'user' : 'environment';
    if (cameraMessage) cameraMessage.textContent = 'Switching camera…';
    await startCameraStream();
});

cameraPhotoButton?.addEventListener('click', () => {
    if (!cameraPreview?.videoWidth || !cameraCanvas) return;
    cameraCanvas.width = cameraPreview.videoWidth;
    cameraCanvas.height = cameraPreview.videoHeight;
    cameraCanvas.getContext('2d')?.drawImage(cameraPreview, 0, 0);
    cameraCanvas.toBlob((blob) => {
        if (!blob) {
            if (cameraMessage) cameraMessage.textContent = 'Could not capture the photo. Please try again.';
            return;
        }
        cameraFile = new File([blob], `transmission-proof-${Date.now()}.jpg`, { type: 'image/jpeg' });
        if (cameraUseButton) cameraUseButton.disabled = false;
        if (cameraMessage) cameraMessage.textContent = 'Photo captured! Select "Use captured file" to attach it to the proof record.';
    }, 'image/jpeg', 0.92);
});

cameraRecordButton?.addEventListener('click', () => {
    if (!cameraStream || !window.MediaRecorder) return;
    try {
        cameraChunks = [];
        cameraRecorder = new MediaRecorder(cameraStream);
        cameraRecorder.addEventListener('dataavailable', (event) => { if (event.data.size) cameraChunks.push(event.data); });
        cameraRecorder.addEventListener('stop', () => {
            const type = cameraRecorder?.mimeType || 'video/webm';
            const extension = type.includes('mp4') ? 'mp4' : 'webm';
            cameraFile = new File([new Blob(cameraChunks, { type })], `transmission-proof-${Date.now()}.${extension}`, { type });
            if (cameraUseButton) cameraUseButton.disabled = false;
            if (cameraRecordButton) cameraRecordButton.hidden = false;
            if (cameraStopButton) cameraStopButton.hidden = true;
            if (cameraMessage) cameraMessage.textContent = 'Video recorded! Select "Use captured file" to attach it to the proof record.';
        });
        cameraRecorder.start();
        cameraRecordButton.hidden = true;
        if (cameraStopButton) cameraStopButton.hidden = false;
        if (cameraUseButton) cameraUseButton.disabled = true;
        if (cameraMessage) cameraMessage.textContent = 'Recording video… select Stop recording when finished.';
    } catch {
        if (cameraMessage) cameraMessage.textContent = 'Video recording is not supported by this camera/browser. You can still capture a photo or choose a video file.';
    }
});

cameraStopButton?.addEventListener('click', () => {
    if (cameraRecorder?.state === 'recording') cameraRecorder.stop();
});

document.querySelectorAll('[data-close-camera]').forEach((button) => button.addEventListener('click', stopCamera));

document.querySelector('[data-camera-browse]')?.addEventListener('click', () => {
    const nativeFallback = document.querySelector('#camera-native-fallback');
    if (nativeFallback) {
        nativeFallback.click();
    } else {
        const fileInput = document.querySelector('#proof-file');
        stopCamera();
        fileInput?.click();
    }
});

document.querySelector('#camera-native-fallback')?.addEventListener('change', (e) => {
    const file = e.target?.files?.[0];
    if (file) {
        cameraFile = file;
        attachCameraFileToProofForm();
    }
});

const attachCameraFileToProofForm = () => {
    const fileInput = document.querySelector('#proof-file');
    if (!cameraFile || !fileInput) return;
    const transfer = new DataTransfer();
    transfer.items.add(cameraFile);
    fileInput.files = transfer.files;
    fileInput.dispatchEvent(new Event('change', { bubbles: true }));
    const form = fileInput.closest('#proof-upload-form');
    const proofModal = form?.closest('[data-proof-modal]');
    stopCamera();
    if (proofModal) {
        proofModal.hidden = false;
        document.body.classList.add('proof-modal-open');
        proofModal.querySelector('[data-proof-mode="manual"]')?.click();
        const feedback = proofModal.querySelector('[data-proof-file-hint]');
        if (feedback) feedback.textContent = `${cameraFile.name} is attached. Complete the fields and select Save proof record to add it to the table.`;
    }
};

cameraUseButton?.addEventListener('click', () => {
    attachCameraFileToProofForm();
});
document.querySelectorAll('[data-open-recipient-fields]').forEach((button) => {
    button.addEventListener('click', () => {
        document.querySelector('[data-tab="draft"]')?.click();
        window.setTimeout(() => {
            const recipientField = document.querySelector('[name="recipients[0][name]"]');
            recipientField?.scrollIntoView({ behavior: 'smooth', block: 'center' });
            recipientField?.focus({ preventScroll: true });
        }, 0);
    });
});

document.querySelectorAll('[data-open-recipient-view]').forEach((button) => {
    button.addEventListener('click', () => {
        document.querySelector('[data-tab="receipt"]')?.click();
    });
});

document.querySelectorAll('[data-cancel-confirm]').forEach((form) => {
    form.addEventListener('submit', (event) => {
        const reason = window.prompt('Enter the reason for cancelling this transmittal:')?.trim();
        if (!reason) {
            event.preventDefault();
            return;
        }
        form.querySelector('[name="reason"]').value = reason;
    });
});

const drawer = document.querySelector('[data-transmittal-drawer]');
const drawerBackdrop = document.querySelector('.drawer-backdrop');
const openDrawerButtons = document.querySelectorAll('[data-open-drawer]');
const closeDrawerButtons = document.querySelectorAll('[data-close-drawer]');
const mobilePreviewButton = document.querySelector('[data-show-document-preview]');
const closeDocumentPreviewButton = document.querySelector('[data-close-document-preview]');
let lastDrawerTrigger = null;

const closeDrawer = () => {
    if (!drawer) return;
    drawer.classList.remove('is-open');
    drawerBackdrop?.classList.remove('is-open');
    drawer.setAttribute('aria-hidden', 'true');
    document.body.classList.remove('drawer-visible');
    document.body.classList.remove('document-preview-open');
    lastDrawerTrigger?.focus();
};

openDrawerButtons.forEach((button) => {
    button.addEventListener('click', () => {
        if (!drawer) return;
        lastDrawerTrigger = button;
        drawer.classList.add('is-open');
        drawerBackdrop?.classList.add('is-open');
        drawer.setAttribute('aria-hidden', 'false');
        document.body.classList.add('drawer-visible');
        try { syncWorkspacePreview(); } catch (e) {}
        if (button.hasAttribute('data-focus-upload')) {
            drawer.querySelector('#drop-zone')?.scrollIntoView({ behavior: 'smooth', block: 'center' });
        } else {
            drawer.querySelector('.drawer-close')?.focus();
        }
    });
});

closeDrawerButtons.forEach((button) => button.addEventListener('click', closeDrawer));
mobilePreviewButton?.addEventListener('click', () => document.body.classList.add('document-preview-open'));
closeDocumentPreviewButton?.addEventListener('click', () => document.body.classList.remove('document-preview-open'));
document.addEventListener('keydown', (event) => {
    if (event.key !== 'Escape' || !drawer?.classList.contains('is-open')) return;
    if (document.body.classList.contains('document-preview-open')) {
        document.body.classList.remove('document-preview-open');
        mobilePreviewButton?.focus();
        return;
    }
    closeDrawer();
});

const directionInput = document.querySelector('select[name="direction"]');
if (directionInput) {
    const counterpartyLabel = document.querySelector('[data-counterparty-label]');
    const officeLabel = document.querySelector('[data-office-label]');
    const modeDesc = document.querySelector('[data-mode-description]');
    const recipientInput = document.querySelector('input[name="recipients[0][name]"]');
    const officeInput = document.querySelector('input[name="origin_office"]');
    const syncDirectionLabels = () => {
        const receiving = directionInput.value === 'receive';
        if (counterpartyLabel) counterpartyLabel.textContent = receiving ? 'From' : 'To';
        if (officeLabel) officeLabel.textContent = receiving ? 'To (Office)' : 'From (Office)';
        if (modeDesc) modeDesc.textContent = receiving ? 'Incoming transmittal' : 'Outgoing transmittal';
        if (recipientInput) recipientInput.placeholder = receiving ? 'Enter external sender / source' : 'Enter external receiver / destination';
        if (officeInput) officeInput.placeholder = receiving ? 'Enter office receiving the transmittal' : 'Enter office sending the transmittal';
    };
    directionInput.addEventListener('change', syncDirectionLabels);
    syncDirectionLabels();
}

const drawerDeliveryTypeSelect = document.querySelector('#drawer-delivery-type');
if (drawerDeliveryTypeSelect) {
    const byPersonBlock = document.querySelector('#drawer-by-person-block');
    const registeredMailBlock = document.querySelector('#drawer-registered-mail-block');
    const electronicBlock = document.querySelector('#drawer-electronic-block');
    const recipientEmailBlock = document.querySelector('#drawer-recipient-email-block');

    const syncDrawerDeliveryFields = () => {
        const val = drawerDeliveryTypeSelect.value;
        if (byPersonBlock) byPersonBlock.style.display = val === 'by_person' ? '' : 'none';
        if (registeredMailBlock) registeredMailBlock.style.display = val === 'registered_mail' ? '' : 'none';
        if (electronicBlock) electronicBlock.style.display = val === 'electronic' ? '' : 'none';
        if (recipientEmailBlock) recipientEmailBlock.style.display = val === 'electronic' ? '' : 'none';
    };

    drawerDeliveryTypeSelect.addEventListener('change', syncDrawerDeliveryFields);
    syncDrawerDeliveryFields();
}

const recipientList = document.querySelector('#recipient-list');
const addRecipient = document.querySelector('#add-recipient');
if (recipientList && addRecipient) {
    const syncRecipients = () => {
        [...recipientList.children].forEach((row, index) => {
            row.querySelector('.recipient-number').textContent = String(index + 2).padStart(2, '0');
            row.querySelectorAll('input').forEach((input) => {
                input.name = input.name.replace(/recipients\[\d+]/, `recipients[${index + 1}]`);
            });
        });
    };

    addRecipient.addEventListener('click', () => {
        if (recipientList.children.length >= 19) return;
        const template = document.querySelector('#recipient-row-template');
        if (!template) return;
        const row = template.content.firstElementChild.cloneNode(true);
        recipientList.append(row);
        syncRecipients();
    });

    recipientList.addEventListener('click', (event) => {
        const remove = event.target.closest('.remove-recipient');
        if (!remove) return;
        remove.closest('.recipient-row').remove();
        syncRecipients();
    });
}

const itemList = document.querySelector('#item-list');
const addItem = document.querySelector('#add-item');
if (itemList && addItem) {
    const syncItems = () => {
        [...itemList.querySelectorAll('.item-editor-row')].forEach((row, index) => {
            row.querySelector('legend').firstChild.textContent = `Item ${index + 1}`;
            row.querySelectorAll('[name^="items["]').forEach((input) => {
                input.name = input.name.replace(/items\[\d+]/, `items[${index}]`);
            });
        });
    };

    addItem.addEventListener('click', () => {
        if (itemList.children.length >= 50) return;
        const template = document.querySelector('#item-row-template');
        if (!template) return;
        itemList.append(template.content.firstElementChild.cloneNode(true));
        syncItems();
        syncWorkspacePreview();
    });

    itemList.addEventListener('click', (event) => {
        if (!event.target.closest('.remove-item')) return;
        event.target.closest('.item-editor-row').remove();
        syncItems();
        syncWorkspacePreview();
    });

    itemList.addEventListener('change', (event) => {
        const input = event.target.closest('[data-file-name-target]');
        if (!input) return;
        const output = input.parentElement.querySelector('.file-selection-name');
        if (output) output.textContent = input.files?.[0]?.name || 'No file selected';
    });
}

document.querySelector('[data-supporting-attachments]')?.addEventListener('change', (event) => {
    const output = document.querySelector('[data-supporting-file-names]');
    if (!output) return;
    const files = [...(event.currentTarget.files || [])].map((file) => file.name);
    output.textContent = files.length ? files.join(', ') : 'No file selected';
});

function syncWorkspacePreview() {
    document.querySelectorAll('[data-preview]').forEach((input) => {
        const key = input.dataset.preview;
        let value = input.value.trim();
        if (key === 'direction') value = value.toUpperCase();
        if (key === 'confidentiality') value = value.toUpperCase();
        if (key === 'delivery-type') {
            value = value.replaceAll('_', ' ').replace(/\b\w/g, (letter) => letter.toUpperCase());
        }
        if (key === 'delivery-method') value = input.selectedOptions[0]?.textContent.trim() || value;
        if (key === 'date' && value) {
            const [year, month, day] = value.split('-').map(Number);
            value = `${year}-${month}-${day}`;
        }
        if (key === 'prepared-at' && value) value = new Date(value).toLocaleString();
        document.querySelectorAll(`[data-preview-output="${key}"]`).forEach((output) => {
            output.textContent = value || (key === 'subject' ? '' : '');
        });
        if (key === 'direction') {
            document.querySelectorAll('[data-preview-party="counterparty"]').forEach((output) => {
                output.textContent = value === 'RECEIVE' ? 'FROM' : 'TO';
            });
            document.querySelectorAll('[data-preview-party="office"]').forEach((output) => {
                output.textContent = value === 'RECEIVE' ? 'To (Office)' : 'From (Office)';
            });
        }
    });

    const direction = document.querySelector('select[name="direction"]')?.value || 'send';
    const office = document.querySelector('input[name="origin_office"]')?.value.trim() || '';
    const recipient = document.querySelector('input[name="recipients[0][name]"]')?.value.trim()
        || document.querySelector('input[name="related_company"]')?.value.trim()
        || '';
    document.querySelectorAll('[data-preview-output="from"]').forEach((output) => {
        output.textContent = direction === 'receive' ? recipient : office;
    });
    document.querySelectorAll('[data-preview-output="to"]').forEach((output) => {
        output.textContent = direction === 'receive' ? office : recipient;
    });

    const deliveryActions = [...document.querySelectorAll('input[name="delivery_actions[]"]:checked')]
        .map((input) => input.parentElement.textContent.trim())
        .join(', ');
    document.querySelectorAll('[data-preview-output="delivery-actions"]').forEach((output) => {
        output.textContent = deliveryActions || '';
    });

    const preparedAt = document.querySelector('input[name="prepared_at"]');
    const preparedAtOutput = document.querySelector('.preview-prepared-at');
    if (preparedAt && preparedAtOutput) {
        preparedAtOutput.textContent = preparedAt.value.replace('T', ' ');
    }

    const itemRows = [...(itemList?.querySelectorAll('.item-editor-row, .item-row') || [])]
        .map((row) => {
            const item = [...row.querySelectorAll('input:not([type="hidden"]):not([type="file"]), textarea')]
                .reduce((values, field) => {
                    const key = field.name.match(/\[([^\]]+)]$/)?.[1];
                    if (key) values[key] = field.value.trim();
                    return values;
                }, {});
            
            const fileInput = row.querySelector('input[type="file"]');
            const chosenSpan = row.querySelector('.chosen-file-name');
            const strongDisplay = row.querySelector('strong');
            
            let attachmentName = '';
            if (fileInput && fileInput.files && fileInput.files.length > 0) {
                attachmentName = Array.from(fileInput.files).map(f => f.name).join(', ');
            } else if (strongDisplay && strongDisplay.textContent) {
                attachmentName = strongDisplay.textContent.trim();
            } else if (chosenSpan && chosenSpan.textContent && chosenSpan.textContent.trim() !== 'No file chosen') {
                attachmentName = chosenSpan.textContent.trim();
            } else {
                attachmentName = row.querySelector('.item-file-existing a')?.textContent.trim() || '';
            }
            item.attachment = attachmentName;
            return item;
        })
        .filter((item) => Object.values(item).some(Boolean));
    const previewItems = document.querySelector('[data-preview-items]');
    if (previewItems) {
        previewItems.replaceChildren();
        if (itemRows.length === 0) {
            const row = document.createElement('tr');
            const cell = document.createElement('td');
            cell.colSpan = 4;
            cell.textContent = 'Items will appear here as they are added.';
            row.append(cell);
            previewItems.append(row);
        } else {
            itemRows.forEach((item) => {
                const row = document.createElement('tr');
                [item.particular, item.unique_id, item.quantity, [item.description, item.remarks].filter(Boolean).join(' · ')].forEach((value) => {
                    const cell = document.createElement('td');
                    cell.textContent = value || '';
                    row.append(cell);
                });
                previewItems.append(row);
            });
        }
    }
    const formPreviewItems = document.querySelector('[data-preview-form-items]');
    const hasItemForm = Boolean(document.querySelector('#item-list, .item-editor-row, .item-row'));
    if (formPreviewItems && hasItemForm) {
        formPreviewItems.replaceChildren();
        if (itemRows.length === 0) {
            const row = document.createElement('tr');
            const cell = document.createElement('td');
            cell.colSpan = 7;
            cell.style.cssText = 'border: 1px solid #9ca3af; padding: 5px 6px; vertical-align: top; text-align: left; min-height: 26px; word-break: break-word;';
            cell.textContent = '';
            row.append(cell);
            formPreviewItems.append(row);
        } else {
            itemRows.forEach((item, index) => {
                const row = document.createElement('tr');
                [String(index + 1), item.particular, item.unique_id, item.quantity, item.description, item.remarks, item.attachment || '—']
                    .forEach((value) => {
                        const cell = document.createElement('td');
                        cell.style.cssText = 'border: 1px solid #9ca3af; padding: 5px 6px; vertical-align: top; text-align: left; min-height: 26px; word-break: break-word;';
                        cell.textContent = value || '';
                        row.append(cell);
                    });
                formPreviewItems.append(row);
            });
        }
    }
};
document.querySelectorAll('[data-signatory-select]').forEach((select) => {
    const field = document.querySelector(`[name="${select.dataset.signatorySelect}"]`);
    if (!field) return;

    select.addEventListener('change', () => {
        field.value = select.selectedOptions[0]?.dataset.employeeName || '';
        field.dispatchEvent(new Event('input', { bubbles: true }));
    });
    field.addEventListener('input', () => {
        const selectedName = select.selectedOptions[0]?.dataset.employeeName || '';
        if (field.value !== selectedName) select.value = '';
    });
});
document.querySelector('#transmittal-form')?.addEventListener('input', syncWorkspacePreview);
document.querySelector('#transmittal-form')?.addEventListener('change', syncWorkspacePreview);
syncWorkspacePreview();

const documentInput = document.querySelector('#document-input');
const fileList = document.querySelector('#file-list');
const analyzeButton = document.querySelector('#analyze-files');
const ocrMessage = document.querySelector('#ocr-message');
const dropZone = document.querySelector('#drop-zone');
const transmittalForm = document.querySelector('#transmittal-form');

if (documentInput && fileList && analyzeButton && !document.querySelector('.smart-upload-workspace')) {
    let selectedFiles = [];
    const categories = ['document', 'receipt', 'proof', 'attachment'];
    const maxOcrFiles = Number(analyzeButton.dataset.maxFiles || 10);
    const categoryLabel = (value) => value[0].toUpperCase() + value.slice(1);
    const csrfToken = document.querySelector('meta[name="csrf-token"]')?.content || '';
    const uploadChunkBytes = Number(transmittalForm?.dataset.chunkBytes || 5242880);
    const resumeKey = (file) => `ordo-upload:${encodeURIComponent(file.name)}:${file.size}:${file.lastModified}`;
    const savedUpload = (file) => {
        try {
            const saved = JSON.parse(sessionStorage.getItem(resumeKey(file)) || 'null');
            return saved && /^[0-9a-f-]{36}$/i.test(saved.upload_id) ? saved : null;
        } catch {
            return null;
        }
    };
    const saveUpload = (file) => {
        try {
            sessionStorage.setItem(resumeKey(file), JSON.stringify({
                upload_id: file.resumableUploadId,
                chunk_size: file.resumableChunkSize,
                chunk_count: file.resumableChunkCount,
            }));
        } catch {
            return;
        }
    };
    const forgetUpload = (file) => {
        try {
            sessionStorage.removeItem(resumeKey(file));
        } catch {
            // A browser storage failure should not keep a stale upload ID on this file.
        }
        delete file.resumableUploadId;
        delete file.resumableChunkSize;
        delete file.resumableChunkCount;
        delete file.resumableCompleted;
    };
    const uploadResumable = async (file, restart = false) => {
        if (file.resumableCompleted) return file.resumableUploadId;
        const saved = restart ? null : savedUpload(file);
        if (!file.resumableUploadId && saved) Object.assign(file, {
            resumableUploadId: saved.upload_id,
            resumableChunkSize: Number(saved.chunk_size),
            resumableChunkCount: Number(saved.chunk_count),
        });
        let start = {
            upload_id: file.resumableUploadId,
            chunk_size: file.resumableChunkSize,
            chunk_count: file.resumableChunkCount,
        };
        if (!start.upload_id) {
            const startResponse = await fetch(transmittalForm.dataset.uploadStartUrl, {
                method: 'POST',
                headers: { 'X-CSRF-TOKEN': csrfToken, Accept: 'application/json', 'Content-Type': 'application/json' },
                body: JSON.stringify({ name: file.name, size: file.size, type: file.type || 'application/octet-stream' }),
            });
            start = await startResponse.json();
            if (!startResponse.ok) throw new Error(start.message || `Could not start upload for ${file.name}.`);
            file.resumableUploadId = start.upload_id;
            file.resumableChunkSize = Number(start.chunk_size || uploadChunkBytes);
            file.resumableChunkCount = Number(start.chunk_count);
            saveUpload(file);
        }
        const completeUrl = `${transmittalForm.dataset.uploadStartUrl}/${start.upload_id}/complete`;
        if (file.resumableChunkCount) {
            const completionCheck = await fetch(completeUrl, {
                method: 'POST',
                headers: { 'X-CSRF-TOKEN': csrfToken, Accept: 'application/json' },
            });
            const current = await completionCheck.json();
            if (completionCheck.ok) {
                file.resumableCompleted = true;
                return current.upload_id;
            }
            if (completionCheck.status !== 409 || current.message !== 'Some upload chunks are missing.') {
                if (completionCheck.status === 404 || completionCheck.status === 409) {
                    forgetUpload(file);
                    return uploadResumable(file, true);
                }
                throw new Error(current.message || `Could not resume ${file.name}.`);
            }
        }
        const chunkCount = Number(start.chunk_count);
        const chunkSize = Number(start.chunk_size || uploadChunkBytes);
        for (let index = 0; index < chunkCount; index++) {
            const chunk = file.slice(index * chunkSize, Math.min(file.size, (index + 1) * chunkSize));
            let response;
            for (let attempt = 0; attempt < 3; attempt++) {
                try {
                    const body = new FormData();
                    body.append('chunk', chunk, `${file.name}.part`);
                    response = await fetch(`${transmittalForm.dataset.uploadStartUrl}/${start.upload_id}/chunks/${index}`, {
                        method: 'POST',
                        headers: { 'X-CSRF-TOKEN': csrfToken, Accept: 'application/json' },
                        body,
                    });
                    if (response.ok || (response.status < 500 && response.status !== 429)) break;
                } catch (error) {
                    if (attempt === 2) throw error;
                }
                if (attempt < 2) await new Promise((resolve) => setTimeout(resolve, 300 * (attempt + 1)));
            }
            const result = await response.json();
            if (!response.ok && response.status === 409 && !restart) {
                forgetUpload(file);
                return uploadResumable(file, true);
            }
            if (!response.ok) throw new Error(result.message || `Upload chunk ${index + 1} failed.`);
            if (ocrMessage) ocrMessage.textContent = `Uploading ${file.name}: ${index + 1} of ${chunkCount} chunks...`;
        }
        const completeResponse = await fetch(completeUrl, {
            method: 'POST',
            headers: { 'X-CSRF-TOKEN': csrfToken, Accept: 'application/json' },
        });
        const completed = await completeResponse.json();
        if (!completeResponse.ok) throw new Error(completed.message || `Could not verify ${file.name}.`);
        if (file.resumableUploadId !== completed.upload_id) throw new Error(`The upload identifier for ${file.name} changed unexpectedly.`);
        file.resumableCompleted = true;
        return completed.upload_id;
    };
    const setInputFiles = () => {
        const transfer = new DataTransfer();
        selectedFiles.forEach((file) => transfer.items.add(file));
        documentInput.files = transfer.files;
    };

    const renderFiles = () => {
        fileList.replaceChildren();
        selectedFiles.forEach((file, index) => {
            const row = document.createElement('div');
            row.className = 'file-item';
            const extension = file.name.split('.').pop().slice(0, 4).toUpperCase();
            const copy = document.createElement('span');
            copy.className = 'file-copy';
            const name = document.createElement('strong');
            name.textContent = file.name;
            const size = document.createElement('small');
            size.textContent = `${(file.size / 1024).toFixed(1)} KB`;
            copy.append(name, size);
            const detected = Object.entries(selectedFiles[index].analysisFields || {})
                .filter(([, value]) => value)
                .map(([field, value]) => {
                    const metadata = selectedFiles[index].analysisMetadata?.[field] || {};
                    const confidence = metadata.confidence ? ` · ${metadata.confidence} confidence` : '';
                    const source = metadata.source ? ` · ${metadata.source}` : '';
                    return `${field.replaceAll('_', ' ')}: ${value}${confidence}${source}`;
                });
            if (detected.length) {
                const suggestions = document.createElement('small');
                suggestions.textContent = `OCR suggestions: ${detected.join(' · ')}`;
                copy.append(suggestions);
            }

            const select = document.createElement('select');
            select.name = 'upload_categories[]';
            select.setAttribute('aria-label', `Category for ${file.name}`);
            categories.forEach((category) => {
                const option = document.createElement('option');
                option.value = category;
                option.textContent = categoryLabel(category);
                select.append(option);
            });
            const storedCategory = selectedFiles[index].ordoCategory;
            if (storedCategory && categories.includes(storedCategory)) select.value = storedCategory;

            const type = document.createElement('span');
            type.className = 'file-type';
            type.textContent = extension || 'FILE';
            const token = document.createElement('input');
            token.type = 'hidden';
            token.name = 'upload_ocr_tokens[]';
            token.value = selectedFiles[index].analysisToken || '';
            row.append(type, copy, select, token);
            fileList.append(row);
        });
        analyzeButton.disabled = selectedFiles.length === 0;
        setInputFiles();
    };

    const acceptFiles = (files) => {
        const merged = [...selectedFiles];
        [...files].forEach((file) => {
            if (!merged.some((existing) => existing.name === file.name && existing.size === file.size && existing.lastModified === file.lastModified)) {
                merged.push(file);
            }
        });
        selectedFiles = merged.slice(0, 20);
        if (selectedFiles.length < merged.length && ocrMessage) ocrMessage.textContent = 'A maximum of 20 files can be attached.';
        renderFiles();

        // Automatically start OCR after files are selected or dropped.
        // Let renderFiles() finish first so selectedFiles and the input are synchronized.
        const hasOcrFiles = selectedFiles.some((file) => /\.(pdf|jpe?g|png|tiff?)$/i.test(file.name));
        if (hasOcrFiles && !analyzeButton.disabled) {
            window.setTimeout(() => {
                if (!analyzeButton.disabled && selectedFiles.some((file) => /\.(pdf|jpe?g|png|tiff?)$/i.test(file.name))) {
                    analyzeButton.click();
                }
            }, 0);
        }
    };

    documentInput.addEventListener('change', () => acceptFiles(documentInput.files));
    if (dropZone) {
        ['dragenter', 'dragover'].forEach((name) => dropZone.addEventListener(name, (event) => {
            event.preventDefault();
            dropZone.classList.add('dragover');
        }));
        ['dragleave', 'drop'].forEach((name) => dropZone.addEventListener(name, (event) => {
            event.preventDefault();
            dropZone.classList.remove('dragover');
        }));
        dropZone.addEventListener('drop', (event) => acceptFiles(event.dataTransfer.files));
    }

    analyzeButton.addEventListener('click', async () => {
        analyzeButton.disabled = true;
        analyzeButton.textContent = 'Analyzing...';
        ocrMessage.classList.remove('error');
        ocrMessage.textContent = 'Reading files and extracting document details...';
        const ocrFiles = selectedFiles.filter((file) => /\.(pdf|jpe?g|png|tiff?)$/i.test(file.name));
        if (ocrFiles.length === 0) {
            ocrMessage.textContent = 'OCR classification is available for PDF and image files. Other formats can still be attached and categorized manually.';
            analyzeButton.textContent = ' Classify & extract';
            analyzeButton.disabled = selectedFiles.length === 0;
            return;
        }

        try {
            const analyses = [];
            for (const file of ocrFiles.slice(0, maxOcrFiles)) {
                let analysis;
                if (file.size > 20 * 1024 * 1024) {
                    const uploadId = await uploadResumable(file);
                    const response = await fetch(`${transmittalForm.dataset.uploadStartUrl}/${uploadId}/analyze`, {
                        method: 'POST',
                        headers: { 'X-CSRF-TOKEN': csrfToken, Accept: 'application/json' },
                    });
                    analysis = await response.json();
                    if (!response.ok) throw new Error(analysis.message || `OCR analysis failed for ${file.name}.`);
                } else {
                    const data = new FormData();
                    data.append('documents[]', file);
                    const response = await fetch(analyzeButton.dataset.analyzeUrl || '/transmittal/analyze', {
                        method: 'POST',
                        headers: { 'X-CSRF-TOKEN': csrfToken, Accept: 'application/json' },
                        body: data,
                    });
                    const result = await response.json();
                    if (!response.ok) throw new Error(result.message || 'OCR analysis failed. Check the configured OCR engine and try again.');
                    analysis = result.documents[0];
                }
                analyses.push(analysis);
                Object.assign(file, {
                    ordoCategory: analysis.category,
                    analysisToken: analysis.analysis_token,
                    analysisFields: analysis.fields,
                    analysisMetadata: analysis.field_metadata,
                });
            }
            renderFiles();
            const autofill = [
                ['#subject-field', 'subject'],
                ['#reference-field', 'reference'],
                ['#company-field', 'company'],
                ['#address-field', 'recipient_address'],
                ['#recipient-name-field', 'recipient_name'],
                ['#recipient-email-field', 'recipient_email'],
            ];
            autofill.forEach(([selector, field]) => {
                const input = document.querySelector(selector);
                const suggestion = analyses.map((document) => document.fields[field]).find(Boolean);
               if (
    input &&
    typeof suggestion === 'string' &&
    suggestion.trim() !== '' &&
    (!input.value.trim() || input.value.trim() === 'Smart Upload Document')
) {
    input.value = suggestion.trim();
    input.dispatchEvent(new Event('input', { bubbles: true }));
    input.dispatchEvent(new Event('change', { bubbles: true }));
}
            });
            const references = analyses.map((document) => document.fields.reference).filter(Boolean);
            const skipped = Math.max(0, ocrFiles.length - maxOcrFiles);
            ocrMessage.textContent = `Analyzed ${analyses.length} file(s). Categories and detected fields are ready for review.${skipped ? ` ${skipped} file(s) over the ${maxOcrFiles}-file OCR limit remain for manual categorization.` : ''}${references.length ? ` Reference: ${references[0]}.` : ''}`;
        } catch (error) {
            ocrMessage.classList.add('error');
            ocrMessage.textContent = error.message;
        } finally {
            analyzeButton.textContent = 'Classify & extract';
            analyzeButton.disabled = selectedFiles.length === 0;
        }
    });

    transmittalForm?.addEventListener('submit', async (event) => {
        if (transmittalForm.dataset.uploadsReady === 'true') return;
        event.preventDefault();
        if (transmittalForm.dataset.submissionPending === 'true') return;
        transmittalForm.dataset.submissionPending = 'true';
        const submitter = event.submitter;
        const intent = submitter?.value === 'submit' ? 'submit' : 'draft';
        const submitButtons = [...transmittalForm.querySelectorAll('button[type="submit"]')];
        submitButtons.forEach((button) => { button.disabled = true; });
        analyzeButton.disabled = true;
        try {
            for (const file of selectedFiles) await uploadResumable(file);
            let intentInput = transmittalForm.querySelector('input[data-submission-intent]');
            if (!intentInput) {
                intentInput = document.createElement('input');
                intentInput.type = 'hidden';
                intentInput.name = 'intent';
                intentInput.dataset.submissionIntent = 'true';
                transmittalForm.append(intentInput);
            }
            intentInput.value = intent;
            selectedFiles.forEach((file) => {
                const id = document.createElement('input');
                id.type = 'hidden';
                id.name = 'upload_ids[]';
                id.value = file.resumableUploadId;
                transmittalForm.append(id);
            });
            documentInput.removeAttribute('name');
            documentInput.required = false;
            transmittalForm.dataset.uploadsReady = 'true';
            transmittalForm.submit();
        } catch (error) {
            ocrMessage?.classList.add('error');
            if (ocrMessage) ocrMessage.textContent = error.message;
            transmittalForm.dataset.submissionPending = 'false';
            submitButtons.forEach((button) => { button.disabled = false; });
            analyzeButton.disabled = selectedFiles.length === 0;
        }
    });
}

const proofForm = document.querySelector('#proof-upload-form');
const proofInput = document.querySelector('#proof-file');
const proofAnalyzeButton = document.querySelector('#analyze-proof');
const proofOcrMessage = document.querySelector('#proof-ocr-message');
const proofOcrToken = document.querySelector('#proof-ocr-token');
let proofEntryMode = 'ocr';
const proofFields = document.querySelector('[data-proof-fields]');
const proofReview = document.querySelector('[data-proof-review]');
const proofConfirm = document.querySelector('[data-proof-confirm]');
const proofSave = document.querySelector('#proof-upload-form [type="submit"]');
const proofModeHint = document.querySelector('[data-proof-mode-hint]');
const proofFileHint = document.querySelector('[data-proof-file-hint]');
const proofBaseAction = proofForm?.action;
const resetProofForm = () => {
    if (!proofForm) return;
    proofForm.action = proofBaseAction;
    proofForm.querySelector('[name="_method"]').value = '';
    proofForm.dataset.editing = 'false';
    proofForm.reset();
    if (proofInput) proofInput.required = true;
    proofInput?.closest('label')?.querySelector('.required')?.removeAttribute('hidden');
    const reasonField = proofForm.querySelector('[data-proof-edit-reason]');
    if (reasonField) {
        reasonField.hidden = true;
        reasonField.querySelector('textarea').disabled = true;
        reasonField.querySelector('textarea').required = false;
    }
    const senderName = proofForm.querySelector('#proof-sender-name');
    if (senderName && !senderName.value) senderName.value = document.querySelector('meta[name="auth-user-name"]')?.content || '';
    const method = proofForm.querySelector('[data-proof-mode="ocr"]');
    method?.removeAttribute('disabled');
    proofForm.querySelector('[data-proof-mode="ocr"]')?.click();
    if (proofOcrToken) proofOcrToken.value = '';
    if (proofFileHint) proofFileHint.textContent = 'Choose a PDF or image. OCR starts automatically after upload.';
    if (proofForm.querySelector('[name="return_to"]')) proofForm.querySelector('[name="return_to"]').value = proofForm.dataset.proofReturn || 'show';
};
const setProofFieldsVisible = (visible) => {
    if (proofFields) {
        proofFields.hidden = !visible;
        proofFields.querySelectorAll('input, select, textarea').forEach((field) => { field.disabled = !visible; });
    }
    if (proofConfirm) proofConfirm.hidden = proofEntryMode !== 'ocr' || !visible;
    if (proofConfirm?.querySelector('input')) {
        proofConfirm.querySelector('input').disabled = proofEntryMode !== 'ocr' || !visible;
        proofConfirm.querySelector('input').required = proofEntryMode === 'ocr' && visible;
    }
    if (proofSave) proofSave.hidden = !visible;
    if (proofReview) proofReview.hidden = proofEntryMode !== 'ocr' || !visible;
};
setProofFieldsVisible(true);

document.querySelectorAll('[data-edit-proof]').forEach((button) => {
    button.addEventListener('click', () => {
        if (!proofForm) return;
        resetProofForm();
        const data = JSON.parse(button.dataset.proof || '{}');
        proofForm.action = button.dataset.updateUrl;
        proofForm.querySelector('[name="_method"]').value = 'PUT';
        proofForm.dataset.editing = 'true';
        Object.entries(data).forEach(([name, value]) => {
            const field = proofForm.querySelector(`[name="${name}"]`);
            if (field && value !== undefined) field.value = value ?? '';
        });
        if (proofInput) proofInput.required = false;
        proofInput?.closest('label')?.querySelector('.required')?.setAttribute('hidden', 'hidden');
        if (proofFileHint) proofFileHint.textContent = 'Optional replacement file. Leave blank to keep the current evidence file.';
        const reasonField = proofForm.querySelector('[data-proof-edit-reason]');
        if (reasonField) {
            reasonField.hidden = false;
            reasonField.querySelector('textarea').disabled = false;
            reasonField.querySelector('textarea').required = true;
        }
        proofForm.querySelector('[data-proof-mode="ocr"]')?.setAttribute('disabled', 'disabled');
        const modal = proofForm.closest('[data-proof-modal]');
        if (modal) modal.hidden = false;
        document.body.classList.add('proof-modal-open');
        proofForm.querySelector('#proof-sender-name')?.focus({ preventScroll: true });
    });
});

document.querySelectorAll('[data-proof-mode]').forEach((button) => {
    button.addEventListener('click', () => {
        proofEntryMode = button.dataset.proofMode;
        document.querySelectorAll('[data-proof-mode]').forEach((tab) => {
            const active = tab === button;
            tab.classList.toggle('active', active);
            tab.setAttribute('aria-selected', active ? 'true' : 'false');
        });
        if (proofModeHint) proofModeHint.textContent = proofEntryMode === 'ocr'
            ? 'Upload the proof file. OCR will fill the record fields for you to review and correct.'
            : 'Enter the proof details yourself and attach the supporting file.';
        if (proofFileHint) proofFileHint.textContent = proofEntryMode === 'ocr'
            ? 'Choose a PDF or image. OCR starts automatically after upload.'
            : 'Choose a file to attach to the proof record.';
        if (proofAnalyzeButton) proofAnalyzeButton.hidden = proofEntryMode !== 'ocr';
        setProofFieldsVisible(proofEntryMode === 'manual' || Boolean(proofOcrToken?.value));
        if (proofEntryMode === 'ocr' && proofInput?.files?.length) {
            setProofFieldsVisible(false);
            proofAnalyzeButton?.click();
        }
    });
});

document.querySelector('#proof-acknowledged-at')?.addEventListener('input', (event) => {
    const status = document.querySelector('#proof-status');
    if (status) status.value = event.currentTarget.value ? 'acknowledged' : 'uploaded';
});

if (proofForm && proofInput && proofAnalyzeButton && proofOcrMessage && proofOcrToken) {
    proofInput.addEventListener('change', () => {
        proofOcrToken.value = '';
        proofOcrMessage.textContent = '';
        proofOcrMessage.classList.remove('error');
        if (proofEntryMode === 'ocr' && proofInput.files?.length) {
            setProofFieldsVisible(false);
            proofAnalyzeButton.click();
        }
    });

    proofAnalyzeButton.addEventListener('click', async () => {
        const file = proofInput.files?.[0];
        if (!file) {
            proofOcrMessage.textContent = 'Select a proof file before running OCR.';
            proofOcrMessage.classList.add('error');
            return;
        }

        const maxBytes = Number(proofInput.dataset.uploadMaxBytes || 52428800);
        if (file.size > maxBytes) {
            const maxMb = Math.round(maxBytes / (1024 * 1024));
            proofOcrMessage.textContent = `File size exceeds the maximum upload limit of ${maxMb} MB. Please select a smaller file or compress it.`;
            proofOcrMessage.classList.add('error');
            setProofFieldsVisible(true);
            return;
        }

        if (/\.(mp4|mov|webm)$/i.test(file.name)) {
            proofOcrMessage.textContent = 'Video files do not support OCR. Enter the receiver and reference manually, review them, and confirm below.';
            setProofFieldsVisible(true);
            return;
        }

        proofAnalyzeButton.disabled = true;
        proofAnalyzeButton.textContent = 'Analyzing proof';
        proofOcrMessage.classList.remove('error');
        proofOcrMessage.textContent = 'Extracting proof details for review...';

        try {
            const data = new FormData();
            data.append('documents[]', file);
            const response = await fetch(proofAnalyzeButton.dataset.analyzeUrl, {
                method: 'POST',
                headers: {
                    'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content,
                    Accept: 'application/json',
                },
                body: data,
            });
            const result = await response.json();
            if (!response.ok) throw new Error(result.message || 'Proof OCR analysis failed.');
            const analysis = result.documents?.[0];
            if (!analysis?.analysis_token) throw new Error('OCR did not return verifiable analysis for this proof file.');

            proofOcrToken.value = analysis.analysis_token;
            setProofFieldsVisible(true);
            const suggestions = analysis.fields || {};
            const fields = [
                ['recipient_name', '#proof-receiver-name'],
                ['recipient_email', '#proof-receiver-email'],
                ['acknowledged_by', '#proof-acknowledged-by'],
                ['reference', '#proof-reference-number'],
                ['description', '#proof-notes'],
                ['proof_type', '[name="proof_type"]'],
            ];
            fields.forEach(([key, selector]) => {
                const input = document.querySelector(selector);
                if (input && suggestions[key]) input.value = suggestions[key];
            });
            if (suggestions.date) {
                const dateField = document.querySelector('#proof-date');
                const dateValue = suggestions.date.trim();
                const isoDate = dateValue.match(/^(\d{4})-(\d{1,2})-(\d{1,2})$/);
                const localDate = dateValue.match(/^(\d{1,2})[/. -](\d{1,2})[/. -](\d{2,4})$/);
                let normalizedDate = '';
                if (isoDate) normalizedDate = `${isoDate[1]}-${isoDate[2].padStart(2, '0')}-${isoDate[3].padStart(2, '0')}`;
                else if (localDate) {
                    const year = localDate[3].length === 2 ? `20${localDate[3]}` : localDate[3];
                    normalizedDate = `${year}-${localDate[2].padStart(2, '0')}-${localDate[1].padStart(2, '0')}`;
                }
                if (dateField && normalizedDate) dateField.value = normalizedDate;
            }
            if (suggestions.acknowledged_date) {
                const acknowledgedAt = document.querySelector('#proof-acknowledged-at');
                const dateValue = suggestions.acknowledged_date.match(/^(\d{4})-(\d{1,2})-(\d{1,2})$/);
                const localDateValue = suggestions.acknowledged_date.match(/^(\d{1,2})[/. -](\d{1,2})[/. -](\d{2,4})$/);
                if (acknowledgedAt && (dateValue || localDateValue)) {
                    const normalizedDate = dateValue
                        ? `${dateValue[1]}-${dateValue[2].padStart(2, '0')}-${dateValue[3].padStart(2, '0')}`
                        : `${localDateValue[3].length === 2 ? `20${localDateValue[3]}` : localDateValue[3]}-${localDateValue[2].padStart(2, '0')}-${localDateValue[1].padStart(2, '0')}`;
                    acknowledgedAt.value = `${normalizedDate}T00:00`;
                    document.querySelector('#proof-status').value = 'acknowledged';
                }
            }
            if (suggestions.acknowledged_by && !document.querySelector('#proof-acknowledged-by')?.value) {
                document.querySelector('#proof-acknowledged-by').value = suggestions.acknowledged_by;
            }
            if (suggestions.method) {
                const method = suggestions.method.toLowerCase().replaceAll(' ', '_');
                const methodField = document.querySelector('[name="channel"]');
                if (methodField && [...methodField.options].some((option) => option.value === method)) methodField.value = method;
            }
            if (suggestions.recipient_name) {
                const recipientField = document.querySelector('#proof-recipient');
                const match = [...(recipientField?.options || [])].find((option) =>
                    option.dataset.recipientName?.toLowerCase() === suggestions.recipient_name.toLowerCase()
                    || option.textContent.trim().toLowerCase() === suggestions.recipient_email?.toLowerCase()
                );
                if (match) recipientField.value = match.value;
            }

            const entries = Object.entries(suggestions).filter(([field, value]) => value && !['location', 'device'].includes(field));
            proofOcrMessage.replaceChildren();
            const summary = document.createElement('span');
            summary.textContent = entries.length
                ? 'OCR filled the available details. Review or correct them, confirm below, then select Save proof record to add this to the table. Suggestions: '
                : 'OCR completed but found no supported details. Fill in the fields, confirm below, then select Save proof record to add this to the table.';
            proofOcrMessage.append(summary);
            if (entries.length) {
                const list = document.createElement('ul');
                entries.forEach(([field, value]) => {
                    const metadata = analysis.field_metadata?.[field] || {};
                    const item = document.createElement('li');
                    item.textContent = `${field.replaceAll('_', ' ')}: ${value} (${metadata.source || 'OCR'}; ${metadata.confidence || 'unrated'} confidence)`;
                    list.append(item);
                });
                proofOcrMessage.append(list);
            }
        } catch (error) {
            proofOcrMessage.classList.add('error');
            proofOcrMessage.textContent = `${error.message} You can still complete the fields manually and save.`;
            setProofFieldsVisible(true);
        } finally {
            proofAnalyzeButton.disabled = false;
            proofAnalyzeButton.textContent = 'Analyze proof with OCR';
        }
    });
}

function initOtherOptionToggle(selectId, wrapperId, inputId) {
    const select = document.getElementById(selectId);
    const wrapper = document.getElementById(wrapperId);
    const input = document.getElementById(inputId);
    if (!select || !wrapper || !input) return;

    const toggle = () => {
        const isOther = select.value === 'other';
        wrapper.hidden = !isOther;
        input.required = isOther;
        if (!isOther) {
            input.value = '';
        }
    };

    select.addEventListener('change', toggle);
    toggle();
}

initOtherOptionToggle('proof-type-select', 'proof-type-other-wrapper', 'proof-type-other');
initOtherOptionToggle('proof-channel-select', 'proof-channel-other-wrapper', 'proof-channel-other');
initOtherOptionToggle('proof-device-category', 'proof-device-category-other-wrapper', 'proof-device-category-other');

