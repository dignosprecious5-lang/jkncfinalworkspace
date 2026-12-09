<?php

namespace Tests\Feature;

use App\Http\Controllers\DealController;
use App\Models\Deal;
use App\Models\DealProposal;
use App\Models\User;
use App\Services\EmailNotificationService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Mockery;
use Tests\TestCase;

class FinanceNoticeEmailTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Schema::dropIfExists('deal_proposals');
        Schema::dropIfExists('deals');
        Schema::dropIfExists('users');

        Schema::create('users', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
            $table->string('email')->nullable();
            $table->string('password')->nullable();
            $table->string('role')->nullable();
            $table->timestamps();
        });

        Schema::create('deals', function (Blueprint $table): void {
            $table->id();
            $table->string('deal_name');
            $table->string('deal_title')->nullable();
            $table->string('deal_code')->nullable();
            $table->unsignedBigInteger('assigned_finance_user_id')->nullable();
            $table->string('finance')->nullable();
            $table->string('internal_finance')->nullable();
            $table->decimal('total_estimated_engagement_value', 12, 2)->nullable();
            $table->decimal('amount', 12, 2)->nullable();
            $table->string('company_name')->nullable();
            $table->string('first_name')->nullable();
            $table->string('last_name')->nullable();
            $table->timestamps();
        });

        Schema::create('deal_proposals', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('deal_id');
            $table->unsignedInteger('proposal_version')->default(1);
            $table->boolean('is_current')->default(true);
            $table->string('quotation_status')->nullable();
            $table->string('invoice_status')->nullable();
            $table->timestamps();
        });
    }

    public function test_both_finance_notice_types_are_emailed_to_the_assigned_finance_user(): void
    {
        $financeUser = User::create([
            'name' => 'Finance Officer',
            'email' => 'finance@jknc.example',
        ]);
        $dealId = DB::table('deals')->insertGetId([
            'deal_name' => 'Business Registration',
            'deal_title' => 'Business Registration',
            'deal_code' => 'DEAL-1042',
            'assigned_finance_user_id' => $financeUser->id,
            'company_name' => 'Example Client',
            'total_estimated_engagement_value' => 12500,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $proposal = DealProposal::create(['deal_id' => $dealId]);

        $mailer = Mockery::mock(EmailNotificationService::class);
        $mailer->shouldReceive('sendHtml')
            ->twice()
            ->withArgs(function (string $recipient, string $subject, string $html): bool {
                $this->assertSame('finance@jknc.example', $recipient);
                $this->assertStringContainsString('DEAL-1042', $subject);
                $this->assertStringContainsString('DEAL-1042', $html);

                return true;
            })
            ->andReturn(['success' => true, 'recipient' => 'finance@jknc.example', 'error' => null]);
        $this->app->instance(EmailNotificationService::class, $mailer);

        foreach (['quotation', 'payment'] as $type) {
            $response = app(DealController::class)->sendFinanceNotice(
                Request::create('/finance-notice', 'POST', ['type' => $type]),
                $dealId
            );

            $this->assertTrue($response->getData(true)['success']);
            $this->assertSame('finance@jknc.example', $response->getData(true)['finance_user']['email']);
        }

        $proposal->refresh();
        $this->assertSame('quotation_notice_sent', $proposal->quotation_status);
        $this->assertSame('payment_notice_sent', $proposal->invoice_status);
    }

    public function test_notice_is_not_marked_sent_when_finance_email_delivery_fails(): void
    {
        $financeUser = User::create([
            'name' => 'Finance Officer',
            'email' => 'finance@jknc.example',
        ]);
        $dealId = DB::table('deals')->insertGetId([
            'deal_name' => 'Business Registration',
            'deal_code' => 'DEAL-1042',
            'assigned_finance_user_id' => $financeUser->id,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $proposal = DealProposal::create(['deal_id' => $dealId]);

        $mailer = Mockery::mock(EmailNotificationService::class);
        $mailer->shouldReceive('sendHtml')
            ->once()
            ->andReturn(['success' => false, 'recipient' => 'finance@jknc.example', 'error' => 'Mail transport unavailable']);
        $this->app->instance(EmailNotificationService::class, $mailer);

        $response = app(DealController::class)->sendFinanceNotice(
            Request::create('/finance-notice', 'POST', ['type' => 'payment']),
            $dealId
        );

        $this->assertSame(502, $response->getStatusCode());
        $this->assertFalse($response->getData(true)['success']);
        $this->assertNull($proposal->fresh()->invoice_status);
    }
}
