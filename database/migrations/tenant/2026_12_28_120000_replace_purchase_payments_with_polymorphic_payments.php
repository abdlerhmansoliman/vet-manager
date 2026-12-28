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
        Schema::connection('tenant')->create('payments', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('payable_type', 64);
            $table->uuid('payable_id');
            $table->string('direction', 8);
            $table->decimal('amount', 12, 4);
            $table->date('payment_date');
            $table->string('payment_method', 24);
            $table->string('reference_number', 100)->nullable();
            $table->text('notes')->nullable();
            $table->foreignUuid('recorded_by_user_id')->constrained('users')->restrictOnDelete();
            $table->timestamps();

            $table->index(['payable_type', 'payable_id'], 'idx_payments_payable');
            $table->index(['payment_date', 'direction'], 'idx_payments_date_direction');
        });

        $conn = DB::connection('tenant');
        if ($conn->getDriverName() === 'mysql') {
            $conn->statement('ALTER TABLE payments ADD CONSTRAINT chk_payments_amount_positive CHECK (amount > 0)');
        }

        if (Schema::connection('tenant')->hasTable('purchase_payments')) {
            $rows = $conn->table('purchase_payments')->get();
            foreach ($rows as $row) {
                $conn->table('payments')->insert([
                    'id' => $row->id,
                    'payable_type' => 'purchase_invoice',
                    'payable_id' => $row->purchase_invoice_id,
                    'direction' => 'out',
                    'amount' => $row->amount,
                    'payment_date' => $row->payment_date,
                    'payment_method' => $row->payment_method,
                    'reference_number' => $row->reference_number,
                    'notes' => $row->notes,
                    'recorded_by_user_id' => $row->recorded_by_user_id,
                    'created_at' => $row->created_at,
                    'updated_at' => $row->updated_at,
                ]);
            }

            Schema::connection('tenant')->drop('purchase_payments');
        }
    }

    public function down(): void
    {
        Schema::connection('tenant')->dropIfExists('payments');
    }
};
