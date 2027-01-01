<?php

declare(strict_types=1);

namespace App\Http\Requests\Billing;

use App\Enums\DiscountType;
use App\Enums\PaymentMethod;
use App\Enums\ReturnMode;
use App\Models\User;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Enum;

class SavePurchaseReturnRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->user();

        return $user instanceof User && $user->hasPermission('billing.manage');
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $mode = (string) $this->input('return_mode', '');
        $isLinked = $mode === ReturnMode::InvoiceLinked->value;
        $isStandalone = $mode === ReturnMode::Standalone->value;
        $discountType = $this->input('discount_type');
        $isPct = $discountType === DiscountType::Percentage->value;

        return [
            'return_mode' => ['required', new Enum(ReturnMode::class)],
            'purchase_invoice_id' => [
                Rule::requiredIf($isLinked),
                'nullable',
                'string',
                'uuid',
                'exists:tenant.purchase_invoices,id',
            ],
            'supplier_id' => [
                Rule::requiredIf($isStandalone),
                'nullable',
                'string',
                'uuid',
                'exists:tenant.suppliers,id',
            ],
            'return_date' => ['required', 'date'],
            'discount_id' => ['nullable', 'string', 'uuid', 'exists:tenant.discounts,id'],
            'discount_type' => ['nullable', new Enum(DiscountType::class)],
            'discount_value' => ['nullable', 'numeric', 'min:0', $isPct ? 'max:100' : 'max:9999999.9999'],
            'reason' => ['nullable', 'string', 'max:2000'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'save_and_post' => ['sometimes', 'boolean'],
            'payment_mode' => ['nullable', 'string', 'in:unpaid,partial,paid'],
            'initial_payment_amount' => ['nullable', 'numeric', 'min:0', 'max:9999999.9999'],
            'initial_payment_method' => ['nullable', new Enum(PaymentMethod::class)],
            'initial_payment_reference' => ['nullable', 'string', 'max:100'],
            'items' => ['required', 'array', 'min:1', 'max:100'],
            'items.*.purchase_invoice_item_id' => [
                Rule::requiredIf($isLinked),
                'nullable',
                'string',
                'uuid',
                'exists:tenant.purchase_invoice_items,id',
            ],
            'items.*.product_id' => [
                Rule::requiredIf($isStandalone),
                'nullable',
                'string',
                'uuid',
                'exists:tenant.inventory_products,id',
            ],
            'items.*.inventory_batch_id' => [
                Rule::requiredIf($isStandalone),
                'nullable',
                'string',
                'uuid',
                'exists:tenant.inventory_batches,id',
            ],
            'items.*.containers_count' => ['required', 'integer', 'min:1', 'max:100000'],
            'items.*.unit_price' => [
                Rule::requiredIf($isStandalone),
                'nullable',
                'numeric',
                'min:0',
                'max:9999999.9999',
            ],
            'items.*.tax_id' => ['nullable', 'string', 'uuid', 'exists:tenant.taxes,id'],
        ];
    }
}
