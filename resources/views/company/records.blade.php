@extends('layouts.app')
@section('title', 'Company Records')

@section('content')
<div class="w-full px-4 sm:px-6 lg:px-8 mt-4 pb-8">
    <div class="bg-white border border-gray-100 rounded-md overflow-hidden">
        @include('company.partials.company-header', ['company' => $company])

        <section class="bg-gray-50 p-4 min-h-[760px]">
            <div class="mb-4 flex flex-wrap items-center justify-between gap-2">
                <div>
                    <h2 class="text-xl font-bold tracking-tight text-gray-900">RECORDS</h2>
                    <p class="mt-0.5 text-xs text-gray-500">
                        Official filed records linked to <strong>{{ $company->company_name ?: $company->name }}</strong> from Record Management.
                    </p>
                </div>
            </div>

            @include('records.partials.module-records-section', [
                'module' => 'company',
                'baseRoute' => route('company.records', $company->id),
                'lockedCompany' => $company,
            ])
        </section>
    </div>
</div>
@endsection
