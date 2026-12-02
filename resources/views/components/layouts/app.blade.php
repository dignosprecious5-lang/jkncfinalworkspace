@extends('layouts.app')

@section('title', $title ?? 'Records')

@push('styles')
    <style>
        .records-document-workspace { grid-template-columns: minmax(0, 3fr) minmax(0, 2fr); }

        @media (max-width: 980px) {
            .records-document-workspace {
                grid-template-columns: minmax(0, 1fr);
                grid-template-rows: minmax(0, 48%) minmax(0, 1fr);
            }
        }
    </style>
@endpush

@section('content')
<div class="records-content p-6">
    {{ $slot }}
</div>
@endsection
