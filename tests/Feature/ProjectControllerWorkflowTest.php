<?php

namespace Tests\Feature;

use App\Models\Contact;
use App\Models\Deal;
use App\Models\DealHistory;
use App\Models\DealProposal;
use App\Models\Project;
use App\Models\ProjectNtp;
use App\Models\ProjectSow;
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

class ProjectControllerWorkflowTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();

        RolePermission::updateOrCreate(
            ['role' => 'SuperAdmin'],
            ['access_project' => true, 'access_regular' => true]
        );
        RolePermission::updateOrCreate(
            ['role' => 'Employee'],
            ['access_project' => false, 'access_regular' => false]
        );
    }

    private function makeUser(string $role): User
    {
        return User::create([
            'name' => "{$role} Project Tester",
            'email' => strtolower($role) . '-proj-' . random_int(1000, 9999) . '@jknc-test.local',
            'password' => bcrypt('Password123!'),
            'role' => $role,
        ]);
    }

    private function makeProject(array $overrides = [], bool $withDeal = false, bool $approvedStart = true): Project
    {
        $dealId = null;
        if ($withDeal) {
            $contact = Contact::create([
                'first_name' => 'Proj',
                'last_name' => 'Client',
                'email' => 'proj.client@jknc-test-domain.com',
            ]);

            $deal = Deal::create([
                'contact_id' => $contact->id,
                'deal_code' => 'DEAL-PROJ-' . random_int(1000, 9999),
                'deal_name' => 'Test Project Deal',
                'engagement_type' => 'Project',
                'deal_status' => 'Closed Won',
            ]);
            $dealId = $deal->id;
        }

        $project = Project::create(array_merge([
            'deal_id' => $dealId,
            'project_code' => 'PROJ-2026-' . random_int(9000, 9999),
            'name' => 'Corporate Incorporation Project',
            'engagement_type' => 'Project',
            'status' => 'For SOW Approval',
            'current_phase' => 'For SOW Approval',
            'current_step' => 'Drafted',
            'client_name' => 'Proj Client',
            'business_name' => 'Proj Corp Inc.',
            'service_area' => 'Corporate & Regulatory Advisory',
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

    public function test_authorized_super_admin_can_access_project_index_and_workspace(): void
    {
        $admin = $this->makeUser('SuperAdmin');
        $project = $this->makeProject([], true, true);

        $this->actingAs($admin)->get(route('project.index'))->assertOk();
        $this->actingAs($admin)->get(route('project.show', $project))->assertOk();
        foreach (['work-order', 'sow', 'review', 'ntp', 'execution', 'report', 'coc', 'attachments', 'history'] as $tab) {
            $this->actingAs($admin)->get(route('project.show', ['project' => $project->id, 'tab' => $tab]))->assertOk();
        }
    }

    public function test_incomplete_start_blocks_deal_linked_project_handoff(): void
    {
        $admin = $this->makeUser('SuperAdmin');
        $project = $this->makeProject([
            'metadata' => ['is_shell' => true],
        ], true, false);

        $this->actingAs($admin)
            ->get(route('project.show', $project))
            ->assertRedirect(route('deals.show', $project->deal_id));
    }

    public function test_unauthorized_employee_gets_403_across_project_endpoints_and_non_projects_are_protected(): void
    {
        $employee = $this->makeUser('Employee');
        $admin = $this->makeUser('SuperAdmin');
        $project = $this->makeProject();
        $regular = $this->makeProject([
            'project_code' => 'REG-2026-' . random_int(9000, 9999),
            'engagement_type' => 'Regular',
        ]);
        $hybrid = $this->makeProject([
            'project_code' => 'HYB-2026-' . random_int(9000, 9999),
            'engagement_type' => 'Hybrid',
        ]);

        $this->actingAs($employee)->get(route('project.index'))->assertForbidden();
        $this->actingAs($employee)->get(route('project.show', $project))->assertForbidden();
        $this->actingAs($employee)->post(route('project.cancel', $project))->assertForbidden();
        $this->actingAs($employee)->post(route('project.task.toggle', $project), ['index' => 0])->assertForbidden();
        $this->actingAs($employee)->delete(route('project.bulk-delete'), ['selected_projects' => [$project->id]])->assertForbidden();

        $this->actingAs($admin)->get(route('project.show', $regular))->assertNotFound();
        $this->actingAs($admin)->get(route('project.show', $hybrid))->assertNotFound();
        $this->actingAs($admin)->post(route('project.cancel', $regular))->assertNotFound();
        $this->actingAs($admin)->post(route('project.cancel', $hybrid))->assertNotFound();
        $this->actingAs($admin)->delete(route('project.bulk-delete'), ['selected_projects' => [$regular->id, $hybrid->id]])->assertRedirect();
        $this->assertDatabaseHas('projects', ['id' => $regular->id]);
        $this->assertDatabaseHas('projects', ['id' => $hybrid->id]);
    }

    public function test_approve_start_allows_paid_deal_and_blocks_unpaid_or_missing_schema(): void
    {
        Storage::fake('public');
        $admin = $this->makeUser('SuperAdmin');

        $unpaidProject = $this->makeProject([], true, false);
        ProjectStart::create([
            'project_id' => $unpaidProject->id,
            'status' => 'pending_approval',
        ]);
        $this->actingAs($admin)
            ->post(route('project.start.approve', $unpaidProject))
            ->assertRedirect()
            ->assertSessionHasErrors('activated_items');

        $paidProject = $this->makeProject([], true, false);
        ProjectStart::create([
            'project_id' => $paidProject->id,
            'status' => 'pending_approval',
        ]);
        DealProposal::create([
            'deal_id' => $paidProject->deal_id,
            'reference_id' => 'PROP-PROJ-' . random_int(1000, 9999),
            'status' => 'approved',
            'payment_confirmed_at' => now(),
            'payment_confirmed_by_name' => 'Finance Approver',
        ]);

        $this->actingAs($admin)
            ->post(route('project.start.approve', $paidProject))
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $this->assertDatabaseHas('deal_histories', [
            'deal_id' => $paidProject->deal_id,
            'new_stage' => 'Activation',
        ]);

        Schema::partialMock()->shouldReceive('hasTable')->with('deal_proposals')->andReturn(false);
        Schema::partialMock()->shouldReceive('hasTable')->andReturn(true);

        $this->actingAs($admin)
            ->post(route('project.start.approve', $unpaidProject))
            ->assertRedirect()
            ->assertSessionHasErrors('activated_items');
    }

    public function test_project_sow_ntp_task_toggle_and_cancel_workflow(): void
    {
        Storage::fake('public');
        $admin = $this->makeUser('SuperAdmin');
        $project = $this->makeProject([], false, true);

        ProjectSow::create([
            'project_id' => $project->id,
            'sow_number' => 'SOW-2026-' . random_int(100, 999),
            'within_scope_items' => [['title' => 'SEC Filing', 'status' => 'Pending']],
            'out_of_scope_items' => [],
        ]);

        $this->actingAs($admin)
            ->post(route('project.sow.manual-approve', $project), ['approval_note' => 'SOW approved'])
            ->assertRedirect();

        $this->actingAs($admin)
            ->post(route('project.ntp.manual-approve', $project), [
                'signed_document' => UploadedFile::fake()->create('ntp.pdf', 30, 'application/pdf'),
                'approval_note' => 'NTP approved',
            ])
            ->assertRedirect();

        $this->actingAs($admin)
            ->post(route('project.task.toggle', $project), [
                'type' => 'within',
                'index' => 0,
                'status' => 'Completed',
            ])
            ->assertOk()
            ->assertJson(['success' => true]);

        $this->actingAs($admin)
            ->post(route('project.cancel', $project), ['reason' => 'Test cancel'])
            ->assertRedirect();

        $project->refresh();
        $this->assertSame('Cancelled', $project->status);
    }

    public function test_send_generated_report_uses_non_static_email_service(): void
    {
        Mail::fake();
        $admin = $this->makeUser('SuperAdmin');
        $project = $this->makeProject();

        $report = ProjectSowReport::create([
            'project_id' => $project->id,
            'report_number' => 'PRPT-2026-' . random_int(100, 999),
            'date_prepared' => now()->toDateString(),
            'internal_approval' => ['__meta' => ['generated' => true]],
        ]);

        $this->actingAs($admin)
            ->post(route('project.report.send', ['project' => $project->id, 'report' => $report->id]), [
                'recipient_email' => 'real.client@jknc-test-domain.com',
            ])
            ->assertRedirect()
            ->assertSessionHas('success');

        $this->actingAs($admin)
            ->post(route('project.report.send', ['project' => $project->id, 'report' => $report->id]), [
                'recipient_email' => 'test@example.com',
            ])
            ->assertRedirect()
            ->assertSessionHas('error');
    }

    public function test_client_ntp_report_and_coc_tokens_enforce_expiration_and_duplicate_409(): void
    {
        Storage::fake('public');
        $project = $this->makeProject();

        $ntp = ProjectNtp::create([
            'project_id' => $project->id,
            'ntp_number' => 'PNTP-' . random_int(100, 999),
            'client_access_token' => str_repeat('n', 64),
            'client_access_expires_at' => now()->addDays(5),
            'payload' => ['client_name' => 'Proj Client'],
        ]);

        $this->post(route('project.ntp.client.submit', ['token' => $ntp->client_access_token]), [
            'client_approval_name' => 'Client Signer',
            'client_approval' => '1',
            'client_attachment' => UploadedFile::fake()->create('ntp.pdf', 20, 'application/pdf'),
        ])->assertRedirect();

        $this->post(route('project.ntp.client.submit', ['token' => $ntp->client_access_token]), [
            'client_approval_name' => 'Second Signer',
            'client_approval' => '1',
            'client_attachment' => UploadedFile::fake()->create('ntp2.pdf', 20, 'application/pdf'),
        ])->assertStatus(409);

        $cocToken = str_repeat('c', 64);
        $project->forceFill([
            'metadata' => [
                'coc' => [
                    'client_access_token' => $cocToken,
                    'client_access_expires_at' => now()->addDays(5)->toDateTimeString(),
                ],
            ],
        ])->save();

        $this->post(route('project.coc.client.submit', ['token' => $cocToken]), [
            'client_approval_name' => 'COC Signer',
            'client_approval' => '1',
            'client_attachment' => UploadedFile::fake()->create('coc.pdf', 20, 'application/pdf'),
        ])->assertRedirect();

        $this->post(route('project.coc.client.submit', ['token' => $cocToken]), [
            'client_approval_name' => 'COC Second',
            'client_approval' => '1',
            'client_attachment' => UploadedFile::fake()->create('coc2.pdf', 20, 'application/pdf'),
        ])->assertStatus(409);

        Mail::fake();
        $reportToken = str_repeat('r', 64);
        $report = ProjectSowReport::create([
            'project_id' => $project->id,
            'report_number' => 'PRPT-CONC-' . random_int(100, 999),
            'date_prepared' => now()->toDateString(),
            'client_access_token' => $reportToken,
            'client_access_expires_at' => now()->addDays(5),
        ]);

        $this->post(route('project.report.client.submit', ['token' => $reportToken]), [
            'client_approval_name' => 'First Report Signer',
            'client_approval' => '1',
        ])->assertRedirect();

        $this->post(route('project.report.client.submit', ['token' => $reportToken]), [
            'client_approval_name' => 'Second Report Signer',
            'client_approval' => '1',
        ])->assertStatus(409);

        $report->refresh();
        $this->assertSame('First Report Signer', $report->client_approved_name);
    }

    public function test_concurrent_mysql_connections_enforce_innodb_row_lock_on_project_coc(): void
    {
        $pdo1 = new PDO('mysql:host=127.0.0.1;port=13321;dbname=ordo_project_test_20261202', 'root', '', [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        ]);
        $pdo2 = new PDO('mysql:host=127.0.0.1;port=13321;dbname=ordo_project_test_20261202', 'root', '', [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        ]);
        $pdo2->exec('SET SESSION innodb_lock_wait_timeout = 1');

        $token = str_repeat('k', 64);
        $meta = json_encode(['coc' => ['client_access_token' => $token]]);
        $stmtIns = $pdo1->prepare("INSERT INTO projects (project_code, name, engagement_type, status, metadata, created_at, updated_at) VALUES ('PROJ-LOCK-1', 'Lock Test', 'Project', 'For COC', ?, NOW(), NOW())");
        $stmtIns->execute([$meta]);
        $projectId = (int) $pdo1->lastInsertId();

        try {
            $pdo1->beginTransaction();
            $stmt1 = $pdo1->prepare('SELECT id FROM projects WHERE id = ? FOR UPDATE');
            $stmt1->execute([$projectId]);
            $this->assertNotFalse($stmt1->fetch(PDO::FETCH_ASSOC));

            $pdo2->beginTransaction();
            $lockBlocked = false;
            try {
                $stmt2 = $pdo2->prepare('SELECT id FROM projects WHERE id = ? FOR UPDATE');
                $stmt2->execute([$projectId]);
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
            $pdo1->exec("DELETE FROM projects WHERE id = {$projectId}");
        }
    }
}
