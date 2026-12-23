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
        if (! Schema::connection('tenant')->hasTable('medication_orders')) {
            Schema::connection('tenant')->create('medication_orders', function (Blueprint $table): void {
                $table->uuid('id')->primary();
                $table->foreignUuid('case_id')->constrained('cases')->cascadeOnDelete();
                $table->foreignUuid('patient_id')->constrained('patients')->restrictOnDelete();
                $table->foreignUuid('product_id')->constrained('inventory_products')->restrictOnDelete();
                $table->foreignUuid('prescribed_by_user_id')->constrained('users')->restrictOnDelete();
                $table->decimal('dose_amount_base_units', 12, 4);
                $table->string('route', 32)->nullable();
                $table->string('frequency', 32);
                $table->unsignedSmallInteger('interval_hours')->default(24);
                $table->unsignedSmallInteger('duration_days')->default(1);
                $table->unsignedSmallInteger('total_doses')->default(1);
                $table->timestamp('started_at');
                $table->string('status', 24)->default('active');
                $table->timestamp('discontinued_at')->nullable();
                $table->foreignUuid('discontinued_by_user_id')->nullable()->constrained('users')->nullOnDelete();
                $table->text('discontinuation_reason')->nullable();
                $table->text('instructions')->nullable();
                $table->timestamps();
                $table->softDeletes();

                $table->index(['case_id', 'status'], 'idx_med_orders_case_status');
                $table->index(['patient_id', 'status'], 'idx_med_orders_patient_status');
                $table->index(['updated_at', 'id'], 'idx_med_orders_sync');
            });
        }

        if (! Schema::connection('tenant')->hasTable('scheduled_doses')) {
            Schema::connection('tenant')->create('scheduled_doses', function (Blueprint $table): void {
                $table->uuid('id')->primary();
                $table->foreignUuid('medication_order_id')->constrained('medication_orders')->cascadeOnDelete();
                $table->foreignUuid('case_id')->constrained('cases')->cascadeOnDelete();
                $table->foreignUuid('patient_id')->constrained('patients')->restrictOnDelete();
                $table->foreignUuid('product_id')->constrained('inventory_products')->restrictOnDelete();
                $table->unsignedSmallInteger('sequence_number');
                $table->timestamp('scheduled_at');
                $table->string('status', 24)->default('pending');
                $table->foreignUuid('dose_administration_id')->nullable()->constrained('dose_administrations')->nullOnDelete();
                $table->timestamp('administered_at')->nullable();
                $table->foreignUuid('administered_by_user_id')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamp('skipped_at')->nullable();
                $table->foreignUuid('skipped_by_user_id')->nullable()->constrained('users')->nullOnDelete();
                $table->text('skip_reason')->nullable();
                $table->timestamp('reminder_sent_at')->nullable();
                $table->timestamps();

                $table->unique(['medication_order_id', 'sequence_number'], 'uniq_scheduled_dose_order_seq');
                $table->index(['status', 'scheduled_at', 'reminder_sent_at'], 'idx_scheduled_doses_reminders');
                $table->index(['case_id', 'status', 'scheduled_at'], 'idx_scheduled_doses_case_status');
                $table->index(['updated_at', 'id'], 'idx_scheduled_doses_sync');
            });
        }

        if (! Schema::connection('tenant')->hasTable('medication_reminder_logs')) {
            Schema::connection('tenant')->create('medication_reminder_logs', function (Blueprint $table): void {
                $table->uuid('id')->primary();
                $table->foreignUuid('user_id')->constrained('users')->cascadeOnDelete();
                $table->date('reminder_date');
                $table->string('slot_time', 5);
                $table->timestamp('sent_at');

                $table->unique(['user_id', 'reminder_date', 'slot_time'], 'uniq_med_reminder_user_date_slot');
            });
        }

        if (Schema::connection('tenant')->hasTable('settings')) {
            $now = now();
            $defaults = [
                'notify_on_medication_due' => true,
                'medication_reminder_lead_minutes' => 5,
                'medication_reminder_times' => ['08:00', '18:00'],
            ];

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
    }

    public function down(): void
    {
        if (Schema::connection('tenant')->hasTable('settings')) {
            DB::connection('tenant')->table('settings')
                ->where('group', 'clinic')
                ->whereIn('name', [
                    'notify_on_medication_due',
                    'medication_reminder_lead_minutes',
                    'medication_reminder_times',
                ])
                ->delete();
        }

        Schema::connection('tenant')->dropIfExists('medication_reminder_logs');
        Schema::connection('tenant')->dropIfExists('scheduled_doses');
        Schema::connection('tenant')->dropIfExists('medication_orders');
    }
};
