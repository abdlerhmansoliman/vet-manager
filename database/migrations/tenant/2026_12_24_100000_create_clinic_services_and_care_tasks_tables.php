<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

return new class extends Migration
{
    public function up(): void
    {
        $schema = Schema::connection('tenant');

        if (! $schema->hasTable('clinic_services')) {
            $schema->create('clinic_services', function (Blueprint $table): void {
                $table->uuid('id')->primary();
                $table->string('name', 191);
                $table->string('code', 64)->nullable();
                $table->string('category', 40)->default('other');
                $table->decimal('default_price', 12, 2)->default('0.00');
                $table->boolean('is_active')->default(true);
                $table->text('description')->nullable();
                $table->timestamps();
                $table->softDeletes();

                $table->index('is_active', 'idx_clinic_services_active');
                $table->index('category', 'idx_clinic_services_category');
            });
        }

        if (! $schema->hasTable('clinical_care_tasks')) {
            $schema->create('clinical_care_tasks', function (Blueprint $table): void {
                $table->uuid('id')->primary();
                $table->uuid('case_id');
                $table->uuid('patient_id');
                $table->uuid('clinic_service_id')->nullable();
                $table->uuid('assigned_to_user_id')->nullable();
                $table->uuid('created_by_user_id')->nullable();
                $table->uuid('recurrence_group_id')->nullable();
                $table->string('recurrence', 32)->default('once');
                $table->unsignedSmallInteger('sequence_number')->default(1);
                $table->unsignedSmallInteger('total_occurrences')->default(1);
                $table->string('title', 191);
                $table->string('category', 40)->default('other');
                $table->date('due_date');
                $table->string('due_time', 5)->nullable();
                $table->decimal('unit_price', 12, 2)->default('0.00');
                $table->string('status', 32)->default('pending');
                $table->timestamp('completed_at')->nullable();
                $table->uuid('completed_by_user_id')->nullable();
                $table->text('completion_notes')->nullable();
                $table->uuid('linked_visit_id')->nullable();
                $table->timestamp('skipped_at')->nullable();
                $table->uuid('skipped_by_user_id')->nullable();
                $table->text('skip_reason')->nullable();
                $table->text('notes')->nullable();
                $table->timestamp('reminder_sent_at')->nullable();
                $table->timestamps();
                $table->softDeletes();

                $table->foreign('case_id')->references('id')->on('cases')->cascadeOnDelete();
                $table->foreign('patient_id')->references('id')->on('patients')->cascadeOnDelete();
                $table->foreign('clinic_service_id')->references('id')->on('clinic_services')->nullOnDelete();
                $table->foreign('assigned_to_user_id')->references('id')->on('users')->nullOnDelete();
                $table->foreign('created_by_user_id')->references('id')->on('users')->nullOnDelete();
                $table->foreign('completed_by_user_id')->references('id')->on('users')->nullOnDelete();
                $table->foreign('skipped_by_user_id')->references('id')->on('users')->nullOnDelete();
                $table->foreign('linked_visit_id')->references('id')->on('visits')->nullOnDelete();

                $table->index(['due_date', 'status'], 'idx_care_tasks_due_status');
                $table->index(['case_id', 'status'], 'idx_care_tasks_case_status');
                $table->index(['assigned_to_user_id', 'due_date'], 'idx_care_tasks_assignee_due');
                $table->index('recurrence_group_id', 'idx_care_tasks_recurrence_group');
            });
        }

        if (! $schema->hasTable('care_plan_reminder_logs')) {
            $schema->create('care_plan_reminder_logs', function (Blueprint $table): void {
                $table->uuid('id')->primary();
                $table->uuid('user_id');
                $table->date('reminder_date');
                $table->string('slot_time', 5);
                $table->timestamp('sent_at');

                $table->unique(['user_id', 'reminder_date', 'slot_time'], 'uq_care_plan_reminder_user_date_slot');
            });
        }

        if ($schema->hasTable('settings')) {
            $exists = DB::connection('tenant')
                ->table('settings')
                ->where('group', 'clinic')
                ->where('name', 'notify_on_care_plan_due')
                ->exists();

            if (! $exists) {
                DB::connection('tenant')->table('settings')->insert([
                    'group' => 'clinic',
                    'name' => 'notify_on_care_plan_due',
                    'locked' => false,
                    'payload' => json_encode(true),
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }
        }

        if ($schema->hasTable('clinic_services') && DB::connection('tenant')->table('clinic_services')->count() === 0) {
            $now = now();
            $defaults = [
                ['name' => 'Wound Dressing', 'code' => 'SRV-WND', 'category' => 'wound_care'],
                ['name' => 'Clinical Check', 'code' => 'SRV-CHK', 'category' => 'clinical_check'],
                ['name' => 'Follow-up Exam', 'code' => 'SRV-FUP', 'category' => 'follow_up'],
                ['name' => 'Wound Suturing', 'code' => 'SRV-SUT', 'category' => 'surgery'],
                ['name' => 'Suture Removal', 'code' => 'SRV-SRM', 'category' => 'suture_removal'],
                ['name' => 'Lab Sample Collection', 'code' => 'SRV-LAB', 'category' => 'lab_sample'],
                ['name' => 'Ultrasound / Imaging', 'code' => 'SRV-IMG', 'category' => 'imaging'],
                ['name' => 'Vaccination', 'code' => 'SRV-VAC', 'category' => 'vaccination'],
            ];

            foreach ($defaults as $item) {
                DB::connection('tenant')->table('clinic_services')->insert([
                    'id' => (string) Str::uuid(),
                    'name' => $item['name'],
                    'code' => $item['code'],
                    'category' => $item['category'],
                    'default_price' => '0.00',
                    'is_active' => true,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            }
        }
    }

    public function down(): void
    {
        $schema = Schema::connection('tenant');
        $schema->dropIfExists('care_plan_reminder_logs');
        $schema->dropIfExists('clinical_care_tasks');
        $schema->dropIfExists('clinic_services');

        if ($schema->hasTable('settings')) {
            DB::connection('tenant')
                ->table('settings')
                ->where('group', 'clinic')
                ->where('name', 'notify_on_care_plan_due')
                ->delete();
        }
    }
};
