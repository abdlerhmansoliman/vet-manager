<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::connection('tenant')->hasTable('settings')) {
            Schema::connection('tenant')->create('settings', function (Blueprint $table): void {
                $table->id();
                $table->string('group');
                $table->string('name');
                $table->boolean('locked')->default(false);
                $table->json('payload');
                $table->timestamps();

                $table->unique(['group', 'name']);
            });
        }

        $defaults = [
            'website' => null,
            'license_number' => null,
            'tax_id' => null,
            'logo_path' => null,
            'pdf_footer_note' => null,
            'timezone' => 'UTC',
            'currency' => 'USD',
            'weight_unit' => 'kg',
            'temperature_unit' => 'C',
            'default_locale' => 'en',
            'require_pin_to_sign' => false,
            'auto_deduct_inventory' => true,
            'allow_negative_stock' => false,
            'default_low_stock_threshold' => 5,
            'notify_on_emergency_triage' => true,
            'notify_on_low_stock' => true,
            'notify_on_visit_signed' => true,
        ];

        $now = now();
        foreach ($defaults as $name => $value) {
            DB::connection('tenant')->table('settings')->insertOrIgnore([
                'group' => 'clinic',
                'name' => $name,
                'locked' => false,
                'payload' => json_encode($value),
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }
    }

    public function down(): void
    {
        Schema::connection('tenant')->dropIfExists('settings');
    }
};
