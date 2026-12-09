<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('deal_finance_documents')) {
            Schema::create('deal_finance_documents', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('deal_id')
                    ->constrained('deals')
                    ->restrictOnDelete();
                $table->string('document_type', 32);
                $table->string('original_name', 255);
                $table->string('path', 255);
                $table->string('mime_type', 128);
                $table->unsignedBigInteger('size');
                $table->foreignId('uploaded_by')
                    ->nullable()
                    ->constrained('users')
                    ->nullOnDelete();
                $table->timestamps();
                $table->softDeletes();

                $table->index(['deal_id', 'document_type']);
                $table->index(['deal_id', 'deleted_at']);
            });
        }
    }

    public function down(): void
    {
        // Never drop deal_finance_documents if it pre-existed in production.
    }
};
