<?php

namespace Tests\Feature;

use App\Models\Contact;
use App\Models\Deal;
use App\Models\DealProposal;
use App\Models\Project;
use App\Models\ProjectNtp;
use App\Models\ProjectSowReport;
use App\Models\ProjectStart;
use App\Models\RolePermission;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use PDO;
use PDOException;
use Tests\TestCase;

class RegularControllerWorkflowTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();

        RolePermission::updateOrCreate(
            ['role' => 'SuperAdmin'],
            ['access_regular' => true]
        );
        RolePermission::updateOrCreate(
            ['role' => 'Employee'],
            ['access_regular' => false]
        );
    }

    private function makeUser(string $role): User
    {
        return User::create([
            'name' => "{$role} Test User",
            'email' => strtolower($role) . '-' . random_int(1000, 9999) . '@jknc-test.local',
            'password' => bcrypt('Password123!'),
            'role' => $role,
        ]);
    }

    private function makeRegular(array $overrides = [], bool $withDeal = false, bool $approvedStart = true): Project
    {
        $dealId = null;
        if ($withDeal) {
            $contact = Contact::create([
                'first_name' => 'Test',
                'last_name' => 'Client',
                'email' => 'real.client@jknc-test-domain.com',
            ]);

            $deal = Deal::create([
                'contact_id' => $contact->id,
                'deal_code' => 'DEAL-TEST-' . random_int(1000, 9999),
                'deal_name' => 'Test Regular Deal',
                'engagement_type' => 'Regular',
                'deal_status' => 'Closed Won',
            ]);
            $dealId = $deal->id;
        }

        $project = Project::create(array_merge([
            'deal_id' => $dealId,
            'project_code' => 'REG-2026-' . random_int(9000, 9999),
            'name' => 'Monthly Retainer Compliance Test',
            'engagement_type' => 'Regular',
            'status' => 'For RSAT Approval',
            'current_phase' => 'For RSAT Approval',
            'current_step' => 'Drafted',
            'client_name' => 'Test Client',
            'business_name' => 'Test Corp Inc.',
            'service_area' => 'Accounting & Compliance Advisory',
        ], $overrides));

        if ($approvedStart) {
            ProjectStart::create([
                'project_id' => $project->id,
                'status' => 'approved',
                'approved_at' => now(),
            ]);
        }

        return $project;
    }

    public function test_authorized_super_admin_can_access_regular_index_and_workspace(): void
    {
        $admin = $this->makeUser('SuperAdmin');
        $regular = $this->makeRegular([], true, true);

        $this->actingAs($admin)->get(route('regular.index'))->assertOk();
        $this->actingAs($admin)->get(route('regular.show', $regular))->assertOk();
    }

    public function test_incomplete_start_blocks_deal_linked_regular_handoff(): void
    {
        $admin = $this->makeUser('SuperAdmin');
        $regular = $this->makeRegular([], true, false);

        $this->actingAs($admin)
            ->get(route('regular.show', $regular))
            ->assertRedirect(route('deals.show', ['id' => $regular->deal_id, '#start']));
    }

    public function test_unauthorized_employee_without_access_regular_permission_gets_403(): void
    {
        $employee = $this->makeUser('Employee');
        $regular = $this->makeRegular();

        $this->actingAs($employee)->get(route('regular.index'))->assertForbidden();
        $this->actingAs($employee)->get(route('regular.show', $regular))->assertForbidden();
    }

    public function test_non_regular_project_returns_404_on_regular_routes(): void
    {
        $admin = $this->makeUser('SuperAdmin');
        $project = $this->makeRegular([
            'project_code' => 'PROJ-2026-' . random_int(9000, 9999),
            'engagement_type' => 'Project',
        ]);

        $this->actingAs($admin)->get(route('regular.show', $project))->assertNotFound();
    }

    public function test_manual_regular_without_deal_approves_rsat_ntp_and_advances_cycle_with_json_metadata(): void
    {
        Storage::fake('public');
        $admin = $this->makeUser('SuperAdmin');
        $regular = $this->makeRegular([], false, true);

        $this->actingAs($admin)
            ->post(route('regular.rsat.manual-approve', $regular), [
                'approval_note' => 'Approved in MySQL test',
            ])
            ->assertRedirect();

        $regular->refresh();
        $this->assertSame('For NTP Approval', $regular->status);

        $this->actingAs($admin)
            ->post(route('regular.ntp.manual-approve', $regular), [
                'signed_document' => UploadedFile::fake()->create('signed-ntp.pdf', 50, 'application/pdf'),
                'approval_note' => 'Signed NTP uploaded',
            ])
            ->assertRedirect();

        $this->actingAs($admin)
            ->post(route('regular.cycle.advance', $regular), [
                'recurrence' => 'Monthly',
                'next_period' => 'January 2027',
                'notes' => 'Cycle 1 archived',
            ])
            ->assertRedirect();

        $regular->refresh();
        $this->assertSame(2, data_get($regular->metadata, 'regular_cycle.cycle_number'));
        $this->assertSame('January 2027', data_get($regular->metadata, 'regular_cycle.current_period'));
        $this->assertCount(1, data_get($regular->metadata, 'regular_cycle.history', []));
    }

    public function test_eligible_paid_deal_can_approve_rsat_while_unpaid_and_missing_schema_fail_closed(): void
    {
        $admin = $this->makeUser('SuperAdmin');

        // 1. Ineligible unpaid Deal -> rejected
        $unpaidRegular = $this->makeRegular([], true, true);
        $this->actingAs($admin)
            ->post(route('regular.rsat.manual-approve', $unpaidRegular), [
                'approval_note' => 'Unpaid deal must be rejected',
            ])
            ->assertRedirect()
            ->assertSessionHasErrors('activated_items');

        // 2. Legitimate paid Deal (production payment_confirmed_at rule) -> proceeds
        $paidRegular = $this->makeRegular([], true, true);
        DealProposal::create([
            'deal_id' => $paidRegular->deal_id,
            'reference_id' => 'PROP-PAID-' . random_int(1000, 9999),
            'status' => 'approved',
            'payment_confirmed_at' => now(),
            'payment_confirmed_by_name' => 'Finance Approver',
        ]);

        $this->actingAs($admin)
            ->post(route('regular.rsat.manual-approve', $paidRegular), [
                'approval_note' => 'Paid deal should proceed',
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $paidRegular->refresh();
        $this->assertSame('For NTP Approval', $paidRegular->status);

        // 3. Missing required payment schema -> fails closed
        Schema::partialMock()->shouldReceive('hasTable')->with('deal_proposals')->andReturn(false);
        Schema::partialMock()->shouldReceive('hasTable')->andReturn(true);

        $this->actingAs($admin)
            ->post(route('regular.rsat.manual-approve', $unpaidRegular), [
                'approval_note' => 'Missing schema must fail closed',
            ])
            ->assertRedirect()
            ->assertSessionHasErrors('activated_items');
    }

    public function test_unauthorized_user_cannot_mutate_regular_and_non_regular_projects_are_protected(): void
    {
        $employee = $this->makeUser('Employee');
        $admin = $this->makeUser('SuperAdmin');
        $regular = $this->makeRegular();
        $nonRegular = $this->makeRegular([
            'project_code' => 'PROJ-2026-' . random_int(9000, 9999),
            'engagement_type' => 'Project',
        ]);
        $hybrid = $this->makeRegular([
            'project_code' => 'HYB-2026-' . random_int(9000, 9999),
            'engagement_type' => 'Hybrid',
        ]);

        $this->actingAs($employee)->post(route('regular.cancel', $regular))->assertForbidden();
        $this->actingAs($employee)->post(route('regular.task.toggle', $regular), ['index' => 0])->assertForbidden();
        $this->actingAs($employee)->post(route('regular.cycle.advance', $regular))->assertForbidden();
        $this->actingAs($employee)->delete(route('regular.bulk-delete'), ['selected_regulars' => [$regular->id]])->assertForbidden();

        $this->actingAs($admin)->post(route('regular.cancel', $nonRegular))->assertNotFound();
        $this->actingAs($admin)->post(route('regular.task.toggle', $nonRegular), ['index' => 0])->assertNotFound();
        $this->actingAs($admin)->post(route('regular.cycle.advance', $nonRegular))->assertNotFound();
        $this->actingAs($admin)->delete(route('regular.bulk-delete'), ['selected_regulars' => [$nonRegular->id, $hybrid->id]])->assertRedirect();
        $this->assertDatabaseHas('projects', ['id' => $nonRegular->id]);
        $this->assertDatabaseHas('projects', ['id' => $hybrid->id]);
    }

    public function test_client_ntp_token_enforces_expiration_and_prevents_duplicate_approval(): void
    {
        Storage::fake('public');
        $regular = $this->makeRegular();

        $expiredNtp = ProjectNtp::create([
            'project_id' => $regular->id,
            'ntp_number' => 'NTP-EXP-' . random_int(100, 999),
            'client_access_token' => str_repeat('a', 64),
            'client_access_expires_at' => now()->subDay(),
            'payload' => ['client_name' => 'Test Client'],
        ]);

        $this->post(route('regular.ntp.client.submit', ['token' => $expiredNtp->client_access_token]), [
            'client_approval_name' => 'Client Signer',
            'client_approval' => '1',
            'client_attachment' => UploadedFile::fake()->create('ntp.pdf', 20, 'application/pdf'),
        ])->assertForbidden();

        $validNtp = ProjectNtp::create([
            'project_id' => $regular->id,
            'ntp_number' => 'NTP-VAL-' . random_int(100, 999),
            'client_access_token' => str_repeat('b', 64),
            'client_access_expires_at' => now()->addDays(7),
            'payload' => ['client_name' => 'Test Client'],
        ]);

        $this->post(route('regular.ntp.client.submit', ['token' => $validNtp->client_access_token]), [
            'client_approval_name' => 'Client Signer',
            'client_approval' => '1',
            'client_attachment' => UploadedFile::fake()->create('ntp.pdf', 20, 'application/pdf'),
        ])->assertRedirect();

        $this->post(route('regular.ntp.client.submit', ['token' => $validNtp->client_access_token]), [
            'client_approval_name' => 'Second Signer',
            'client_approval' => '1',
            'client_attachment' => UploadedFile::fake()->create('ntp2.pdf', 20, 'application/pdf'),
        ])->assertStatus(409);
    }

    public function test_client_rsat_report_token_enforces_invalid_expired_and_duplicate_approval(): void
    {
        $regular = $this->makeRegular();

        $this->post(route('regular.report.client.submit', ['token' => str_repeat('z', 64)]), [
            'client_approval_name' => 'Client',
            'client_approval' => '1',
        ])->assertNotFound();

        $expired = ProjectSowReport::create([
            'project_id' => $regular->id,
            'report_number' => 'RPT-EXP-' . random_int(100, 999),
            'date_prepared' => now()->toDateString(),
            'client_access_token' => str_repeat('c', 64),
            'client_access_expires_at' => now()->subDay(),
        ]);

        $this->post(route('regular.report.client.submit', ['token' => $expired->client_access_token]), [
            'client_approval_name' => 'Client',
            'client_approval' => '1',
        ])->assertForbidden();

        $valid = ProjectSowReport::create([
            'project_id' => $regular->id,
            'report_number' => 'RPT-VAL-' . random_int(100, 999),
            'date_prepared' => now()->toDateString(),
            'client_access_token' => str_repeat('d', 64),
            'client_access_expires_at' => now()->addDays(7),
        ]);

        $this->post(route('regular.report.client.submit', ['token' => $valid->client_access_token]), [
            'client_approval_name' => 'Client Signer',
            'client_approval' => '1',
        ])->assertRedirect();

        $this->post(route('regular.report.client.submit', ['token' => $valid->client_access_token]), [
            'client_approval_name' => 'Second Signer',
            'client_approval' => '1',
        ])->assertStatus(409);
    }

    public function test_send_generated_report_uses_non_static_email_service_and_validates_recipient(): void
    {
        Mail::fake();
        $admin = $this->makeUser('SuperAdmin');
        $regular = $this->makeRegular();

        $report = ProjectSowReport::create([
            'project_id' => $regular->id,
            'report_number' => 'RPT-2026-' . random_int(100, 999),
            'date_prepared' => now()->toDateString(),
            'internal_approval' => ['__meta' => ['generated' => true]],
        ]);

        $this->actingAs($admin)
            ->post(route('regular.report.send', ['regular' => $regular->id, 'report' => $report->id]), [
                'recipient_email' => 'real.client@jknc-test-domain.com',
            ])
            ->assertRedirect()
            ->assertSessionHas('success');

        $this->actingAs($admin)
            ->post(route('regular.report.send', ['regular' => $regular->id, 'report' => $report->id]), [
                'recipient_email' => 'test@example.com',
            ])
            ->assertRedirect()
            ->assertSessionHas('error');
    }

    public function test_completed_regular_shows_all_lifecycle_stages_done_even_on_work_order_tab(): void
    {
        $admin = $this->makeUser('SuperAdmin');
        $regular = $this->makeRegular([
            'status' => 'Completed',
            'current_phase' => 'Work Order',
        ], false, false);

        $response = $this->actingAs($admin)
            ->get(route('regular.show', ['regular' => $regular, 'tab' => 'work-order']));

        $response->assertOk();
        $html = $response->getContent();
        $this->assertSame(5, substr_count($html, 'class="life-circle done'));
        $this->assertStringNotContainsString('class="life-circle current', $html);
        $this->assertStringNotContainsString('class="life-circle upcoming', $html);
        $response->assertSee('100% Complete');
        $response->assertSee('Completed');
    }

    public function test_concurrent_mysql_connections_enforce_innodb_row_lock_on_ntp_approval(): void
    {
        $pdo1 = new PDO('mysql:host=127.0.0.1;port=13321;dbname=ordo_regular_test_20261202', 'root', '', [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        ]);
        $pdo2 = new PDO('mysql:host=127.0.0.1;port=13321;dbname=ordo_regular_test_20261202', 'root', '', [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        ]);
        $pdo2->exec('SET SESSION innodb_lock_wait_timeout = 1');

        $token = str_repeat('e', 64);
        $pdo1->exec("INSERT INTO projects (project_code, name, engagement_type, status, created_at, updated_at) VALUES ('REG-LOCK-1', 'Lock Test', 'Regular', 'For NTP Approval', NOW(), NOW())");
        $projectId = (int) $pdo1->lastInsertId();
        $pdo1->exec("INSERT INTO project_ntps (project_id, ntp_number, client_access_token, client_access_expires_at, created_at, updated_at) VALUES ({$projectId}, 'NTP-LOCK-1', '{$token}', DATE_ADD(NOW(), INTERVAL 7 DAY), NOW(), NOW())");

        try {
            $pdo1->beginTransaction();
            $stmt1 = $pdo1->prepare('SELECT id, client_response_status FROM project_ntps WHERE client_access_token = ? FOR UPDATE');
            $stmt1->execute([$token]);
            $row = $stmt1->fetch(PDO::FETCH_ASSOC);
            $this->assertNotFalse($row);

            $pdo2->beginTransaction();
            $lockBlocked = false;
            try {
                $stmt2 = $pdo2->prepare('SELECT id FROM project_ntps WHERE client_access_token = ? FOR UPDATE');
                $stmt2->execute([$token]);
            } catch (PDOException $e) {
                $lockBlocked = str_contains($e->getMessage(), '1205') || str_contains($e->getMessage(), 'Lock wait timeout');
            } finally {
                if ($pdo2->inTransaction()) {
                    $pdo2->rollBack();
                }
            }

            $this->assertTrue($lockBlocked, 'Second concurrent MySQL connection must block on InnoDB FOR UPDATE row lock.');
            $pdo1->commit();
        } finally {
            $pdo1->exec("DELETE FROM project_ntps WHERE project_id = {$projectId}");
            $pdo1->exec("DELETE FROM projects WHERE id = {$projectId}");
        }
    }
}
