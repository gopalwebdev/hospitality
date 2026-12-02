<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('tenant_types', function (Blueprint $table): void {
            $table->id();
            $table->string('name', 64);
            // The App\Enums\LocationKind values a tenant of this type is offered.
            $table->jsonb('location_kinds');
            // One of location_kinds, preselected on a new location; null preselects nothing.
            $table->string('default_location_kind', 16)->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('tenant_types');
    }
};
