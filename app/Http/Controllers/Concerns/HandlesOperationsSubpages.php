<?php

namespace App\Http\Controllers\Concerns;

use App\Models\Project;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

trait HandlesOperationsSubpages
{
    /**
     * Load non-shell engagement records filtered by module type (Project vs Regular).
     */
    protected function loadOperationsRecords(bool $isRegular, string $search = ''): Collection
    {
        if (! Schema::hasTable('projects')) {
            return collect();
        }

        $query = Project::query()
            ->with(['deal:id,deal_code', 'company:id,company_name'])
            ->latest();

        if ($search !== '') {
            $query->where(function ($q) use ($search) {
                $q->where('project_code', 'LIKE', '%' . $search . '%')
                    ->orWhere('name', 'LIKE', '%' . $search . '%')
                    ->orWhere('client_name', 'LIKE', '%' . $search . '%')
                    ->orWhere('business_name', 'LIKE', '%' . $search . '%');
            });
        }

        return $query->get()
            ->filter(function (Project $project) use ($isRegular): bool {
                if ($project->isShell()) {
                    return false;
                }

                $matchesRegular = Str::contains(Str::lower(trim((string) $project->engagement_type)), 'regular');

                return $isRegular ? $matchesRegular : ! $matchesRegular;
            })
            ->values();
    }

    /**
     * Render the "For Me" view filtered to the authenticated user's assignments.
     */
    protected function renderOperationsForMe(Request $request, bool $isRegular): View
    {
        $search = trim((string) $request->query('search', ''));
        $allRecords = $this->loadOperationsRecords($isRegular, $search);
        $user = $request->user();
        $needles = collect([
            $user?->name,
            $user?->email,
        ])->filter(fn ($v) => is_string($v) && trim($v) !== '')
            ->map(fn ($v) => Str::lower(trim((string) $v)))
            ->values();

        $records = $allRecords->filter(function (Project $record) use ($needles): bool {
            if ($needles->isEmpty()) {
                return false;
            }

            $fields = collect([
                $record->assigned_project_manager,
                $record->assigned_consultant,
                $record->assigned_associate,
            ])->map(fn ($v) => Str::lower(trim((string) $v)));

            return $fields->contains(function (string $field) use ($needles): bool {
                if ($field === '') {
                    return false;
                }

                return $needles->contains(fn (string $needle) => Str::contains($field, $needle) || Str::contains($needle, $field));
            });
        })->values();

        return view('operations.for-me', [
            'mode' => $isRegular ? 'regular' : 'project',
            'records' => $records,
            'totalCount' => $allRecords->count(),
            'search' => $search,
        ]);
    }

    /**
     * Render the "Reports" portfolio & operational analytics view.
     */
    protected function renderOperationsReports(Request $request, bool $isRegular): View
    {
        $records = $this->loadOperationsRecords($isRegular);
        $total = $records->count();
        $completed = $records->where('status', 'Completed')->count();
        $active = $records->filter(fn (Project $r) => $r->status !== 'Completed')->count();
        $onTimeRate = $total > 0 ? (int) round(($completed / $total) * 100) : 0;
        $totalValue = (float) $records->sum(fn (Project $r) => (float) ($r->deal_value ?? 0));

        $phaseBreakdown = $records
            ->groupBy(fn (Project $r) => $r->current_phase ?: ($r->status ?: 'Unassigned'))
            ->map->count()
            ->sortDesc();

        $reportCategories = $isRegular
            ? [
                'Executive Portfolio',
                'Regular Registry',
                'Cycle & Rollover Health',
                'RSAT Schedule / TAT',
                'RSAT Deliverables',
                'Task & Activity',
                'Workload & Assignment',
                'Collaboration / Handoff',
                'Pending Client',
                'Compliance & Transmittal',
                'Quality / Rework',
                'Cycle Completion',
                'Documents / Records',
                'Time & AHT',
            ]
            : [
                'Executive Portfolio',
                'Project Registry',
                'Health & Exceptions',
                'Schedule / TAT',
                'SOW & Deliverables',
                'Task & Activity',
                'Workload & Assignment',
                'Collaboration / Handoff',
                'Pending Client',
                'Project Change',
                'Quality / Rework',
                'Completion',
                'Documents / Records',
                'Time & AHT',
            ];

        return view('operations.reports', [
            'mode' => $isRegular ? 'regular' : 'project',
            'records' => $records,
            'kpis' => [
                'total' => $total,
                'active' => $active,
                'completed' => $completed,
                'completion_rate' => $onTimeRate,
                'total_value' => $totalValue,
            ],
            'phaseBreakdown' => $phaseBreakdown,
            'reportCategories' => $reportCategories,
        ]);
    }

    /**
     * Stream a CSV export of Project or Regular records.
     */
    protected function streamOperationsReportsCsv(bool $isRegular): StreamedResponse
    {
        $records = $this->loadOperationsRecords($isRegular);
        $prefix = $isRegular ? 'regular' : 'project';
        $filename = $prefix . '-registry-report-' . now()->format('Y-m-d') . '.csv';

        return response()->streamDownload(function () use ($records): void {
            $out = fopen('php://output', 'w');
            fputcsv($out, [
                'Code',
                'Name',
                'Business',
                'Client',
                'Phase',
                'Status',
                'Project Manager',
                'Consultant',
                'Associate',
                'Target Completion',
                'Deal Value',
            ]);

            foreach ($records as $record) {
                fputcsv($out, [
                    $record->project_code,
                    $record->name,
                    $record->business_name ?: $record->company?->company_name,
                    $record->client_name,
                    $record->current_phase,
                    $record->status,
                    $record->assigned_project_manager,
                    $record->assigned_consultant,
                    $record->assigned_associate,
                    optional($record->target_completion_date)->format('Y-m-d'),
                    $record->deal_value,
                ]);
            }

            fclose($out);
        }, $filename, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /**
     * Render the "Settings" configuration and policy gates reference view.
     */
    protected function renderOperationsSettings(bool $isRegular): View
    {
        return view('operations.settings', [
            'mode' => $isRegular ? 'regular' : 'project',
        ]);
    }
}
