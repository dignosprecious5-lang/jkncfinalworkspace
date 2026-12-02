<?php

namespace Tests\Feature;

use App\Enums\FileRole;
use App\Enums\LinkRelationship;
use App\Enums\OcrStatus;
use App\Enums\RecordStatus;
use App\Enums\UserRole;
use App\Models\Company;
use App\Models\Record;
use App\Models\RecordClassification;
use App\Models\RecordFile;
use App\Models\RecordIndex;
use App\Models\RecordIntakeItem;
use App\Models\RecordLink;
use App\Models\Tenant;
use App\Models\Transmittal;
use App\Models\TransmittalItem;
use App\Models\User;
use App\Models\UserPermission;
use App\Services\Records\DocumentIntelligenceService;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

class ModuleRecordsTabsTest extends TestCase
{
    private Company $firmCompany;

    private Company $clientAlpha;

    private Company $clientBeta;

    private User $adminUser;

    private RecordClassification $taxClass;

    private RecordClassification $corpClass;

    private RecordIndex $form2303Index;

    private RecordIndex $gisIndex;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'transmittal_v2.enabled' => true,
            'transmittal_v2.optional_features.smart_upload' => true,
            'transmittal_v2.optional_features.ocr' => true,
        ]);

        Storage::fake('local');
        Storage::fake('public');

        $this->firmCompany = $this->seedTenantAndCompany();
        $tenantId = $this->firmCompany->tenant_id;

        $this->clientAlpha = Company::query()->create([
            'tenant_id' => $tenantId,
            'code' => 'ALPHA',
            'name' => 'Alpha Holdings Inc.',
            'company_name' => 'Alpha Holdings Inc.',
        ]);

        $this->clientBeta = Company::query()->create([
            'tenant_id' => $tenantId,
            'code' => 'BETA',
            'name' => 'Beta Logistics Corp.',
            'company_name' => 'Beta Logistics Corp.',
        ]);

        $this->adminUser = User::factory()->create([
            'name' => 'Records Admin',
            'role' => 'admin',
            'must_change_password' => false,
        ]);

        $this->actingInCompany($this->firmCompany, $this->adminUser);

        $this->taxClass = RecordClassification::query()->create([
            'tenant_id' => $tenantId,
            'company_id' => $this->firmCompany->id,
            'code' => '401',
            'name' => 'BIR & Tax',
            'is_active' => true,
            'sort_order' => 401,
        ]);

        $this->corpClass = RecordClassification::query()->create([
            'tenant_id' => $tenantId,
            'company_id' => $this->firmCompany->id,
            'code' => '301',
            'name' => 'Entity & Ownership',
            'is_active' => true,
            'sort_order' => 301,
        ]);

        $this->form2303Index = RecordIndex::query()->create([
            'tenant_id' => $tenantId,
            'company_id' => $this->firmCompany->id,
            'record_classification_id' => $this->taxClass->id,
            'code' => '401-4',
            'name' => 'Form 2303',
            'sort_order' => 1,
            'is_active' => true,
        ]);

        $this->gisIndex = RecordIndex::query()->create([
            'tenant_id' => $tenantId,
            'company_id' => $this->firmCompany->id,
            'record_classification_id' => $this->corpClass->id,
            'code' => '301-6',
            'name' => 'GIS',
            'sort_order' => 1,
            'is_active' => true,
        ]);
    }

    public function test_add_link_connects_records_without_creating_another_file(): void
    {
        $source = $this->createFiledRecord($this->clientAlpha, $this->taxClass, $this->form2303Index);
        $target = $this->createFiledRecord($this->clientAlpha, $this->taxClass, $this->form2303Index);
        $fileCount = RecordFile::query()->count();

        $this->get(route('records.links.picker', ['record' => $source->id]))->assertOk()->assertSee('Link a Record');
        $this->post(route('records.links.store', ['record' => $source->id]), [
            'target' => $target->id,
            'link_type' => LinkRelationship::Supports->value,
        ])->assertRedirect()->assertSessionHasNoErrors();

        $this->assertDatabaseHas('record_links', ['record_id' => $source->id, 'linked_id' => $target->id, 'linked_type' => Record::class]);
        $this->assertDatabaseHas('record_links', ['record_id' => $target->id, 'linked_id' => $source->id, 'linked_type' => Record::class]);
        $this->assertDatabaseCount('record_files', $fileCount);
    }

    public function test_register_searches_displayed_record_ids_and_ocr_and_keeps_the_classifier(): void
    {
        $record = $this->createFiledRecord($this->clientAlpha, $this->taxClass, $this->form2303Index, [
            'record_number' => 'REC-2026-000183',
            'title' => 'Sample filing',
            'source' => 'Unlisted filing agency',
        ]);
        $record->files()->firstOrFail()->forceFill(['ocr_text' => 'Unique searchable wording'])->save();

        foreach ([$record->record_number, 'Unique searchable wording'] as $term) {
            $result = $this->get(route('records.index', ['q' => $term]))->assertOk();
            $this->assertSame([$record->id], $result->viewData('records')->pluck('id')->all());
            $payload = $result->viewData('workspaceRecords')[0];
            $this->assertContains('Unlisted filing agency', $result->viewData('sources'));
            $this->assertSame($record->record_number, $payload['recordNumber']);
            $this->assertSame($this->adminUser->name, $payload['filedBy']);
        }
    }

    public function test_sub_classification_automatically_allocates_the_next_code_for_its_parent(): void
    {
        $retired = $this->taxClass->indexes()->create([
            'tenant_id' => $this->firmCompany->tenant_id,
            'company_id' => $this->firmCompany->id,
            'code' => '401-09',
            'name' => 'Retired index',
            'is_active' => false,
        ]);

        foreach (['401-10', '401-11'] as $expectedCode) {
            $this->post(route('records.classifications.indexes.store', ['classification' => $this->taxClass->code]), [
                'classification' => $this->taxClass->code,
                'auto_code' => '1',
                'code' => '999-44',
                'name' => 'Automatic index '.$expectedCode,
            ])->assertRedirect()->assertSessionHasNoErrors();

            $this->assertDatabaseHas('record_indexes', [
                'record_classification_id' => $this->taxClass->id,
                'code' => $expectedCode,
            ]);
        }

        $this->assertFalse($retired->refresh()->is_active);
        $this->assertDatabaseMissing('record_indexes', ['code' => '999-44']);
    }

    public function test_archive_displays_the_record_number_without_the_document_reference(): void
    {
        $record = $this->createFiledRecord($this->clientAlpha, $this->taxClass, $this->form2303Index, [
            'record_number' => 'REC-2026-000256',
            'document_reference' => 'F8X64',
            'status' => RecordStatus::Archived,
            'archived_at' => now(),
        ]);

        $this->get(route('records.archive.index'))->assertOk()
            ->assertSee($record->record_number)->assertDontSee($record->document_reference)->assertDontSee('Doc Ref');
    }

    public function test_sub_classification_code_is_generated_from_its_parent_and_suffix(): void
    {
        $this->post(route('records.classifications.indexes.store', ['classification' => $this->taxClass->code]), [
            'classification' => $this->taxClass->code,
            'sub_number' => '2',
            'code' => '999-44',
            'name' => 'Test index',
        ])->assertRedirect()->assertSessionHasNoErrors();

        $this->assertDatabaseHas('record_indexes', [
            'record_classification_id' => $this->taxClass->id,
            'code' => '401-02',
            'name' => 'Test index',
        ]);
    }

    public function test_ocr_suggests_metadata_from_document_content_and_keeps_unlisted_issuer(): void
    {
        $item = RecordIntakeItem::query()->create([
            'tenant_id' => $this->firmCompany->tenant_id,
            'company_id' => $this->firmCompany->id,
            'title' => 'scan001',
            'uploaded_by' => $this->adminUser->id,
        ]);
        $file = RecordFile::query()->create([
            'tenant_id' => $this->firmCompany->tenant_id,
            'company_id' => $this->firmCompany->id,
            'record_intake_item_id' => $item->id,
            'file_role' => FileRole::Master,
            'original_name' => 'scan001.pdf',
            'disk' => 'local',
            'path' => 'records/test-scan001.pdf',
            'mime_type' => 'application/pdf',
            'extension' => 'pdf',
            'size_bytes' => 200,
            'checksum_sha256' => hash('sha256', 'test-scan001'),
            'ocr_status' => OcrStatus::Ready,
            'uploaded_by' => $this->adminUser->id,
            'ocr_text' => "CERTIFICATE OF REGISTRATION\nForm 2303\nTaxpayer Name: ALPHA HOLDINGS, INC.\nIssued by: Example Regional Authority\nReference No: SAMPLE-12345",
        ]);

        $suggestions = app(DocumentIntelligenceService::class)->detect($item);

        $this->assertStringContainsString('Certificate of Registration', $suggestions['title']);
        $this->assertSame('SAMPLE-12345', $suggestions['external_reference_number']);
        $this->assertSame('Example Regional Authority', $suggestions['source']);
        $this->assertSame((string) $this->taxClass->id, $suggestions['classification_id']);
        $this->assertSame((string) $this->form2303Index->id, $suggestions['index_id']);

        $match = ['id' => (string) $this->clientAlpha->id, 'name' => $this->clientAlpha->company_name];
        $queue = $this->get(route('records.unclassified'))->assertOk();
        $this->assertSame($match, collect($queue->viewData('drawerItems'))->firstWhere('id', $item->id)['detectedClient']);
        $this->getJson(route('records.files.status', ['file' => $file->id]))->assertOk()->assertJsonPath('detectedClient', $match);

        $file->forceFill(['ocr_text' => 'Alpha Holdings Inc. and Beta Logistics Corp.'])->save();
        $this->getJson(route('records.files.status', ['file' => $file->id]))->assertOk()->assertJsonPath('detectedClient', null);

        $foreignTenant = Tenant::query()->create(['slug' => 'intake-client-other', 'name' => 'Foreign tenant']);
        $foreignClient = Company::query()->create([
            'tenant_id' => $foreignTenant->id,
            'code' => 'FOREIGNC',
            'name' => 'External client',
            'company_name' => 'External client',
        ]);
        $filing = ['title' => $suggestions['title'], 'record_classification_id' => $this->taxClass->id, 'record_index_id' => $this->form2303Index->id];
        $url = route('records.unclassified.file', ['intake' => $item->id]);
        $this->post($url, $filing + ['client_id' => (string) $foreignClient->id])->assertSessionHasErrors('client_id');
        $this->post($url, $filing + ['client_id' => $match['id']])->assertRedirect();
        $this->assertDatabaseHas('records', ['record_intake_item_id' => $item->id, 'client_id' => $match['id']]);
    }

    public function test_all_records_uses_scoped_company_clients_for_display_filtering_and_export(): void
    {
        $direct = $this->createFiledRecord($this->clientAlpha, $this->taxClass, $this->form2303Index, ['title' => 'Direct client filing']);
        $linked = $this->createFiledRecord(null, $this->taxClass, $this->form2303Index, ['title' => 'Linked client filing']);
        $other = $this->createFiledRecord($this->clientBeta, $this->corpClass, $this->gisIndex, ['title' => 'Other client filing']);
        RecordLink::query()->create([
            'tenant_id' => $this->firmCompany->tenant_id,
            'company_id' => $this->firmCompany->id,
            'record_id' => $linked->id,
            'linked_type' => 'company',
            'linked_id' => (string) $this->clientAlpha->id,
            'link_type' => LinkRelationship::Supports,
            'created_by' => $this->adminUser->id,
        ]);

        $foreignTenant = Tenant::query()->create(['slug' => 'foreign-clients', 'name' => 'Foreign Clients']);
        $foreignClient = Company::query()->create([
            'tenant_id' => $foreignTenant->id,
            'code' => 'FCLIENT',
            'name' => 'Foreign Client Company',
            'company_name' => 'Foreign Client Company',
        ]);
        $foreignLinked = $this->createFiledRecord($foreignClient, $this->taxClass, $this->form2303Index);

        $response = $this->get(route('records.index'))->assertOk()->assertDontSee($foreignClient->company_name);
        $this->assertSame($this->clientAlpha->company_name, $response->viewData('recordClients')->get($direct->id));
        $this->assertSame($this->clientAlpha->company_name, $response->viewData('recordClients')->get($linked->id));
        $this->assertNull($response->viewData('recordClients')->get($foreignLinked->id));

        $query = ['client' => $this->clientAlpha->id];
        $filtered = $this->get(route('records.index', $query))->assertOk();
        $this->assertEqualsCanonicalizing([$direct->id, $linked->id], $filtered->viewData('records')->pluck('id')->all());
        $this->assertEmpty($this->get(route('records.index', ['client' => $foreignClient->id]))->assertOk()->viewData('records')->items());

        $csv = $this->get(route('records.export', $query))->assertOk()->streamedContent();
        $this->assertStringContainsString($direct->title, $csv);
        $this->assertStringContainsString($linked->title, $csv);
        $this->assertStringNotContainsString($other->title, $csv);
    }

    public function test_company_module_exposes_companies_and_records_tabs_and_preserves_existing_list(): void
    {
        $alphaRecord = $this->createFiledRecord($this->clientAlpha, $this->taxClass, $this->form2303Index, [
            'title' => 'Alpha BIR Certificate of Registration',
            'record_number' => 'REC-2026-000101',
            'document_reference' => 'ALP01',
        ]);

        $betaRecord = $this->createFiledRecord($this->clientBeta, $this->corpClass, $this->gisIndex, [
            'title' => 'Beta 2026 General Information Sheet',
            'record_number' => 'REC-2026-000102',
            'document_reference' => 'BET02',
        ]);

        // Existing Companies tab still renders untouched.
        $this->get(route('company.index'))
            ->assertOk()
            ->assertSee('Companies')
            ->assertSee('Records')
            ->assertSee('Alpha Holdings Inc.')
            ->assertSee('Beta Logistics Corp.');

        // New Records tab directly displays approved official records without opening Company Profile.
        $this->get(route('company.index', ['section' => 'records']))
            ->assertOk()
            ->assertSee($alphaRecord->record_number)
            ->assertSee($alphaRecord->title)
            ->assertSee($betaRecord->record_number)
            ->assertSee($betaRecord->title)
            ->assertSee('Single Central Repository');
    }

    public function test_company_records_tab_filters_only_approved_records_with_verified_company_association_and_no_duplicates(): void
    {
        // Verified via client_id AND also has an explicit company link -> must appear ONCE only.
        $verifiedAlpha = $this->createFiledRecord($this->clientAlpha, $this->taxClass, $this->form2303Index, [
            'title' => 'Verified Alpha BIR 2303',
            'record_number' => 'REC-2026-000201',
            'document_reference' => 'VLP01',
        ]);
        RecordLink::query()->create([
            'tenant_id' => $this->firmCompany->tenant_id,
            'company_id' => $this->firmCompany->id,
            'record_id' => $verifiedAlpha->id,
            'linked_type' => 'company',
            'linked_id' => (string) $this->clientAlpha->id,
            'linked_label' => $this->clientAlpha->company_name,
            'link_type' => LinkRelationship::Supports,
            'created_by' => $this->adminUser->id,
        ]);

        // Archived record for Alpha -> excluded.
        $archivedAlpha = $this->createFiledRecord($this->clientAlpha, $this->taxClass, $this->form2303Index, [
            'title' => 'Archived Alpha Document',
            'record_number' => 'REC-2026-000202',
            'document_reference' => 'ARC02',
            'status' => RecordStatus::Archived,
        ]);

        // Unclassified intake item mentioning Alpha -> excluded.
        RecordIntakeItem::query()->create([
            'tenant_id' => $this->firmCompany->tenant_id,
            'company_id' => $this->firmCompany->id,
            'title' => 'Alpha Holdings Inc. Pending Scan',
            'source' => 'Alpha Holdings Inc.',
            'uploaded_by' => $this->adminUser->id,
        ]);

        // Record mentioning Alpha's name ONLY in text with NO verified company association -> MUST NOT appear via unverified name match.
        $unlinkedTextOnly = $this->createFiledRecord(null, $this->taxClass, $this->form2303Index, [
            'title' => 'Alpha Holdings Inc. Unverified Mention',
            'source' => 'Alpha Holdings Inc.',
            'record_number' => 'REC-2026-000203',
            'document_reference' => 'UNV03',
        ]);

        $response = $this->get(route('company.index', [
            'section' => 'records',
            'record_company' => (string) $this->clientAlpha->id,
        ]));

        $response->assertOk()
            ->assertSee('Verified Alpha BIR 2303')
            ->assertDontSee('Archived Alpha Document')
            ->assertDontSee('Alpha Holdings Inc. Pending Scan')
            ->assertDontSee($unlinkedTextOnly->title);

        $this->assertSame([$verifiedAlpha->id], $response->viewData('moduleRecords')->pluck('id')->all());

        RecordLink::query()->create([
            'tenant_id' => $this->firmCompany->tenant_id,
            'company_id' => $this->firmCompany->id,
            'record_id' => $verifiedAlpha->id,
            'linked_type' => 'company',
            'linked_id' => (string) $this->clientBeta->id,
            'link_type' => LinkRelationship::Supports,
            'created_by' => $this->adminUser->id,
        ]);

        $linkedCompanyResponse = $this->get(route('company.index', [
            'section' => 'records',
            'record_company' => (string) $this->clientBeta->id,
        ]))->assertOk();
        $this->assertSame([$verifiedAlpha->id], $linkedCompanyResponse->viewData('moduleRecords')->pluck('id')->all());
        $this->assertSame($this->clientBeta->company_name, $linkedCompanyResponse->viewData('moduleRecordPayloads')[$verifiedAlpha->id]['companyName']);

        $this->get(route('company.records.files.download', ['file' => $archivedAlpha->files->first()->id]))
            ->assertNotFound();
    }

    public function test_company_records_search_and_scheme_filters_and_in_module_preview_download_work(): void
    {
        $target = $this->createFiledRecord($this->clientAlpha, $this->taxClass, $this->form2303Index, [
            'title' => 'Alpha Form 2303 Certificate',
            'record_number' => 'REC-2026-000301',
            'document_reference' => 'CMP01',
            'external_reference_number' => 'OCN-998877',
        ]);
        $other = $this->createFiledRecord($this->clientAlpha, $this->corpClass, $this->gisIndex, [
            'title' => 'Alpha GIS Filing',
            'record_number' => 'REC-2026-000302',
            'document_reference' => 'CMP02',
        ]);

        $this->get(route('company.index', [
            'section' => 'records',
            'record_q' => 'OCN-998877',
            'record_classification' => '401',
            'record_index' => '401-4',
        ]))
            ->assertOk()
            ->assertSee($target->title)
            ->assertDontSee($other->title);

        $file = $target->files()->firstOrFail();

        $preview = $this->get(route('company.records.files.preview', ['file' => $file->id]));
        $preview->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->assertFalse($preview->isRedirection());
        $this->assertStringContainsString('inline', (string) $preview->headers->get('Content-Disposition'));
        $this->assertSame(Storage::disk('local')->get($file->path), $preview->streamedContent());

        $this->get(route('company.records.files.preview', ['file' => $file->id]), ['Range' => 'bytes=0-3'])
            ->assertStatus(206)
            ->assertHeader('Content-Range', "bytes 0-3/{$file->size_bytes}")
            ->assertStreamedContent('%PDF');

        $download = $this->get(route('company.records.files.download', ['file' => $file->id]));
        $download->assertOk()->assertStreamedContent(Storage::disk('local')->get($file->path));
        $this->assertStringContainsString('attachment', (string) $download->headers->get('Content-Disposition'));
    }

    public function test_transmittal_module_exposes_transmittals_and_records_tabs_and_preserves_v2_features(): void
    {
        $transmittal = Transmittal::createForWorkflowVersion('v2', [
            'tracking_number' => 'TRN-2026-0042',
            'transmittal_no' => 'TRN-2026-0042',
            'subject' => 'BIR Registration Dispatch',
            'direction' => 'send',
            'mode' => 'SEND',
            'origin_office' => 'John Kelly & Company',
            'related_company' => 'Alpha Holdings Inc.',
            'status' => 'approved',
            'workflow_status' => 'Accepted',
            'approval_status' => 'Approved',
            'prepared_by' => $this->adminUser->id,
        ]);

        $linkedRecord = $this->createFiledRecord($this->clientAlpha, $this->taxClass, $this->form2303Index, [
            'title' => 'Alpha BIR Certificate Sent via Transmittal',
            'record_number' => 'REC-2026-000401',
            'document_reference' => 'TRN01',
        ]);
        // Verified association: the integrated schema has no transmittal_items.record_id column,
        // so the authoritative Record <-> Transmittal link is a record_links row keyed by the transmittal id.
        RecordLink::query()->create([
            'tenant_id' => $this->firmCompany->tenant_id,
            'company_id' => $this->firmCompany->id,
            'record_id' => $linkedRecord->id,
            'linked_type' => 'transmittal',
            'linked_id' => (string) $transmittal->id,
            'link_type' => LinkRelationship::Supports,
            'created_by' => $this->adminUser->id,
        ]);

        $nonTransmittalRecord = $this->createFiledRecord($this->clientBeta, $this->corpClass, $this->gisIndex, [
            'title' => 'Beta Internal Only File',
            'record_number' => 'REC-2026-000402',
            'document_reference' => 'INT02',
        ]);

        // Existing Transmittals V2 tab still works with Smart Upload & metric cards.
        $this->get(route('transmittal.index'))
            ->assertOk()
            ->assertSee('Transmittals')
            ->assertSee('Records')
            ->assertSee('Smart Upload')
            ->assertSee('Add Transmittal')
            ->assertSee('Pending Approval')
            ->assertSee('TRN-2026-0042');

        // Transmittal -> Records tab shows only Transmittal-linked approved Official Records + Transmittal Ref.
        $this->get(route('transmittal.index', ['section' => 'records']))
            ->assertOk()
            ->assertSee('REC-2026-000401')
            ->assertSee('TRN-2026-0042')
            ->assertSee($linkedRecord->title)
            ->assertDontSee($nonTransmittalRecord->title);

        $this->get(route('transmittal.index', ['section' => 'records', 'record_q' => 'TRN-2026-0042']))
            ->assertOk()
            ->assertSee($linkedRecord->title);

        $this->get(route('transmittal.records.files.preview', ['file' => $nonTransmittalRecord->files()->firstOrFail()->id]))
            ->assertNotFound();

        $file = $linkedRecord->files()->firstOrFail();

        $preview = $this->get(route('transmittal.records.files.preview', ['file' => $file->id]));
        $preview->assertOk();
        $this->assertFalse($preview->isRedirection());

        $this->get(route('transmittal.records.files.download', ['file' => $file->id]))
            ->assertOk();

        config(['transmittal_v2.enabled' => false]);
        $this->get(route('transmittal.records.files.preview', ['file' => $file->id]))->assertNotFound();
    }

    public function test_security_enforces_internal_only_module_permissions_confidentiality_and_cross_tenant_isolation(): void
    {
        $publicRecord = $this->createFiledRecord($this->clientAlpha, $this->taxClass, $this->form2303Index, [
            'title' => 'Public Alpha Tax Cert',
            'record_number' => 'REC-2026-000501',
            'document_reference' => 'PUB01',
            'is_confidential' => false,
        ]);
        $secretRecord = $this->createFiledRecord($this->clientAlpha, $this->corpClass, $this->gisIndex, [
            'title' => 'Confidential Board Dispute',
            'record_number' => 'REC-2026-000502',
            'document_reference' => 'SEC02',
            'is_confidential' => true,
        ]);

        RecordLink::query()->create([
            'tenant_id' => $this->firmCompany->tenant_id,
            'company_id' => $this->firmCompany->id,
            'record_id' => $secretRecord->id,
            'linked_type' => 'transmittal',
            'linked_id' => 'TRN-2026-0099',
            'linked_label' => 'TRN-2026-0099 — Secret Filing',
            'link_type' => LinkRelationship::Supports,
            'created_by' => $this->adminUser->id,
        ]);
        RecordLink::query()->create([
            'tenant_id' => $this->firmCompany->tenant_id,
            'company_id' => $this->firmCompany->id,
            'record_id' => $publicRecord->id,
            'linked_type' => 'transmittal',
            'linked_id' => 'TRN-2026-0098',
            'linked_label' => 'TRN-2026-0098 — Public Filing',
            'link_type' => LinkRelationship::Supports,
            'created_by' => $this->adminUser->id,
        ]);

        // 1. External client must receive 403 everywhere in Phase 1.
        $clientUser = User::factory()->create([
            'role' => 'client',
            'must_change_password' => false,
        ]);
        $this->actingInCompany($this->firmCompany, $clientUser);

        $secretFile = $secretRecord->files()->firstOrFail();
        $publicFile = $publicRecord->files()->firstOrFail();

        $this->get(route('company.index', ['section' => 'records']))->assertForbidden();
        $this->get(route('transmittal.index', ['section' => 'records']))->assertForbidden();
        $this->get(route('company.records.files.preview', ['file' => $publicFile->id]))->assertForbidden();
        $this->get(route('transmittal.records.files.preview', ['file' => $publicFile->id]))->assertForbidden();

        // 2. Internal employee with access_company + access_transmittal (no confidential clearance): sees public, NOT confidential.
        $associate = User::factory()->create([
            'role' => 'Employee',
            'must_change_password' => false,
        ]);
        UserPermission::query()->create([
            'user_id' => $associate->id,
            'access_company' => true,
            'access_transmittal' => true,
        ]);
        $this->actingInCompany($this->firmCompany, $associate);

        $this->get(route('company.index', ['section' => 'records']))
            ->assertOk()
            ->assertSee('Public Alpha Tax Cert')
            ->assertDontSee('Confidential Board Dispute');

        $this->get(route('transmittal.index', ['section' => 'records']))
            ->assertOk()
            ->assertSee('Public Alpha Tax Cert')
            ->assertDontSee('Confidential Board Dispute');

        $this->get(route('company.records.files.preview', ['file' => $secretFile->id]))->assertForbidden();
        $this->get(route('transmittal.records.files.download', ['file' => $secretFile->id]))->assertForbidden();
        $this->get(route('company.records.files.preview', ['file' => $publicFile->id]))->assertOk();

        // 3. Internal user without module permissions gets 403.
        $noPermUser = User::factory()->create([
            'role' => 'Employee',
            'must_change_password' => false,
        ]);
        $this->actingInCompany($this->firmCompany, $noPermUser);
        $this->get(route('company.index', ['section' => 'records']))->assertForbidden();
        $this->get(route('transmittal.index', ['section' => 'records']))->assertForbidden();

        // 4. Cross-tenant isolation: another tenant's company/record cannot be filtered or previewed.
        $foreignTenant = Tenant::query()->create(['slug' => 'foreign', 'name' => 'Foreign Tenant']);
        $foreignCompany = Company::query()->create([
            'tenant_id' => $foreignTenant->id,
            'code' => 'FRG',
            'name' => 'Foreign Corp',
            'company_name' => 'Foreign Corp',
        ]);
        $foreignRecord = Record::query()->create([
            'tenant_id' => $foreignTenant->id,
            'company_id' => $foreignCompany->id,
            'client_id' => (string) $foreignCompany->id,
            'record_classification_id' => $this->taxClass->id,
            'record_index_id' => $this->form2303Index->id,
            'document_reference' => 'FRG99',
            'record_number' => 'REC-2026-009999',
            'title' => 'Foreign Tenant Secret',
            'status' => RecordStatus::Filed,
            'record_units' => 1,
            'storage_bytes' => 128,
            'is_confidential' => false,
            'filed_at' => now(),
            'filed_by' => $this->adminUser->id,
            'created_by' => $this->adminUser->id,
        ]);
        $foreignFile = RecordFile::query()->create([
            'tenant_id' => $foreignTenant->id,
            'company_id' => $foreignCompany->id,
            'record_id' => $foreignRecord->id,
            'file_role' => FileRole::Master,
            'disk' => 'local',
            'path' => 'records/foreign.pdf',
            'original_name' => 'foreign.pdf',
            'mime_type' => 'application/pdf',
            'extension' => 'pdf',
            'size_bytes' => 128,
            'checksum_sha256' => hash('sha256', 'foreign'),
            'version' => 1,
            'ocr_status' => OcrStatus::Ready,
            'uploaded_by' => $this->adminUser->id,
        ]);
        Storage::disk('local')->put('records/foreign.pdf', '%PDF-1.4 foreign');

        $this->actingInCompany($this->firmCompany, $this->adminUser);
        $this->get(route('company.index', [
            'section' => 'records',
            'record_company' => (string) $foreignCompany->id,
        ]))
            ->assertOk()
            ->assertDontSee('Foreign Tenant Secret');

        $this->get(route('company.records.files.preview', ['file' => $foreignFile->id]))
            ->assertNotFound();
    }

    public function test_dry_run_transmittal_company_match_command_makes_zero_db_mutations(): void
    {
        Company::query()->create([
            'tenant_id' => $this->firmCompany->tenant_id,
            'code' => 'DUP1',
            'name' => 'Duplicate Corp',
            'company_name' => 'Duplicate Corp',
        ]);
        Company::query()->create([
            'tenant_id' => $this->firmCompany->tenant_id,
            'code' => 'DUP2',
            'name' => 'Duplicate Corp',
            'company_name' => 'Duplicate Corp',
        ]);

        $uniqueTrn = Transmittal::createForWorkflowVersion('v2', [
            'tracking_number' => 'TRN-2026-1001',
            'processing_company' => 'Alpha Holdings Inc.',
            'status' => 'approved',
        ]);
        $dupTrn = Transmittal::createForWorkflowVersion('v2', [
            'tracking_number' => 'TRN-2026-1002',
            'processing_company' => 'Duplicate Corp',
            'status' => 'approved',
        ]);
        $unmatchedTrn = Transmittal::createForWorkflowVersion('v2', [
            'tracking_number' => 'TRN-2026-1003',
            'processing_company' => 'Bureau of Internal Revenue',
            'status' => 'approved',
        ]);

        $this->artisan('ordo:transmittals-dry-run-match', ['--json' => true])
            ->assertSuccessful();

        $this->assertSame('Alpha Holdings Inc.', $uniqueTrn->fresh()->processing_company);
        $this->assertSame('Duplicate Corp', $dupTrn->fresh()->processing_company);
        $this->assertSame('Bureau of Internal Revenue', $unmatchedTrn->fresh()->processing_company);
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    private function createFiledRecord(
        ?Company $client,
        RecordClassification $classification,
        RecordIndex $index,
        array $overrides = [],
    ): Record {
        $ref = $overrides['document_reference'] ?? strtoupper(Str::random(5));
        $path = "records/test-{$ref}.pdf";
        $pdfBytes = "%PDF-1.4\n1 0 obj<</Type/Catalog>>endobj\n%%EOF\n";
        Storage::disk('local')->put($path, $pdfBytes);

        $record = Record::query()->create(array_merge([
            'tenant_id' => $this->firmCompany->tenant_id,
            'company_id' => $this->firmCompany->id,
            'client_id' => $client ? (string) $client->id : null,
            'record_classification_id' => $classification->id,
            'record_index_id' => $index->id,
            'document_reference' => $ref,
            'record_number' => 'REC-2026-' . random_int(100000, 999999),
            'title' => 'Sample Official Record',
            'document_date' => '2026-12-01',
            'source' => 'Bureau of Internal Revenue',
            'status' => RecordStatus::Filed,
            'record_units' => 1,
            'storage_bytes' => strlen($pdfBytes),
            'is_confidential' => false,
            'filed_at' => now(),
            'filed_by' => $this->adminUser->id,
            'created_by' => $this->adminUser->id,
        ], $overrides));

        RecordFile::query()->create([
            'tenant_id' => $this->firmCompany->tenant_id,
            'company_id' => $this->firmCompany->id,
            'record_id' => $record->id,
            'file_role' => FileRole::Master,
            'disk' => 'local',
            'path' => $path,
            'original_name' => Str::slug($record->title) . '.pdf',
            'mime_type' => 'application/pdf',
            'extension' => 'pdf',
            'size_bytes' => strlen($pdfBytes),
            'checksum_sha256' => hash('sha256', $pdfBytes),
            'version' => 1,
            'ocr_status' => OcrStatus::Ready,
            'ocr_text' => $record->title,
            'uploaded_by' => $this->adminUser->id,
        ]);

        return $record->load(['files', 'classification', 'index', 'links']);
    }
}
