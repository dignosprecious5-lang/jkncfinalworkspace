<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('deal_proposals')) {
            Schema::table('deal_proposals', function (Blueprint $table): void {
                if (! Schema::hasColumn('deal_proposals', 'handler_user_id')) {
                    $table->unsignedBigInteger('handler_user_id')->nullable()->index('deal_proposals_handler_user_id_idx');
                }
                if (! Schema::hasColumn('deal_proposals', 'handler_name')) {
                    $table->string('handler_name')->nullable();
                }
                if (! Schema::hasColumn('deal_proposals', 'handler_email')) {
                    $table->string('handler_email')->nullable();
                }
                if (! Schema::hasColumn('deal_proposals', 'client_decision_status')) {
                    $table->string('client_decision_status', 40)->nullable();
                }
                if (! Schema::hasColumn('deal_proposals', 'client_submitted_at')) {
                    $table->timestamp('client_submitted_at')->nullable();
                }
                if (! Schema::hasColumn('deal_proposals', 'client_submitted_email')) {
                    $table->string('client_submitted_email')->nullable();
                }
                if (! Schema::hasColumn('deal_proposals', 'decision_summary_snapshot')) {
                    $table->json('decision_summary_snapshot')->nullable();
                }
                if (! Schema::hasColumn('deal_proposals', 'decision_notified_at')) {
                    $table->timestamp('decision_notified_at')->nullable();
                }
                if (! Schema::hasColumn('deal_proposals', 'decision_notification_error')) {
                    $table->text('decision_notification_error')->nullable();
                }
                if (! Schema::hasColumn('deal_proposals', 'line_items_snapshot')) {
                    $table->json('line_items_snapshot')->nullable();
                }
            });
        }

        if (! Schema::hasTable('deal_proposal_item_responses')) {
            Schema::create('deal_proposal_item_responses', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('deal_proposal_id')
                    ->constrained('deal_proposals')
                    ->restrictOnDelete();
                $table->foreignId('deal_proposal_version_id')
                    ->nullable()
                    ->constrained('deal_proposal_versions')
                    ->restrictOnDelete();
                $table->string('line_item_id', 128);
                $table->string('line_item_name')->nullable();
                $table->string('decision', 32);
                $table->text('comment')->nullable();
                $table->string('client_name')->nullable();
                $table->timestamp('responded_at');
                $table->timestamps();

                $table->unique(['deal_proposal_version_id', 'line_item_id'], 'deal_proposal_version_item_unique');
                $table->index(['deal_proposal_id', 'line_item_id', 'responded_at', 'id'], 'proposal_item_resp_lookup_idx');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('deal_proposal_item_responses');

        if (Schema::hasTable('deal_proposals')) {
            $cols = array_values(array_filter([
                'handler_user_id',
                'handler_name',
                'handler_email',
                'client_decision_status',
                'client_submitted_at',
                'client_submitted_email',
                'decision_summary_snapshot',
                'decision_notified_at',
                'decision_notification_error',
                'line_items_snapshot',
            ], fn (string $c): bool => Schema::hasColumn('deal_proposals', $c)));

            if ($cols !== []) {
                Schema::table('deal_proposals', function (Blueprint $table) use ($cols): void {
                    if (in_array('handler_user_id', $cols, true)) {
                        $table->dropIndex('deal_proposals_handler_user_id_idx');
                    }
                    $table->dropColumn($cols);
                });
            }
        }
    }
};
