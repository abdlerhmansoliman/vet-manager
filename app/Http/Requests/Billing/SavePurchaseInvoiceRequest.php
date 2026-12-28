<?php

declare(strict_types=1);

namespace App\Http\Requests\Billing;

use App\Enums\DiscountType;
use App\Enums\PaymentMethod;
use App\Models\User;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rules\Enum;

class SavePurchaseInvoiceRequest extends FormRequest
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
        $saveAndPost = $this->boolean('save_and_post');
        $discountType = $this->input('discount_type');
        $isPct = $discountType === DiscountType::Percentage->value;

        return [
            'supplier_id' => ['required', 'string', 'uuid', 'exists:tenant.suppliers,id'],
            'supplier_invoice_number' => ['nullable', 'string', 'max:100'],
            'invoice_date' => ['required', 'date'],
            'due_date' => ['nullable', 'date', 'after_or_equal:invoice_date'],
            'discount_id' => ['nullable', 'string', 'uuid', 'exists:tenant.discounts,id'],
            'discount_type' => ['nullable', new Enum(DiscountType::class)],
            'discount_value' => ['nullable', 'numeric', 'min:0', $isPct ? 'max:100' : 'max:9999999.9999'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'save_and_post' => ['sometimes', 'boolean'],
            'initial_payment_amount' => ['nullable', 'numeric', 'min:0', 'max:9999999.9999'],
            'initial_payment_method' => ['nullable', new Enum(PaymentMethod::class)],
            'initial_payment_reference' => ['nullable', 'string', 'max:100'],
            'items' => ['required', 'array', 'min:1', 'max:100'],
            'items.*.product_id' => ['required', 'string', 'uuid', 'exists:tenant.inventory_products,id'],
            'items.*.containers_count' => ['required', 'integer', 'min:1', 'max:1000'],
            'items.*.base_quantity_per_container' => ['required', 'numeric', 'min:0.0001', 'max:9999999.9999'],
            'items.*.unit_price' => ['required', 'numeric', 'min:0', 'max:9999999.9999'],
            'items.*.tax_id' => ['nullable', 'string', 'uuid', 'exists:tenant.taxes,id'],
            'items.*.batch_number' => [$saveAndPost ? 'required' : 'nullable', 'string', 'max:100'],
            'items.*.expiration_date' => [$saveAndPost ? 'required' : 'nullable', 'date', 'after:today'],
        ];
    }
}
