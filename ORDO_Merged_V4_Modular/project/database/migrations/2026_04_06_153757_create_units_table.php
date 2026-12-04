<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('units', function (Blueprint $table) {
            $table->id();
            $table->string('unit_name');
            $table->foreignId('division_id')->constrained('divisions')->cascadeOnDelete();
            $table->foreignId('address_id')->constrained('organizational_addresses')->cascadeOnDelete();
            $table->string('unit_head');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('units');
    }
};