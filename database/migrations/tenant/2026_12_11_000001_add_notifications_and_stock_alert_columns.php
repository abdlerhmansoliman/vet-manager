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
        if (! Schema::connection('tenant')->hasTable('notifications')) {
            Schema::connection('tenant')->create('notifications', function (Blueprint $table): void {
                $table->uuid('id')->primary();
                $table->string('type');
                $table->uuidMorphs('notifiable');
                $table->text('data');
                $table->timestamp('read_at')->nullable();
                $table->timestamps();

                $table->index(['notifiable_type', 'notifiable_id', 'read_at'], 'idx_notifications_notifiable_read');
            });
        }

        if (Schema::connection('tenant')->hasTable('inventory_products')
            && ! Schema::connection('tenant')->hasColumn('inventory_products', 'low_stock_notified_at')) {
            Schema::connection('tenant')->table('inventory_products', function (Blueprint $table): void {
                $table->timestamp('low_stock_notified_at')->nullable()->after('reconciliation_deficit');
            });
        }

        if (Schema::connection('tenant')->hasTable('inventory_batches')
            && ! Schema::connection('tenant')->hasColumn('inventory_batches', 'expiry_notified_at')) {
            Schema::connection('tenant')->table('inventory_batches', function (Blueprint $table): void {
                $table->timestamp('expiry_notified_at')->nullable()->after('current_base_balance');
                $table->index(['expiration_date', 'expiry_notified_at'], 'idx_batches_expiry_notified');
            });
        }

        if (Schema::connection('tenant')->hasTable('settings')) {
            $now = now();
            DB::connection('tenant')->table('settings')->insertOrIgnore([
                'group' => 'clinic',
                'name' => 'low_stock_threshold',
                'locked' => false,
                'payload' => json_encode('5.0000'),
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }
    }

    public function down(): void
    {
        if (Schema::connection('tenant')->hasTable('settings')) {
            DB::connection('tenant')->table('settings')
                ->where('group', 'clinic')
                ->where('name', 'low_stock_threshold')
                ->delete();
        }

        if (Schema::connection('tenant')->hasTable('inventory_batches')
            && Schema::connection('tenant')->hasColumn('inventory_batches', 'expiry_notified_at')) {
            Schema::connection('tenant')->table('inventory_batches', function (Blueprint $table): void {
                $table->dropIndex('idx_batches_expiry_notified');
                $table->dropColumn('expiry_notified_at');
            });
        }

        if (Schema::connection('tenant')->hasTable('inventory_products')
            && Schema::connection('tenant')->hasColumn('inventory_products', 'low_stock_notified_at')) {
            Schema::connection('tenant')->table('inventory_products', function (Blueprint $table): void {
                $table->dropColumn('low_stock_notified_at');
            });
        }

        Schema::connection('tenant')->dropIfExists('notifications');
    }
};
