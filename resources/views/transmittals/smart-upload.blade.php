@extends('layouts.app')

@section('title', 'Smart Upload')

@section('content')

<style>
    /* ==============================
       SMART UPLOAD ROOT & STYLES
    ============================== */
    .smart-upload-container {
        width: min(100%, 1240px);
        min-width: 0;
        margin-inline: auto;
        padding-bottom: 48px;
    }

    .smart-upload-heading {
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 16px;
        width: 100%;
        margin: 0 0 18px;
        padding: 22px 26px;
        background: #ffffff;
        border: 1px solid #e2e8f0;
        border-radius: 14px;
        box-shadow: 0 1px 3px rgba(15, 23, 42, 0.04);
    }

    .smart-upload-title .eyebrow {
        display: inline-flex;
        align-items: center;
        gap: 6px;
        margin-bottom: 8px;
        padding: 4px 11px;
        background: #eff6ff;
        border: 1px solid #dbeafe;
        border-radius: 20px;
        color: #1d4ed8;
        font-size: 13px;
        font-weight: 700;
        letter-spacing: .6px;
        text-transform: uppercase;
    }

    .smart-upload-title h1 {
        margin: 0 0 6px;
        color: #1f2937;
        font-size: 30px;
        font-weight: 600;
        letter-spacing: -0.025em;
        line-height: 1;
        font-family: inherit;
    }

    .smart-upload-title .muted {
        margin: 0;
        color: #64748b;
        font-size: 15px;
        line-height: 1.5;
    }

    .smart-upload-heading-actions {
        display: flex;
        align-items: center;
        gap: 10px;
        flex-shrink: 0;
    }

    .btn-action {
        display: inline-flex;
        align-items: center;
        justify-content: center;
        gap: 7px;
        min-height: 38px;
        padding: 8px 14px;
        border: 1px solid #dbe3ef;
        border-radius: 9px;
        background: #ffffff;
        color: #334155;
        font-size: 12px;
        font-weight: 600;
        text-decoration: none;
        cursor: pointer;
        transition: all .15s ease;
    }

    .btn-action:hover {
        background: #f8fafc;
        border-color: #cbd5e1;
        color: #0f172a;
    }

    .smart-upload-close {
        display: inline-flex;
        align-items: center;
        justify-content: center;
        width: 38px;
        height: 38px;
        border: 1px solid #e2e8f0;
        border-radius: 9px;
        background: #ffffff;
        color: #475569;
        font-size: 20px;
        line-height: 1;
        text-decoration: none;
        transition: all .15s ease;
    }

    .smart-upload-close:hover {
        background: #fee2e2;
        border-color: #fecaca;
        color: #dc2626;
    }

    /* ==============================
       PANEL & TOOLBAR
    ============================== */
    .smart-panel {
        width: 100%;
        background: #ffffff;
        border: 1px solid #e2e8f0;
        border-radius: 14px;
        padding: 24px;
        margin: 0;
        box-shadow: 0 1px 3px rgba(15, 23, 42, 0.03);
    }

    .smart-upload-workspace {
        max-width: none;
    }

    #smart-upload-form {
        display: grid;
        gap: 18px;
        min-width: 0;
    }

    .panel-section-title {
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 20px;
        margin-bottom: 16px;
        padding-bottom: 12px;
        border-bottom: 1px solid #f1f5f9;
    }

    .smart-upload-workspace > .panel-section-title > div:first-child {
        min-width: 220px;
        flex: 1 1 auto;
    }

    .panel-section-title h2 {
        display: flex;
        align-items: center;
        gap: 10px;
        margin: 0;
        color: #0f172a;
        font-size: 19px;
        font-weight: 700;
    }

    .panel-section-title .section-icon {
        display: inline-flex;
        align-items: center;
        justify-content: center;
        width: 32px;
        height: 32px;
        color: #111827;
        background: #f1f3f7;
        border-radius: 8px;
        font-size: 16px;
    }

    .panel-section-title p {
        margin: 3px 0 0;
        color: #64748b;
        font-size: 14px;
    }

    /* Actions toolbar */
    .smart-toolbar {
        display: grid;
        grid-template-columns: repeat(3, minmax(0, 1fr));
        align-items: center;
        gap: 10px;
        margin-bottom: 0;
        min-width: 0;
        width: min(100%, 540px);
        max-width: 100%;
        box-sizing: border-box;
        padding: 2px 0;
    }

    .btn-toolbar {
        display: inline-flex;
        align-items: center;
        justify-content: center;
        gap: 6px;
        min-height: 38px;
        padding: 7px 10px;
        white-space: nowrap;
        font-size: 13px;
        font-weight: 600;
        border-radius: 8px;
        cursor: pointer;
        transition: all .15s ease;
        border: 1px solid transparent;
    }

    .smart-toolbar > .btn-toolbar {
        width: 100%;
        min-width: 0;
    }

    .btn-toolbar-icon {
        display: inline-flex;
        align-items: center;
        justify-content: center;
        width: 16px;
        height: 16px;
        flex: 0 0 16px;
        border-radius: 5px;
        background: #f1f3f7;
        color: #111827;
    }

    .btn-toolbar-icon svg {
        display: block;
        width: 11px;
        height: 11px;
        fill: none;
        stroke: currentColor;
        stroke-width: 1.8;
        stroke-linecap: round;
        stroke-linejoin: round;
    }

    .btn-toolbar-primary {
        background: #2563eb;
        color: #ffffff;
    }
    .btn-toolbar-primary:hover {
        background: #1d4ed8;
    }

    .btn-toolbar-outline {
        background: #ffffff;
        border-color: #cbd5e1;
        color: #334155;
    }
    .btn-toolbar-outline:hover {
        background: #f1f5f9;
        border-color: #94a3b8;
        color: #0f172a;
    }

    .btn-toolbar-purple,
    .btn-toolbar-blue {
        background: #2563eb;
        border-color: #2563eb;
        color: #ffffff;
    }
    .btn-toolbar-purple:hover,
    .btn-toolbar-blue:hover {
        background: #1d4ed8;
        border-color: #1d4ed8;
        color: #ffffff;
    }
    .btn-toolbar-purple .btn-toolbar-icon,
    .btn-toolbar-blue .btn-toolbar-icon {
        background: #1e40af;
        color: #ffffff;
    }

    .btn-toolbar-danger {
        background: #fff;
        border-color: #fecaca;
        color: #dc2626;
        margin-left: 0;
    }
    .btn-toolbar-danger:hover {
        background: #fee2e2;
    }

    /* ==============================
       DRAG & DROP ZONE
    ============================== */
    .smart-drop-zone {
        position: relative;
        display: flex;
        flex-direction: column;
        align-items: center;
        justify-content: center;
        gap: 10px;
        width: 100%;
        min-height: 190px;
        padding: 28px 20px;
        border: 2px dashed #93c5fd;
        border-radius: 12px;
        background: #f8fbff;
        text-align: center;
        cursor: pointer;
        transition: all .2s ease;
    }

    .smart-drop-zone:hover,
    .smart-drop-zone.drag-over {
        border-color: #2563eb;
        background: #eff6ff;
        transform: translateY(-1px);
        box-shadow: 0 4px 12px rgba(37, 99, 235, 0.08);
    }

    .smart-drop-zone.compact {
        min-height: 100px;
        padding: 16px;
        flex-direction: row;
        gap: 16px;
    }

    .smart-drop-zone .upload-icon-circle {
        display: flex;
        align-items: center;
        justify-content: center;
        width: 44px;
        height: 44px;
        border-radius: 50%;
        background: #dbeafe;
        color: #2563eb;
        font-size: 20px;
        font-weight: 700;
        transition: transform .2s ease;
    }

    .smart-drop-zone:hover .upload-icon-circle {
        transform: translateY(-2px);
    }

    .smart-drop-zone strong {
        color: #0f172a;
        font-size: 17px;
        font-weight: 700;
    }

    .smart-drop-zone .drop-hint {
        color: #64748b;
        font-size: 14px;
    }

    .smart-drop-zone .drop-hint u {
        color: #2563eb;
        font-weight: 600;
        text-underline-offset: 3px;
    }

    .smart-drop-zone .drop-limits {
        color: #94a3b8;
        font-size: 13px;
    }

    .smart-drop-zone input[type="file"] {
        position: absolute;
        width: 1px;
        height: 1px;
        overflow: hidden;
        clip: rect(0, 0, 0, 0);
        white-space: nowrap;
        clip-path: inset(50%);
    }

    /* ==============================
       UPLOAD & OCR PROGRESS BAR
    ============================== */
    .progress-container {
        margin: 16px 0;
        padding: 16px 20px;
        background: #f8fafc;
        border: 1px solid #e2e8f0;
        border-radius: 10px;
    }

    .progress-header {
        display: flex;
        align-items: center;
        justify-content: space-between;
        margin-bottom: 8px;
        font-size: 14px;
        font-weight: 600;
        color: #334155;
    }

    .progress-track {
        width: 100%;
        height: 8px;
        background: #e2e8f0;
        border-radius: 10px;
        overflow: hidden;
    }

    .progress-fill {
        height: 100%;
        width: 0%;
        background: linear-gradient(90deg, #3b82f6, #2563eb);
        border-radius: 10px;
        transition: width .3s ease;
    }

    .progress-status-msg {
        margin-top: 8px;
        font-size: 13px;
        color: #64748b;
    }
    .progress-status-msg.error {
        color: #dc2626;
        font-weight: 600;
    }

    /* ==============================
       UPLOADED FILES QUEUE CARDS
    ============================== */
    .files-queue-list {
        display: flex;
        flex-direction: column;
        gap: 12px;
        margin-top: 16px;
    }

    .file-card {
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 14px;
        padding: 14px 18px;
        background: #ffffff;
        border: 1px solid #e2e8f0;
        border-radius: 10px;
        transition: all .15s ease;
    }

    .file-card:hover {
        border-color: #cbd5e1;
        box-shadow: 0 2px 6px rgba(15, 23, 42, 0.04);
    }

    .file-card-main {
        display: flex;
        align-items: center;
        gap: 14px;
        min-width: 0;
        flex: 1;
    }

    .file-badge-type {
        display: inline-flex;
        align-items: center;
        justify-content: center;
        width: 40px;
        height: 40px;
        flex-shrink: 0;
        border-radius: 8px;
        font-size: 12px;
        font-weight: 800;
        letter-spacing: .5px;
        text-transform: uppercase;
        background: #f1f5f9;
        color: #475569;
    }
    .file-badge-type.pdf { background: #fee2e2; color: #dc2626; }
    .file-badge-type.doc, .file-badge-type.docx { background: #dbeafe; color: #2563eb; }
    .file-badge-type.img, .file-badge-type.jpg, .file-badge-type.png { background: #fef3c7; color: #d97706; }

    .file-meta-col {
        min-width: 0;
        flex: 1;
    }

    .file-meta-name {
        margin: 0;
        font-size: 15px;
        font-weight: 600;
        color: #0f172a;
        white-space: nowrap;
        overflow: hidden;
        text-overflow: ellipsis;
    }

    .file-meta-details {
        display: flex;
        align-items: center;
        flex-wrap: wrap;
        gap: 10px;
        margin-top: 4px;
        font-size: 13px;
        color: #64748b;
    }

    .file-card-actions {
        display: flex;
        align-items: center;
        gap: 12px;
        flex-shrink: 0;
    }

    .file-category-select {
        min-height: 36px;
        padding: 6px 12px;
        border: 1px solid #dbe3ef;
        border-radius: 8px;
        font-size: 13px;
        font-weight: 600;
        color: #334155;
        background: #ffffff;
        outline: none;
    }
    .file-category-select:focus {
        border-color: #3b82f6;
    }

    .btn-remove-file {
        display: inline-flex;
        align-items: center;
        justify-content: center;
        width: 32px;
        height: 32px;
        border: 1px solid transparent;
        border-radius: 7px;
        background: transparent;
        color: #94a3b8;
        font-size: 18px;
        cursor: pointer;
        transition: all .15s ease;
    }
    .btn-remove-file:hover {
        background: #fee2e2;
        color: #dc2626;
        border-color: #fecaca;
    }

    /* ==============================
       CONFIDENCE & SOURCE BADGES
    ============================== */
    .badge-confidence {
        display: inline-flex;
        align-items: center;
        gap: 4px;
        padding: 3px 9px;
        border-radius: 6px;
        font-size: 12px;
        font-weight: 600;
        letter-spacing: .3px;
        text-transform: uppercase;
    }

    .badge-confidence.ocr,
    .badge-confidence.filename,
    .badge-confidence.review {
        background: #eff6ff;
        color: #2563eb;
        border: 1px solid #bfdbfe;
        font-weight: 550;
    }

    .badge-confidence.matched {
        background: #ecfdf5;
        color: #059669;
        border: 1px solid #a7f3d0;
    }

    .badge-confidence.autofilled {
        background: #eff6ff;
        color: #2563eb;
        border: 1px solid #bfdbfe;
        font-weight: 550;
    }

    .badge-confidence.duplicate {
        background: #fef2f2;
        color: #dc2626;
        border: 1px solid #fecaca;
    }

    /* ==============================
       LIST OF ITEMS TABLE
    ============================== */
    .items-table-wrapper {
        width: 100%;
        overflow-x: auto;
        margin-top: 14px;
        border: 1px solid #e2e8f0;
        border-radius: 10px;
        background: #ffffff;
    }

    .items-table {
        width: 100%;
        border-collapse: collapse;
        font-size: 14px;
        text-align: left;
    }

    .items-table th {
        background: #f8fafc;
        padding: 12px 14px;
        font-weight: 700;
        color: #475569;
        font-size: 13px;
        border-bottom: 1px solid #e2e8f0;
        white-space: nowrap;
    }

    .items-table td {
        padding: 10px 12px;
        border-bottom: 1px solid #f1f5f9;
        vertical-align: middle;
        font-size: 13.5px;
    }

    .items-table tr:hover td {
        background: #f8fafc;
    }

    .items-table input {
        width: 100%;
        min-height: 36px;
        padding: 6px 10px;
        border: 1px solid #e2e8f0;
        border-radius: 6px;
        font-size: 13px;
        color: #0f172a;
        background: #ffffff;
        outline: none;
    }
    .items-table input:focus {
        border-color: #3b82f6;
        box-shadow: 0 0 0 2px #dbeafe;
    }

    .items-table .col-pos { width: 36px; text-align: center; color: #64748b; font-weight: 700; }
    .items-table .col-file { width: 140px; }
    .items-table .col-particular { min-width: 160px; }
    .items-table .col-unique { width: 120px; }
    .items-table .col-qty { width: 65px; }
    .items-table .col-desc { min-width: 160px; }
    .items-table .col-remarks { width: 130px; }
    .items-table .col-source { width: 190px; min-width: 160px; }
    .item-source-cell { display: flex; flex-direction: column; align-items: flex-start; gap: 5px; }
    .item-source-file { max-width: 180px; color: #64748b; font-size: 10px; overflow-wrap: anywhere; }
    .items-table .col-action { width: 36px; text-align: center; }

    .file-attachment-pill {
        display: inline-flex;
        align-items: center;
        gap: 5px;
        max-width: 130px;
        padding: 3px 6px;
        background: #f1f5f9;
        border-radius: 6px;
        font-size: 11px;
        color: #475569;
        white-space: nowrap;
        overflow: hidden;
        text-overflow: ellipsis;
    }

    /* ==============================
       TRANSMITTAL DETAILS FORM
    ============================== */
    .fields-grid-2 {
        display: grid;
        grid-template-columns: repeat(2, minmax(0, 1fr));
        gap: 16px;
        margin-bottom: 16px;
    }

    .field-group {
        display: flex;
        flex-direction: column;
        gap: 6px;
    }

    .field-label-row {
        display: flex;
        align-items: center;
        justify-content: space-between;
    }

    .field-label {
        font-size: 12px;
        font-weight: 700;
        color: #334155;
    }

    .field-label .required {
        color: #dc2626;
    }

    .field-input {
        width: 100%;
        min-height: 40px;
        padding: 8px 12px;
        border: 1px solid #dbe3ef;
        border-radius: 8px;
        font-size: 13px;
        color: #0f172a;
        background: #ffffff;
        outline: none;
        transition: border-color .15s ease, box-shadow .15s ease;
    }

    .field-input:focus {
        border-color: #3b82f6;
        box-shadow: 0 0 0 3px #dbeafe;
    }

    /* ==============================
       CONFIRMATION FOOTER
    ============================== */
    .confirmation-banner {
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 16px;
        margin-top: 24px;
        padding: 18px 24px;
        background: #f8fafc;
        border: 1px solid #e2e8f0;
        border-radius: 12px;
    }

    .confirmation-notice {
        display: flex;
        align-items: center;
        gap: 10px;
        color: #475569;
        font-size: 12px;
    }

    .confirmation-actions {
        display: flex;
        align-items: center;
        gap: 10px;
        flex-shrink: 0;
    }

    .btn-submit-main {
        display: inline-flex;
        align-items: center;
        gap: 8px;
        min-height: 42px;
        padding: 10px 22px;
        background: #2563eb;
        color: #ffffff;
        border: none;
        border-radius: 9px;
        font-size: 13px;
        font-weight: 700;
        cursor: pointer;
        box-shadow: 0 2px 4px rgba(37, 99, 235, 0.2);
        transition: all .15s ease;
    }
    .btn-submit-main:hover {
        background: #1d4ed8;
        transform: translateY(-1px);
        box-shadow: 0 4px 8px rgba(37, 99, 235, 0.3);
    }
    .btn-submit-main:disabled {
        opacity: .65;
        cursor: wait;
        transform: none;
        box-shadow: none;
    }

    /* ==============================
       MODALS: CAMERA & DOC MGMT
    ============================== */
    .smart-modal-backdrop {
        position: fixed;
        inset: 0;
        z-index: 9999;
        display: flex;
        align-items: center;
        justify-content: center;
        background: rgba(15, 23, 42, 0.65);
        backdrop-filter: blur(4px);
        padding: 20px;
    }

    .smart-modal {
        background: #ffffff;
        border-radius: 16px;
        width: 100%;
        max-width: 650px;
        max-height: 90vh;
        overflow-y: auto;
        box-shadow: 0 20px 25px -5px rgba(0, 0, 0, 0.1), 0 8px 10px -6px rgba(0, 0, 0, 0.1);
        border: 1px solid #cbd5e1;
    }

    .smart-modal-header {
        display: flex;
        align-items: center;
        justify-content: space-between;
        padding: 16px 20px;
        border-bottom: 1px solid #e2e8f0;
    }

    .smart-modal-header h3 {
        margin: 0;
        color: #0f172a;
        font-size: 16px;
        font-weight: 700;
    }

    .smart-modal-body {
        padding: 20px;
    }

    .smart-modal-footer {
        display: flex;
        align-items: center;
        justify-content: flex-end;
        gap: 10px;
        padding: 14px 20px;
        border-top: 1px solid #e2e8f0;
        background: #f8fafc;
        border-bottom-left-radius: 16px;
        border-bottom-right-radius: 16px;
    }

    .camera-preview-wrapper {
        position: relative;
        width: 100%;
        height: 340px;
        background: #0f172a;
        border-radius: 10px;
        overflow: hidden;
        display: flex;
        align-items: center;
        justify-content: center;
    }

    .camera-video {
        width: 100%;
        height: 100%;
        object-fit: cover;
    }

    .camera-canvas {
        display: none;
    }

    /* Responsive */
    @media (max-width: 1100px) {
        .fields-grid-2 {
            grid-template-columns: minmax(0, 1fr);
        }
        .smart-upload-heading {
            flex-direction: column;
            align-items: flex-start;
            padding: 18px;
        }
        .confirmation-banner {
            flex-direction: column;
            align-items: flex-start;
        }
        .confirmation-actions {
            width: 100%;
            justify-content: flex-end;
        }
        .smart-upload-workspace > .panel-section-title {
            align-items: stretch;
            flex-direction: column;
            gap: 10px;
            width: 100%;
            min-width: 0;
        }
        .smart-upload-workspace > .panel-section-title > div:first-child {
            min-width: 0;
        }
        .smart-toolbar {
            width: 100%;
        }
        .smart-upload-container .smart-panel,
        .smart-upload-container .panel-section-title {
            min-width: 0;
        }
        .smart-panel {
            padding: 18px;
        }
    }

    @media (max-width: 520px) {
        .smart-upload-heading {
            padding: 16px;
            border-radius: 12px;
        }
        .smart-panel {
            padding: 14px;
            border-radius: 12px;
        }
        .smart-upload-title h1 {
            font-size: 23px;
        }
        .smart-toolbar {
            gap: 6px;
        }
        .smart-toolbar .btn-toolbar {
            flex-direction: column;
            gap: 3px;
            min-height: 48px;
            padding: 5px 3px;
            white-space: normal;
            text-align: center;
            line-height: 1.15;
        }
    }
</style>

<div class="smart-upload-container">

    {{-- HEADER --}}
    <div class="smart-upload-heading">
        <div class="smart-upload-title">
            <h1>Smart Upload</h1>
            <p class="muted">
                Upload or drag multiple documents, run OCR classification, detect metadata &amp; duplicates, auto-populate the items list, and review before creating your draft.
            </p>
        </div>

        <div class="smart-upload-heading-actions">
            <a class="smart-upload-close" href="{{ route('transmittals.index') }}" aria-label="Close Smart Upload" title="Close">
                &times;
            </a>
        </div>
    </div>

    {{-- FORM --}}
    <form
        method="POST"
        action="{{ route('transmittals.smart-upload.store') }}"
        enctype="multipart/form-data"
        id="smart-upload-form"
        data-upload-start-url="{{ route('transmittals.uploads.start') }}"
        data-upload-max-bytes="{{ config('ordo.upload.max_bytes') }}"
        data-chunk-bytes="{{ config('ordo.upload.chunk_bytes') }}"
        data-upload-analyze-url="{{ url('/transmittal/uploads') }}"
        data-analyze-url="{{ route('transmittals.analyze') }}"
        data-max-ocr-files="{{ config('ordo.ocr.max_files', 50) }}"
    >
        @csrf

        {{-- SECTION 1: UPLOAD & DROPZONE --}}
        <section class="smart-panel smart-upload-workspace">
            <div class="panel-section-title">
                <div>
                    <h2>Upload Documents</h2>
                    <p>Select multiple files, drag and drop documents, capture a photo, or choose from Record Management.</p>
                </div>

                <div class="smart-toolbar">
                    <button type="button" class="btn-toolbar btn-toolbar-primary" id="btn-browse-trigger">
                        Browse Multiple Files
                    </button>
                    <button type="button" class="btn-toolbar btn-toolbar-outline" id="btn-camera-trigger">
                        Take a Photo
                    </button>
                    <button type="button" class="btn-toolbar btn-toolbar-purple" id="btn-docmgmt-trigger">
                        Record Management
                    </button>
                    <button type="button" class="btn-toolbar btn-toolbar-outline" id="btn-reanalyze" style="display: none;">
                        Re-analyze OCR
                    </button>
                    <button type="button" class="btn-toolbar btn-toolbar-danger" id="btn-clear-all" style="display: none;">
                        Clear All
                    </button>
                </div>
            </div>

            {{-- PERSISTENT MULTI-FILE DROP ZONE --}}
            <label class="smart-drop-zone" id="smart-dropzone" for="smart-document-input">
                <strong>Drag &amp; drop your files here (Multiple Files Supported)</strong>
                <span class="drop-hint">or <u>browse from your device</u> · Drop additional files anytime</span>
                <small class="drop-limits">
                    PDF, JPG, PNG, TIFF, DOC/DOCX · Up to {{ number_format(config('ordo.upload.max_bytes') / 1048576) }} MB per file · Up to {{ number_format(config('ordo.ocr.max_files', 50)) }} files per OCR batch
                </small>

                <input
                    type="file"
                    name="documents[]"
                    id="smart-document-input"
                    multiple
                    accept=".pdf,.jpg,.jpeg,.png,.tif,.tiff,.doc,.docx,.txt"
                    data-upload-max-bytes="{{ config('ordo.upload.max_bytes') }}"
                >
            </label>
            <input type="file" id="smart-zip-input" accept=".zip,application/zip,application/x-zip-compressed" hidden>

            {{-- PROGRESS TRACKER --}}
            <div class="progress-container" id="upload-progress-container" style="display: none;">
                <div class="progress-header">
                    <span id="progress-title">Uploading &amp; Analyzing files...</span>
                    <span id="progress-percentage">0%</span>
                </div>
                <div class="progress-track">
                    <div class="progress-fill" id="progress-fill"></div>
                </div>
                <div class="progress-status-msg" id="progress-status-msg">
                    Reading documents and extracting metadata with OCR...
                </div>
            </div>

            {{-- UPLOADED FILES QUEUE --}}
            <div id="smart-queue-container" style="display: none; margin-top: 20px;">
                <div style="display: flex; align-items: center; justify-content: space-between; margin-bottom: 8px;">
                    <span style="font-size: 13px; font-weight: 700; color: #1e293b;">
                        Attached Documents (<span id="queue-count">0</span>)
                    </span>
                    <span style="font-size: 11px; color: #64748b;">
                        Categorize each document or verify detected types
                    </span>
                </div>

                <div class="files-queue-list" id="files-queue-list"></div>
            </div>
        </section>

        {{-- SECTION 2: AUTO-CREATED LIST OF ITEMS TABLE --}}
        <section class="smart-panel" id="smart-items-section" style="display: none;">
            <div class="panel-section-title">
                <div>
                    <h2>List of Items (Auto-created from Documents)</h2>
                    <p>One row auto-created per detected document. You can edit every field, add custom items, or remove rows.</p>
                </div>
                <button type="button" class="btn-toolbar btn-toolbar-outline" id="btn-add-item-row">
                    + Add Item Row
                </button>
            </div>

            <div class="items-table-wrapper">
                <table class="items-table" id="smart-items-table">
                    <thead>
                        <tr>
                            <th class="col-pos">#</th>
                            <th class="col-file">Attached Document</th>
                            <th class="col-particular">Particular / Title <span class="required" style="color: #dc2626;">*</span></th>
                            <th class="col-unique">Unique ID / Ref</th>
                            <th class="col-qty">Qty</th>
                            <th class="col-desc">Description</th>
                            <th class="col-remarks">Remarks</th>
                            <th class="col-source">Source</th>
                            <th class="col-action"></th>
                        </tr>
                    </thead>
                    <tbody id="smart-items-tbody">
                        {{-- Items rows dynamically injected here --}}
                    </tbody>
                </table>
            </div>
        </section>

        {{-- SECTION 3: TRANSMITTAL DETAILS & ROUTING (REVIEW SCREEN) --}}
        <section class="smart-panel" id="smart-details-section" style="display: none;">
            <div class="panel-section-title">
                <div>
                    <h2>Transmittal Header &amp; Recipient Review</h2>
                    <p>OCR extracted details are editable and tagged with confidence/source labels.</p>
                </div>
            </div>

            <div class="fields-grid-2">
                {{-- Subject --}}
                <div class="field-group">
                    <div class="field-label-row">
                        <label class="field-label" for="subject-field">
                            Subject <span class="required">*</span>
                        </label>
                        <span class="badge-confidence review" id="badge-subject">Review Required</span>
                    </div>
                    <input
                        class="field-input"
                        name="subject"
                        id="subject-field"
                        value="{{ old('subject', '') }}"
                        required
                        maxlength="200"
                        placeholder="e.g. Architectural Drawing Set for Submittal"
                    >
                </div>

                {{-- External Reference --}}
                <div class="field-group">
                    <div class="field-label-row">
                        <label class="field-label" for="reference-field">
                            Document Reference / Control No.
                        </label>
                        <span class="badge-confidence review" id="badge-reference">Review Required</span>
                    </div>
                    <input
                        class="field-input"
                        name="external_reference"
                        id="reference-field"
                        value="{{ old('external_reference', '') }}"
                        maxlength="120"
                        placeholder="e.g. DWG-2026-001"
                    >
                </div>
            </div>

            <div class="fields-grid-2">
                {{-- Related Company --}}
                <div class="field-group">
                    <div class="field-label-row">
                        <label class="field-label" for="company-field">
                            Company / Client / Organization
                        </label>
                        <span class="badge-confidence review" id="badge-company">Review Required</span>
                    </div>
                    <input
                        class="field-input"
                        name="related_company"
                        id="company-field"
                        value="{{ old('related_company', '') }}"
                        maxlength="200"
                        placeholder="e.g. Acme Construction Corp"
                    >
                </div>

                {{-- Delivery Address --}}
                <div class="field-group">
                    <div class="field-label-row">
                        <label class="field-label" for="address-field">
                            Delivery Address / Location
                        </label>
                        <span class="badge-confidence review" id="badge-address">Review Required</span>
                    </div>
                    <input
                        class="field-input"
                        name="recipient_address"
                        id="address-field"
                        value="{{ old('recipient_address', '') }}"
                        maxlength="500"
                        placeholder="e.g. 100 Main Street, Suite 400"
                    >
                </div>
            </div>

            <div class="fields-grid-2">
                {{-- Recipient Name --}}
                <div class="field-group">
                    <div class="field-label-row">
                        <label class="field-label" for="recipient-name-field">
                            Recipient Attention Name
                        </label>
                        <span class="badge-confidence review" id="badge-recipient-name">Review Required</span>
                    </div>
                    <input
                        class="field-input"
                        name="recipient_name"
                        id="recipient-name-field"
                        value="{{ old('recipient_name', '') }}"
                        maxlength="160"
                        placeholder="e.g. Engr. John Miller"
                    >
                </div>

                {{-- Recipient Email --}}
                <div class="field-group">
                    <div class="field-label-row">
                        <label class="field-label" for="recipient-email-field">
                            Recipient Email Address
                        </label>
                        <span class="badge-confidence review" id="badge-recipient-email">Review Required</span>
                    </div>
                    <input
                        class="field-input"
                        name="recipient_email"
                        id="recipient-email-field"
                        type="email"
                        value="{{ old('recipient_email', '') }}"
                        maxlength="254"
                        placeholder="e.g. john.miller@example.com"
                    >
                </div>
            </div>

            <div class="fields-grid-2">
                {{-- Transmittal Date --}}
                <div class="field-group">
                    <div class="field-label-row">
                        <label class="field-label" for="date-field">
                            Transmittal Date
                        </label>
                        <span class="badge-confidence autofilled" id="badge-date">Default date</span>
                    </div>
                    <input
                        class="field-input"
                        type="date"
                        name="transmittal_date"
                        id="date-field"
                        value="{{ old('transmittal_date', now()->toDateString()) }}"
                    >
                </div>

                {{-- Purpose / Remarks --}}
                <div class="field-group">
                    <div class="field-label-row">
                        <label class="field-label" for="purpose-field">
                            Purpose / Transmittal Instructions
                        </label>
                        <span class="badge-confidence autofilled">Default</span>
                    </div>
                    <input
                        class="field-input"
                        name="purpose"
                        id="purpose-field"
                        value="{{ old('purpose', 'For review, approval, and official record.') }}"
                        maxlength="500"
                        placeholder="e.g. For your review and approval"
                    >
                </div>
            </div>
        </section>

        {{-- SECTION 4: CONFIRMATION & CREATE DRAFT / TRN --}}
        <div class="confirmation-banner" id="smart-confirmation-section" style="display: none;">
            <div class="confirmation-notice">
                <div>
                    <strong style="color: #0f172a; font-size: 13px;">Ready to create transmittal?</strong>
                    <div style="font-size: 11px; color: #64748b; margin-top: 2px;">
                        Only after confirmation will the working draft and permanent tracking number (TRN) be generated.
                    </div>
                </div>
            </div>

            <div class="confirmation-actions">
                <a class="btn-action" href="{{ route('transmittals.index') }}">
                    Cancel
                </a>
                <button type="submit" class="btn-submit-main" id="btn-submit-draft">
                    Confirm &amp; Create Working Draft (TRN) →
                </button>
            </div>
        </div>
    </form>
</div>

{{-- MODAL 1: CAMERA CAPTURE --}}
<div class="smart-modal-backdrop" id="camera-modal" style="display: none;">
    <div class="smart-modal">
        <div class="smart-modal-header">
            <h3>Take a Photo / Document Scanner</h3>
            <button type="button" class="btn-remove-file" id="btn-close-camera">&times;</button>
        </div>
        <div class="smart-modal-body">
            <div class="camera-preview-wrapper">
                <video class="camera-video" id="camera-video" autoplay playsinline></video>
                <canvas class="camera-canvas" id="camera-canvas"></canvas>
            </div>
            <p id="camera-status" style="margin: 10px 0 0; font-size: 12px; color: #64748b; text-align: center;">
                Position your document clearly within frame, then click Capture Photo.
            </p>
        </div>
        <div class="smart-modal-footer">
            <button type="button" class="btn-action" id="btn-switch-camera">Flip Camera</button>
            <button type="button" class="btn-action" id="btn-cancel-camera">Cancel</button>
            <button type="button" class="btn-toolbar btn-toolbar-primary" id="btn-snap-photo">Capture Photo</button>
            <button type="button" class="btn-toolbar btn-toolbar-primary" id="btn-use-photo" style="display: none;">Use Photo</button>
        </div>
    </div>
</div>

{{-- MODAL 2: RECORD MANAGEMENT PICKER --}}
<div class="smart-modal-backdrop" id="docmgmt-modal" style="display: none;">
    <div class="smart-modal" style="max-width: 960px; width: 95%;">
        <div class="smart-modal-header">
            <h3>Select from Record Management</h3>
            <button type="button" class="btn-remove-file" id="btn-close-docmgmt">&times;</button>
        </div>
        <div class="smart-modal-body">
            <div style="margin-bottom: 14px;">
                <input
                    type="text"
                    id="docmgmt-search"
                    class="field-input"
                    placeholder="Search records by Record ID, title, filename, company, classification, or index..."
                >
            </div>

            <div style="max-height: 380px; overflow-y: auto; border: 1px solid #e2e8f0; border-radius: 8px;">
                <table class="items-table" id="docmgmt-table">
                    <thead>
                        <tr>
                            <th style="width: 30px;"></th>
                            <th>Record ID</th>
                            <th>Document / File</th>
                            <th>Company</th>
                            <th>Classification / Index</th>
                            <th>Size</th>
                            <th style="width: 76px;">Action</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($recordManagementFiles ?? [] as $rec)
                            <tr class="docmgmt-row"
                                data-search="{{ strtolower(trim(($rec['record_number'] ?? '').' '.($rec['title'] ?? '').' '.($rec['original_name'] ?? '').' '.($rec['company_name'] ?? '').' '.($rec['classification_label'] ?? '').' '.($rec['index_label'] ?? '').' '.($rec['external_reference'] ?? ''))) }}">
                                <td>
                                    <input type="checkbox"
                                           class="docmgmt-checkbox"
                                           value="{{ $rec['record_id'] }}"
                                           data-record-id="{{ $rec['record_id'] }}"
                                           data-file-id="{{ $rec['file_id'] }}"
                                           data-record-number="{{ $rec['record_number'] }}"
                                           data-doc-title="{{ $rec['title'] }}"
                                           data-doc-name="{{ $rec['original_name'] }}"
                                           data-doc-company="{{ $rec['company_name'] }}"
                                           data-doc-ref="{{ $rec['external_reference'] }}"
                                           data-doc-size="{{ $rec['size_bytes'] }}"
                                           data-doc-mime="{{ $rec['mime_type'] }}"
                                           data-doc-preview="{{ $rec['preview_url'] }}">
                                </td>
                                <td><span style="font-family: monospace; font-size: 11px; font-weight: 600; color: #1d4ed8;">{{ $rec['record_number'] }}</span></td>
                                <td>
                                    <strong>{{ $rec['title'] }}</strong>
                                    <div style="font-size: 11px; color: #64748b;">{{ $rec['original_name'] }}</div>
                                </td>
                                <td style="font-size: 12px;">{{ $rec['company_name'] ?: '—' }}</td>
                                <td style="font-size: 11px; color: #475569;">
                                    <div>{{ $rec['classification_label'] ?: '—' }}</div>
                                    <div style="color: #64748b;">{{ $rec['index_label'] ?: '' }}</div>
                                </td>
                                <td style="white-space: nowrap; font-size: 12px;">{{ $rec['size_formatted'] }}</td>
                                <td>
                                    <button type="button"
                                            class="btn-action btn-view-record-doc"
                                            data-preview-url="{{ $rec['preview_url'] }}"
                                            data-preview-title="{{ $rec['title'] }} ({{ $rec['original_name'] }})"
                                            style="padding: 4px 10px; font-size: 12px;">
                                        View
                                    </button>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="7" style="text-align: center; padding: 24px; color: #94a3b8;">
                                    No filed records available in Record Management.
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
        <div class="smart-modal-footer">
            <button type="button" class="btn-action" id="btn-cancel-docmgmt">Close</button>
            <button type="button" class="btn-toolbar btn-toolbar-primary" id="btn-apply-docmgmt">Attach Selected to Transmittal</button>
        </div>
    </div>
</div>

{{-- MODAL 3: INLINE RECORD DOCUMENT VIEWER --}}
<div class="smart-modal-backdrop" id="record-doc-preview-modal" style="display: none; z-index: 10050;">
    <div class="smart-modal" style="max-width: 1100px; width: 95%; height: 90vh; display: flex; flex-direction: column;">
        <div class="smart-modal-header">
            <h3 id="record-doc-preview-title" style="margin: 0; font-size: 15px;">Document Preview</h3>
            <div style="display: flex; align-items: center; gap: 8px;">
                <a id="record-doc-preview-open" href="#" target="_blank" rel="noopener" class="btn-action" style="text-decoration: none; padding: 4px 10px; font-size: 12px;">Open in New Tab</a>
                <button type="button" class="btn-remove-file" id="btn-close-record-preview">&times;</button>
            </div>
        </div>
        <div class="smart-modal-body" style="flex: 1; padding: 0; overflow: hidden; background: #f1f5f9;">
            <iframe id="record-doc-preview-frame" src="about:blank" title="Record Document Preview" style="width: 100%; height: 100%; border: 0; background: #fff;"></iframe>
        </div>
    </div>
</div>

{{-- MODAL 3: IN-SYSTEM COMPRESSION CONFIRMATION MODAL --}}
<div class="smart-modal-backdrop" id="compress-modal" style="display: none; z-index: 9999;">
    <div class="smart-modal" style="max-width: 520px; border-radius: 12px; box-shadow: 0 20px 25px -5px rgba(0, 0, 0, 0.1), 0 10px 10px -5px rgba(0, 0, 0, 0.04);">
        <div class="smart-modal-header" style="border-bottom: 1px solid #fee2e2; background: #fff5f5; border-top-left-radius: 12px; border-top-right-radius: 12px; padding: 16px 20px;">
            <div style="display: flex; align-items: center; gap: 10px;">
                <h3 style="margin: 0; color: #991b1b; font-size: 16px; font-weight: 700;">File Exceeds Size Limit</h3>
            </div>
            <button type="button" class="btn-remove-file" id="btn-close-compress-modal" style="font-size: 18px;">&times;</button>
        </div>
        <div class="smart-modal-body" style="padding: 20px;">
            <p style="font-size: 14px; color: #374151; margin-top: 0; margin-bottom: 12px; line-height: 1.5;">
                The file you selected exceeds the maximum upload limit of <strong>50 MB</strong>:
            </p>
            <div style="background: #f8fafc; border: 1px solid #e2e8f0; border-radius: 8px; padding: 12px 14px; margin-bottom: 16px;">
                <div id="compress-modal-filename" style="font-weight: 600; color: #0f172a; font-size: 13.5px; word-break: break-all;"></div>
                <div id="compress-modal-filesize" style="font-size: 12px; color: #dc2626; font-weight: 600; margin-top: 4px;"></div>
            </div>
            <div id="compress-modal-offer" style="font-size: 13px; color: #475569; background: #eff6ff; border: 1px solid #bfdbfe; border-radius: 8px; padding: 12px; line-height: 1.45;">
                <strong style="color: #1d4ed8; display: block; margin-bottom: 4px;">Direct In-System Compression Available</strong>
                Would you like the system to automatically compress this file to fit within the 50 MB limit and proceed with the upload, or upload a compressed ZIP archive instead?
            </div>
            <div id="compress-modal-cannot-compress" style="display: none; font-size: 13px; color: #991b1b; background: #fef2f2; border: 1px solid #fecaca; border-radius: 8px; padding: 12px; line-height: 1.45;">
                This document exceeds 50 MB. You can use Compress &amp; Upload to reduce it automatically or upload it as a compressed ZIP archive.
            </div>
            <div id="compress-modal-loading" style="display: none; text-align: center; padding: 16px 0;">
                <div style="display: inline-block; width: 24px; height: 24px; border: 3px solid #bfdbfe; border-top-color: #2563eb; border-radius: 50%; animation: spin 0.8s linear infinite;"></div>
                <p style="margin: 8px 0 0; font-size: 13px; color: #2563eb; font-weight: 600;">Compressing file in-system, please wait...</p>
            </div>
        </div>
        <div class="smart-modal-footer" style="padding: 14px 20px; border-top: 1px solid #f1f5f9; background: #f8fafc; border-bottom-left-radius: 12px; border-bottom-right-radius: 12px; display: flex; flex-wrap: wrap; justify-content: flex-end; gap: 10px;">
            <button type="button" class="btn-action" id="btn-cancel-compress" style="padding: 8px 16px; font-size: 13px; font-weight: 600; border: 1px solid #cbd5e1; background: #ffffff; border-radius: 6px; cursor: pointer;">Cancel</button>
            <button type="button" class="btn-action" id="btn-upload-zip-modal" style="padding: 8px 16px; font-size: 13px; font-weight: 600; border: 1px solid #93c5fd; background: #eff6ff; color: #1d4ed8; border-radius: 6px; cursor: pointer;">Upload Compressed ZIP</button>
            <button type="button" class="btn-toolbar btn-toolbar-primary" id="btn-confirm-compress" style="padding: 8px 18px; font-size: 13px; font-weight: 600; border-radius: 6px; background: #2563eb; color: #ffffff; border: none; cursor: pointer;">Compress &amp; Upload</button>
        </div>
    </div>
</div>

{{-- JAVASCRIPT LOGIC --}}
<script>
document.addEventListener('DOMContentLoaded', function () {
    const form = document.getElementById('smart-upload-form');
    const fileInput = document.getElementById('smart-document-input');
    const zipInput = document.getElementById('smart-zip-input');
    const dropZone = document.getElementById('smart-dropzone');
    const browseTrigger = document.getElementById('btn-browse-trigger');
    const cameraTrigger = document.getElementById('btn-camera-trigger');
    const docmgmtTrigger = document.getElementById('btn-docmgmt-trigger');
    const reanalyzeBtn = document.getElementById('btn-reanalyze');
    const clearAllBtn = document.getElementById('btn-clear-all');

    const progressContainer = document.getElementById('upload-progress-container');
    const progressFill = document.getElementById('progress-fill');
    const progressPercentage = document.getElementById('progress-percentage');
    const progressTitle = document.getElementById('progress-title');
    const progressStatusMsg = document.getElementById('progress-status-msg');

    const queueContainer = document.getElementById('smart-queue-container');
    const queueList = document.getElementById('files-queue-list');
    const queueCount = document.getElementById('queue-count');

    const itemsSection = document.getElementById('smart-items-section');
    const itemsTbody = document.getElementById('smart-items-tbody');
    const addItemBtn = document.getElementById('btn-add-item-row');

    const detailsSection = document.getElementById('smart-details-section');
    const confirmationSection = document.getElementById('smart-confirmation-section');
    const submitDraftBtn = document.getElementById('btn-submit-draft');

    // Header inputs
    const subjectInput = document.getElementById('subject-field');
    const referenceInput = document.getElementById('reference-field');
    const companyInput = document.getElementById('company-field');
    const addressInput = document.getElementById('address-field');
    const recipientNameInput = document.getElementById('recipient-name-field');
    const recipientEmailInput = document.getElementById('recipient-email-field');

    // Badges
    const badgeSubject = document.getElementById('badge-subject');
    const badgeReference = document.getElementById('badge-reference');
    const badgeCompany = document.getElementById('badge-company');
    const badgeAddress = document.getElementById('badge-address');
    const badgeRecipientName = document.getElementById('badge-recipient-name');
    const badgeRecipientEmail = document.getElementById('badge-recipient-email');

    // Modals
    const cameraModal = document.getElementById('camera-modal');
    const cameraVideo = document.getElementById('camera-video');
    const cameraCanvas = document.getElementById('camera-canvas');
    const cameraStatus = document.getElementById('camera-status');
    const btnSnapPhoto = document.getElementById('btn-snap-photo');
    const btnUsePhoto = document.getElementById('btn-use-photo');
    const btnSwitchCamera = document.getElementById('btn-switch-camera');
    const btnCloseCamera = document.getElementById('btn-close-camera');
    const btnCancelCamera = document.getElementById('btn-cancel-camera');

    const docmgmtModal = document.getElementById('docmgmt-modal');
    const docmgmtSearch = document.getElementById('docmgmt-search');
    const btnCloseDocmgmt = document.getElementById('btn-close-docmgmt');
    const btnCancelDocmgmt = document.getElementById('btn-cancel-docmgmt');
    const btnApplyDocmgmt = document.getElementById('btn-apply-docmgmt');

    // State
    let selectedFiles = []; // Array of File objects + metadata
    let cameraStream = null;
    let cameraFacingMode = 'environment';
    let capturedPhotoBlob = null;
    let isAnalyzing = false;

    const csrfToken = document.querySelector('meta[name="csrf-token"]')?.content || '';
    const uploadChunkBytes = Number(form.dataset.chunkBytes || 5242880);
    const maxOcrFiles = Number(form.dataset.maxOcrFiles || 50);
    const maxUploadBytes = Number(form.dataset.uploadMaxBytes || 52428800);
    const analyzeUrl = form.dataset.analyzeUrl || '/transmittal/analyze';
    const uploadStartUrl = form.dataset.uploadStartUrl || '/transmittal/uploads';

    /* ============================================================
       1. MULTI-FILE QUEUE & ACCUMULATION
    ============================================================ */
    function syncInputFiles() {
        const transfer = new DataTransfer();
        selectedFiles.forEach(function (item) {
            if (!item.fromRecordManagement && item.file instanceof File) {
                transfer.items.add(item.file);
            }
        });
        fileInput.files = transfer.files;
    }

    async function compressImageFile(file, maxBytes) {
        return new Promise(function (resolve) {
            if (!file.type.startsWith('image/')) {
                resolve(file);
                return;
            }
            const reader = new FileReader();
            reader.readAsDataURL(file);
            reader.onload = function (event) {
                const img = new Image();
                img.src = event.target.result;
                img.onload = function () {
                    const canvas = document.createElement('canvas');
                    let width = img.width;
                    let height = img.height;
                    const maxDim = 2400;
                    if (width > maxDim || height > maxDim) {
                        if (width > height) {
                            height = Math.round((height * maxDim) / width);
                            width = maxDim;
                        } else {
                            width = Math.round((width * maxDim) / height);
                            height = maxDim;
                        }
                    }
                    canvas.width = width;
                    canvas.height = height;
                    const ctx = canvas.getContext('2d');
                    ctx.drawImage(img, 0, 0, width, height);

                    let quality = 0.85;
                    function attemptCompress() {
                        canvas.toBlob(function (blob) {
                            if (!blob) {
                                resolve(file);
                                return;
                            }
                            if (blob.size <= maxBytes || quality <= 0.3) {
                                const compressedFile = new File([blob], file.name.replace(/\.[^/.]+$/, '.jpg'), {
                                    type: 'image/jpeg',
                                    lastModified: Date.now()
                                });
                                resolve(compressedFile);
                            } else {
                                quality -= 0.15;
                                attemptCompress();
                            }
                        }, 'image/jpeg', quality);
                    }
                    attemptCompress();
                };
                img.onerror = function () {
                    resolve(file);
                };
            };
            reader.onerror = function () {
                resolve(file);
            };
        });
    }

    async function compressOversizedFile(file, maxBytes) {
        let compressionError = null;
        if (window.ORDOFileTools && typeof window.ORDOFileTools.compress === 'function') {
            try {
                const compressedByTool = await window.ORDOFileTools.compress(file, maxBytes);
                if (compressedByTool && compressedByTool.size <= maxBytes) {
                    return compressedByTool;
                }
            } catch (error) {
                compressionError = error;
            }
        }

        const ext = (file.name.split('.').pop() || '').toLowerCase();
        const isImage = file.type.startsWith('image/') || ['jpg', 'jpeg', 'png', 'tif', 'tiff'].includes(ext);
        const isPdf = file.type === 'application/pdf' || ext === 'pdf';
        if (isImage) {
            const imgCompressed = await compressImageFile(file, maxBytes);
            if (imgCompressed && imgCompressed.size <= maxBytes) {
                return imgCompressed;
            }
        }

        if (compressionError instanceof Error) throw compressionError;
        if (isPdf) throw new Error('This PDF could not be compressed in the browser. Choose a smaller or unencrypted PDF.');
        if (isImage) throw new Error('The image could not be reduced below the maximum while keeping it readable.');
        throw new Error('Automatic compression is available for PDF and image files. This file type must be reduced with another tool.');
    }

    // Compression Modal Elements
    const compressModal = document.getElementById('compress-modal');
    const compressModalFilename = document.getElementById('compress-modal-filename');
    const compressModalFilesize = document.getElementById('compress-modal-filesize');
    const compressModalOffer = document.getElementById('compress-modal-offer');
    const compressModalCannotCompress = document.getElementById('compress-modal-cannot-compress');
    const compressModalLoading = document.getElementById('compress-modal-loading');
    const btnCloseCompressModal = document.getElementById('btn-close-compress-modal');
    const btnCancelCompress = document.getElementById('btn-cancel-compress');
    const btnUploadZipModal = document.getElementById('btn-upload-zip-modal');
    const btnConfirmCompress = document.getElementById('btn-confirm-compress');

    function promptOversizeCompression(file) {
        return new Promise(function (resolve) {
            if (!compressModal) {
                resolve({ shouldCompress: false });
                return;
            }

            const fileMb = (file.size / (1024 * 1024)).toFixed(1);
            const limitMb = Math.round(maxUploadBytes / (1024 * 1024));

            compressModalFilename.textContent = file.name;
            compressModalFilesize.textContent = `Current size: ${fileMb} MB (Limit: ${limitMb} MB)`;

            compressModalOffer.style.display = 'block';
            compressModalCannotCompress.style.display = 'none';
            btnConfirmCompress.style.display = 'inline-flex';
            btnConfirmCompress.textContent = 'Compress & Upload';
            if (btnUploadZipModal) btnUploadZipModal.style.display = 'inline-flex';

            compressModalLoading.style.display = 'none';
            compressModal.style.display = 'flex';

            function cleanup() {
                compressModal.style.display = 'none';
                compressModalLoading.style.display = 'none';
                btnConfirmCompress.removeEventListener('click', onConfirm);
                btnCancelCompress.removeEventListener('click', onCancel);
                btnCloseCompressModal.removeEventListener('click', onCancel);
                if (btnUploadZipModal) btnUploadZipModal.removeEventListener('click', onZip);
            }

            function onConfirm() {
                compressModalOffer.style.display = 'none';
                compressModalLoading.style.display = 'block';
                btnConfirmCompress.disabled = true;
                btnCancelCompress.disabled = true;
                if (btnUploadZipModal) btnUploadZipModal.disabled = true;
                setTimeout(function () {
                    btnConfirmCompress.disabled = false;
                    btnCancelCompress.disabled = false;
                    if (btnUploadZipModal) btnUploadZipModal.disabled = false;
                    cleanup();
                    resolve({ shouldCompress: true });
                }, 300);
            }

            function onZip() {
                cleanup();
                resolve({ shouldCompress: false, openZip: true });
            }

            function onCancel() {
                cleanup();
                resolve({ shouldCompress: false, cancelled: true });
            }

            btnConfirmCompress.addEventListener('click', onConfirm);
            btnCancelCompress.addEventListener('click', onCancel);
            btnCloseCompressModal.addEventListener('click', onCancel);
            if (btnUploadZipModal) btnUploadZipModal.addEventListener('click', onZip);
        });
    }

    async function addFiles(files) {
        if (!files || files.length === 0) return;

        let rejectedOversize = [];
        let rejectedMaxCount = false;
        let hasNew = false;

        for (let i = 0; i < files.length; i++) {
            let file = files[i];

            // If a file exceeds size limit, prompt user with error and in-system compression option
            if (file.size > maxUploadBytes) {
                const choice = await promptOversizeCompression(file);
                if (choice.openZip) {
                    zipInput?.click();
                    continue;
                }
                if (choice.shouldCompress) {
                    const compressed = await compressOversizedFile(file, maxUploadBytes);
                    if (compressed && compressed.size <= maxUploadBytes) {
                        file = compressed;
                    }
                } else if (choice.cancelled) {
                    continue;
                }
            }

            // Check file size limit
            if (file.size > maxUploadBytes) {
                const maxMb = Math.round(maxUploadBytes / (1024 * 1024));
                rejectedOversize.push(`${file.name} (${(file.size / (1024 * 1024)).toFixed(1)} MB exceeds ${maxMb} MB limit)`);
                continue;
            }

            // Check max files limit
            if (selectedFiles.length >= maxOcrFiles) {
                rejectedMaxCount = true;
                break;
            }

            // Check duplicate in current batch
            const isDuplicate = selectedFiles.some(function (existing) {
                return existing.file.name === file.name && existing.file.size === file.size;
            });

            if (!isDuplicate) {
                selectedFiles.push({
                    file: file,
                    category: detectCategoryFromName(file.name),
                    analysis: null,
                    duplicateWarning: false,
                    matchedRecord: null,
                    ocrStatus: 'pending' // pending, running, completed, error
                });
                hasNew = true;
            }
        }

        if (rejectedOversize.length > 0) {
            alert(`The following file(s) exceeded the maximum upload limit of 50 MB and were not uploaded:\n• ` + rejectedOversize.join('\n• '));
        }
        if (rejectedMaxCount) {
            alert(`Maximum upload limit reached: A maximum of ${maxOcrFiles} files can be added to this batch.`);
        }

        if (hasNew) {
            syncInputFiles();
            renderQueue();
            updateSectionsVisibility();
            triggerOcrAnalysis();
        }
    }

    function detectCategoryFromName(name) {
        const lower = name.toLowerCase();
        if (lower.includes('receipt') || lower.includes('acknowledgment')) return 'receipt';
        if (lower.includes('proof') || lower.includes('transmission')) return 'proof';
        if (lower.includes('attachment') || lower.includes('appendix')) return 'attachment';
        return 'document';
    }

    function removeFile(index) {
        selectedFiles.splice(index, 1);
        syncInputFiles();
        renderQueue();
        rebuildItemsTable();
        updateSectionsVisibility();
    }

    function clearAllFiles() {
        selectedFiles = [];
        syncInputFiles();
        renderQueue();
        rebuildItemsTable();
        updateSectionsVisibility();
    }

    browseTrigger.addEventListener('click', function () {
        fileInput.click();
    });

    fileInput.addEventListener('change', function () {
        addFiles(fileInput.files);
    });

    zipInput?.addEventListener('change', async function () {
        const archive = zipInput.files?.[0];
        zipInput.value = '';
        if (!archive) return;
        try {
            progressStatusMsg.textContent = `Expanding ${archive.name} in this browser...`;
            progressStatusMsg.classList.remove('error');
            const extracted = await window.ORDOFileTools.extractArchive(archive, { maxBytes: maxUploadBytes, maxFiles: maxOcrFiles });
            selectedFiles = selectedFiles.filter((item) => item.file.size <= maxUploadBytes);
            syncInputFiles();
            addFiles(extracted);
            progressStatusMsg.textContent = `${extracted.length} supported file(s) were extracted and added to the upload queue.`;
        } catch (error) {
            progressStatusMsg.classList.add('error');
            progressStatusMsg.textContent = error.message || 'The ZIP archive could not be processed.';
        }
    });

    clearAllBtn.addEventListener('click', clearAllFiles);
    reanalyzeBtn.addEventListener('click', triggerOcrAnalysis);

    /* ============================================================
       2. DRAG AND DROP (MULTIPLE FILES)
    ============================================================ */
    ['dragenter', 'dragover'].forEach(function (name) {
        dropZone.addEventListener(name, function (e) {
            e.preventDefault();
            e.stopPropagation();
            dropZone.classList.add('drag-over');
        });
    });

    ['dragleave', 'dragend'].forEach(function (name) {
        dropZone.addEventListener(name, function (e) {
            e.preventDefault();
            e.stopPropagation();
            dropZone.classList.remove('drag-over');
        });
    });

    dropZone.addEventListener('drop', function (e) {
        e.preventDefault();
        e.stopPropagation();
        dropZone.classList.remove('drag-over');

        const dt = e.dataTransfer;
        if (dt && dt.files && dt.files.length > 0) {
            addFiles(dt.files);
        }
    });

    // Window level drag prevention
    window.addEventListener('dragover', function (e) { e.preventDefault(); });
    window.addEventListener('drop', function (e) { e.preventDefault(); });

    /* ============================================================
       3. QUEUE RENDERING & CARDS
    ============================================================ */
    function renderQueue() {
        queueList.innerHTML = '';
        queueCount.textContent = selectedFiles.length;

        if (selectedFiles.length === 0) {
            queueContainer.style.display = 'none';
            dropZone.classList.remove('compact');
            return;
        }

        queueContainer.style.display = 'block';
        dropZone.classList.add('compact');

        selectedFiles.forEach(function (item, index) {
            const card = document.createElement('div');
            card.className = 'file-card';

            const ext = item.file.name.split('.').pop().toLowerCase();
            let extClass = 'file-badge-type';
            if (ext === 'pdf') extClass += ' pdf';
            else if (['doc', 'docx'].includes(ext)) extClass += ' doc';
            else if (['jpg', 'jpeg', 'png', 'tiff', 'tif'].includes(ext)) extClass += ' img';

            // Status Badge
            let statusBadge = '<span class="badge-confidence review">Pending OCR</span>';
            if (item.ocrStatus === 'running') {
                statusBadge = '<span class="badge-confidence ocr">Analyzing OCR...</span>';
            } else if (item.ocrStatus === 'completed') {
                if (item.matchedRecord) {
                    statusBadge = `<span class="badge-confidence matched">Matched Record: ${item.matchedRecord.tracking_number || 'DB Match'}</span>`;
                } else {
                    statusBadge = '<span class="badge-confidence ocr">OCR Extracted</span>';
                }
            } else if (item.ocrStatus === 'error') {
                statusBadge = '<span class="badge-confidence review">Review Required</span>';
            }

            let dupBadge = '';
            if (item.duplicateWarning) {
                dupBadge = `<span class="badge-confidence duplicate" title="${item.duplicateWarning}">${item.duplicateWarning}</span>`;
            }

            card.innerHTML = `
                <div class="file-card-main">
                    <span class="${extClass}">${ext.slice(0, 4)}</span>
                    <div class="file-meta-col">
                        <p class="file-meta-name" title="${item.file.name}">${item.file.name}</p>
                        <div class="file-meta-details">
                            <span>${(item.file.size / 1024).toFixed(1)} KB</span>
                            ${statusBadge}
                            ${dupBadge}
                        </div>
                    </div>
                </div>
                <div class="file-card-actions">
                    <select class="file-category-select" data-file-index="${index}">
                        <option value="document" ${item.category === 'document' ? 'selected' : ''}>Document</option>
                        <option value="receipt" ${item.category === 'receipt' ? 'selected' : ''}>Receipt</option>
                        <option value="proof" ${item.category === 'proof' ? 'selected' : ''}>Proof</option>
                        <option value="attachment" ${item.category === 'attachment' ? 'selected' : ''}>Attachment</option>
                    </select>
                    <button type="button" class="btn-remove-file" data-remove-index="${index}" title="Remove file">&times;</button>
                </div>
            `;

            if (item.file.size > maxUploadBytes) {
                const assist = document.createElement('div');
                assist.className = 'upload-size-assist error';
                const heading = document.createElement('strong');
                heading.className = 'upload-limit-heading';
                heading.textContent = 'Upload Limit Reached';
                const message = document.createElement('p');
                message.className = 'upload-size-message error';
                message.setAttribute('role', 'alert');
                message.textContent = `You've reached the maximum upload limit. Please reduce the file size or upload your documents as a supported compressed archive.`;
                const choose = document.createElement('span');
                choose.className = 'upload-limit-choice';
                choose.textContent = 'Choose an option';
                const compress = document.createElement('button');
                compress.type = 'button';
                compress.className = 'upload-compress-button';
                compress.textContent = 'Compress and use';
                compress.addEventListener('click', async function () {
                    compress.disabled = true;
                    message.textContent = `Compressing ${item.file.name}...`;
                    try {
                        const compressed = await window.ORDOFileTools.compress(item.file, maxUploadBytes);
                        item.file = compressed;
                        item.analysis = null;
                        item.duplicateWarning = false;
                        item.matchedRecord = null;
                        item.ocrStatus = 'pending';
                        syncInputFiles();
                        renderQueue();
                        updateSectionsVisibility();
                        progressStatusMsg.classList.remove('error');
                        triggerOcrAnalysis();
                    } catch (error) {
                        message.classList.add('error');
                        message.textContent = error.message || 'The selected file could not be compressed.';
                        compress.disabled = false;
                    }
                });
                const archiveButton = document.createElement('button');
                archiveButton.type = 'button';
                archiveButton.className = 'upload-compress-button';
                archiveButton.textContent = 'Upload Compressed File';
                archiveButton.addEventListener('click', () => zipInput?.click());
                const archiveHint = document.createElement('small');
                archiveHint.className = 'upload-limit-archive-hint';
                archiveHint.textContent = 'Upload supported ZIP archives to combine multiple documents into one upload.';
                assist.append(heading, message, choose, compress, archiveButton, archiveHint);
                card.append(assist);
            }

            queueList.appendChild(card);
        });

        // Category change listener
        queueList.querySelectorAll('.file-category-select').forEach(function (sel) {
            sel.addEventListener('change', function () {
                const idx = Number(this.dataset.fileIndex);
                if (selectedFiles[idx]) {
                    selectedFiles[idx].category = this.value;
                }
            });
        });

        // Remove button listener
        queueList.querySelectorAll('[data-remove-index]').forEach(function (btn) {
            btn.addEventListener('click', function () {
                const idx = Number(this.dataset.removeIndex);
                removeFile(idx);
            });
        });
    }

    function updateSectionsVisibility() {
        const hasFiles = selectedFiles.length > 0;
        clearAllBtn.style.display = hasFiles ? 'inline-flex' : 'none';
        reanalyzeBtn.style.display = hasFiles ? 'inline-flex' : 'none';
        itemsSection.style.display = hasFiles ? 'block' : 'none';
        detailsSection.style.display = hasFiles ? 'block' : 'none';
        confirmationSection.style.display = hasFiles ? 'flex' : 'none';
    }

    /* ============================================================
       4. OCR / AI EXTRACTION PER FILE & DUPLICATE DETECTION
    ============================================================ */
    async function triggerOcrAnalysis() {
        if (isAnalyzing || selectedFiles.length === 0) return;
        const oversized = selectedFiles.filter((item) => item.file.size > maxUploadBytes);
        if (oversized.length) {
            progressContainer.style.display = 'block';
            progressStatusMsg.className = 'progress-status-msg error';
            progressStatusMsg.textContent = `${oversized.length} file(s) exceed the ${window.ORDOFileTools.formatSize(maxUploadBytes)} per-file maximum. Compress them from the file list before OCR.`;
            return;
        }
        isAnalyzing = true;

        progressContainer.style.display = 'block';
        progressFill.style.width = '10%';
        progressPercentage.textContent = '10%';
        progressTitle.textContent = 'Extracting Document Intelligence...';
        progressStatusMsg.className = 'progress-status-msg';
        progressStatusMsg.textContent = 'Sending documents to OCR engine for classification and metadata detection...';

        const ocrCandidates = selectedFiles.filter(function (item) {
            return /\.(pdf|jpe?g|png|tiff?)$/i.test(item.file.name);
        });

        if (ocrCandidates.length === 0) {
            progressFill.style.width = '100%';
            progressPercentage.textContent = '100%';
            progressStatusMsg.textContent = 'Non-OCR files attached. You can review details manually.';
            isAnalyzing = false;
            rebuildItemsTable();
            return;
        }

        try {
            let processed = 0;
            const total = Math.min(ocrCandidates.length, maxOcrFiles);

            for (let i = 0; i < total; i++) {
                const item = ocrCandidates[i];
                item.ocrStatus = 'running';
                renderQueue();

                let analysisData = null;

                // Support chunked upload if file > 20MB
                if (item.file.size > 20 * 1024 * 1024) {
                    progressStatusMsg.textContent = `Uploading large file chunks for ${item.file.name}...`;
                    const uploadId = await uploadResumableFile(item.file);
                    const analyzeRes = await fetch(`${uploadStartUrl}/${uploadId}/analyze`, {
                        method: 'POST',
                        headers: { 'X-CSRF-TOKEN': csrfToken, Accept: 'application/json' }
                    });
                    analysisData = await analyzeRes.json();
                    if (!analyzeRes.ok) throw new Error(analysisData.message || `OCR failed for ${item.file.name}`);
                } else {
                    const formData = new FormData();
                    formData.append('documents[]', item.file);

                    const res = await fetch(analyzeUrl, {
                        method: 'POST',
                        headers: { 'X-CSRF-TOKEN': csrfToken, Accept: 'application/json' },
                        body: formData
                    });
                    const resJson = await res.json();
                    if (!res.ok) throw new Error(resJson.message || `OCR failed for ${item.file.name}`);
                    analysisData = resJson.documents ? resJson.documents[0] : resJson;
                }

                if (analysisData) {
                    item.analysis = analysisData;
                    item.ocrStatus = 'completed';
                    if (analysisData.category) item.category = analysisData.category;
                    if (analysisData.matched_record) {
                        item.matchedRecord = analysisData.matched_record;
                        item.duplicateWarning = analysisData.matched_record.label + (analysisData.matched_record.tracking_number ? ` (${analysisData.matched_record.tracking_number})` : '');
                    }
                }

                processed++;
                const pct = Math.round((processed / total) * 90) + 10;
                progressFill.style.width = pct + '%';
                progressPercentage.textContent = pct + '%';
                progressStatusMsg.textContent = `Analyzed ${processed} of ${total} documents...`;
            }

            progressFill.style.width = '100%';
            progressPercentage.textContent = '100%';
            progressTitle.textContent = 'Analysis Completed!';
            progressStatusMsg.textContent = `Processed ${processed} document(s). Metadata extracted and review screen ready.`;

            // Auto-populate header details from extracted fields
            applyExtractedHeaderFields();

            // Auto-create List of Items rows
            rebuildItemsTable();

        } catch (err) {
            console.error('OCR Error:', err);
            progressStatusMsg.className = 'progress-status-msg error';
            progressStatusMsg.textContent = err.message || 'OCR extraction encountered an issue. You can complete fields manually.';
        } finally {
            isAnalyzing = false;
            renderQueue();
        }
    }

    // Helper for large chunked uploads
    async function uploadResumableFile(file) {
        const startRes = await fetch(uploadStartUrl, {
            method: 'POST',
            headers: { 'X-CSRF-TOKEN': csrfToken, Accept: 'application/json', 'Content-Type': 'application/json' },
            body: JSON.stringify({ name: file.name, size: file.size, type: file.type || 'application/octet-stream' })
        });
        const startData = await startRes.json();
        if (!startRes.ok) throw new Error(startData.message || `Could not start upload for ${file.name}`);

        const uploadId = startData.upload_id;
        const chunkCount = Number(startData.chunk_count);
        const chunkSize = Number(startData.chunk_size || uploadChunkBytes);

        for (let idx = 0; idx < chunkCount; idx++) {
            const chunk = file.slice(idx * chunkSize, Math.min(file.size, (idx + 1) * chunkSize));
            const chunkBody = new FormData();
            chunkBody.append('chunk', chunk, `${file.name}.part`);

            const chunkRes = await fetch(`${uploadStartUrl}/${uploadId}/chunks/${idx}`, {
                method: 'POST',
                headers: { 'X-CSRF-TOKEN': csrfToken, Accept: 'application/json' },
                body: chunkBody
            });
            if (!chunkRes.ok) throw new Error(`Upload chunk ${idx + 1} failed for ${file.name}`);
        }

        const completeRes = await fetch(`${uploadStartUrl}/${uploadId}/complete`, {
            method: 'POST',
            headers: { 'X-CSRF-TOKEN': csrfToken, Accept: 'application/json' }
        });
        const completeData = await completeRes.json();
        if (!completeRes.ok) throw new Error(completeData.message || `Verification failed for ${file.name}`);

        file.resumableUploadId = completeData.upload_id;
        return completeData.upload_id;
    }

    /* ============================================================
       5. APPLY EXTRACTED HEADER DETAILS & CONFIDENCE LABELS
    ============================================================ */
    function applyExtractedHeaderFields() {
        const analyses = selectedFiles.map(function (item) { return item.analysis; }).filter(Boolean);
        if (analyses.length === 0) return;

        function findField(key) {
            for (let i = 0; i < analyses.length; i++) {
                if (analyses[i].fields && analyses[i].fields[key]) {
                    return {
                        value: analyses[i].fields[key],
                        metadata: analyses[i].field_metadata ? analyses[i].field_metadata[key] : null
                    };
                }
            }
            return null;
        }

        // Subject
        const sub = findField('subject');
        if (sub && sub.value) {
            if (!subjectInput.value || subjectInput.value === 'Smart Upload Document') {
                subjectInput.value = sub.value;
                setConfidenceBadge(badgeSubject, 'autofilled', 'OCR detected');
            }
        } else if (!subjectInput.value && selectedFiles.length > 0) {
            const cleanName = selectedFiles[0].file.name.replace(/\.[^/.]+$/, '').replace(/[-_]/g, ' ');
            subjectInput.value = cleanName.charAt(0).toUpperCase() + cleanName.slice(1);
            setConfidenceBadge(badgeSubject, 'filename', 'From filename');
        }

        // Reference
        const ref = findField('reference') || findField('unique_id');
        if (ref && ref.value && !referenceInput.value) {
            referenceInput.value = ref.value;
            setConfidenceBadge(badgeReference, 'autofilled', 'OCR detected');
        }

        // Company
        const comp = findField('company');
        if (comp && comp.value && !companyInput.value) {
            companyInput.value = comp.value;
            setConfidenceBadge(badgeCompany, 'autofilled', 'OCR detected');
        }

        // Address
        const addr = findField('recipient_address');
        if (addr && addr.value && !addressInput.value) {
            addressInput.value = addr.value;
            setConfidenceBadge(badgeAddress, 'autofilled', 'OCR detected');
        }

        // Recipient Name
        const recName = findField('recipient_name');
        if (recName && recName.value && !recipientNameInput.value) {
            recipientNameInput.value = recName.value;
            setConfidenceBadge(badgeRecipientName, 'autofilled', 'OCR detected');
        }

        // Recipient Email
        const recEmail = findField('recipient_email');
        if (recEmail && recEmail.value && !recipientEmailInput.value) {
            recipientEmailInput.value = recEmail.value;
            const emailBadgeText = (recEmail.metadata && recEmail.metadata.confidence)
                ? 'OCR - ' + recEmail.metadata.confidence
                : 'OCR detected';
            setConfidenceBadge(badgeRecipientEmail, 'autofilled', emailBadgeText);
        }
    }

    function setConfidenceBadge(badgeEl, type, text) {
        if (!badgeEl) return;
        badgeEl.className = 'badge-confidence ' + type;
        badgeEl.textContent = text;
    }

    // When user types in header fields, update badge to edited/user-reviewed
    [
        [subjectInput, badgeSubject],
        [referenceInput, badgeReference],
        [companyInput, badgeCompany],
        [addressInput, badgeAddress],
        [recipientNameInput, badgeRecipientName],
        [recipientEmailInput, badgeRecipientEmail]
    ].forEach(function ([input, badge]) {
        if (input && badge) {
            input.addEventListener('input', function () {
                if (input.value.trim().length > 0) {
                    setConfidenceBadge(badge, 'autofilled', 'User Verified');
                } else {
                    setConfidenceBadge(badge, 'review', 'Review Required');
                }
            });
        }
    });

    /* ============================================================
       6. AUTO-CREATE ONE LIST OF ITEMS ROW PER DETECTED DOCUMENT
    ============================================================ */
    function rebuildItemsTable() {
        itemsTbody.innerHTML = '';

        if (selectedFiles.length === 0) {
            return;
        }

        selectedFiles.forEach(function (item, index) {
            const fields = item.analysis && item.analysis.fields ? item.analysis.fields : {};
            const cleanName = item.file.name.replace(/\.[^/.]+$/, '').replace(/[-_]/g, ' ');

            let sourceLabel = 'Needs review';
            let sourceClass = 'review';
            if (item.ocrStatus === 'completed') {
                sourceLabel = item.matchedRecord ? 'Matched record' : 'Extracted by OCR';
                sourceClass = item.matchedRecord ? 'matched' : 'ocr';
            }

            const itemsList = (fields.items && Array.isArray(fields.items) && fields.items.length > 0)
                ? fields.items
                : null;

            if (itemsList) {
                itemsList.forEach(function (subItem, subIdx) {
                    const particular = subItem.particular || subItem.description || fields.subject || cleanName;
                    const uniqueId = subItem.unique_id || (fields.reference ? `${fields.reference}-${subIdx + 1}` : '') || fields.unique_id || '';
                    const qty = subItem.qty || subItem.quantity || '1';
                    const desc = subItem.description || `${item.category.charAt(0).toUpperCase() + item.category.slice(1)} attachment (${item.file.name})`;
                    const remarks = subItem.remarks || (item.ocrStatus === 'completed' ? 'OCR detected' : 'Attached from Smart Upload');

                    addItemRowElement({
                        index: itemsTbody.children.length,
                        docIndex: index,
                        fileName: item.file.name,
                        particular: particular,
                        uniqueId: uniqueId,
                        qty: qty,
                        desc: desc,
                        remarks: remarks,
                        sourceLabel: sourceLabel,
                        sourceClass: sourceClass,
                        sourceFileName: item.file.name
                    });
                });
            } else {
                const particular = fields.subject || cleanName;
                const uniqueId = fields.unique_id || fields.reference || '';
                const qty = '1';
                const desc = fields.description || `${item.category.charAt(0).toUpperCase() + item.category.slice(1)} attachment (${item.file.name})`;
                const remarks = item.ocrStatus === 'completed' ? 'OCR detected' : 'Attached from Smart Upload';

                addItemRowElement({
                    index: itemsTbody.children.length,
                    docIndex: index,
                    fileName: item.file.name,
                    particular: particular,
                    uniqueId: uniqueId,
                    qty: qty,
                    desc: desc,
                    remarks: remarks,
                    sourceLabel: sourceLabel,
                    sourceClass: sourceClass,
                    sourceFileName: item.file.name
                });
            }
        });
    }

    function addItemRowElement(data) {
        const row = document.createElement('tr');
        row.className = 'item-row';
        const rowIndex = itemsTbody.children.length;

        row.innerHTML = `
            <td class="col-pos">${rowIndex + 1}</td>
            <td class="col-file">
                <span class="file-attachment-pill" title="${data.fileName || 'Custom Item'}">
                    ${data.fileName ? data.fileName.slice(0, 15) + (data.fileName.length > 15 ? '...' : '') : 'Manual item'}
                </span>
                <input type="hidden" name="items[${rowIndex}][document_index]" value="${data.docIndex !== undefined ? data.docIndex : ''}">
            </td>
            <td class="col-particular">
                <input type="text" name="items[${rowIndex}][particular]" value="${data.particular || ''}" required placeholder="Particular / item title">
            </td>
            <td class="col-unique">
                <input type="text" name="items[${rowIndex}][unique_id]" value="${data.uniqueId || ''}" placeholder="Ref / serial ID">
            </td>
            <td class="col-qty">
                <input type="text" name="items[${rowIndex}][quantity]" value="${data.qty || '1'}" placeholder="1">
            </td>
            <td class="col-desc">
                <input type="text" name="items[${rowIndex}][description]" value="${data.desc || ''}" placeholder="Description / specifications">
            </td>
            <td class="col-remarks">
                <input type="text" name="items[${rowIndex}][remarks]" value="${data.remarks || 'User reviewed'}" placeholder="Remarks">
            </td>
            <td class="col-source"><div class="item-source-cell"></div></td>
            <td class="col-action">
                <button type="button" class="btn-remove-file" title="Delete row" style="font-size: 14px;">&times;</button>
            </td>
        `;


        // Awtomatikong i-attach ang file galing sa selectedFiles gamit ang DataTransfer API
        if (data.docIndex !== undefined && selectedFiles[data.docIndex]) {
            const fileInputElem = row.querySelector('.item-file-input');
            const targetFile = selectedFiles[data.docIndex].file;
            if (fileInputElem && targetFile instanceof File) {
                const dt = new DataTransfer();
                dt.items.add(targetFile);
                fileInputElem.files = dt.files;
            }
        }
        
        const sourceCell = row.querySelector('.item-source-cell');
        const sourceBadge = document.createElement('span');
        sourceBadge.className = `badge-confidence ${['ocr', 'matched', 'review', 'autofilled'].includes(data.sourceClass) ? data.sourceClass : 'autofilled'}`;
        sourceBadge.textContent = data.sourceLabel || 'Manual';
        sourceCell.appendChild(sourceBadge);

        if (data.sourceFileName) {
            const sourceFile = document.createElement('small');
            sourceFile.className = 'item-source-file';
            sourceFile.textContent = `OCR source file: ${data.sourceFileName}`;
            sourceFile.title = data.sourceFileName;
            sourceCell.appendChild(sourceFile);
        }

        // Row deletion
        row.querySelector('.col-action button').addEventListener('click', function () {
            row.remove();
            renumberItemRows();
        });

        itemsTbody.appendChild(row);
    }

    function renumberItemRows() {
        Array.from(itemsTbody.children).forEach(function (row, idx) {
            row.querySelector('.col-pos').textContent = idx + 1;
            row.querySelectorAll('input').forEach(function (input) {
                input.name = input.name.replace(/items\[\d+\]/, `items[${idx}]`);
            });
        });
    }

    addItemBtn.addEventListener('click', function () {
        addItemRowElement({
            index: itemsTbody.children.length,
            docIndex: '',
            fileName: '',
            particular: 'Additional Item ' + (itemsTbody.children.length + 1),
            uniqueId: '',
            qty: '1',
            desc: '',
            remarks: 'Manually added item',
            sourceLabel: 'User added',
            sourceClass: 'autofilled',
            sourceFileName: ''
        });
    });

    /* ============================================================
       7. CAMERA CAPTURE (PHOTO SCANNER)
    ============================================================ */
    cameraTrigger.addEventListener('click', async function () {
        cameraModal.style.display = 'flex';
        cameraStatus.textContent = 'Starting camera preview...';
        btnSnapPhoto.style.display = 'inline-flex';
        btnUsePhoto.style.display = 'none';

        try {
            await startCamera();
            cameraStatus.textContent = 'Position your document clearly, then click Capture Photo.';
        } catch (err) {
            console.error('Camera error:', err);
            cameraStatus.textContent = 'Could not access camera. Please allow camera permissions or browse files instead.';
        }
    });

    async function startCamera() {
        if (cameraStream) {
            cameraStream.getTracks().forEach(function (track) { track.stop(); });
        }
        cameraStream = await navigator.mediaDevices.getUserMedia({
            video: { facingMode: { ideal: cameraFacingMode } },
            audio: false
        });
        cameraVideo.srcObject = cameraStream;
        await cameraVideo.play();
    }

    btnSwitchCamera.addEventListener('click', async function () {
        cameraFacingMode = cameraFacingMode === 'environment' ? 'user' : 'environment';
        await startCamera();
    });

    btnSnapPhoto.addEventListener('click', function () {
        if (!cameraVideo.videoWidth) return;

        cameraCanvas.width = cameraVideo.videoWidth;
        cameraCanvas.height = cameraVideo.videoHeight;
        const ctx = cameraCanvas.getContext('2d');
        ctx.drawImage(cameraVideo, 0, 0);

        cameraCanvas.toBlob(function (blob) {
            if (blob) {
                capturedPhotoBlob = blob;
                btnSnapPhoto.style.display = 'none';
                btnUsePhoto.style.display = 'inline-flex';
                cameraStatus.textContent = 'Photo captured! Click "Use Photo" to attach it, or close to retake.';
            }
        }, 'image/jpeg', 0.92);
    });

    btnUsePhoto.addEventListener('click', function () {
        if (capturedPhotoBlob) {
            const fileName = `captured-doc-${Date.now()}.jpg`;
            const photoFile = new File([capturedPhotoBlob], fileName, { type: 'image/jpeg' });
            addFiles([photoFile]);
            closeCamera();
        }
    });

    function closeCamera() {
        if (cameraStream) {
            cameraStream.getTracks().forEach(function (track) { track.stop(); });
            cameraStream = null;
        }
        cameraVideo.srcObject = null;
        cameraModal.style.display = 'none';
    }

    btnCloseCamera.addEventListener('click', closeCamera);
    btnCancelCamera.addEventListener('click', closeCamera);

    /* ============================================================
       8. DOCUMENT MANAGEMENT PICKER
    ============================================================ */
    docmgmtTrigger.addEventListener('click', function () {
        docmgmtModal.style.display = 'flex';
    });

    function closeDocmgmt() {
        docmgmtModal.style.display = 'none';
    }

    btnCloseDocmgmt.addEventListener('click', closeDocmgmt);
    btnCancelDocmgmt.addEventListener('click', closeDocmgmt);

    // Filter search in Record Management picker
    if (docmgmtSearch) {
        docmgmtSearch.addEventListener('input', function () {
            const q = this.value.trim().toLowerCase();
            document.querySelectorAll('.docmgmt-row').forEach(function (row) {
                const haystack = (row.dataset.search || '').toLowerCase();
                row.style.display = !q || haystack.includes(q) ? '' : 'none';
            });
        });
    }

    // Inline View preview modal inside Record Management picker
    const recordPreviewModal = document.getElementById('record-doc-preview-modal');
    const recordPreviewFrame = document.getElementById('record-doc-preview-frame');
    const recordPreviewTitle = document.getElementById('record-doc-preview-title');
    const recordPreviewOpen = document.getElementById('record-doc-preview-open');
    const btnCloseRecordPreview = document.getElementById('btn-close-record-preview');

    function closeRecordPreview() {
        if (recordPreviewModal) recordPreviewModal.style.display = 'none';
        if (recordPreviewFrame) recordPreviewFrame.src = 'about:blank';
    }

    if (btnCloseRecordPreview) btnCloseRecordPreview.addEventListener('click', closeRecordPreview);
    if (recordPreviewModal) {
        recordPreviewModal.addEventListener('click', function (ev) {
            if (ev.target === recordPreviewModal) closeRecordPreview();
        });
    }

    document.querySelectorAll('.btn-view-record-doc').forEach(function (btn) {
        btn.addEventListener('click', function () {
            const url = this.dataset.previewUrl;
            const title = this.dataset.previewTitle || 'Document Preview';
            if (recordPreviewTitle) recordPreviewTitle.textContent = title;
            if (recordPreviewOpen) recordPreviewOpen.href = url;
            if (recordPreviewFrame) recordPreviewFrame.src = url;
            if (recordPreviewModal) recordPreviewModal.style.display = 'flex';
        });
    });

    function attachRecordManagementCheckbox(chk) {
        const recordId = chk.dataset.recordId;
        const fileId = chk.dataset.fileId;
        if (selectedFiles.some(item => item.fromRecordManagement && item.recordId === recordId && item.recordFileId === fileId)) {
            return;
        }
        const name = chk.dataset.docName || 'document.pdf';
        const title = chk.dataset.docTitle || name.replace(/\.[^/.]+$/, '');
        const recordNumber = chk.dataset.recordNumber || '';
        const company = chk.dataset.docCompany || '';
        const ref = chk.dataset.docRef || recordNumber;
        const size = Number(chk.dataset.docSize || 0);
        const mime = chk.dataset.docMime || 'application/pdf';

        selectedFiles.push({
            fromRecordManagement: true,
            recordId: recordId,
            recordFileId: fileId,
            file: { name: name, size: size, type: mime },
            category: 'document',
            analysis: {
                fields: {
                    subject: title,
                    reference: ref,
                    company: company,
                    related_company: company
                },
                field_metadata: {
                    subject: { source: 'record_management', confidence: 'high' }
                }
            },
            duplicateWarning: false,
            matchedRecord: { label: 'Record Management (No OCR)', tracking_number: recordNumber, document_name: name },
            ocrStatus: 'completed'
        });
    }

    btnApplyDocmgmt.addEventListener('click', function () {
        const checked = document.querySelectorAll('.docmgmt-checkbox:checked');
        if (checked.length === 0) {
            alert('Please select at least one document from Record Management.');
            return;
        }

        checked.forEach(function (chk) {
            attachRecordManagementCheckbox(chk);
            chk.checked = false;
        });

        syncInputFiles();
        renderQueue();
        rebuildItemsTable();
        applyExtractedHeaderFields();
        updateSectionsVisibility();
        closeDocmgmt();
    });

    // Auto-attach record when launched via "Transmit to Transmittal" from Record Overview (?record=...)
    const preselectedRecordId = @js($preselectedRecordId ?? '');
    if (preselectedRecordId) {
        const matchingChk = document.querySelector('.docmgmt-checkbox[data-record-id="' + CSS.escape(preselectedRecordId) + '"]');
        if (matchingChk) {
            attachRecordManagementCheckbox(matchingChk);
            syncInputFiles();
            renderQueue();
            rebuildItemsTable();
            applyExtractedHeaderFields();
            updateSectionsVisibility();
        }
    }

    /* ============================================================
       9. FORM SUBMISSION (CREATE DRAFT & PERMANENT TRN)
    ============================================================ */
    form.addEventListener('submit', async function (e) {
        if (form.dataset.submitting === 'true') {
            e.preventDefault();
            return;
        }

        // Validate at least one file or item
        if (selectedFiles.length === 0) {
            e.preventDefault();
            alert('Please upload or drag at least one document before submitting.');
            return;
        }

        const oversized = selectedFiles.filter((item) => !item.fromRecordManagement && item.file.size > maxUploadBytes);
        if (oversized.length) {
            e.preventDefault();
            alert(`${oversized.length} file(s) exceed the ${window.ORDOFileTools.formatSize(maxUploadBytes)} per-file maximum. Use Compress and use or select smaller files.`);
            renderQueue();
            return;
        }

        // Validate subject
        if (!subjectInput.value.trim()) {
            e.preventDefault();
            alert('Please provide a Transmittal Subject.');
            subjectInput.focus();
            return;
        }

        form.dataset.submitting = 'true';
        submitDraftBtn.disabled = true;
        submitDraftBtn.textContent = 'Creating Working Draft & TRN...';

        // Check if any large files need resumable chunked upload first
        try {
            for (let i = 0; i < selectedFiles.length; i++) {
                const item = selectedFiles[i];
                if (!item.fromRecordManagement && item.file.size > 20 * 1024 * 1024 && !item.file.resumableUploadId) {
                    submitDraftBtn.textContent = `Uploading ${item.file.name}...`;
                    await uploadResumableFile(item.file);
                }
            }

            // Append hidden inputs for Record Management items and uploaded files
            selectedFiles.forEach(function (item) {
                if (item.fromRecordManagement) {
                    const recIdInput = document.createElement('input');
                    recIdInput.type = 'hidden';
                    recIdInput.name = 'record_ids[]';
                    recIdInput.value = item.recordId;
                    form.appendChild(recIdInput);

                    const recFileInput = document.createElement('input');
                    recFileInput.type = 'hidden';
                    recFileInput.name = 'record_file_ids[]';
                    recFileInput.value = item.recordFileId || '';
                    form.appendChild(recFileInput);

                    const recCatInput = document.createElement('input');
                    recCatInput.type = 'hidden';
                    recCatInput.name = 'record_categories[]';
                    recCatInput.value = item.category || 'document';
                    form.appendChild(recCatInput);
                    return;
                }

                // Category
                const catInput = document.createElement('input');
                catInput.type = 'hidden';
                catInput.name = 'categories[]';
                catInput.value = item.category || 'document';
                form.appendChild(catInput);

                // OCR token
                const tokInput = document.createElement('input');
                tokInput.type = 'hidden';
                tokInput.name = 'ocr_tokens[]';
                tokInput.value = item.analysis && item.analysis.analysis_token ? item.analysis.analysis_token : '';
                form.appendChild(tokInput);

                // Upload IDs for resumable files
                if (item.file.resumableUploadId) {
                    const upIdInput = document.createElement('input');
                    upIdInput.type = 'hidden';
                    upIdInput.name = 'upload_ids[]';
                    upIdInput.value = item.file.resumableUploadId;
                    form.appendChild(upIdInput);

                    const upCatInput = document.createElement('input');
                    upCatInput.type = 'hidden';
                    upCatInput.name = 'upload_categories[]';
                    upCatInput.value = item.category || 'document';
                    form.appendChild(upCatInput);

                    const upTokInput = document.createElement('input');
                    upTokInput.type = 'hidden';
                    upTokInput.name = 'upload_ocr_tokens[]';
                    upTokInput.value = item.analysis && item.analysis.analysis_token ? item.analysis.analysis_token : '';
                    form.appendChild(upTokInput);
                }
            });

            // Allow the form to submit natively to create draft and redirect
        } catch (err) {
            e.preventDefault();
            form.dataset.submitting = 'false';
            submitDraftBtn.disabled = false;
            submitDraftBtn.textContent = 'Confirm & Create Working Draft (TRN) →';
            alert('Upload preparation failed: ' + err.message);
        }
    });
});
</script>

@endsection
