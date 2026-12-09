<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('products')) {
            return;
        }

        Schema::table('products', function (Blueprint $table): void {
            if (! Schema::hasColumn('products', 'currency')) {
                $table->string('currency', 10)->nullable()->default('PHP');
            }
            if (! Schema::hasColumn('products', 'minimum_price')) {
                $table->decimal('minimum_price', 15, 2)->nullable();
            }
            if (! Schema::hasColumn('products', 'maximum_price')) {
                $table->decimal('maximum_price', 15, 2)->nullable();
            }
            if (! Schema::hasColumn('products', 'cost_per_unit')) {
                $table->decimal('cost_per_unit', 15, 2)->nullable();
            }
            if (! Schema::hasColumn('products', 'expected_margin')) {
                $table->decimal('expected_margin', 8, 2)->nullable();
            }
            if (! Schema::hasColumn('products', 'discount_allowed')) {
                $table->string('discount_allowed', 255)->nullable();
            }
            if (! Schema::hasColumn('products', 'expected_hours')) {
                $table->decimal('expected_hours', 10, 2)->nullable();
            }
        });
    }

    public function down(): void
    {
        // Additive production migration — intentionally non-destructive.
    }
};
