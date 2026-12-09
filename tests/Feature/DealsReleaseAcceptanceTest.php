<?php

namespace Tests\Feature;

use App\Models\{Contact, Deal, DealFinanceDocument, DealMembership, DealPaymentAllocation, DealProposal, DealProposalApprovalEvent, DealProposalItemResponse, DealProposalVersion, User};
use App\Services\{DealFinanceDocuments, DealPaymentEligibility, DealProposalDecisions};
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\{DB, Hash, Mail, Notification, Schema, Storage};
use Illuminate\Support\Str;
use Tests\TestCase;

class DealsReleaseAcceptanceTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        Notification::fake();
        Storage::fake('local');
    }

    private function makeUser(string $role = 'SuperAdmin', bool $active = true): User
    {
        return User::create([
            'name' => 'Synthetic ' . $role,
            'email' => 'synth-' . strtolower($role) . '-' . Str::random(6) . '@example.test',
            'password' => Hash::make('SyntheticOnly2026!'),
            'role' => $role,
            'is_active' => $active,
        ]);
    }

    private function makeDealWithProposal(User $creator, bool $archived = false): array
    {
        $contact = Contact::create([
            'first_name' => 'Synthetic',
            'last_name' => 'Client',
            'email' => 'client-' . Str::random(6) . '@example.test',
        ]);
        $deal = Deal::create([
            'deal_code' => 'DEAL-' . Str::upper(Str::random(6)),
            'deal_name' => 'Synthetic Acceptance Deal',
            'contact_id' => $contact->id,
            'stage' => 'Proposal',
            'deal_status' => 'Approved',
            'qualification_result' => 'qualified',
            'engagement_type' => 'Service',
            'created_by' => $creator->id,
        ]);
        if ($archived) {
            $deal->forceFill(['archived_at' => now()])->save();
        }
        $token = 'tok_' . Str::random(32);
        $proposal = DealProposal::create([
            'deal_id' => $deal->id,
            'status' => 'sent',
            'price_total' => 2500.75,
            'client_access_token' => $token,
            'client_access_expires_at' => now()->addDays(7),
            'line_items_snapshot' => [
                ['id' => 'li-1', 'name' => 'Corporate Filing', 'qty' => 1, 'unit_price' => 1500.50, 'line_total' => 1500.50],
                ['id' => 'li-2', 'name' => 'Tax Registration', 'qty' => 1, 'unit_price' => 1000.25, 'line_total' => 1000.25],
            ],
        ]);
        $version = DealProposalVersion::create([
            'deal_proposal_id' => $proposal->id,
            'version_number' => 1,
            'snapshot_schema_version' => 1,
            'resolved_proposal_data' => [
                'line_items' => $proposal->line_items_snapshot,
            ],
            'commercial_values' => ['price_total' => '2500.75'],
            'source_metadata' => ['source' => 'synthetic'],
            'document_identifiers' => ['reference_id' => 'REF-' . $deal->deal_code],
            'rendered_html' => '<p>Synthetic Proposal v1</p>',
            'artifact_private_path' => 'deal-proposal-versions/' . $proposal->id . '/v1-' . Str::random(6) . '.pdf',
            'artifact_sha256' => hash('sha256', 'synthetic-pdf'),
            'issued_token_sha256' => hash('sha256', $token),
            'issued_at' => now(),
            'client_access_expires_at' => now()->addDays(7),
            'issued_by_user_id' => $creator->id,
        ]);

        return [$deal, $proposal, $version, $token];
    }

    public function test_proposal_line_item_decisions_are_version_scoped_and_prevent_duplicates(): void
    {
        $admin = $this->makeUser('SuperAdmin');
        [$deal, $proposal, $version, $token] = $this->makeDealWithProposal($admin);

        $response = $this->post(route('deals.proposal.client.items', ['token' => $token]), [
            'client_name' => 'Client Approver',
            'decisions' => [
                ['line_item_id' => 'li-1', 'line_item_name' => 'Corporate Filing', 'decision' => 'accepted'],
                ['line_item_id' => 'li-2', 'line_item_name' => 'Tax Registration', 'decision' => 'declined', 'comment' => 'Defer'],
            ],
        ]);
        $response->assertRedirect(route('deals.proposal.client.show', ['token' => $token]));

        $this->assertDatabaseHas('deal_proposal_item_responses', [
            'deal_proposal_id' => $proposal->id,
            'deal_proposal_version_id' => $version->id,
            'line_item_id' => 'li-1',
            'decision' => 'accepted',
        ]);
        $this->assertDatabaseHas('deal_proposal_approval_events', [
            'deal_proposal_version_id' => $version->id,
            'event_type' => 'client_item_decisions',
            'idempotency_key' => 'client-items-version-' . $version->id,
        ]);

        // Duplicate submission is blocked with 409
        $dup = $this->post(route('deals.proposal.client.items', ['token' => $token]), [
            'client_name' => 'Client Approver',
            'decisions' => [
                ['line_item_id' => 'li-1', 'decision' => 'declined'],
            ],
        ]);
        $dup->assertStatus(409);

        // Expired token on a separate issued version is rejected with 403
        $expiredToken = 'tok_exp_' . Str::random(24);
        [$expDeal, $expProposal] = $this->makeDealWithProposal($admin);
        DealProposalVersion::create([
            'deal_proposal_id' => $expProposal->id,
            'version_number' => 2,
            'snapshot_schema_version' => 1,
            'resolved_proposal_data' => ['line_items' => $expProposal->line_items_snapshot],
            'commercial_values' => ['price_total' => '2500.75'],
            'source_metadata' => ['source' => 'synthetic'],
            'document_identifiers' => ['reference_id' => 'REF-EXP'],
            'rendered_html' => '<p>Expired</p>',
            'artifact_private_path' => 'deal-proposal-versions/' . $expProposal->id . '/v2-' . Str::random(6) . '.pdf',
            'artifact_sha256' => hash('sha256', 'expired-pdf'),
            'issued_token_sha256' => hash('sha256', $expiredToken),
            'issued_at' => now()->subDays(10),
            'client_access_expires_at' => now()->subMinute(),
            'issued_by_user_id' => $admin->id,
        ]);
        $expProposal->forceFill(['client_access_token' => $expiredToken])->save();
        $expired = $this->post(route('deals.proposal.client.decline', ['token' => $expiredToken]), [
            'client_name' => 'Client Approver',
        ]);
        $expired->assertStatus(403);
    }

    public function test_finance_documents_enforce_private_storage_membership_and_archive_rules(): void
    {
        $admin = $this->makeUser('SuperAdmin');
        $outsider = $this->makeUser('Employee');
        [$deal] = $this->makeDealWithProposal($admin);
        [$archivedDeal] = $this->makeDealWithProposal($admin, archived: true);

        $pdf = UploadedFile::fake()->createWithContent('quote.pdf', "%PDF-1.4\n%%EOF");

        // Unauthorized non-member rejected
        $this->actingAs($outsider)
            ->postJson(route('deals.finance-documents.store', $deal), ['document_type' => 'quotation', 'document' => $pdf])
            ->assertStatus(403);

        // Authorized SuperAdmin uploads to private local disk
        $created = $this->actingAs($admin)
            ->postJson(route('deals.finance-documents.store', $deal), ['document_type' => 'quotation', 'document' => $pdf])
            ->assertCreated();

        $doc = DealFinanceDocument::findOrFail($created->json('id'));
        Storage::disk('local')->assertExists($doc->path);
        $this->assertFalse(Storage::disk('public')->exists($doc->path));

        // Retrieval works for authorized user, denied for outsider
        $this->actingAs($admin)
            ->get(route('deals.finance-documents.file', [$deal, $doc->id]))
            ->assertOk();
        $this->actingAs($outsider)
            ->get(route('deals.finance-documents.file', [$deal, $doc->id]))
            ->assertStatus(403);

        // Archived deal rejects uploads
        $this->actingAs($admin)
            ->postJson(route('deals.finance-documents.store', $archivedDeal), ['document_type' => 'quotation', 'document' => $pdf])
            ->assertStatus(403);
    }

    public function test_payment_allocations_enforce_exact_minor_units_idempotency_and_guards(): void
    {
        $admin = $this->makeUser('SuperAdmin');
        $outsider = $this->makeUser('Employee');
        [$deal, $proposal, $version] = $this->makeDealWithProposal($admin);
        [$archivedDeal] = $this->makeDealWithProposal($admin, archived: true);

        DealProposalItemResponse::create([
            'deal_proposal_id' => $proposal->id,
            'deal_proposal_version_id' => $version->id,
            'line_item_id' => 'li-1',
            'line_item_name' => 'Corporate Filing',
            'decision' => 'accepted',
            'responded_at' => now(),
        ]);

        $reqId = (string) Str::uuid();
        $this->actingAs($admin)
            ->postJson(route('deals.payment-allocations.store', $deal), [
                'request_id' => $reqId,
                'scope' => 'item',
                'itemId' => 'li-1',
                'amount' => '1500.50',
                'method' => 'Bank Transfer',
            ])
            ->assertCreated();

        $this->assertDatabaseHas('deal_payment_allocations', [
            'deal_id' => $deal->id,
            'deal_proposal_id' => $proposal->id,
            'deal_proposal_version_id' => $version->id,
            'request_id' => $reqId,
            'amount_minor' => 150050,
            'amount_decimal' => '1500.50',
            'currency' => 'PHP',
        ]);

        // Duplicate request_id is idempotent (no duplicate row)
        $this->actingAs($admin)
            ->postJson(route('deals.payment-allocations.store', $deal), [
                'request_id' => $reqId,
                'scope' => 'item',
                'itemId' => 'li-1',
                'amount' => '1500.50',
                'method' => 'Bank Transfer',
            ])
            ->assertCreated();
        $this->assertSame(1, DealPaymentAllocation::where('deal_id', $deal->id)->where('request_id', $reqId)->count());

        // Outsider and archived deal rejected
        $this->actingAs($outsider)
            ->postJson(route('deals.payment-allocations.store', $deal), [
                'request_id' => (string) Str::uuid(),
                'scope' => 'entire',
                'amount' => '10.00',
                'method' => 'Cash',
            ])
            ->assertStatus(403);

        $this->actingAs($admin)
            ->postJson(route('deals.payment-allocations.store', $archivedDeal), [
                'request_id' => (string) Str::uuid(),
                'scope' => 'entire',
                'amount' => '10.00',
                'method' => 'Cash',
            ])
            ->assertStatus(403);
    }

    public function test_legacy_compatibility_guards_do_not_bypass_unpaid_deals_or_unapproved_starts(): void
    {
        $admin = $this->makeUser('Admin');
        $contact = Contact::create(['first_name' => 'Legacy', 'last_name' => 'Client', 'email' => 'legacy-compat@example.test', 'status' => 'Active']);
        $deal = Deal::create([
            'deal_name' => 'Legacy Unpaid Deal',
            'contact_id' => $contact->id,
            'stage' => 'Proposal',
            'deal_status' => 'Approved',
            'qualification_result' => 'qualified',
            'engagement_type' => 'Regular',
            'created_by' => (string) $admin->id,
        ]);
        $proposal = DealProposal::create([
            'deal_id' => $deal->id,
            'status' => 'approved',
            'invoice_status' => 'pending',
            'payment_confirmed_at' => null,
        ]);

        // Unpaid legacy deal MUST still fail closed
        $eligibility = app(\App\Services\DealPaymentEligibility::class);
        $blocked = false;
        try {
            $eligibility->assertActivationAllowed($deal);
        } catch (\Illuminate\Validation\ValidationException) {
            $blocked = true;
        }
        $this->assertTrue($blocked, 'Unpaid legacy deal must not bypass payment eligibility.');

        // Paid legacy deal without line_items_snapshot is allowed
        $proposal->forceFill(['payment_confirmed_at' => now(), 'invoice_status' => 'payment_confirmed'])->save();
        $eligibility->assertActivationAllowed($deal->fresh());
        $this->assertTrue(true);

        // Unapproved ProjectStart returns false, approved legacy ProjectStart without PDF returns true
        $project = \App\Models\Project::create([
            'project_code' => 'LEG-START-'.uniqid(),
            'name' => 'Legacy Start Check',
            'deal_id' => $deal->id,
            'engagement_type' => 'Regular',
            'status' => 'Draft',
        ]);
        $draftStart = \App\Models\ProjectStart::create(['project_id' => $project->id, 'status' => 'draft']);
        $this->assertFalse($deal->isProjectStartRecordCompleted($draftStart));

        $approvedStart = \App\Models\ProjectStart::create(['project_id' => $project->id, 'status' => 'approved', 'approved_at' => now()]);
        $this->assertTrue($deal->isProjectStartRecordCompleted($approvedStart));
    }
}
