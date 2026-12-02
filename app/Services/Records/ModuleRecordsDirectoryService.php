<?php

namespace App\Services\Records;

use App\Enums\RecordStatus;
use App\Enums\UserRole;
use App\Models\Company;
use App\Models\Record;
use App\Models\RecordClassification;
use App\Models\RecordFile;
use App\Models\RecordIndex;
use App\Models\RecordLink;
use App\Models\Transmittal;
use App\Models\User;
use App\Services\CompanyContext;
use App\Support\FileSize;
use Illuminate\Contracts\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Schema;

/**
 * Provides read-only, server-authorized views into the central Official Records
 * repository for the dedicated Company (/company) and Transmittal (/transmittal)
 * Records tabs without duplicating records or files and without unverified name matching.
 */
class ModuleRecordsDirectoryService
{
    private ?bool $transmittalItemRecordId = null;

    public function __construct(
        private readonly CompanyContext $context,
    ) {}

    public function assertModuleAccess(?User $user, string $module): void
    {
        abort_unless($user instanceof User, 401);

        // Phase 1 strictly restricts module Records tabs to internal users only.
        abort_if($user->isClient() || $user->isDisabled(), 403);

        Gate::forUser($user)->authorize('viewAny', Record::class);

        if ($module === 'company') {
            $allowed = $user->isSuperAdmin()
                || $user->isAdmin()
                || $user->hasPermission('access_company');

            abort_unless($allowed, 403, 'Unauthorized access to Company Records.');

            return;
        }

        if ($module === 'transmittal') {
            $allowed = $user->isSuperAdmin()
                || $user->isAdmin()
                || $user->hasPermission('access_transmittal')
                || $user->hasPermission('transmittal_v2_review');

            abort_unless($allowed, 403, 'Unauthorized access to Transmittal Records.');

            return;
        }

        abort(403);
    }

    public function canViewConfidential(?User $user): bool
    {
        if (! $user instanceof User || $user->isClient()) {
            return false;
        }

        if ($user->isSuperAdmin() || $user->isAdmin()) {
            return true;
        }

        $rawRole = is_string($user->role)
            ? strtolower(str_replace([' ', '-'], '_', trim($user->role)))
            : ($user->role instanceof UserRole ? $user->role->value : '');

        if (($explicitRole = UserRole::tryFrom($rawRole)) !== null) {
            return $explicitRole->canSeeConfidential();
        }

        return false;
    }

    /**
     * Ensure CompanyContext is initialized for central Records lookups without failing
     * when a user visits /company or /transmittal before /records.
     *
     * @return array{0: ?string, 1: ?string}
     */
    public function resolveCentralScope(?User $user): array
    {
        $userTenant = $user?->tenant_id;
        if (! $this->context->has()) {
            $defaultCompany = Company::query()->when($userTenant !== null, fn ($query) => $query->where('tenant_id', $userTenant))
                ->orderBy('created_at')->orderBy('id')->first();
            if ($defaultCompany instanceof Company) {
                $this->context->set($defaultCompany);
            }
        }

        if (! $this->context->has()) {
            return [null, null];
        }

        $current = $this->context->current();
        abort_if($userTenant !== null && (string) $current->tenant_id !== (string) $userTenant, 403);

        return [
            $current->tenant_id !== null ? (string) $current->tenant_id : null,
            (string) $current->id,
        ];
    }

    /**
     * Authorized companies within the active tenant scope.
     *
     * @return Collection<int, Company>
     */
    private function authorizedCompanies(?string $tenantId): Collection
    {
        return Company::query()
            ->when(
                $tenantId === null || $tenantId === '',
                static fn ($q) => $q->where(static fn ($inner) => $inner->whereNull('tenant_id')->orWhere('tenant_id', '')),
                static fn ($q) => $q->where('tenant_id', $tenantId),
            )
            ->orderBy('company_name')
            ->orderBy('id')
            ->get(['id', 'company_name', 'name', 'tenant_id']);
    }

    public function clients(): Collection
    {
        return $this->authorizedCompanies($this->context->current()->tenant_id);
    }

    /**
     * Build the full view payload for either the Company -> Records tab or Transmittal -> Records tab.
     *
     * @return array<string, mixed>
     */
    public function buildTabViewData(Request $request, string $module, ?string $lockedCompanyId = null): array
    {
        /** @var User|null $user */
        $user = $request->user();
        $this->assertModuleAccess($user, $module);

        [$tenantId, $firmCompanyId] = $this->resolveCentralScope($user);
        $filters = $this->extractFilters($request);
        if ($lockedCompanyId !== null && $lockedCompanyId !== '') {
            $filters['record_company'] = $lockedCompanyId;
        }

        if ($firmCompanyId === null) {
            $emptyPaginator = new \Illuminate\Pagination\LengthAwarePaginator([], 0, 15, 1, [
                'path' => $request->url(),
                'query' => $request->query(),
            ]);

            return [
                'moduleRecords' => $emptyPaginator,
                'moduleRecordPayloads' => [],
                'moduleCompanies' => collect(),
                'moduleClassifications' => collect(),
                'moduleIndexes' => collect(),
                'moduleFilters' => $filters,
            ];
        }

        $authorizedCompanies = $this->authorizedCompanies($tenantId);
        $authorizedCompaniesById = $authorizedCompanies->keyBy('id');
        $authorizedCompanyIds = $authorizedCompanies->map(static fn (Company $company): string => (string) $company->id)->all();

        $baseQuery = $this->approvedOfficialRecordsBaseQuery($user, $tenantId, $firmCompanyId);

        if ($module === 'company') {
            $this->applyVerifiedCompanyScope($baseQuery, $authorizedCompanyIds, $filters['record_company']);
        } else {
            $this->applyVerifiedTransmittalScope($baseQuery, $authorizedCompanyIds, $filters['record_company']);
        }

        $this->applySearchAndSchemeFilters($baseQuery, $filters, $module);

        $paginator = $baseQuery
            ->with([
                'files' => static fn ($q) => $q->when(
                    $tenantId === null || $tenantId === '',
                    static fn ($inner) => $inner->where(static fn ($t) => $t->whereNull('tenant_id')->orWhere('tenant_id', '')),
                    static fn ($inner) => $inner->where('tenant_id', $tenantId),
                )
                    ->where('company_id', $firmCompanyId)->currentMasterFirst()
                    ->select(['id', 'record_id', 'original_name', 'file_role', 'mime_type', 'extension', 'size_bytes']),
                'links' => fn ($q) => $this->loadDirectoryLinks($q->getQuery(), $module),
            ])
            ->select('records.*')
            ->addSelect([
                'classification_code' => $this->schemeField(RecordClassification::query(), 'record_classification_id', 'code'),
                'classification_name' => $this->schemeField(RecordClassification::query(), 'record_classification_id', 'name'),
                'index_code' => $this->schemeField(RecordIndex::query(), 'record_index_id', 'code'),
                'index_name' => $this->schemeField(RecordIndex::query(), 'record_index_id', 'name'),
                'filed_by_name' => User::query()->select('name')->whereColumn('users.id', 'records.filed_by'),
            ])
            ->latest('filed_at')
            ->latest('created_at')
            ->orderBy('id')
            ->paginate(15, ['*'], 'records_page')
            ->withQueryString();

        $transmittalMap = $module === 'transmittal'
            ? $this->resolveTransmittalMetadataForRecords($paginator->getCollection())
            : [];

        $payloads = $paginator->getCollection()
            ->map(fn (Record $record): array => $this->mapRecordPayload(
                $record,
                $module,
                $authorizedCompaniesById,
                $transmittalMap[(string) $record->id] ?? [],
                $filters['record_company'],
            ))
            ->keyBy('id')
            ->all();

        [$classifications, $indexes] = $this->schemeOptions($tenantId, $firmCompanyId);

        return [
            'moduleRecords' => $paginator,
            'moduleRecordPayloads' => $payloads,
            'moduleCompanies' => $authorizedCompanies,
            'moduleClassifications' => $classifications,
            'moduleIndexes' => $indexes,
            'moduleFilters' => $filters,
        ];
    }

    private function schemeOptions(?string $tenantId, string $companyId): Collection
    {
        $scopeTenant = static function ($query) use ($tenantId): void {
            if ($tenantId === null || $tenantId === '') {
                $query->where(static fn ($inner) => $inner->whereNull('tenant_id')->orWhere('tenant_id', ''));
            } else {
                $query->where('tenant_id', $tenantId);
            }
        };

        $indexes = DB::table('record_indexes')
            ->select('id', 'code', 'name', 'record_classification_id')
            ->tap($scopeTenant)
            ->where(['company_id' => $companyId, 'is_active' => true]);

        return DB::table('record_classifications')
            ->select('id', 'code', 'name')
            ->selectRaw('NULL AS record_classification_id')
            ->tap($scopeTenant)
            ->where(['company_id' => $companyId, 'is_active' => true])
            ->unionAll($indexes)
            ->orderBy('code')
            ->get()
            ->partition(static fn ($option): bool => $option->record_classification_id === null);
    }

    private function loadDirectoryLinks(Builder $query, string $module): Builder
    {
        $this->scopedLinks($query)->select('record_links.*');

        if ($module === 'transmittal') {
            $query->leftJoin('transmittals', function ($join): void {
                $join->whereRaw('CAST(transmittals.id AS CHAR) = record_links.linked_id')
                    ->whereIn('record_links.linked_type', ['transmittal', 'Transmittal', Transmittal::class]);
            })->addSelect([
                'transmittals.tracking_number as linked_tracking_number',
                'transmittals.transmittal_no as linked_transmittal_no',
                'transmittals.subject as linked_transmittal_subject',
            ]);
        }

        return $query;
    }

    private function schemeField(Builder $scheme, string $recordKey, string $field): Builder
    {
        $table = $scheme->getModel()->getTable();

        return $scheme->select($field)
            ->whereColumn("{$table}.id", "records.{$recordKey}")
            ->whereColumn("{$table}.tenant_id", 'records.tenant_id')
            ->whereColumn("{$table}.company_id", 'records.company_id');
    }

    /**
     * Authorize and resolve a single RecordFile for inline preview or download inside a module tab.
     */
    public function resolveAuthorizedModuleFile(Request $request, string $module, string $fileId): RecordFile
    {
        /** @var User|null $user */
        $user = $request->user();
        $this->assertModuleAccess($user, $module);

        [$tenantId, $firmCompanyId] = $this->resolveCentralScope($user);
        abort_if($firmCompanyId === null, 404);

        $authorizedCompanyIds = $this->authorizedCompanies($tenantId)
            ->map(static fn (Company $company): string => (string) $company->id)->all();
        $records = $this->approvedOfficialRecordsBaseQuery($user, $tenantId, $firmCompanyId, includeConfidential: true);
        if ($module === 'company') {
            $this->applyVerifiedCompanyScope($records, $authorizedCompanyIds, '');
        } else {
            $this->applyVerifiedTransmittalScope($records, $authorizedCompanyIds, '');
        }

        $file = RecordFile::query()
            ->when(
                $tenantId === null || $tenantId === '',
                static fn ($q) => $q->where(static fn ($inner) => $inner->whereNull('tenant_id')->orWhere('tenant_id', '')),
                static fn ($q) => $q->where('tenant_id', $tenantId)
            )
            ->where('company_id', $firmCompanyId)
            ->whereIn('record_id', $records->select('records.id'))
            ->with('record')
            ->findOrFail($fileId);

        $record = $file->record;
        abort_unless($record instanceof Record && $record->isFiled(), 404);

        if ($record->is_confidential && ! $this->canViewConfidential($user)) {
            abort(403, 'You are not authorized to view confidential records.');
        }

        Gate::forUser($user)->authorize('view', $record);

        return $file;
    }

    /**
     * @return array<string, string>
     */
    public function extractFilters(Request $request): array
    {
        $filters = [];
        foreach (['record_q', 'record_company', 'record_classification', 'record_index'] as $name) {
            $value = $request->query($name, '');
            $filters[$name] = is_string($value) ? trim($value) : '';
        }

        return $filters;
    }

    private function approvedOfficialRecordsBaseQuery(?User $user, ?string $tenantId, string $firmCompanyId, bool $includeConfidential = false): Builder
    {
        $query = Record::query()
            ->when(
                $tenantId === null || $tenantId === '',
                static fn (Builder $q) => $q->where(static fn (Builder $inner) => $inner->whereNull('tenant_id')->orWhere('tenant_id', '')),
                static fn (Builder $q) => $q->where('tenant_id', $tenantId)
            )
            ->where('company_id', $firmCompanyId)
            ->where('status', RecordStatus::Filed)
            ->whereNotNull('document_reference')
            ->where('document_reference', '!=', '');

        if (! $includeConfidential && ! $this->canViewConfidential($user)) {
            $query->where('is_confidential', false);
        }

        return $query;
    }

    /**
     * Verified Company association ONLY (via records.client_id or verified record_links row).
     * Never matches by free-text company name.
     *
     * @param  array<int, string>  $authorizedCompanyIds
     */
    public function applyVerifiedCompanyScope(Builder $query, array $authorizedCompanyIds, string $selectedCompanyId): void
    {
        if ($authorizedCompanyIds === []) {
            $query->whereRaw('1 = 0');

            return;
        }

        $targetIds = $authorizedCompanyIds;
        if ($selectedCompanyId !== '') {
            if (! in_array($selectedCompanyId, $authorizedCompanyIds, true)) {
                $query->whereRaw('1 = 0');

                return;
            }
            $targetIds = [$selectedCompanyId];
        }

        $query->where(fn (Builder $client) => $client->whereIn('client_id', $authorizedCompanyIds)
            ->orWhereNull('client_id')->orWhere('client_id', ''))
            ->where(fn (Builder $association) => $association->whereIn('client_id', $targetIds)
                ->orWhereHas('links', fn (Builder $link) => $this->companyLinks($link)->whereIn('linked_id', $targetIds)));
    }

    /**
     * Verified Transmittal association ONLY (via polymorphic record_links or transmittal_items.record_id).
     *
     * @param  array<int, string>  $authorizedCompanyIds
     */
    private function applyVerifiedTransmittalScope(Builder $query, array $authorizedCompanyIds, string $selectedCompanyId): void
    {
        $hasItemRecordId = $this->hasTransmittalItemRecordId();

        $query->where(function (Builder $outer) use ($hasItemRecordId): void {
            $outer->whereHas('links', fn (Builder $link) => $this->transmittalLinks($link)->where('linked_id', '!=', ''));

            if ($hasItemRecordId) {
                $outer->orWhereExists(static function ($sub): void {
                    $sub->select(DB::raw(1))
                        ->from('transmittal_items')
                        ->join('transmittals', 'transmittals.id', '=', 'transmittal_items.transmittal_id')
                        ->whereColumn('transmittal_items.record_id', 'records.id');
                });
            }
        });

        if ($selectedCompanyId !== '') {
            $this->applyVerifiedCompanyScope($query, $authorizedCompanyIds, $selectedCompanyId);

            return;
        }

        $query->where(function (Builder $scope) use ($authorizedCompanyIds): void {
            $this->applyVerifiedCompanyScope($scope, $authorizedCompanyIds, '');
            $scope->orWhere(function (Builder $untagged): void {
                $untagged->where(fn (Builder $client) => $client->whereNull('client_id')->orWhere('client_id', ''))
                    ->whereDoesntHave('links', fn (Builder $link) => $this->companyLinks($link));
            });
        });
    }

    private function companyLinks(Builder $link): Builder
    {
        return $this->scopedLinks($link)->whereIn('linked_type', ['company', 'Company', Company::class]);
    }

    private function transmittalLinks(Builder $link): Builder
    {
        return $this->scopedLinks($link)->whereIn('linked_type', ['transmittal', 'Transmittal', Transmittal::class]);
    }

    private function scopedLinks(Builder $link): Builder
    {
        $tenantId = $this->context->current()->tenant_id;

        return $link
            ->when(
                $tenantId === null || $tenantId === '',
                static fn (Builder $q) => $q->where(static fn (Builder $inner) => $inner->whereNull('record_links.tenant_id')->orWhere('record_links.tenant_id', '')),
                static fn (Builder $q) => $q->where('record_links.tenant_id', $tenantId),
            )
            ->where('record_links.company_id', $this->context->id());
    }

    private function hasTransmittalItemRecordId(): bool
    {
        return $this->transmittalItemRecordId ??= Schema::hasColumn('transmittal_items', 'record_id');
    }

    /**
     * @param  array<string, string>  $filters
     */
    private function applySearchAndSchemeFilters(Builder $query, array $filters, string $module): void
    {
        if ($filters['record_q'] !== '') {
            $escaped = '%' . str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $filters['record_q']) . '%';
            $query->where(function (Builder $inner) use ($escaped, $module): void {
                $inner->whereRaw("title LIKE ? ESCAPE '!'", [$escaped])
                    ->orWhereRaw("document_reference LIKE ? ESCAPE '!'", [$escaped])
                    ->orWhereRaw("external_reference_number LIKE ? ESCAPE '!'", [$escaped])
                    ->orWhereRaw("source LIKE ? ESCAPE '!'", [$escaped])
                    ->orWhereRaw("record_number LIKE ? ESCAPE '!'", [$escaped]);

                if ($module === 'transmittal') {
                    $inner->orWhereHas('links', function (Builder $lq) use ($escaped): void {
                        $this->transmittalLinks($lq)
                            ->where(static function (Builder $m) use ($escaped): void {
                                $m->whereRaw("linked_id LIKE ? ESCAPE '!'", [$escaped])
                                    ->orWhereRaw("linked_label LIKE ? ESCAPE '!'", [$escaped])
                                    ->orWhereExists(static function ($parent) use ($escaped): void {
                                        $parent->selectRaw('1')->from('transmittals')
                                            ->whereRaw('CAST(transmittals.id AS CHAR) = record_links.linked_id')
                                            ->where(fn ($ref) => $ref->whereRaw("tracking_number LIKE ? ESCAPE '!'", [$escaped])
                                                ->orWhereRaw("transmittal_no LIKE ? ESCAPE '!'", [$escaped]));
                                    });
                            });
                    });

                    if ($this->hasTransmittalItemRecordId()) {
                        $inner->orWhereExists(static function ($item) use ($escaped): void {
                            $item->selectRaw('1')->from('transmittal_items')
                                ->join('transmittals', 'transmittals.id', '=', 'transmittal_items.transmittal_id')
                                ->whereColumn('transmittal_items.record_id', 'records.id')
                                ->where(fn ($ref) => $ref->whereRaw("tracking_number LIKE ? ESCAPE '!'", [$escaped])
                                    ->orWhereRaw("transmittal_no LIKE ? ESCAPE '!'", [$escaped]));
                        });
                    }
                }
            });
        }

        if ($filters['record_classification'] !== '') {
            $code = $filters['record_classification'];
            $query->whereHas('classification', fn (Builder $classification) => $this->schemeField($classification, 'record_classification_id', 'code')->where('code', $code));
        }

        if ($filters['record_index'] !== '') {
            $code = $filters['record_index'];
            $query->whereHas('index', fn (Builder $index) => $this->schemeField($index, 'record_index_id', 'code')->where('code', $code));
        }
    }

    /**
     * Resolve associated Transmittal reference numbers in a single batch without N+1 queries.
     *
     * @param  Collection<int, Record>  $records
     * @return array<string, array<int, array{ref: string, label: string}>>
     */
    private function resolveTransmittalMetadataForRecords(Collection $records): array
    {
        if ($records->isEmpty()) {
            return [];
        }

        $result = [];

        foreach ($records as $record) {
            $recId = (string) $record->id;
            $result[$recId] = [];

            foreach ($record->links as $link) {
                if (! in_array($link->linked_type, ['transmittal', 'Transmittal', Transmittal::class], true)) {
                    continue;
                }
                $ref = trim((string) ($link->linked_tracking_number ?: $link->linked_transmittal_no ?: $link->linked_id));
                if ($ref !== '') {
                    $result[$recId][$ref] = [
                        'ref' => $ref,
                        'label' => $link->linked_transmittal_subject
                            ? "{$ref} — {$link->linked_transmittal_subject}"
                            : ($link->linked_label ?: $ref),
                    ];
                }
            }
        }

        if ($this->hasTransmittalItemRecordId()) {
            $recordIds = $records->pluck('id')->map(static fn ($id): string => (string) $id)->all();
            $itemRows = DB::table('transmittal_items')
                ->join('transmittals', 'transmittals.id', '=', 'transmittal_items.transmittal_id')
                ->whereIn('transmittal_items.record_id', $recordIds)
                ->select([
                    'transmittal_items.record_id',
                    'transmittals.id as transmittal_id',
                    'transmittals.tracking_number',
                    'transmittals.transmittal_no',
                    'transmittals.subject',
                ])
                ->get();

            foreach ($itemRows as $row) {
                $recId = (string) $row->record_id;
                $ref = trim((string) ($row->tracking_number ?: $row->transmittal_no ?: ('TRN-' . $row->transmittal_id)));
                $result[$recId][$ref] = [
                    'ref' => $ref,
                    'label' => $row->subject ? "{$ref} — {$row->subject}" : $ref,
                ];
            }
        }

        return array_map(static fn (array $map): array => array_values($map), $result);
    }

    /**
     * @param  Collection<string, Company>  $authorizedCompaniesById
     * @param  array<int, array{ref: string, label: string}>  $transmittalRefs
     * @return array<string, mixed>
     */
    private function mapRecordPayload(
        Record $record,
        string $module,
        Collection $authorizedCompaniesById,
        array $transmittalRefs,
        string $selectedCompanyId,
    ): array {
        $resolvedCompanyId = $selectedCompanyId !== '' ? $selectedCompanyId : $this->resolveVerifiedRecordCompanyId($record, $authorizedCompaniesById);
        $companyModel = $resolvedCompanyId !== null ? $authorizedCompaniesById->get($resolvedCompanyId) : null;

        $previewRouteName = $module === 'company'
            ? 'company.records.files.preview'
            : 'transmittal.records.files.preview';
        $downloadRouteName = $module === 'company'
            ? 'company.records.files.download'
            : 'transmittal.records.files.download';

        $files = $record->files->map(static fn (RecordFile $file): array => [
            'id' => (string) $file->id,
            'name' => $file->original_name,
            'role' => $file->file_role->value === 'master' ? 'Master File' : 'Supporting File',
            'mimeType' => $file->mime_type,
            'extension' => strtoupper((string) $file->extension),
            'sizeFormatted' => FileSize::humanize((int) $file->size_bytes),
            'renderMode' => $file->renderMode(),
            'previewUrl' => route($previewRouteName, ['file' => $file->id]),
            'downloadUrl' => route($downloadRouteName, ['file' => $file->id]),
        ])->values()->all();

        $masterFile = $files[0] ?? null;

        return [
            'id' => (string) $record->id,
            'recordNumber' => (string) ($record->record_number ?: $record->document_reference),
            'documentReference' => (string) $record->document_reference,
            'title' => $record->title,
            'companyId' => $resolvedCompanyId,
            'companyName' => $companyModel ? (string) ($companyModel->company_name ?: $companyModel->name) : '—',
            'transmittalRefs' => $transmittalRefs,
            'classificationCode' => $record->classification_code ?? '—',
            'classificationLabel' => $record->classification_code
                ? sprintf('%s — %s', $record->classification_code, $record->classification_name)
                : '—',
            'indexCode' => $record->index_code ?? '—',
            'indexLabel' => $record->index_code
                ? sprintf('%s — %s', $record->index_code, $record->index_name)
                : '—',
            'documentDate' => $record->document_date?->format('Y-m-d') ?? '—',
            'source' => $record->source ?: '—',
            'externalReference' => $record->external_reference_number ?: '—',
            'notes' => $record->notes ?: '—',
            'statusLabel' => 'Approved / Filed',
            'filedAt' => $record->filed_at?->format('Y-m-d H:i') ?? '—',
            'filedBy' => $record->filed_by_name ?? '—',
            'storageFormatted' => FileSize::humanize((int) $record->storage_bytes),
            'isConfidential' => (bool) $record->is_confidential,
            'masterPreviewUrl' => $masterFile['previewUrl'] ?? null,
            'masterDownloadUrl' => $masterFile['downloadUrl'] ?? null,
            'files' => $files,
        ];
    }

    public function resolveVerifiedRecordCompanyId(Record $record, Collection $authorizedCompaniesById): ?string
    {
        if (filled($record->client_id)) {
            return (string) $record->client_id;
        }

        $companyLink = $record->links->first(
            static fn (RecordLink $link): bool => in_array($link->linked_type, ['company', 'Company', Company::class], true)
                && (string) $link->tenant_id === (string) $record->tenant_id
                && (string) $link->company_id === (string) $record->company_id
                && $authorizedCompaniesById->has($link->linked_id)
        );

        return $companyLink ? (string) $companyLink->linked_id : null;
    }

    /**
     * List authorized filed Official Records for the Transmittal Smart Upload "Record Management" picker.
     *
     * @return Collection<int, array<string, mixed>>
     */
    public function listRecordsForTransmittalPicker(?User $user): Collection
    {
        if (! $user instanceof User || $user->isClient() || $user->isDisabled()) {
            return collect();
        }

        if (! Gate::forUser($user)->allows('viewAny', Record::class)) {
            return collect();
        }

        [$tenantId, $firmCompanyId] = $this->resolveCentralScope($user);
        if ($firmCompanyId === null) {
            return collect();
        }

        $authorizedCompaniesById = $this->authorizedCompanies($tenantId)->keyBy('id');

        $records = $this->approvedOfficialRecordsBaseQuery($user, $tenantId, $firmCompanyId)
            ->whereHas('links', fn ($q) => $this->scopedLinks($q)->where('linked_type', 'transmittal_ready'))
            ->with([
                'files' => static fn ($q) => $q->when(
                    $tenantId === null || $tenantId === '',
                    static fn ($inner) => $inner->where(static fn ($t) => $t->whereNull('tenant_id')->orWhere('tenant_id', '')),
                    static fn ($inner) => $inner->where('tenant_id', $tenantId),
                )
                    ->where('company_id', $firmCompanyId)
                    ->currentMasterFirst()
                    ->select(['id', 'record_id', 'original_name', 'file_role', 'mime_type', 'extension', 'size_bytes']),
                'links' => fn ($q) => $this->scopedLinks($q->getQuery())->select('record_links.*'),
            ])
            ->select('records.*')
            ->addSelect([
                'classification_code' => $this->schemeField(RecordClassification::query(), 'record_classification_id', 'code'),
                'classification_name' => $this->schemeField(RecordClassification::query(), 'record_classification_id', 'name'),
                'index_code' => $this->schemeField(RecordIndex::query(), 'record_index_id', 'code'),
                'index_name' => $this->schemeField(RecordIndex::query(), 'record_index_id', 'name'),
            ])
            ->latest('filed_at')
            ->latest('created_at')
            ->limit(200)
            ->get();

        return $records->map(function (Record $record) use ($authorizedCompaniesById): ?array {
            $master = $record->files->first();
            if (! $master instanceof RecordFile) {
                return null;
            }

            $companyId = $this->resolveVerifiedRecordCompanyId($record, $authorizedCompaniesById);
            $company = $companyId !== null ? $authorizedCompaniesById->get($companyId) : null;
            $companyName = $company ? (string) ($company->company_name ?: $company->name) : '';

            return [
                'record_id' => (string) $record->id,
                'file_id' => (string) $master->id,
                'record_number' => (string) ($record->record_number ?: $record->document_reference),
                'title' => (string) $record->title,
                'original_name' => (string) $master->original_name,
                'company_name' => $companyName,
                'classification_label' => $record->classification_code
                    ? sprintf('%s — %s', $record->classification_code, $record->classification_name)
                    : '',
                'index_label' => $record->index_code
                    ? sprintf('%s — %s', $record->index_code, $record->index_name)
                    : '',
                'external_reference' => (string) ($record->external_reference_number ?? ''),
                'size_bytes' => (int) ($master->size_bytes ?? 0),
                'size_formatted' => FileSize::humanize((int) ($master->size_bytes ?? 0)),
                'mime_type' => (string) ($master->mime_type ?? 'application/pdf'),
                'preview_url' => route('records.files.preview', ['file' => $master->id]),
                'download_url' => route('records.files.download', ['file' => $master->id]),
            ];
        })->filter()->values();
    }

    /**
     * Resolve and authorize a Record + RecordFile being attached directly from Record Management to a Transmittal.
     *
     * @return array{record: Record, file: RecordFile}|null
     */
    public function resolveAuthorizedRecordForTransmittal(?User $user, string $recordId, ?string $fileId = null): ?array
    {
        if (! $user instanceof User || $user->isClient() || $user->isDisabled()) {
            return null;
        }

        if (! Gate::forUser($user)->allows('viewAny', Record::class)) {
            return null;
        }

        [$tenantId, $firmCompanyId] = $this->resolveCentralScope($user);
        if ($firmCompanyId === null) {
            return null;
        }

        $record = $this->approvedOfficialRecordsBaseQuery($user, $tenantId, $firmCompanyId)
            ->whereKey($recordId)
            ->first();

        if (! $record instanceof Record || ! Gate::forUser($user)->allows('view', $record)) {
            return null;
        }

        $fileQuery = RecordFile::query()
            ->when(
                $tenantId === null || $tenantId === '',
                static fn ($q) => $q->where(static fn ($inner) => $inner->whereNull('tenant_id')->orWhere('tenant_id', '')),
                static fn ($q) => $q->where('tenant_id', $tenantId),
            )
            ->where('company_id', $firmCompanyId)
            ->where('record_id', $record->id);

        $file = ($fileId !== null && $fileId !== '')
            ? $fileQuery->whereKey($fileId)->first()
            : $fileQuery->currentMasterFirst()->first();

        if (! $file instanceof RecordFile) {
            return null;
        }

        return ['record' => $record, 'file' => $file];
    }
}
