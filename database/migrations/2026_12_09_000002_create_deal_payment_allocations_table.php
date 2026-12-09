<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('deal_payment_allocations')) {
            Schema::create('deal_payment_allocations', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('deal_id')
                    ->constrained('deals')
                    ->restrictOnDelete();
                $table->foreignId('deal_proposal_id')
                    ->constrained('deal_proposals')
                    ->restrictOnDelete();
                $table->foreignId('deal_proposal_version_id')
                    ->nullable()
                    ->constrained('deal_proposal_versions')
                    ->restrictOnDelete();
                $table->foreignId('recorded_by_id')
                    ->nullable()
                    ->constrained('users')
                    ->nullOnDelete();
                $table->char('request_id', 36);
                $table->string('scope', 32)->nullable();
                $table->string('line_item_id', 128)->nullable();
                $table->unsignedBigInteger('amount_minor')->default(0);
                $table->decimal('amount_decimal', 15, 2)->default(0.00);
                $table->char('currency', 3)->default('PHP');
                $table->json('payload');
                $table->json('allocations');
                $table->timestamps();

                $table->unique(['deal_id', 'request_id'], 'deal_payment_allocations_deal_request_unique');
                $table->index(['deal_id', 'deal_proposal_id'], 'deal_payment_allocations_deal_proposal_idx');
                $table->index(['deal_proposal_version_id'], 'deal_payment_allocations_version_idx');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('deal_payment_allocations');
    }
};
