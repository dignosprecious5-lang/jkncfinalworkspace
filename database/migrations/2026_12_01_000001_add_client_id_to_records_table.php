<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('records', 'client_id')) {
            Schema::table('records', function (Blueprint $table): void {
                $table->string('client_id', 36)->nullable()->after('company_id')->index();
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('records', 'client_id')) {
            Schema::table('records', function (Blueprint $table): void {
                $table->dropIndex(['client_id']);
                $table->dropColumn('client_id');
            });
        }
    }
};
