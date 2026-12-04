@extends('layouts.app')
@section('title', ($mode === 'regular' ? 'Regular' : 'Project') . ' — For Me')

@section('content')
@php
    $isRegular = $mode === 'regular';
    $label = $isRegular ? 'Regular Services' : 'Projects';
    $singular = $isRegular ? 'Regular Service' : 'Project';
    $showRoute = $isRegular ? 'regular.show' : 'project.show';
    $indexRoute = $isRegular ? 'regular.index' : 'project.index';
    $forMeRoute = $isRegular ? 'regular.for-me' : 'project.for-me';
@endphp

<div class="p-6 space-y-6">
    <div class="flex flex-col md:flex-row md:items-center md:justify-between gap-4">
        <div>
            <h1 class="text-2xl font-bold text-gray-900">For Me — {{ $label }}</h1>
            <p class="text-sm text-gray-500 mt-1">
                {{ $label }} where you are assigned as Project Manager, Consultant, or Associate ({{ auth()->user()?->name }}).
            </p>
        </div>
        <div class="flex items-center gap-3">
            <a href="{{ route($indexRoute) }}" class="px-4 py-2 rounded-lg border border-gray-300 text-sm font-medium text-gray-700 bg-white hover:bg-gray-50">
                View All {{ $label }} ({{ $totalCount }})
            </a>
        </div>
    </div>

    <div class="bg-white rounded-xl border border-gray-200 shadow-sm p-4">
        <form method="GET" action="{{ route($forMeRoute) }}" class="flex flex-col sm:flex-row gap-3">
            <input type="text" name="search" value="{{ $search }}"
                   placeholder="Search my {{ strtolower($label) }} by code, name, business, or client..."
                   class="flex-1 rounded-lg border border-gray-300 px-3 py-2 text-sm focus:border-blue-500 focus:ring-blue-500">
            <button type="submit" class="px-4 py-2 rounded-lg bg-blue-600 text-white text-sm font-medium hover:bg-blue-700">
                Search
            </button>
            @if($search !== '')
                <a href="{{ route($forMeRoute) }}" class="px-4 py-2 rounded-lg border border-gray-300 text-sm font-medium text-gray-700 hover:bg-gray-50">
                    Clear
                </a>
            @endif
        </form>
    </div>

    <div class="bg-white rounded-xl border border-gray-200 shadow-sm overflow-hidden">
        <div class="px-5 py-4 border-b border-gray-100 flex items-center justify-between">
            <h2 class="text-base font-semibold text-gray-900">My {{ $singular }} Registry</h2>
            <span class="text-xs font-medium text-gray-500">{{ $records->count() }} assigned</span>
        </div>
        <div class="overflow-x-auto">
            <table class="min-w-full divide-y divide-gray-200 text-sm">
                <thead class="bg-gray-50 text-xs font-semibold uppercase tracking-wider text-gray-500">
                    <tr>
                        <th class="px-4 py-3 text-left">Code / Name</th>
                        <th class="px-4 py-3 text-left">Business / Client</th>
                        <th class="px-4 py-3 text-left">Phase</th>
                        <th class="px-4 py-3 text-left">Status</th>
                        <th class="px-4 py-3 text-left">Lead / Consultant</th>
                        <th class="px-4 py-3 text-left">Associate</th>
                        <th class="px-4 py-3 text-left">Target Date</th>
                        <th class="px-4 py-3 text-right">Action</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100 bg-white">
                    @forelse($records as $record)
                        <tr class="hover:bg-gray-50">
                            <td class="px-4 py-3">
                                <div class="font-semibold text-gray-900">{{ $record->name }}</div>
                                <div class="text-xs text-gray-500">{{ $record->project_code }}</div>
                            </td>
                            <td class="px-4 py-3">
                                <div class="text-gray-900">{{ $record->business_name ?: ($record->company?->company_name ?: '—') }}</div>
                                <div class="text-xs text-gray-500">{{ $record->client_name ?: '—' }}</div>
                            </td>
                            <td class="px-4 py-3">
                                <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium bg-indigo-50 text-indigo-700 border border-indigo-200">
                                    {{ $record->current_phase ?: '—' }}
                                </span>
                            </td>
                            <td class="px-4 py-3 text-gray-700">{{ $record->status ?: '—' }}</td>
                            <td class="px-4 py-3 text-gray-700">{{ $record->assigned_project_manager ?: ($record->assigned_consultant ?: '—') }}</td>
                            <td class="px-4 py-3 text-gray-700">{{ $record->assigned_associate ?: '—' }}</td>
                            <td class="px-4 py-3 text-gray-500">{{ optional($record->target_completion_date)->format('M d, Y') ?: '—' }}</td>
                            <td class="px-4 py-3 text-right">
                                <a href="{{ route($showRoute, $record) }}" class="inline-flex items-center px-3 py-1.5 rounded-lg bg-blue-50 text-blue-700 text-xs font-semibold hover:bg-blue-100">
                                    Open Workspace
                                </a>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="8" class="px-4 py-10 text-center text-gray-500">
                                No {{ strtolower($label) }} are currently assigned to <strong>{{ auth()->user()?->name }}</strong>.
                                <a href="{{ route($indexRoute) }}" class="text-blue-600 hover:underline ml-1">Browse All {{ $label }}</a>.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
</div>
@endsection
