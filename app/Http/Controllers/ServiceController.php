<?php

namespace App\Http\Controllers;

use App\Models\Service;
use App\Models\ServiceArea;
use App\Models\ServiceCategory;
use App\Models\ServiceVersion;
use App\Models\ServiceActivity;
use App\Models\ServiceRequirement;
use App\Models\GlobalRequirement;
use App\Models\ServiceAuditLog;
use App\Imports\ServicesMultiImport;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use App\Models\ServiceCustomField;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;


class ServiceController extends Controller implements HasMiddleware
{
    public static function middleware(): array
    {
        return [new Middleware(function ($request, $next) {
            $user = $request->user();
            abort_unless(
                $user && ($user->isAdmin() || $user->isSuperAdmin() || $user->hasPermission('access_services')),
                403
            );

            $readMethods = [
                'index',
                'show',
                'workspace',
                'reports',
                'exportReportsCsv',
                'exportReportsPdf',
                'exportDashboardCsv',
                'exportDashboardPdf',
                'exportAll',
                'exportAllCatalog',
                'export',
                'getAuditLogs',
                'getInheritedTerms',
                'usage',
            ];

            $method = $request->route()?->getActionMethod();
            if (! $request->isMethod('GET') || ! in_array($method, $readMethods, true)) {
                abort_unless(
                    $user->isAdmin() || $user->isSuperAdmin() || $user->hasPermission('create_sales_marketing'),
                    403
                );
            }

            return $next($request);
        })];
    }
    private function sendUserNotification($title, $message, $url)
    {
        if (auth()->check() && Schema::hasTable('notifications')) {
            DB::table('notifications')->insert([
                'id'              => (string) Str::uuid(),
                'type'            => 'App\Notifications\SystemNotification',
                'notifiable_type' => get_class(auth()->user()),
                'notifiable_id'   => auth()->id(),
                'data'            => json_encode([
                    'title'   => $title,
                    'message' => $message,
                    'url'     => $url,
                ]),
                'read_at'         => null,
                'created_at'      => now(),
                'updated_at'      => now(),
            ]);
        }
    }

    private function logAudit($serviceId, $action, $details = null)
    {
        if (!$serviceId) {
            return;
        }

        if (Schema::hasTable('service_audit_logs')) {
            $userName = auth()->check()
                ? auth()->user()->name
                : 'System User';

            $data = [
                'service_id'  => $serviceId,
                'user_name'   => $userName,
                'action'      => $action,
                'title'       => $action,
                'details'     => $details,
                'description' => $details,
                'message'     => $details,
            ];

            $validData = [];

            foreach ($data as $key => $value) {
                if (Schema::hasColumn('service_audit_logs', $key)) {
                    $validData[$key] = $value;
                }
            }

            ServiceAuditLog::create($validData);
        }
    }

    public function getAuditLogs(Service $service)
    {
        if (!Schema::hasTable('service_audit_logs')) {
            return response()->json([]);
        }

        $logs = ServiceAuditLog::where('service_id', $service->id)
            ->latest()
            ->get()
            ->map(function ($log) {
                $user = $log->user_name ?? 'System User';
                $words = explode(' ', trim($user));

                $initials = count($words) >= 2
                    ? strtoupper(
                        substr($words[0], 0, 1) .
                        substr(end($words), 0, 1)
                    )
                    : strtoupper(substr($user, 0, 2));

                return [
                    'id'       => $log->id,
                    'initials' => $initials ?: 'SU',
                    'user'     => $user,
                    'action'   => $log->action
                        ?? $log->title
                        ?? 'Service Action',
                    'details'  => $log->details
                        ?? $log->description
                        ?? $log->message
                        ?? 'No details recorded.',
                    'date'     => $log->created_at
                        ? $log->created_at->format('M d, Y, h:i A')
                        : '',
                ];
            });

        return response()->json($logs);
    }

    public function index(Request $request)
    {
        if (Service::count() === 0) {
            $this->autoSeedCatalog();
        }

        $allServicesCount = [
            'incomplete'   => Service::whereRaw('LOWER(status) = ?', ['incomplete'])->count(),
            'draft'        => Service::whereRaw('LOWER(status) = ?', ['draft'])->count(),
            'for_approval' => Service::whereRaw('LOWER(status) IN (?, ?, ?)', ['for_approval', 'pending_approval', 'pending approval'])->count(),
            'active'       => Service::whereRaw('LOWER(status) = ?', ['active'])->count(),
            'archived'     => Service::whereRaw('LOWER(status) = ?', ['archived'])->count(),
        ];

        $query = Service::query()->with('activeVersion');

        // MASTER SERVICE AREAS
        $serviceAreas = ServiceArea::where('status', 'active')
            ->orderBy('name')
            ->pluck('name');

        $existingServiceAreas = Service::whereNotNull('service_area')
            ->where('service_area', '!=', '')
            ->distinct()
            ->orderBy('service_area')
            ->pluck('service_area');

        $serviceAreas = $serviceAreas
            ->merge($existingServiceAreas)
            ->filter()
            ->unique()
            ->sort()
            ->values();

        // MASTER SERVICE CATEGORIES
        $serviceCategories = ServiceCategory::where('is_active', true)
            ->orderBy('name')
            ->pluck('name');

        $existingServiceCategories = Service::whereNotNull('category')
            ->where('category', '!=', '')
            ->distinct()
            ->orderBy('category')
            ->pluck('category');

        $serviceCategories = $serviceCategories
            ->merge($existingServiceCategories)
            ->filter()
            ->unique()
            ->sort()
            ->values();

        if ($request->filled('from_date')) {
            $query->whereDate(
                'created_at',
                '>=',
                $request->from_date
            );
        }

        if ($request->filled('to_date')) {
            $query->whereDate(
                'created_at',
                '<=',
                $request->to_date
            );
        }

        if ($request->filled('version')) {
            $query->whereHas('activeVersion', function ($q) use ($request) {
                $q->where(
                    'version_number',
                    $request->version
                );
            });
        }

        if ($request->filled('search')) {
            $search = $request->search;

            $query->where(function ($q) use ($search) {
                $q->where(
                    'name',
                    'like',
                    "%{$search}%"
                )
                ->orWhere(
                    'service_code',
                    'like',
                    "%{$search}%"
                )
                ->orWhere(
                    'short_name',
                    'like',
                    "%{$search}%"
                );
            });
        }

        if ($request->filled('status')) {
            if ($request->status === 'for_approval') {
                $query->whereIn('status', ['for_approval', 'pending_approval']);
            } else {
                $query->where('status', $request->status);
            }
        }

        if ($request->filled('category')) {
            $query->where(
                'category',
                $request->category
            );
        }

        if ($request->filled('engagement')) {
            $query->where(
                'engagement_behavior',
                $request->engagement
            );
        }

        if ($request->filled('service_area')) {
            $query->where(
                'service_area',
                $request->service_area
            );
        }

        $servicesForMetrics = (clone $query)->get();

        $perPage = $request->input(
            'per_page',
            10
        );

        $services = $query
            ->orderBy('created_at', 'desc')
            ->orderBy('id', 'desc')
            ->paginate($perPage)
            ->withQueryString();





            
        // ======================================================================
        // DYNAMIC DASHBOARD INSIGHTS / METRICS CARDS
        // ======================================================================

        $mostPurchasedService = null;
        $purchasedCount = 0;

        if (Schema::hasTable('proposals') && Schema::hasColumn('proposals', 'service_id')) {
            $topProposal = DB::table('proposals')
                ->select(
                    'service_id',
                    DB::raw('count(*) as total')
                )
                ->groupBy('service_id')
                ->orderBy('total', 'desc')
                ->first();

            if (
                $topProposal &&
                $topProposal->service_id
            ) {
                $mostPurchasedService = Service::find(
                    $topProposal->service_id
                );

                $purchasedCount = $topProposal->total;
            }
        }

        if (!$mostPurchasedService) {
            $mostPurchasedService = Service::first();
        }

        $highestPricedService = Service::query()
            ->join(
                'service_versions',
                'services.active_version_id',
                '=',
                'service_versions.id'
            )
            ->select(
                'services.*',
                'service_versions.standard_price'
            )
            ->orderBy(
                'service_versions.standard_price',
                'desc'
            )
            ->first();

        $mostLaborIntensiveService = Service::query()
            ->join(
                'service_versions',
                'services.active_version_id',
                '=',
                'service_versions.id'
            )
            ->select(
                'services.*',
                'service_versions.expected_hours'
            )
            ->orderBy(
                'service_versions.expected_hours',
                'desc'
            )
            ->first();

        $highestMarginService = null;

        if (
            Schema::hasColumn(
                'service_versions',
                'standard_price'
            )
            &&
            Schema::hasColumn(
                'service_versions',
                'cost_of_service'
            )
        ) {
            $highestMarginService = Service::query()
                ->join(
                    'service_versions',
                    'services.active_version_id',
                    '=',
                    'service_versions.id'
                )
                ->select(
                    'services.*',
                    'service_versions.standard_price',
                    'service_versions.cost_of_service'
                )
                ->orderByRaw(
                    '(service_versions.standard_price - service_versions.cost_of_service) DESC'
                )
                ->first();
        }

        $mostDiscountedService = null;
        $maxDiscountValue = 0;

        if (
            Schema::hasColumn(
                'service_versions',
                'max_discount'
            )
        ) {
            $mostDiscountedService = Service::query()
                ->join(
                    'service_versions',
                    'services.active_version_id',
                    '=',
                    'service_versions.id'
                )
                ->select(
                    'services.*',
                    'service_versions.max_discount'
                )
                ->orderBy(
                    'service_versions.max_discount',
                    'desc'
                )
                ->first();

            $maxDiscountValue =
                $mostDiscountedService->max_discount ?? 0;
        }

        $insights = [
            'most_purchased' => [
                'name'  => $mostPurchasedService->name ?? 'No data yet',
                'count' => $purchasedCount,
            ],

            'highest_revenue' => [
                'name' => $highestPricedService->name ?? 'No data yet',
                'amount' =>
                    $highestPricedService->standard_price ?? 0.00,
            ],

            'most_discounted' => [
                'name' =>
                    $mostDiscountedService->name ?? 'No data yet',
                'events' => $maxDiscountValue,
            ],

            'highest_margin' => [
                'name' =>
                    $highestMarginService->name ?? 'No data yet',
                'percentage' =>
                    (
                        $highestMarginService &&
                        isset(
                            $highestMarginService->standard_price,
                            $highestMarginService->cost_of_service
                        )
                    )
                        ? round(
                            (
                                (
                                    $highestMarginService->standard_price
                                    -
                                    $highestMarginService->cost_of_service
                                )
                                /
                                max(
                                    $highestMarginService->standard_price,
                                    1
                                )
                            ) * 100,
                            1
                        )
                        : 0,
            ],

            'most_labor_intensive' => [
                'name' =>
                    $mostLaborIntensiveService->name ?? 'No data yet',
                'hours' =>
                    $mostLaborIntensiveService->expected_hours ?? 0,
            ],

            'fastest_growing' => [
                'name' => 'No data yet',
                'rate' => 'No growth data',
            ],

            'declining_services' => [
                'name' => 'No data yet',
                'trend' => 'No trend data',
            ],
        ];

        return view(
            'services.index',
            compact(
                'services',
                'insights',
                'servicesForMetrics',
                'allServicesCount',
                'serviceAreas',
                'serviceCategories'
            )
        );
    }


    /*
    |--------------------------------------------------------------------------
    | STORE / QUICK ADD SERVICE
    |--------------------------------------------------------------------------
    */

    public function store(Request $request)
    {
        $validated = $request->validate([
            'name' => [
                'required',
                'string',
                'max:255',
            ],

            'service_area' => [
                'nullable',
                'string',
                'max:255',
            ],

            'category' => [
                'nullable',
                'string',
                'max:255',
            ],

            'engagement_behavior' => [
                'required',
                'in:project,regular,hybrid,both',
            ],

            'tax_treatment' => [
                'nullable',
                'string',
                'max:100',
            ],

            'short_description' => [
                'nullable',
                'string',
            ],
        ]);

        /*
        |--------------------------------------------------------------------------
        | GENERATE SERVICE CODE BEFORE FIRST SAVE
        |--------------------------------------------------------------------------
        |
        | services.service_code is NOT NULL in the current database.
        | Therefore the code must exist before the Service is saved.
        |
        */

        $nextServiceId =
            ((int) (Service::max('id') ?? 0)) + 1;

        $serviceCode =
            'SVC-' .
            str_pad(
                $nextServiceId,
                4,
                '0',
                STR_PAD_LEFT
            );

        /*
        |--------------------------------------------------------------------------
        | CREATE SERVICE
        |--------------------------------------------------------------------------
        */

        $service = new Service();

        $service->service_code =
            $serviceCode;

        $service->name =
            $validated['name'];
        $service->created_by = auth()->id();

        if (Schema::hasColumn('services', 'service_area')) {
            $service->service_area =
                $validated['service_area'] ?? null;
        }

        if (Schema::hasColumn('services', 'category')) {
            $service->category =
                $validated['category'] ?? null;
        }

        if (Schema::hasColumn('services', 'engagement_behavior')) {
            $service->engagement_behavior =
                $validated['engagement_behavior'];
        }

        if (Schema::hasColumn('services', 'short_description')) {
            $service->short_description =
                $validated['short_description'] ?? null;
        }

        if (Schema::hasColumn('services', 'status')) {
            $service->status =
                'incomplete';
        }

        /*
        |--------------------------------------------------------------------------
        | FIRST SAVE
        |--------------------------------------------------------------------------
        */

        $service->save();

        /*
        |--------------------------------------------------------------------------
        | CREATE INITIAL SERVICE VERSION
        |--------------------------------------------------------------------------
        */

        $versionData = [
            'service_id'     => $service->id,
            'version_number' => 'V1.0',
            'status'         => 'draft',
            'is_active'      => true,
        ];

        if (Schema::hasColumn('service_versions', 'tax_treatment')) {
            $versionData['tax_treatment'] =
                $validated['tax_treatment'] ?? null;
        }

        $version =
            ServiceVersion::create(
                $versionData
            );

        /*
        |--------------------------------------------------------------------------
        | LINK SERVICE TO INITIAL VERSION
        |--------------------------------------------------------------------------
        */

        if (Schema::hasColumn('services', 'active_version_id')) {
            $service->active_version_id =
                $version->id;

            $service->save();
        }

        /*
        |--------------------------------------------------------------------------
        | AUDIT
        |--------------------------------------------------------------------------
        */

        $this->logAudit(
            $service->id,
            'Service Created',
            'Created new service through Quick Add.'
        );

        /*
        |--------------------------------------------------------------------------
        | REDIRECT TO WORKSPACE
        |--------------------------------------------------------------------------
        */

        return redirect()
            ->route(
                'services.workspace',
                [
                    'service' => $service->id,
                    'mode'    => 'edit',
                    'tab'     => 'overview',
                ]
            )
            ->with(
                'success',
                'Service created successfully. Continue setup in the Service Workspace.'
            );
    }

    /*
    |--------------------------------------------------------------------------
    | SERVICE WORKSPACE
    |--------------------------------------------------------------------------
    */

    public function workspace(
        Request $request,
        Service $service
    ) {
        /*
        |--------------------------------------------------------------------------
        | LOAD ACTIVE VERSION
        |--------------------------------------------------------------------------
        */

        $service->load('activeVersion');

        $activeVersion = $service->activeVersion;

        /*
        |--------------------------------------------------------------------------
        | FALLBACK TO LATEST SERVICE VERSION
        |--------------------------------------------------------------------------
        */

        if (!$activeVersion) {
            $activeVersion = ServiceVersion::query()
                ->where(
                    'service_id',
                    $service->id
                )
                ->orderByDesc('is_active')
                ->orderByDesc('created_at')
                ->orderByDesc('id')
                ->first();
        }

        /*
        |--------------------------------------------------------------------------
        | ALL SERVICE VERSIONS
        |--------------------------------------------------------------------------
        */

        $versions = ServiceVersion::query()
            ->where(
                'service_id',
                $service->id
            )
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->get();

        /*
        |--------------------------------------------------------------------------
        | WORKFLOW ACTIVITIES
        |--------------------------------------------------------------------------
        */

        $activities = collect();

        if ($activeVersion) {
            $activities = ServiceActivity::query()
                ->where(
                    'service_version_id',
                    $activeVersion->id
                )
                ->orderBy('sequence')
                ->orderBy('id')
                ->get();
        }

        /*
        |--------------------------------------------------------------------------
        | SERVICE REQUIREMENTS
        |--------------------------------------------------------------------------
        */

        $requirementsQuery = ServiceRequirement::query()
            ->where(
                'service_id',
                $service->id
            );

        if ($activeVersion) {
            $requirementsQuery->where(
                'service_version_id',
                $activeVersion->id
            );
        }

        $requirements = $requirementsQuery
            ->orderBy('id')
            ->get();

        /*
        |--------------------------------------------------------------------------
        | GLOBAL REQUIREMENTS / TEMPLATE LIBRARY
        |--------------------------------------------------------------------------
        */
        $globalRequirements = collect();
        if (class_exists(\App\Models\GlobalRequirement::class)) {
            $globalRequirements = \App\Models\GlobalRequirement::all(); 
        } elseif (Schema::hasTable('global_requirements')) {
            $globalRequirements = DB::table('global_requirements')->get();
        } else {
            $globalRequirements = ServiceRequirement::whereNull('service_id')->get();
        }

        // Kunin ang aktwal na count ng na-filter na listahan
        $templateCount = $globalRequirements->count();
        /*
        |--------------------------------------------------------------------------
        | AUDIT HISTORY
        |--------------------------------------------------------------------------
        */

        $auditLogs = collect();

        if (
            Schema::hasTable(
                'service_audit_logs'
            )
        ) {
            $auditLogs = ServiceAuditLog::query()
                ->where(
                    'service_id',
                    $service->id
                )
                ->latest()
                ->paginate(5);
        }

        /*
        |--------------------------------------------------------------------------
        | WORKSPACE STATE
        |--------------------------------------------------------------------------
        */

        $currentTab = $request->input(
            'tab',
            'overview'
        );

        $canApprove = $request->user()->canApprove();

        $mode = $request->input(
            'mode',
            'view'
        );

        /*
        |--------------------------------------------------------------------------
        | VERSION ALIAS
        |--------------------------------------------------------------------------
        */

        $version = $activeVersion;

        $analyticsDates = $request->validate([
            'usage_from' => ['nullable', 'date_format:Y-m-d'],
            'usage_to' => ['nullable', 'date_format:Y-m-d', \Illuminate\Validation\Rule::when($request->filled('usage_from'), 'after_or_equal:usage_from')],
        ]);
        $catalogAnalytics = app(\App\Services\CatalogUsageAnalytics::class)
            ->forCatalogItem('service', (int) $service->id, $analyticsDates['usage_from'] ?? null, $analyticsDates['usage_to'] ?? null);

        /*
        |--------------------------------------------------------------------------
        | RETURN WORKSPACE
        |--------------------------------------------------------------------------
        */

        return view(
            'services.workspace',
            compact(
                'service',
                'catalogAnalytics',
                'activeVersion',
                'version',
                'versions',
                'activities',
                'requirements',
                'globalRequirements',
                'templateCount',
                'auditLogs',
                'currentTab',
                'mode',
                'canApprove'
            )
        );
    }

    /*
    |--------------------------------------------------------------------------
    | SERVICE PERFORMANCE REPORTS
    |--------------------------------------------------------------------------
    */

    public function reports(Request $request)
    {
        /*
        |--------------------------------------------------------------------------
        | SERVICE QUERY
        |--------------------------------------------------------------------------
        */

        $serviceQuery = Service::query();

        if ($request->filled('service_area')) {
            $serviceQuery->where(
                'service_area',
                $request->service_area
            );
        }

        if ($request->filled('category')) {
            $serviceQuery->where(
                'category',
                $request->category
            );
        }

        if ($request->filled('engagement')) {
            $serviceQuery->where(
                'engagement_behavior',
                $request->engagement
            );
        }

        if ($request->filled('status')) {
            if ($request->status === 'for_approval') {
                $serviceQuery->whereIn('status', ['for_approval', 'pending_approval']);
            } else {
                $serviceQuery->where('status', $request->status);
            }
        }

        /*
        |--------------------------------------------------------------------------
        | FILTERED SERVICE IDS
        |--------------------------------------------------------------------------
        */

        $serviceIds =
            (clone $serviceQuery)->pluck('id');

        /*
        |--------------------------------------------------------------------------
        | SERVICE COUNTS
        |--------------------------------------------------------------------------
        */

        $totalServices =
            (clone $serviceQuery)->count();

        $activeServices =
            (clone $serviceQuery)
                ->where(
                    'status',
                    'active'
                )
                ->count();


        /*
        |--------------------------------------------------------------------------
        | ENGAGEMENT QUERY
        |--------------------------------------------------------------------------
        */

        $totalEngagements = $this->countServiceEngagements($serviceIds, $request);

        /*
        |--------------------------------------------------------------------------
        | SERVICE REPORT ROWS
        |--------------------------------------------------------------------------
        */

        $services = $serviceQuery
    ->orderByDesc('id')
    ->paginate(10)
    ->withQueryString();

        foreach ($services as $service) {


        
            /*
            |--------------------------------------------------------------------------
            | SERVICE VERSION
            |--------------------------------------------------------------------------
            */

            $version = $service->activeVersion;

            /*
            |--------------------------------------------------------------------------
            | SERVICE VERSION DATA
            |--------------------------------------------------------------------------
            */

            $service->report_version =
                $version?->version_number ?? '—';

            $service->report_standard_price =
                $version?->standard_price ?? null;

            $service->report_unit_rate =
               $version?->unit_rate ?? null;

            $service->report_expected_hours =
                $version?->expected_hours ?? null;

            $service->report_reporting_frequency =
                $version?->reporting_frequency ?? null;

            /*
            |--------------------------------------------------------------------------
            | SERVICE ENGAGEMENT COUNTS
            |--------------------------------------------------------------------------
            */

            $service->report_engagements = $this->countServiceEngagements([$service->id], $request);
            $service->report_active = $this->countServiceEngagements([$service->id], $request, 'active');
            $service->report_completed = $this->countServiceEngagements([$service->id], $request, 'completed');
        }

        /*
        |--------------------------------------------------------------------------
        | FILTER OPTIONS
        |--------------------------------------------------------------------------
        */

        $serviceAreas = Service::query()
            ->whereNotNull('service_area')
            ->pluck('service_area')
            ->flatMap(function ($area) {
                if (is_array($area)) {
                    return $area;
                }
                $decoded = is_string($area) ? json_decode($area, true) : null;
                return is_array($decoded) ? $decoded : [$area];
            })
            ->map(fn ($area) => is_scalar($area) ? trim((string) $area) : '')
            ->filter()
            ->unique()
            ->sort()
            ->values();

        $categories = Service::query()
            ->whereNotNull('category')
            ->where(
                'category',
                '!=',
                ''
            )
            ->distinct()
            ->orderBy('category')
            ->pluck('category');

        $engagementTypes = Service::query()
            ->whereNotNull('engagement_behavior')
            ->where(
                'engagement_behavior',
                '!=',
                ''
            )
            ->distinct()
            ->orderBy('engagement_behavior')
            ->pluck('engagement_behavior');

        $status = Service::query()
            ->whereNotNull('status')
            ->where(
                'status',
                '!=',
                ''
            )
            ->distinct()
            ->orderBy('status')
            ->pluck('status');

        /*
        |--------------------------------------------------------------------------
        | VIEW
        |--------------------------------------------------------------------------
        */

        return view(
            'services.reports',
            compact(
                'services',
                'totalServices',
                'activeServices',
                'totalEngagements',
                'serviceAreas',
                'categories',
                'engagementTypes',
                'status'
            )
        );
    }


    /*
    |--------------------------------------------------------------------------
    | EXPORT SERVICE PERFORMANCE REPORT TO PDF
    |--------------------------------------------------------------------------
    */

    public function exportReportsPdf(Request $request)
    {
        $serviceQuery = Service::query();

        if ($request->filled('service_area')) {
            $serviceQuery->where('service_area', $request->service_area);
        }

        if ($request->filled('category')) {
            $serviceQuery->where('category', $request->category);
        }

        if ($request->filled('engagement')) {
            $serviceQuery->where(
                'engagement_behavior',
                $request->engagement
            );
        }

        if ($request->filled('status')) {
            $serviceQuery->where('status', $request->status);
        }

        $serviceIds = (clone $serviceQuery)->pluck('id');

        $totalServices = (clone $serviceQuery)->count();

        $activeServices = (clone $serviceQuery)
            ->where('status', 'active')
            ->count();


        $totalEngagements = $this->countServiceEngagements($serviceIds, $request);

        $services = $serviceQuery
            ->with('activeVersion')
            ->orderByDesc('id')
            ->get();

        foreach ($services as $service) {
            $version = $service->activeVersion;

            $service->report_version =
                $version?->version_number ?? '—';

            $service->report_standard_price =
                $version?->standard_price;

            $service->report_unit_rate =
                $version?->unit_rate;

            $service->report_expected_hours =
                $version?->expected_hours;

            $service->report_reporting_frequency =
                $version?->reporting_frequency;

            $service->report_engagements = $this->countServiceEngagements([$service->id], $request);
            $service->report_active = $this->countServiceEngagements([$service->id], $request, 'active');
            $service->report_completed = $this->countServiceEngagements([$service->id], $request, 'completed');
        }

        $filters = [
            'service_area' => $request->input('service_area'),
            'category'     => $request->input('category'),
            'engagement'   => $request->input('engagement'),
            'status'       => $request->input('status'),
            'from_date'    => $request->input('from_date'),
            'to_date'      => $request->input('to_date'),
        ];

       $pdf = \Barryvdh\DomPDF\Facade\Pdf::loadView(
            'exports.services-pdf', // Itinuro natin sa exports folder at bagong pangalan ng file
            compact(
                'services',
                'totalServices',
                'activeServices',
                'totalEngagements',
                'filters'
            )
        )->setPaper('a4', 'landscape');

        return $pdf->download('service-performance-report.pdf');
    }

    /** Export the same filtered service performance report as CSV. */
    public function exportReportsCsv(Request $request)
    {
        $query = Service::query()->with('activeVersion');
        foreach (['service_area' => 'service_area', 'category' => 'category', 'engagement' => 'engagement_behavior', 'status' => 'status'] as $filter => $column) {
            if ($request->filled($filter)) {
                $query->where($column, $request->input($filter));
            }
        }

        $serviceIds = (clone $query)->pluck('id');
        $totalServices = (clone $query)->count();
        $activeServices = (clone $query)->where('status', 'active')->count();
        $totalEngagements = $this->countServiceEngagements($serviceIds, $request);
        $services = $query->orderByDesc('id')->get();

        return response()->streamDownload(function () use ($services, $request, $totalServices, $activeServices, $totalEngagements) {
            $output = fopen('php://output', 'w');
            fwrite($output, "\xEF\xBB\xBF");
            fputcsv($output, ['Service Performance Report']);
            fputcsv($output, ['Total Services', $totalServices, 'Active Services', $activeServices, 'Engagements', $totalEngagements]);
            fputcsv($output, []);
            fputcsv($output, ['Applied Filters']);
            fputcsv($output, ['From Date', $request->input('from_date', 'All')]);
            fputcsv($output, ['To Date', $request->input('to_date', 'All')]);
            foreach (['Service Area' => 'service_area', 'Category' => 'category', 'Engagement' => 'engagement', 'Status' => 'status'] as $label => $key) {
                fputcsv($output, [$label, $request->input($key, 'All') ?: 'All']);
            }
            fputcsv($output, []);
            fputcsv($output, ['Service', 'Code', 'Category', 'Engagement', 'Frequency', 'Standard Price', 'Unit / Rate', 'Expected Hours', 'Engagements', 'Status']);

            foreach ($services as $service) {
                $version = $service->activeVersion;
                fputcsv($output, [
                    $service->name,
                    $service->service_code ?: 'SVC-' . sprintf('%04d', $service->id),
                    $service->category ?: '',
                    $service->engagement_behavior ?: '',
                    $version?->reporting_frequency ?: '',
                    $version?->standard_price ?? '',
                    $version?->unit_rate ?? '',
                    $version?->expected_hours ?? '',
                    $this->countServiceEngagements([$service->id], $request),
                    str_replace('_', ' ', $service->status ?: ''),
                ]);
            }
            fclose($output);
        }, 'service-performance-report.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    private function countServiceEngagements($serviceIds, Request $request, ?string $status = null): int
    {
        $ids = collect($serviceIds)->filter()->values()->all();
        if ($ids === [] || ! Schema::hasTable('engagements')) {
            return 0;
        }

        $query = \App\Models\Engagement::query();

        if (Schema::hasColumn('engagements', 'service_id')) {
            $query->whereIn('service_id', $ids);
        } elseif (Schema::hasColumn('engagements', 'service_version_id') && Schema::hasTable('service_versions')) {
            $versionIds = ServiceVersion::whereIn('service_id', $ids)->pluck('id')->all();
            if ($versionIds === []) {
                return 0;
            }
            $query->whereIn('service_version_id', $versionIds);
        } else {
            return 0;
        }

        if ($request->filled('from_date') && Schema::hasColumn('engagements', 'created_at')) {
            $query->whereDate('created_at', '>=', $request->input('from_date'));
        }
        if ($request->filled('to_date') && Schema::hasColumn('engagements', 'created_at')) {
            $query->whereDate('created_at', '<=', $request->input('to_date'));
        }
        if ($status !== null && Schema::hasColumn('engagements', 'status')) {
            $query->where('status', $status);
        }

        return $query->count();
    }

    /** Export the dashboard summary metrics as a PDF. */
    public function exportDashboardPdf(Request $request)
    {
        [$summary, $filters, $services] = $this->dashboardExportData($request);

        $pdf = \Barryvdh\DomPDF\Facade\Pdf::loadView(
            'services.dashboard_pdf',
            compact('summary', 'filters', 'services')
        )->setPaper('a4', 'landscape');

        return $pdf->download('services-dashboard-summary.pdf');
    }

    /** Stream the dashboard summary metrics and applied filters as CSV. */
    public function exportDashboardCsv(Request $request)
    {
        [$summary, $filters, $services] = $this->dashboardExportData($request);

        return response()->streamDownload(function () use ($summary, $filters, $services) {
            $output = fopen('php://output', 'w');
            fputcsv($output, ['Dashboard summary']);
            fputcsv($output, ['Metric', 'Value']);
            foreach ($summary as $label => $value) {
                fputcsv($output, [$label, $value]);
            }
            fputcsv($output, []);
            fputcsv($output, ['Applied filters']);
            fputcsv($output, ['Filter', 'Value']);
            foreach ($filters as $label => $value) {
                fputcsv($output, [$label, $value === '' ? 'All' : $value]);
            }
            fputcsv($output, []);
            fputcsv($output, ['Services']);
            fputcsv($output, [
                'Service Name', 'Code', 'Category', 'Company', 'Engagement',
                'Standard Price', 'Unit / Rate', 'Tax Treatment', 'Expected Hours', 'Status',
            ]);
            foreach ($services as $service) {
                fputcsv($output, array_values($service));
            }
            fclose($output);
        }, 'services-dashboard-summary.csv', [
            'Content-Type' => 'text/csv; charset=UTF-8',
        ]);
    }

    /** Build counts and filters consistently for both dashboard exports. */
    private function dashboardExportData(Request $request): array
    {
        $query = Service::query()->with('activeVersion');

        foreach (['from_date' => '>=', 'to_date' => '<='] as $field => $operator) {
            if ($request->filled($field)) {
                $query->whereDate('created_at', $operator, $request->input($field));
            }
        }
        if ($request->filled('version')) {
            $query->whereHas('activeVersion', fn ($q) => $q->where('version_number', $request->input('version')));
        }
        if ($request->filled('search')) {
            $search = $request->input('search');
            $query->where(fn ($q) => $q->where('name', 'like', "%{$search}%")
                ->orWhere('service_code', 'like', "%{$search}%")
                ->orWhere('short_name', 'like', "%{$search}%"));
        }
        foreach (['category' => 'category', 'engagement' => 'engagement_behavior', 'service_area' => 'service_area'] as $field => $column) {
            if ($request->filled($field)) {
                $query->where($column, $request->input($field));
            }
        }

        $summary = [
            'Total services' => Service::count(),
            'Active services' => Service::where('status', 'active')->count(),
            'Incomplete services' => Service::where('status', 'incomplete')->count(),
            'Draft services' => Service::where('status', 'draft')->count(),
            'For approval services' => Service::whereIn('status', ['for_approval', 'pending_approval'])->count(),
            'Archived services' => Service::where('status', 'archived')->count(),
        ];

        $highest = Service::query()->whereNotNull('active_version_id')
            ->join('service_versions', 'services.active_version_id', '=', 'service_versions.id')
            ->select('services.name', 'service_versions.standard_price')
            ->orderByDesc('service_versions.standard_price')
            ->first();
        $summary['Highest priced service'] = $highest
            ? $highest->name . ' (' . ($highest->standard_price ?? 0) . ')'
            : 'No data';

        if ($request->filled('status')) {
            if ($request->input('status') === 'for_approval') {
                $query->whereIn('status', ['for_approval', 'pending_approval']);
            } else {
                $query->where('status', $request->input('status'));
            }
        }

        $services = $query->orderByDesc('created_at')->orderByDesc('id')->get()->map(function ($service) {
            $version = $service->activeVersion;
            $category = $service->category;
            if (is_object($category)) {
                $category = $category->name ?? '-';
            }

            return [
                'Service Name' => $service->name,
                'Code' => $service->service_code ?: 'SVC-' . sprintf('%04d', $service->id),
                'Category' => $category ?: ($service->service_area ?: '-'),
                'Company' => $service->company ?: 'Global Catalog',
                'Engagement' => ucfirst($service->engagement_behavior ?: '-'),
                'Standard Price' => number_format((float) ($version->standard_price ?? $service->standard_price ?? 0), 2, '.', ''),
                'Unit / Rate' => ($version->unit_rate ?? $service->unit_rate)
                    ? number_format((float) ($version->unit_rate ?? $service->unit_rate), 2, '.', '') : '—',
                'Tax Treatment' => $version->tax_treatment ?? $service->tax_treatment ?? 'VAT Exclusive',
                'Expected Hours' => ($version->expected_hours ?? $service->expected_hours ?? 0) . ' hrs',
                'Status' => ucfirst(strtolower($service->status ?: 'incomplete')),
            ];
        })->all();

        $filters = [
            'Search' => $request->input('search', ''),
            'Status' => $request->input('status', ''),
            'Category' => $request->input('category', ''),
            'Engagement' => $request->input('engagement', ''),
            'Service area' => $request->input('service_area', ''),
            'Version' => $request->input('version', ''),
            'From date' => $request->input('from_date', ''),
            'To date' => $request->input('to_date', ''),
        ];

        return [$summary, $filters, $services];
    }


    public function updateVersion(
        Request $request,
        Service $service
    ) {
        $currentTab = $request->input('tab', 'overview');
        $nextTab = $request->input('next_tab');

    
    /*
    |--------------------------------------------------------------------------
    | FIND ACTIVE VERSION
    |--------------------------------------------------------------------------
    */

    $activeVersion = null;

    if (!empty($service->active_version_id)) {
        $activeVersion = ServiceVersion::query()
            ->where('id', $service->active_version_id)
            ->where('service_id', $service->id)
            ->first();
    }

    if (!$activeVersion) {
        $activeVersion = ServiceVersion::query()
            ->where('service_id', $service->id)
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->first();
    }

    if (!$activeVersion) {
        $activeVersion = ServiceVersion::create([
            'service_id' => $service->id,
            'version_number' => 'V1.0',
            'status' => 'draft',
            'is_active' => true,
        ]);

        $service->update([
            'active_version_id' => $activeVersion->id,
        ]);
    }

    /*
    |--------------------------------------------------------------------------
    | ALLOWED VERSION FIELDS
    |--------------------------------------------------------------------------
    */

    $possibleVersionFields = [
        'short_name',
        'expected_turnaround',
        'effective_date',
        'internal_description',
        'client_description',
        'about_service',
        'purpose',
        'when_to_use',
        'what_it_is_not',
        'scope_of_work',
        'deliverables',
        'client_responsibilities',
        'exclusions',
        'pricing_model',
        'payment_structure',
        'payment_notes',
        'currency',
        'standard_price',
        'unit_rate',
        'expected_hours',
        'tax_treatment',
        'min_price',
        'min_cap',
        'discount_allowed',
        'max_discount',
        'cost_of_service',
        'instantiation_mode',
        'recurrence_frequency',
        'billing_frequency',
        'instantiation_lead_days',
        'auto_carryover',
        'reporting_frequency',
        'project_reporting',
        'project_reporting_type',
        'report_content',
        'base_reference_date',
        'default_assignment_rule',
        'internal_reminder_days',
        'client_reminder_cadence',
        'notification_channel',
        'escalation_threshold_days',
        'escalation_target_role',
        'requirement_gate_rule',
    ];

    $fieldLabels = [
        'short_name' => 'Service Name',
        'expected_turnaround' => 'Expected Turnaround',
        'effective_date' => 'Effective Date',
        'internal_description' => 'Internal Description',
        'client_description' => 'Client Description',
        'about_service' => 'About Service',
        'purpose' => 'Purpose',
        'when_to_use' => 'When to Use',
        'what_it_is_not' => 'What Service Is Not',
        'scope_of_work' => 'Scope of Work',
        'deliverables' => 'Deliverables',
        'client_responsibilities' => 'Client Responsibilities',
        'exclusions' => 'Exclusions',
        'pricing_model' => 'Pricing Model',
        'payment_structure' => 'Payment Structure',
        'payment_notes' => 'Payment Notes',
        'currency' => 'Currency',
        'standard_price' => 'Standard Price',
        'unit_rate' => 'Unit Rate',
        'expected_hours' => 'Expected Hours',
        'tax_treatment' => 'Tax Treatment',
        'min_price' => 'Minimum Price',
        'min_cap' => 'Minimum Cap',
        'discount_allowed' => 'Discount Allowed',
        'max_discount' => 'Maximum Discount',
        'cost_of_service' => 'Cost of Service',
        'instantiation_mode' => 'Instantiation Mode',
        'recurrence_frequency' => 'Recurrence Frequency',
        'billing_frequency' => 'Billing Frequency',
        'instantiation_lead_days' => 'Instantiation Lead Days',
        'auto_carryover' => 'Auto Carryover',
        'reporting_frequency' => 'Reporting Frequency',
        'project_reporting' => 'Project Reporting',
        'project_reporting_type' => 'Project Reporting Type',
        'report_content' => 'Report Content',
        'base_reference_date' => 'Base Reference Date',
        'default_assignment_rule' => 'Default Assignment Rule',
        'internal_reminder_days' => 'Internal Reminder Days',
        'client_reminder_cadence' => 'Client Reminder Cadence',
        'notification_channel' => 'Notification Channel',
        'escalation_threshold_days' => 'Escalation Threshold Days',
        'escalation_target_role' => 'Escalation Target Role',
        'requirement_gate_rule' => 'Requirement Gate Rule',
    ];

    /*
    |--------------------------------------------------------------------------
    | COLLECT SUBMITTED FIELDS
    |--------------------------------------------------------------------------
    */

    $versionData = [];

    foreach ($possibleVersionFields as $field) {
        if (
            $request->exists($field)
            && Schema::hasColumn('service_versions', $field)
        ) {
            $versionData[$field] = $request->input($field);
        }
    }

    /*
    |--------------------------------------------------------------------------
    | CAPTURE OLD VALUES BEFORE SAVING
    |--------------------------------------------------------------------------
    */

    $oldValues = [];

    foreach ($versionData as $field => $newValue) {
        $oldValues[$field] = $activeVersion->getAttribute($field);
    }

    /*
    |--------------------------------------------------------------------------
    | SAVE VERSION
    |--------------------------------------------------------------------------
    */

    if (!empty($versionData)) {
        $activeVersion->forceFill($versionData);
        $activeVersion->save();
        
    }

   // Dito natin i-trigger ang notification papunta sa dashboard para sa services
    if (
        isset($versionData['notification_channel']) && 
        $versionData['notification_channel'] === 'app_only' &&
        isset($versionData['client_reminder_cadence'])
    ) {
        $cadenceValue = $versionData['client_reminder_cadence'];
        $cadenceFormatted = ucwords(str_replace(['_', '-'], ' ', $cadenceValue));
        
        $actor = auth()->user();

        if ($actor && Schema::hasTable('notifications')) {
            DB::table('notifications')->insert([
                'id'              => (string) Str::uuid(),
                'type'            => 'App\Notifications\SystemNotification',
                'notifiable_type' => get_class($actor),
                'notifiable_id'   => $actor->id,
                'data'            => json_encode([
                    'title'   => 'Task Reminder',
                    'message' => 'Service "' . ($activeVersion->short_name ?? $service->name) . '" reminder frequency: ' . $cadenceFormatted . '.',
                    'url'     => route('dashboard'), // Nakaturo na rin sa dashboard
                ]),
                'read_at'         => null,
                'created_at'      => now(),
                'updated_at'      => now(),
            ]);
        }
    }

    /*
    |--------------------------------------------------------------------------
    | LOG EACH CHANGED FIELD
    |--------------------------------------------------------------------------
    */

    foreach ($versionData as $field => $newValue) {
        $oldValue = $oldValues[$field] ?? null;

        $normalize = function ($value) {
            if ($value === null || $value === '') {
                return '';
            }

            if (is_bool($value)) {
                return $value ? '1' : '0';
            }

            if (is_array($value)) {
                return json_encode($value);
            }

            return trim((string) $value);
        };

        if ($normalize($oldValue) === $normalize($newValue)) {
            continue;
        }

        $label = $fieldLabels[$field]
            ?? ucwords(str_replace('_', ' ', $field));

        $oldText = ($oldValue === null || $oldValue === '')
            ? 'Empty'
            : (string) $oldValue;

        $newText = ($newValue === null || $newValue === '')
            ? 'Empty'
            : (string) $newValue;

        $this->logAudit(
            $service->id,
            $label . ' updated',
            "Changed from: {$oldText}\nTo: {$newText}"
        );
    }

    /*
    |--------------------------------------------------------------------------
    | LOG WORKSPACE SAVE
    |--------------------------------------------------------------------------
    */

    
    return redirect()
        ->route('services.workspace', [
            'service' => $service->id,
            'mode' => $request->input('mode', 'edit'),
            'tab' => $nextTab,
        ])
        ->with('success', 'Changes saved successfully!');
}


    public function submitForApproval(Service $service)
    {
        return DB::transaction(function () use ($service) {
            $service = Service::query()
                ->whereKey($service->id)
                ->lockForUpdate()
                ->firstOrFail();

            $version = $service->activeVersion()
                ->lockForUpdate()
                ->first();

            if (!$version) {
                return back()->with('error', 'No active service version found.');
            }

            abort_unless(
                in_array($version->status, ['draft', 'rejected'], true)
                    && !in_array($service->status, [
                        'pending_approval',
                        'for_approval',
                        'active',
                        'approved',
                        'archived',
                    ], true),
                409,
                'This service cannot be submitted from its current status.'
            );

            $version->update(['status' => 'pending_approval']);
            $service->update([
                'status' => 'pending_approval',
                'approved_by' => null,
                'approved_at' => null,
                'rejection_reason' => null,
                'rejected_by' => null,
                'rejected_at' => null,
            ]);

            $this->logAudit(
                $service->id,
                'Submitted for Approval',
                "Service {$version->version_number} submitted for approval."
            );

            $user = auth()->user();
            if ($user && ($user->canApprove() || $user->isAdmin() || $user->isSuperAdmin()) && \Illuminate\Support\Facades\Route::has('admin.dashboard.section')) {
                return redirect()
                    ->route('admin.dashboard.section', ['section' => 'services'])
                    ->with(
                        'success',
                        "Service {$version->version_number} submitted for approval successfully."
                    );
            }

            return redirect()
                ->route('services.workspace', [
                    'service' => $service->id,
                    'mode' => 'view',
                ])
                ->with(
                    'success',
                    "Service {$version->version_number} submitted for approval successfully."
                );
        });
    }

    public function approve(Request $request, Service $service)
    {
        return DB::transaction(function () use ($service, $request) {
            $service = Service::query()
                ->whereKey($service->id)
                ->lockForUpdate()
                ->firstOrFail();

            abort_unless(
                $request->user()->canApprove(),
                403
            );

            abort_unless(
                in_array($service->status, ['pending_approval', 'for_approval'], true),
                409,
                'Only pending services can be approved.'
            );

            $version = $service->activeVersion()
                ->lockForUpdate()
                ->firstOrFail();

            $service->update([
                'status' => 'active',
                'approved_by' => $request->user()->id,
                'approved_at' => now(),
                'rejected_by' => null,
                'rejected_at' => null,
                'rejection_reason' => null,
            ]);
            $version->update(['status' => 'approved']);

            $this->logAudit(
                $service->id,
                'Service Approved',
                "Approved by {$request->user()->name}."
            );

            return redirect()
                ->route('services.workspace', [
                    'service' => $service->id,
                    'mode' => 'view',
                ])
                ->with('success', 'Service approved successfully.');
        });
    }

    public function reject(Request $request, Service $service)
    {
        abort_unless(
            $request->user()->canApprove(),
            403
        );

        abort_unless(
            in_array($service->status, ['pending_approval', 'for_approval'], true),
            409,
            'Only pending services can be rejected.'
        );

        $validated = $request->validate([
            'rejection_reason' => ['nullable', 'string', 'min:3', 'max:2000'],
        ]);

        return DB::transaction(function () use ($service, $request, $validated) {
            $service = Service::query()
                ->whereKey($service->id)
                ->lockForUpdate()
                ->firstOrFail();

            abort_unless(
                $request->user()->canApprove(),
                403
            );

            abort_unless(
                in_array($service->status, ['pending_approval', 'for_approval'], true),
                409,
                'Only pending services can be rejected.'
            );

            $version = $service->activeVersion()
                ->lockForUpdate()
                ->firstOrFail();

            $service->update([
                'status' => 'rejected',
                'approved_by' => null,
                'approved_at' => null,
                'rejected_by' => $request->user()->id,
                'rejected_at' => now(),
                'rejection_reason' => $validated['rejection_reason'] ?? null,
            ]);
            $version->update(['status' => 'rejected']);

            $auditDetails = "Rejected by {$request->user()->name}.";
            if (!empty($validated['rejection_reason'])) {
                $auditDetails .= "\nComment: {$validated['rejection_reason']}";
            }

            $this->logAudit(
                $service->id,
                'Service Rejected',
                $auditDetails
            );

            return redirect()
                ->route('services.workspace', [
                    'service' => $service->id,
                    'mode' => 'view',
                ])
                ->with('success', 'Service rejected successfully.');
        });
    }

    public function storeActivity(
        Request $request,
        Service $service
    ) {
        $validated = $request->validate([
            'level' =>
                ['required', 'in:main,sub'],

            'name' =>
                ['required', 'string', 'max:255'],

            'description' =>
                ['nullable', 'string'],

            'sequence' =>
                ['nullable', 'integer', 'min:1'],

            'expected_days' =>
                ['nullable', 'numeric', 'min:0'],

            'expected_working_hours' =>
                ['nullable', 'numeric', 'min:0'],

            'is_billable' =>
                ['nullable', 'in:0,1'],

            'is_mandatory' =>
                ['nullable', 'in:0,1'],

            'parent_id' =>
                ['nullable', 'integer'],
        ]);

        $activeVersion = null;

        if (!empty($service->active_version_id)) {
            $activeVersion = ServiceVersion::query()
                ->where(
                    'id',
                    $service->active_version_id
                )
                ->where(
                    'service_id',
                    $service->id
                )
                ->first();
        }

        if (!$activeVersion) {
            $activeVersion = ServiceVersion::query()
                ->where(
                    'service_id',
                    $service->id
                )
                ->latest('created_at')
                ->latest('id')
                ->first();
        }

        if (!$activeVersion) {
            $activeVersion = ServiceVersion::create([
                'service_id'     => $service->id,
                'version_number' => 'V1.0',
                'status'         => 'draft',
                'is_active'      => true,
            ]);

            $service->update([
                'active_version_id' =>
                    $activeVersion->id,
            ]);
        }

        $parentId = null;

        if (
            ($validated['level'] ?? 'main')
            === 'sub'
        ) {
            $parentId =
                $validated['parent_id'] ?? null;

            if ($parentId) {
                $parentExists =
                    ServiceActivity::query()
                        ->where(
                            'id',
                            $parentId
                        )
                        ->where(
                            'service_version_id',
                            $activeVersion->id
                        )
                        ->exists();

                if (!$parentExists) {
                    $parentId = null;
                }
            }
        }

        $isMandatory =
            isset($validated['is_mandatory'])
                ? (bool) $validated['is_mandatory']
                : true;

        $isBillable =
            isset($validated['is_billable'])
                ? (bool) $validated['is_billable']
                : true;

        $activity =
            new ServiceActivity();

        $activity->service_version_id =
            $activeVersion->id;

        $activity->parent_id =
            $parentId;

        $activity->name =
            $validated['name'];

        $activity->description =
            $validated['description'] ?? null;

        // Awtomatikong alamin ang sunod na sequence number batay sa dami ng existing activities sa version na ito
        $maxSequence = ServiceActivity::query()
            ->where('service_version_id', $activeVersion->id)
            ->max('sequence');

        $activity->sequence = $maxSequence ? $maxSequence + 1 : 1;

        $activity->is_mandatory =
            $isMandatory;

        $activity->expected_working_hours =
            isset(
                $validated['expected_working_hours']
            )
                ? (float) $validated['expected_working_hours']
                : 0;

        $activity->expected_days =
            isset(
                $validated['expected_days']
            )
                ? (int) $validated['expected_days']
                : 0;

        $activity->is_billable =
            $isBillable;

        $activity->include_in_report =
            true;

        $activity->time_tracking_required =
            false;

        $activity->save();

        $this->logAudit(
            $service->id,
            'Activity Added',
            'Added workflow activity: ' .
            $activity->name
        );

        return redirect()
            ->route(
                'services.workspace',
                [
                    'service' => $service->id,
                    'mode'    => 'edit',
                    'tab'     => 'workflow',
                ]
            )
            ->with(
                'success',
                'Service activity added successfully.'
            );
    }

    public function updateActivity(
        Request $request,
        ServiceActivity $activity
    ) {
        return back()->with(
            'success',
            'Activity updated.'
        );
    }

    public function destroyActivity(
        ServiceActivity $activity
    ) {
        return back()->with(
            'success',
            'Activity deleted.'
        );
    }

    public function bulkActionActivities(
        Request $request,
        Service $service
    ) {
        return back()->with(
            'success',
            'Bulk action completed.'
        );
    }

    public function storeRequirement(
        Request $request,
        Service $service
    ) {
        $validated = $request->validate([
            'requirement_name' =>
                ['required', 'string', 'max:255'],

            'client_type' =>
                ['nullable', 'string', 'max:100'],

            'source' =>
                ['nullable', 'string', 'max:100'],

            'is_mandatory' =>
                ['nullable', 'boolean'],

            'file_required' =>
                ['nullable', 'boolean'],

            'conditional_rule' =>
                ['nullable', 'string', 'max:1000'],

            'validity_expiration' =>
                ['nullable', 'string', 'max:255'],

            'due_date' =>
                ['nullable', 'date'],

            'template_link' =>
                ['nullable', 'string', 'max:1000'],

            'instructions' =>
                ['nullable', 'string'],
        ]);

        $activeVersion = null;

        if (!empty($service->active_version_id)) {
            $activeVersion = ServiceVersion::query()
                ->where(
                    'id',
                    $service->active_version_id
                )
                ->where(
                    'service_id',
                    $service->id
                )
                ->first();
        }

        if (!$activeVersion) {
            $activeVersion = ServiceVersion::query()
                ->where(
                    'service_id',
                    $service->id
                )
                ->latest('created_at')
                ->latest('id')
                ->first();
        }

        if (!$activeVersion) {
            $activeVersion = ServiceVersion::create([
                'service_id'     => $service->id,
                'version_number' => 'V1.0',
                'status'         => 'draft',
                'is_active'      => true,
            ]);

            $service->update([
                'active_version_id' =>
                    $activeVersion->id,
            ]);
        }

        $requirement =
            ServiceRequirement::create([
                'service_id' =>
                    $service->id,

                'service_version_id' =>
                    $activeVersion->id,

                'requirement_name' =>
                    $validated['requirement_name'],

                'client_type' =>
                    $validated['client_type']
                    ?? 'All',

                'source' =>
                    $validated['source']
                    ?? 'Client-supplied',

                'is_mandatory' =>
                    (int) (
                        $validated['is_mandatory']
                        ?? 0
                    ),

                'file_required' =>
                    (int) (
                        $validated['file_required']
                        ?? 0
                    ),

                'conditional_rule' =>
                    $validated['conditional_rule']
                    ?? null,

                'validity_expiration' =>
                    $validated['validity_expiration']
                    ?? null,

                'due_date' =>
                    $validated['due_date']
                    ?? null,

                'template_link' =>
                    $validated['template_link']
                    ?? null,

                'instructions' =>
                    $validated['instructions']
                    ?? null,

                'status' =>
                    'active',
            ]);

        if (!empty($validated['requirement_name'])) {
            GlobalRequirement::firstOrCreate(
                [
                    'requirement_name' =>
                        $validated['requirement_name'],
                ],
                [
                    'client_type' =>
                        $validated['client_type']
                        ?? 'All',

                    'is_mandatory' =>
                        (bool) (
                            $validated['is_mandatory']
                            ?? false
                        ),

                    'source' =>
                        $validated['source']
                        ?? 'Client-supplied',

                    'file_required' =>
                        (bool) (
                            $validated['file_required']
                            ?? false
                        ),

                    'instructions' =>
                        $validated['instructions']
                        ?? null,

                    'validity_expiration' =>
                        $validated['validity_expiration']
                        ?? null,

                    'due_date' =>
                        $validated['due_date']
                        ?? null,

                    'status' =>
                        'active',
                ]
            );
        }

        $this->logAudit(
            $service->id,
            'Requirement Added',
            'Added requirement: ' .
            $requirement->requirement_name
        );

        return back()->with(
            'success',
            'Requirement added successfully.'
        );
    }

    public function updateRequirement(
        Request $request,
        ServiceRequirement $requirement
    ) {
        $validated = $request->validate([
            'requirement_name' =>
                ['required', 'string', 'max:255'],

            'client_type' =>
                ['nullable', 'string', 'max:100'],

            'source' =>
                ['nullable', 'string', 'max:100'],

            'is_mandatory' =>
                ['nullable', 'boolean'],

            'file_required' =>
                ['nullable', 'boolean'],

            'conditional_rule' =>
                ['nullable', 'string', 'max:1000'],

            'validity_expiration' =>
                ['nullable', 'string', 'max:255'],

            'due_date' =>
                ['nullable', 'date'],

            'template_link' =>
                ['nullable', 'string', 'max:1000'],

            'instructions' =>
                ['nullable', 'string'],
        ]);

        $requirement->update([
            'requirement_name' =>
                $validated['requirement_name'],

            'client_type' =>
                $validated['client_type']
                ?? 'All',

            'source' =>
                $validated['source']
                ?? 'Client-supplied',

            'is_mandatory' =>
                (int) (
                    $validated['is_mandatory']
                    ?? 0
                ),

            'file_required' =>
                (int) (
                    $validated['file_required']
                    ?? 0
                ),

            'conditional_rule' =>
                $validated['conditional_rule']
                ?? null,

            'validity_expiration' =>
                $validated['validity_expiration']
                ?? null,

            'due_date' =>
                $validated['due_date']
                ?? null,

            'template_link' =>
                $validated['template_link']
                ?? null,

            'instructions' =>
                $validated['instructions']
                ?? null,
        ]);

        $this->logAudit(
            $requirement->service_id,
            'Requirement Updated',
            'Updated requirement: ' .
            $requirement->requirement_name
        );

        return back()->with(
            'success',
            'Requirement updated successfully.'
        );
    }

    public function destroyRequirement(
        ServiceRequirement $requirement
    ) {
        $serviceId =
            $requirement->service_id;

        $requirement->delete();

        $this->logAudit(
            $serviceId,
            'Requirement Deleted',
            'Deleted requirement.'
        );

        return back()->with(
            'success',
            'Requirement deleted successfully.'
        );
    }

    public function bulkToTemplateLibrary(
        Request $request,
        Service $service
    ) {
        $requirementIds =
            $request->input(
                'requirement_ids',
                []
            );

        $requirements =
            ServiceRequirement::whereIn(
                'id',
                $requirementIds
            )->get();

        foreach ($requirements as $req) {
            GlobalRequirement::create([
                'requirement_name' =>
                    $req->requirement_name,

                'client_type' =>
                    $req->client_type
                    ?? 'All',

                'is_mandatory' =>
                    (bool) (
                        $req->is_mandatory
                        ?? false
                    ),

                'source' =>
                    $req->source
                    ?? 'Client-supplied',

                'file_required' =>
                    (bool) (
                        $req->file_required
                        ?? false
                    ),

                'instructions' =>
                    $req->instructions
                    ?? null,

                'validity_expiration' =>
                    $req->validity_expiration
                    ?? null,

                'due_date' =>
                    $req->due_date
                    ?? null,

                'status' =>
                    'active',
            ]);
        }

        return back()->with(
            'success',
            'Requirements successfully added to template library!'
        );
    }

    public function duplicate(
        Request $request,
        Service $service
    ) {
        $newService =
            $service->replicate();

        $newService->name =
            $service->name . ' (Copy)';

        $nextNum = ((int) Service::max('id')) + 1;
        do {
            $candidateCode = 'SVC-' . str_pad((string) $nextNum, 4, '0', STR_PAD_LEFT);
            $nextNum++;
        } while (Service::where('service_code', $candidateCode)->exists());

        $newService->service_code = $candidateCode;

        if (Schema::hasColumn('services', 'service_id')) {
            do {
                $candidateServiceId = (string) random_int(10000, 99999);
            } while (Service::where('service_id', $candidateServiceId)->exists());
            $newService->service_id = $candidateServiceId;
        }

        $newService->status = 'draft';
        $newService->active_version_id = null;
        if (Schema::hasColumn('services', 'approved_by')) {
            $newService->approved_by = null;
        }
        if (Schema::hasColumn('services', 'approved_at')) {
            $newService->approved_at = null;
        }
        if (Schema::hasColumn('services', 'rejected_by')) {
            $newService->rejected_by = null;
        }
        if (Schema::hasColumn('services', 'rejected_at')) {
            $newService->rejected_at = null;
        }
        if (Schema::hasColumn('services', 'rejection_reason')) {
            $newService->rejection_reason = null;
        }

        $newService->save();

        if ($service->activeVersion) {
            $newVersion =
                $service->activeVersion->replicate();

            $newVersion->service_id =
                $newService->id;
            $newVersion->status = 'draft';
            $newVersion->is_active = true;

            $newVersion->save();

            $newService->active_version_id =
                $newVersion->id;

            $newService->save();
        }

        return redirect()
            ->route(
                'services.workspace',
                [
                    'service' =>
                        $newService->id,
                    'mode' =>
                        'edit',
                ]
            )
            ->with(
                'success',
                'Service duplicated successfully!'
            );
    }

    public function getInheritedTerms(
        Service $service
    ) {
        return response()->json([]);
    }

    public function show(Service $service)
    {
        return redirect()->route('services.workspace', [
            'service' => $service->id,
            'mode' => 'view',
        ]);
    }

    public function export(Service $service)
    {
        $service->load(['activeVersion']);
        $version = $service->activeVersion;

        $payload = [
            'service_code' => $service->service_code,
            'name' => $service->name ?? $service->service_name,
            'short_name' => $service->short_name,
            'service_area' => $service->service_area,
            'category' => $service->category,
            'subcategory' => $service->subcategory,
            'engagement_behavior' => $service->engagement_behavior ?? 'project',
            'status' => $service->status,
            'standard_price' => $version?->standard_price ?? $service->price_fee,
            'pricing_model' => $version?->pricing_model,
            'internal_description' => $version?->internal_description,
            'client_description' => $version?->client_description,
            'scope_of_work' => $version?->scope_of_work,
            'deliverables' => $version?->deliverables,
        ];

        $filename = Str::slug($service->service_code ?: ('service-' . $service->id)) . '-spec.json';

        return response()->json($payload, 200, [
            'Content-Disposition' => 'attachment; filename="' . $filename . '"',
        ]);
    }

    public function import(Request $request)
    {
        $field = $request->hasFile('json_file') ? 'json_file' : 'import_file';

        $request->validate([
            $field => ['required', 'file', 'max:5120', 'mimes:json,csv,txt,xlsx'],
        ]);

        $file = $request->file($field);
        $result = app(ServicesMultiImport::class)->importFile($file, $request->user()?->id);

        if ($result['created'] === 0 && $result['updated'] === 0 && $result['errors'] !== []) {
            return back()->withErrors([$field => implode(' ', array_slice($result['errors'], 0, 5))]);
        }

        $summary = "Services imported successfully: {$result['created']} created, {$result['updated']} updated.";
        if ($result['skipped'] > 0) {
            $summary .= " Skipped {$result['skipped']} invalid record(s).";
        }

        return redirect()->route('services.index')->with('success', $summary);
    }

    public function exportAllCatalog(Request $request)
    {
        $format = strtolower((string) $request->query('format', 'csv'));

        if ($format === 'pdf') {
            $services = Service::with(['activeVersion', 'versions'])->orderByDesc('id')->get();
            $totalServices = $services->count();
            $activeCount = $services->filter(fn ($s) => strtolower((string) $s->status) === 'active')->count();
            $draftCount = $services->filter(fn ($s) => in_array(strtolower((string) $s->status), ['draft', 'incomplete', 'pending_approval', 'for_approval'], true))->count();
            $archivedCount = $services->filter(fn ($s) => strtolower((string) $s->status) === 'archived')->count();

            $pdf = \Barryvdh\DomPDF\Facade\Pdf::loadView('exports.services-pdf', compact(
                'services',
                'totalServices',
                'activeCount',
                'draftCount',
                'archivedCount'
            ));

            return $pdf->download('services_management_report_' . date('Y-m-d') . '.pdf');
        }

        return $this->exportAll();
    }

    public function bulkImportActivities(Request $request, Service $service)
    {
        $request->validate([
            'import_file' => ['required', 'file', 'max:5120', 'mimes:csv,txt'],
        ]);

        $version = $service->activeVersion ?? ServiceVersion::where('service_id', $service->id)->latest('id')->first();
        if (! $version) {
            return back()->with('error', 'No active version found for this service.');
        }

        $path = $request->file('import_file')->getRealPath();
        $imported = 0;

        DB::transaction(function () use ($path, $version, &$imported) {
            $handle = fopen($path, 'r');
            if ($handle === false) {
                return;
            }
            $rowIndex = 0;
            $nextSeq = (int) ServiceActivity::where('service_version_id', $version->id)->max('sequence');
            while (($row = fgetcsv($handle, 4096, ',')) !== false) {
                $rowIndex++;
                if ($rowIndex === 1) {
                    continue;
                }
                $title = trim((string) ($row[0] ?? ''));
                if ($title === '') {
                    continue;
                }
                $nextSeq++;
                ServiceActivity::create([
                    'service_version_id' => $version->id,
                    'title' => mb_substr($title, 0, 255),
                    'description' => trim((string) ($row[1] ?? '')) ?: null,
                    'estimated_hours' => is_numeric($row[2] ?? null) ? max(0, (float) $row[2]) : 0,
                    'sequence' => $nextSeq,
                ]);
                $imported++;
            }
            fclose($handle);
        });

        $this->logAudit($service->id, 'Bulk Imported Activities', "Imported {$imported} activity row(s).");

        return back()->with('success', "Successfully imported {$imported} activity item(s).");
    }

  public function archive(Service $service)
{
    $service->status = 'archived';
    $service->save();

    $this->logAudit($service->id, 'Service Archived', 'Service archived by ' . (auth()->user()?->name ?? 'User') . '.');

    return redirect()
        ->route('services.index')
        ->with(
            'success',
            'Archived.'
        );
}
    public function exportAll()
    {
        $services = \App\Models\Service::with('activeVersion')->orderBy('id')->get();
        $filename = "services-report.csv";

        $headers = [
            "Content-Type" => "text/csv; charset=UTF-8",
            "Content-Disposition" => "attachment; filename=\"$filename\"",
            "Cache-Control" => "no-store, no-cache",
        ];

        $callback = function () use ($services) {
            $handle = fopen('php://output', 'w');
            fwrite($handle, "\xEF\xBB\xBF");
            fputcsv($handle, ['ID', 'Service Code', 'Name', 'Category', 'Behavior', 'Standard Price', 'Status']);
            foreach ($services as $service) {
                fputcsv($handle, [
                    $service->id,
                    \App\Http\Controllers\ProductExportController::sanitizeCsvCell($service->service_code ?? ''),
                    \App\Http\Controllers\ProductExportController::sanitizeCsvCell($service->name ?? $service->service_name ?? ''),
                    \App\Http\Controllers\ProductExportController::sanitizeCsvCell($service->category ?? ''),
                    \App\Http\Controllers\ProductExportController::sanitizeCsvCell($service->engagement_behavior ?? ''),
                    $service->activeVersion?->standard_price ?? $service->price_fee ?? 0,
                    \App\Http\Controllers\ProductExportController::sanitizeCsvCell($service->status ?? ''),
                ]);
            }
            fclose($handle);
        };

        return response()->stream($callback, 200, $headers);
    }
    
    /*
    |--------------------------------------------------------------------------
    | DESTROY GLOBAL REQUIREMENT / TEMPLATE LIBRARY ITEM
    |--------------------------------------------------------------------------
    */
public function destroyGlobalRequirement($id)
    {
        // Debug para makita natin kung anong ID ang pinapasa
        // Kung gusto mong i-check, maaari mong tanggalin ang comment sa ibaba:
        // \Log::info("Deleting global requirement with ID: " . $id);

        $template = GlobalRequirement::where('id', $id)->first();

        if ($template) {
            $template->delete();
        } else {
            DB::table('global_requirements')->where('id', $id)->delete();
        }

        return back()->with('success', 'Template removed successfully.');
    }


    /*
    |--------------------------------------------------------------------------
    | STORE SERVICE CUSTOM FIELD
    |--------------------------------------------------------------------------
    */
    public function storeCustomField(Request $request, $id)
    {
        $service = Service::findOrFail($id);

        $validated = $request->validate([
            'field_label' => ['required', 'string', 'max:255'],
            'field_api_name' => ['nullable', 'string', 'max:255'],
            'field_type' => [
                'required',
                'string',
                'in:Single Line Text,Multi Line Text,Number,Currency,Picklist,Checkbox,Date,Lookup',
            ],
            'options' => ['nullable', 'string'],
            'is_required' => ['nullable', 'boolean'],
        ]);

        $label = trim($validated['field_label']);

        $apiName = trim($validated['field_api_name'] ?? '');

        $apiName = \Illuminate\Support\Str::snake(
            $apiName !== '' ? $apiName : $label
        );

        $baseApiName = $apiName;
        $counter = 2;

        while (
            $service->customFields()
                ->where('field_api_name', $apiName)
                ->exists()
        ) {
            $apiName = $baseApiName . '_' . $counter;
            $counter++;
        }

        $options = collect(
            preg_split('/\r\n|\r|\n/', $validated['options'] ?? '')
        )
            ->map(fn ($option) => trim($option))
            ->filter()
            ->values()
            ->all();

        $service->customFields()->create([
            'field_label' => $label,
            'field_api_name' => $apiName,
            'field_type' => $validated['field_type'],
            'options' => in_array(
                $validated['field_type'],
                ['Picklist', 'Lookup']
            ) ? $options : null,
            'is_required' => $request->boolean('is_required'),
            'is_active' => true,
        ]);

        return back()->with(
            'success',
            'Service custom field saved successfully.'
        );
    }

}
