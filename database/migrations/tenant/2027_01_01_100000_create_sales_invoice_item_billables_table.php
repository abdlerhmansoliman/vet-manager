<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::connection('tenant')->create('sales_invoice_item_billables', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('sales_invoice_item_id')->constrained('sales_invoice_items')->cascadeOnDelete();
            $table->string('billable_type', 64);
            $table->uuid('billable_id');
            $table->timestamps();

            $table->index(['billable_type', 'billable_id'], 'idx_sinv_item_billables_ref');
        });

        // Backfill existing single-billable invoice items
        $existing = DB::connection('tenant')
            ->table('sales_invoice_items')
            ->whereNotNull('billable_type')
            ->whereNotNull('billable_id')
            ->get(['id', 'billable_type', 'billable_id', 'created_at', 'updated_at']);

        if ($existing->isNotEmpty()) {
            $now = now();
            $rows = $existing->map(fn (object $row): array => [
                'id' => (string) Str::uuid(),
                'sales_invoice_item_id' => $row->id,
                'billable_type' => $row->billable_type,
                'billable_id' => $row->billable_id,
                'created_at' => $row->created_at ?? $now,
                'updated_at' => $row->updated_at ?? $now,
            ])->all();

            foreach (array_chunk($rows, 200) as $chunk) {
                DB::connection('tenant')->table('sales_invoice_item_billables')->insert($chunk);
            }
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::connection('tenant')->dropIfExists('sales_invoice_item_billables');
    }
};
