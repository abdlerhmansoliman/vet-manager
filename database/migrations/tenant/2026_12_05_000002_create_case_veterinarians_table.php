<?php

declare(strict_types=1);

use Database\Seeders\RbacSeeder;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('case_veterinarians', function (Blueprint $table): void {
            $table->foreignUuid('case_id')->constrained('cases')->cascadeOnDelete();
            $table->foreignUuid('user_id')->constrained('users')->cascadeOnDelete();
            $table->timestamps();

            $table->primary(['case_id', 'user_id']);
            $table->index('user_id', 'idx_case_vets_user');
        });

        RbacSeeder::seedTenant();
    }

    public function down(): void
    {
        Schema::dropIfExists('case_veterinarians');
    }
};
