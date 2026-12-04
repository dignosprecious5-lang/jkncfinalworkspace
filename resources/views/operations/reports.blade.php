@extends('layouts.app')
@section('title', ($mode === 'regular' ? 'Regular' : 'Project') . ' — Reports')

@section('content')
@php
    $isRegular = $mode === 'regular';
    $label = $isRegular ? 'Regular Services' : 'Projects';
    $exportRoute = $isRegular ? 'regular.reports.export' : 'project.reports.export';
    $indexRoute = $isRegular ? 'regular.index' : 'project.index';
@endphp

<div class="p-6 space-y-6">
    <div class="flex flex-col md:flex-row md:items-center md:justify-between gap-4">
        <div>
            <h1 class="text-2xl font-bold text-gray-900">{{ $isRegular ? 'Regular' : 'Project' }} Reports</h1>
            <p class="text-sm text-gray-500 mt-1">
                Portfolio, lifecycle, schedule, workload, compliance, and completion analytics for {{ strtolower($label) }}.
            </p>
        </div>
        <div class="flex items-center gap-3">
            <a href="{{ route($exportRoute) }}" class="px-4 py-2 rounded-lg bg-blue-600 text-white text-sm font-medium hover:bg-blue-700">
                <i class="fas fa-download mr-1.5"></i> Export CSV
            </a>
            <button type="button" onclick="window.print()" class="px-4 py-2 rounded-lg border border-gray-300 bg-white text-gray-700 text-sm font-medium hover:bg-gray-50">
                Print / PDF
            </button>
        </div>
    </div>

    <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-5 gap-4">
        <div class="bg-white rounded-xl border border-gray-200 p-4 shadow-sm">
            <div class="text-xs font-semibold uppercase tracking-wider text-gray-500">Total {{ $label }}</div>
            <div class="text-2xl font-bold text-gray-900 mt-1">{{ $kpis['total'] }}</div>
        </div>
        <div class="bg-white rounded-xl border border-gray-200 p-4 shadow-sm">
            <div class="text-xs font-semibold uppercase tracking-wider text-gray-500">Active</div>
            <div class="text-2xl font-bold text-blue-700 mt-1">{{ $kpis['active'] }}</div>
        </div>
        <div class="bg-white rounded-xl border border-gray-200 p-4 shadow-sm">
            <div class="text-xs font-semibold uppercase tracking-wider text-gray-500">Completed</div>
            <div class="text-2xl font-bold text-emerald-700 mt-1">{{ $kpis['completed'] }}</div>
        </div>
        <div class="bg-white rounded-xl border border-gray-200 p-4 shadow-sm">
            <div class="text-xs font-semibold uppercase tracking-wider text-gray-500">Completion Rate</div>
            <div class="text-2xl font-bold text-emerald-700 mt-1">{{ $kpis['completion_rate'] }}%</div>
        </div>
        <div class="bg-white rounded-xl border border-gray-200 p-4 shadow-sm">
            <div class="text-xs font-semibold uppercase tracking-wider text-gray-500">Portfolio Value</div>
            <div class="text-2xl font-bold text-gray-900 mt-1">&#8369;{{ number_format($kpis['total_value'], 2) }}</div>
        </div>
    </div>

    <div class="bg-white rounded-xl border border-gray-200 shadow-sm p-5">
        <h2 class="text-base font-semibold text-gray-900 mb-3">Lifecycle Phase Breakdown</h2>
        @if($phaseBreakdown->isEmpty())
            <p class="text-sm text-gray-500">No {{ strtolower($label) }} recorded yet.</p>
        @else
            <div class="grid grid-cols-2 sm:grid-cols-4 gap-3">
                @foreach($phaseBreakdown as $phase => $count)
                    <div class="rounded-lg border border-gray-100 bg-gray-50 px-4 py-3 flex items-center justify-between">
                        <span class="text-sm font-medium text-gray-700">{{ $phase }}</span>
                        <span class="text-sm font-bold text-gray-900">{{ $count }}</span>
                    </div>
                @endforeach
            </div>
        @endif
    </div>

    <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
        @foreach($reportCategories as $category)
            <div class="bg-white rounded-xl border border-gray-200 shadow-sm p-5 flex items-center justify-between">
                <div>
                    <h3 class="text-sm font-semibold text-gray-900">{{ $category }}</h3>
                    <p class="text-xs text-gray-500 mt-1">
                        Includes {{ $kpis['total'] }} {{ strtolower($label) }} across {{ $phaseBreakdown->count() }} lifecycle phases.
                    </p>
                </div>
                <div class="flex items-center gap-2">
                    <a href="{{ route($indexRoute) }}" class="px-3 py-1.5 rounded-lg border border-gray-300 text-xs font-medium text-gray-700 hover:bg-gray-50">
                        Open Registry
                    </a>
                    <a href="{{ route($exportRoute) }}" class="px-3 py-1.5 rounded-lg bg-blue-50 text-blue-700 text-xs font-semibold hover:bg-blue-100">
                        CSV
                    </a>
                </div>
            </div>
        @endforeach
    </div>
</div>
@endsection
