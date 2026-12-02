<?php

namespace App\Http\Controllers\Records;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreClassificationRequest;
use App\Http\Requests\StoreIndexRequest;
use App\Models\RecordClassification;
use App\Models\RecordIndex;
use App\Services\CompanyContext;
use App\Services\Records\RecordLookups;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * The official Classification and Index scheme.
 *
 * Every read and every write is scoped to the active company. Nothing here
 * accepts a tenant or company from the request: the context resolves them, so a
 * hand-crafted payload cannot touch another company's scheme.
 *
 * Both writes forget the cached lookups afterwards. Without that, a code created
 * here would be missing from the register's and the queue's dropdowns for as long
 * as the cache entry lived, which is the screen the user reaches next.
 */
class RecordClassificationController extends Controller
{
    public function __construct(
        private readonly CompanyContext $context,
        private readonly RecordLookups $lookups,
    ) {}

    /**
     * The scheme as a two-level tree: every Classification with its Indexes.
     *
     * Inactive rows are shown rather than hidden, with the status spelled out, so
     * a retired code that old Records still reference stays visible instead of
     * silently vanishing from the structure.
     */
    public function index(): View
    {
        Gate::authorize('viewAny', RecordClassification::class);

        $tenantId = $this->context->tenantId();
        $companyId = $this->context->id();

        $classifications = RecordClassification::query()
            ->where('tenant_id', $tenantId)
            ->where('company_id', $companyId)
            ->with(['indexes' => fn ($query) => $query->orderBy('sort_order')->orderBy('code')])
            ->orderBy('code')
            ->get()
            ->sortBy('code', SORT_NATURAL | SORT_FLAG_CASE)
            ->values();

        $classifications->each(function (RecordClassification $classification): void {
            $classification->setRelation(
                'indexes',
                $classification->indexes->sortBy('code', SORT_NATURAL | SORT_FLAG_CASE)->values()
            );
        });

        return view('records.classifications', [
            'title' => 'Classifications',
            'classifications' => $classifications,
            'scheme' => $classifications->map(fn (RecordClassification $classification): array => [
                'code' => $classification->code,
                'name' => $classification->name,
                // Everything a search should match in this block: the
                // Classification's own fields plus every Index beneath it. The
                // block is shown or hidden as a unit so a hit on an Index Code
                // keeps its parent Classification on screen.
                'text' => $classification->searchText(),
                'nextIndexCode' => $classification->nextIndexCode($classification->indexes->pluck('code')),
            ])->values()->all(),
            'canManage' => Gate::allows('manageScheme'),
        ]);
    }

    public function storeClassification(StoreClassificationRequest $request): RedirectResponse
    {
        $classification = RecordClassification::query()->create([
            'tenant_id' => $request->tenantId(),
            'company_id' => $request->companyId(),
            'code' => trim((string) $request->input('code')),
            'name' => trim((string) $request->input('name')),
            'description' => $request->input('description'),
            'is_active' => true,
        ]);

        $this->forgetLookups();

        return back()
            ->with('setup_tab', 'classifications')
            ->with('status', sprintf('Classification %s was added.', $classification->code));
    }

    /**
     * Add an Index beneath an existing Classification.
     *
     * The parent is named by its code and resolved inside the active company. A
     * code from another company does not resolve, so there is no route to
     * attaching an Index to a Classification this user cannot see.
     */
    public function storeIndex(StoreIndexRequest $request, string $classification): RedirectResponse
    {
        $parent = $request->parent();

        if ($parent === null || $parent->code !== $classification) {
            throw (new ModelNotFoundException)->setModel(RecordClassification::class);
        }

        $index = DB::transaction(function () use ($parent, $request): RecordIndex {
            $parent = RecordClassification::query()
                ->where('tenant_id', $parent->tenant_id)
                ->where('company_id', $parent->company_id)
                ->lockForUpdate()->findOrFail($parent->getKey());
            $indexes = $parent->indexes()->get(['code', 'sort_order']);
            $code = $request->boolean('auto_code')
                ? $parent->nextIndexCode($indexes->pluck('code'))
                : trim((string) $request->validated('code'));

            if ($code === null || $indexes->contains('code', $code)) {
                throw ValidationException::withMessages(['code' => 'An available Sub Code could not be assigned.']);
            }

            return $parent->indexes()->create([
                'tenant_id' => $parent->tenant_id,
                'company_id' => $parent->company_id,
                'code' => $code,
                'name' => trim((string) $request->validated('name')),
                'description' => $request->validated('description'),
                'sort_order' => (int) $indexes->max('sort_order') + 1,
                'is_active' => true,
            ]);
        });

        $this->forgetLookups();

        return back()
            ->with('setup_tab', 'classifications')
            ->with('status', sprintf('Index %s was added under %s.', $index->code, $parent->code));
    }

    public function updateClassification(Request $request, string $classification): RedirectResponse
    {
        Gate::authorize('create', RecordClassification::class);

        $tenantId = $this->context->tenantId();
        $companyId = $this->context->id();

        $recordClassification = RecordClassification::query()
            ->where('tenant_id', $tenantId)
            ->where('company_id', $companyId)
            ->where(function ($q) use ($classification) {
                $q->where('code', $classification)->orWhere('id', $classification);
            })
            ->firstOrFail();

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string', 'max:2000'],
            'is_active' => ['nullable'],
        ]);

        $recordClassification->update([
            'name' => trim($validated['name']),
            'description' => $validated['description'] ?? null,
            'is_active' => $request->boolean('is_active', true),
        ]);

        $this->forgetLookups();

        return back()
            ->with('setup_tab', 'classifications')
            ->with('status', sprintf('Classification %s was updated.', $recordClassification->code));
    }

    public function updateIndex(Request $request, string $classification, string $index): RedirectResponse
    {
        Gate::authorize('create', RecordClassification::class);

        $tenantId = $this->context->tenantId();
        $companyId = $this->context->id();

        $recordClassification = RecordClassification::query()
            ->where('tenant_id', $tenantId)
            ->where('company_id', $companyId)
            ->where(function ($q) use ($classification) {
                $q->where('code', $classification)->orWhere('id', $classification);
            })
            ->firstOrFail();

        $recordIndex = RecordIndex::query()
            ->where('tenant_id', $tenantId)
            ->where('company_id', $companyId)
            ->where('record_classification_id', $recordClassification->getKey())
            ->where(function ($q) use ($index) {
                $q->where('code', $index)->orWhere('id', $index);
            })
            ->firstOrFail();

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string', 'max:2000'],
            'is_active' => ['nullable'],
            'sections' => ['nullable', 'array'],
        ]);

        $advancedConfig = null;
        if ($request->has('sections')) {
            $sections = array_values(array_filter((array) $request->input('sections', [])));
            $advancedConfig = !empty($sections) ? ['sections' => $sections] : null;
        }

        $recordIndex->update([
            'name' => trim($validated['name']),
            'description' => $validated['description'] ?? null,
            'is_active' => $request->boolean('is_active', true),
            'advanced_field_config' => $advancedConfig,
        ]);

        $this->forgetLookups();

        return back()
            ->with('setup_tab', 'classifications')
            ->with('status', sprintf('Index %s was updated.', $recordIndex->code));
    }

    /**
     * Drop this company's cached scheme lookups after a write.
     *
     * Called straight after the create rather than through afterCommit: there is
     * no surrounding transaction here, and dropping the cache early is harmless —
     * a stale entry skipped is one query, whereas a missed invalidation would hide
     * the code the user just created from the dropdowns they reach next.
     */
    private function forgetLookups(): void
    {
        $this->lookups->forget();
    }
}
