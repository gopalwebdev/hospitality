<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Accounts carry no password: sign-in is by emailed one-time code only.
        Schema::create('users', function (Blueprint $table): void {
            $table->id();
            // Where the account belongs; null for the product team.
            $table->foreignId('tenant_id')->nullable()->constrained()->nullOnDelete();
            $table->string('name');
            $table->string('email');
            $table->timestamp('email_verified_at')->nullable();
            // The product team. A column rather than a role, so a tenant panel can never hand it out.
            $table->boolean('is_admin')->default(false);
            // False blocks the account: no sign-in code, and no panel.
            $table->boolean('is_active')->default(true);
            $table->rememberToken();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('users');
    }
};
