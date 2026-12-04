@extends('layouts.app')
@section('title', ($mode === 'regular' ? 'Regular' : 'Project') . ' — Settings')

@section('content')
@php
    $isRegular = $mode === 'regular';
    $title = $isRegular ? 'Regular Service Settings' : 'Project Settings';
@endphp

<div class="p-6 space-y-6">
    <div>
        <h1 class="text-2xl font-bold text-gray-900">{{ $title }}</h1>
        <p class="text-sm text-gray-500 mt-1">
            Configurable behavior stays separate from mandatory {{ $isRegular ? 'Regular cycle' : 'Project' }} policy gates.
        </p>
    </div>

    <div class="grid grid-cols-1 lg:grid-cols-3 gap-5">
        <div class="bg-white rounded-xl border border-gray-200 shadow-sm p-5 space-y-3">
            <h2 class="text-base font-semibold text-gray-900 border-b border-gray-100 pb-2">Access &amp; Visibility</h2>
            <div class="flex items-center justify-between text-sm py-1.5">
                <span class="text-gray-700">{{ $isRegular ? 'All Regular Services registry access' : 'All Projects registry access' }}</span>
                <span class="px-2.5 py-0.5 rounded-full text-xs font-semibold bg-emerald-50 text-emerald-700 border border-emerald-200">Enabled</span>
            </div>
            <div class="flex items-center justify-between text-sm py-1.5">
                <span class="text-gray-700">For Me personal queue</span>
                <span class="px-2.5 py-0.5 rounded-full text-xs font-semibold bg-emerald-50 text-emerald-700 border border-emerald-200">Enabled</span>
            </div>
            <div class="flex items-center justify-between text-sm py-1.5">
                <span class="text-gray-700">Management oversight &amp; reports</span>
                <span class="px-2.5 py-0.5 rounded-full text-xs font-semibold bg-emerald-50 text-emerald-700 border border-emerald-200">Enabled</span>
            </div>
        </div>

        <div class="bg-white rounded-xl border border-gray-200 shadow-sm p-5 space-y-3">
            <h2 class="text-base font-semibold text-gray-900 border-b border-gray-100 pb-2">Time / Task Features</h2>
            <div class="flex items-center justify-between text-sm py-1.5">
                <span class="text-gray-700">{{ $isRegular ? 'Regular Cycle Tracking' : 'Project Direct Timer' }}</span>
                <span class="px-2.5 py-0.5 rounded-full text-xs font-semibold bg-emerald-50 text-emerald-700 border border-emerald-200">Enabled</span>
            </div>
            <div class="flex items-center justify-between text-sm py-1.5">
                <span class="text-gray-700">Task / Checklist Tracking</span>
                <span class="px-2.5 py-0.5 rounded-full text-xs font-semibold bg-emerald-50 text-emerald-700 border border-emerald-200">Enabled</span>
            </div>
            <div class="flex items-center justify-between text-sm py-1.5">
                <span class="text-gray-700">Automated Reporting Schedule</span>
                <span class="px-2.5 py-0.5 rounded-full text-xs font-semibold bg-emerald-50 text-emerald-700 border border-emerald-200">Enabled</span>
            </div>
            <div class="flex items-center justify-between text-sm py-1.5">
                <span class="text-gray-700">{{ $isRegular ? 'RSAT Templates' : 'SOW Templates' }}</span>
                <span class="px-2.5 py-0.5 rounded-full text-xs font-semibold bg-emerald-50 text-emerald-700 border border-emerald-200">Enabled</span>
            </div>
        </div>

        <div class="bg-white rounded-xl border border-gray-200 shadow-sm p-5 space-y-3">
            <h2 class="text-base font-semibold text-gray-900 border-b border-gray-100 pb-2">Mandatory Policy Gates</h2>
            @if($isRegular)
                <div class="rounded-lg bg-amber-50 border border-amber-200 px-3 py-2.5 text-xs font-semibold text-amber-900">
                    No Work Order / START Approval &rarr; No Regular Activation
                </div>
                <div class="rounded-lg bg-amber-50 border border-amber-200 px-3 py-2.5 text-xs font-semibold text-amber-900">
                    No Approved RSAT / NTP &rarr; No Execution
                </div>
                <div class="rounded-lg bg-amber-50 border border-amber-200 px-3 py-2.5 text-xs font-semibold text-amber-900">
                    No RSAT Report &amp; Transmittal &rarr; No Cycle Completion
                </div>
            @else
                <div class="rounded-lg bg-amber-50 border border-amber-200 px-3 py-2.5 text-xs font-semibold text-amber-900">
                    No Service Memo / Work Order &rarr; No Project Registration
                </div>
                <div class="rounded-lg bg-amber-50 border border-amber-200 px-3 py-2.5 text-xs font-semibold text-amber-900">
                    No Approved SOW / NTP &rarr; No Execution
                </div>
                <div class="rounded-lg bg-amber-50 border border-amber-200 px-3 py-2.5 text-xs font-semibold text-amber-900">
                    No Report &rarr; No Delivery &amp; COC
                </div>
            @endif
        </div>
    </div>
</div>
@endsection
