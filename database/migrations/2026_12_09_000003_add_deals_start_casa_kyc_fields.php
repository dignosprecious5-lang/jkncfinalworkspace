<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('deals')) {
            Schema::table('deals', function (Blueprint $table): void {
                if (! Schema::hasColumn('deals', 'assigned_by')) {
                    $table->foreignId('assigned_by')->nullable()->constrained('users')->nullOnDelete();
                }
                if (! Schema::hasColumn('deals', 'assigned_at')) {
                    $table->timestamp('assigned_at')->nullable();
                }
                if (! Schema::hasColumn('deals', 'start_batches')) {
                    $table->json('start_batches')->nullable();
                }
                if (! Schema::hasColumn('deals', 'casa_stage')) {
                    $table->string('casa_stage')->nullable();
                }
                if (! Schema::hasColumn('deals', 'client_kyc_requirements')) {
                    $table->json('client_kyc_requirements')->nullable();
                }
            });
        }

        if (Schema::hasTable('operational_tasks')) {
            Schema::table('operational_tasks', function (Blueprint $table): void {
                if (! Schema::hasColumn('operational_tasks', 'assigned_by')) {
                    $table->foreignId('assigned_by')->nullable()->constrained('users')->nullOnDelete();
                }
                if (! Schema::hasColumn('operational_tasks', 'assigned_at')) {
                    $table->timestamp('assigned_at')->nullable();
                }
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('operational_tasks')) {
            Schema::table('operational_tasks', function (Blueprint $table): void {
                if (Schema::hasColumn('operational_tasks', 'assigned_by')) {
                    $table->dropConstrainedForeignId('assigned_by');
                }
                if (Schema::hasColumn('operational_tasks', 'assigned_at')) {
                    $table->dropColumn('assigned_at');
                }
            });
        }

        if (Schema::hasTable('deals')) {
            Schema::table('deals', function (Blueprint $table): void {
                if (Schema::hasColumn('deals', 'assigned_by')) {
                    $table->dropConstrainedForeignId('assigned_by');
                }
                foreach (['assigned_at', 'start_batches', 'casa_stage', 'client_kyc_requirements'] as $col) {
                    if (Schema::hasColumn('deals', $col)) {
                        $table->dropColumn($col);
                    }
                }
            });
        }
    }
};
