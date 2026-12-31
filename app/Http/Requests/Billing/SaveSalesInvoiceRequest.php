<?php

declare(strict_types=1);

namespace App\Http\Requests\Billing;

use App\Enums\DiscountType;
use App\Enums\PaymentMethod;
use App\Enums\SalesInvoiceItemType;
use App\Enums\SalesInvoiceType;
use App\Models\User;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Enum;
use Illuminate\Validation\Validator;

class SaveSalesInvoiceRequest extends FormRequest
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
        $isPct = $this->input('discount_type') === DiscountType::Percentage->value;

        return [
            'sale_type' => ['nullable', new Enum(SalesInvoiceType::class)],
            'client_id' => ['nullable', 'uuid', 'exists:tenant.clients,id'],
            'customer_name' => ['nullable', 'string', 'max:191'],
            'customer_phone' => ['nullable', 'string', 'max:64'],
            'patient_id' => ['nullable', 'uuid', 'exists:tenant.patients,id'],
            'case_id' => ['nullable', 'uuid', 'exists:tenant.cases,id'],
            'reproductive_case_id' => ['nullable', 'uuid', 'exists:tenant.reproductive_cases,id'],
            'invoice_date' => ['required', 'date'],
            'due_date' => ['nullable', 'date', 'after_or_equal:invoice_date'],
            'discount_id' => ['nullable', 'uuid', 'exists:tenant.discounts,id'],
            'discount_type' => ['nullable', new Enum(DiscountType::class)],
            'discount_value' => ['nullable', 'numeric', 'min:0', $isPct ? 'max:100' : 'max:9999999.9999'],
            'save_and_post' => ['sometimes', 'boolean'],
            'payment_mode' => ['nullable', Rule::in(['paid', 'partial', 'unpaid'])],
            'initial_payment_amount' => ['nullable', 'numeric', 'min:0', 'max:9999999.9999'],
            'initial_payment_method' => ['nullable', new Enum(PaymentMethod::class)],
            'initial_payment_reference' => ['nullable', 'string', 'max:100'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.item_type' => ['required', new Enum(SalesInvoiceItemType::class)],
            'items.*.billable_type' => ['nullable', Rule::in(['dose_administration', 'care_task'])],
            'items.*.billable_id' => ['nullable', 'uuid'],
            'items.*.billable_ids' => ['nullable', 'array'],
            'items.*.billable_ids.*' => ['uuid'],
            'items.*.product_id' => ['nullable', 'uuid', 'exists:tenant.inventory_products,id'],
            'items.*.clinic_service_id' => ['nullable', 'uuid', 'exists:tenant.clinic_services,id'],
            'items.*.description' => ['required', 'string', 'max:255'],
            'items.*.quantity' => ['required', 'numeric', 'gt:0', 'max:999999.9999'],
            'items.*.unit_label' => ['nullable', 'string', 'max:32'],
            'items.*.unit_price' => ['required', 'numeric', 'min:0', 'max:9999999.9999'],
            'items.*.tax_id' => ['nullable', 'uuid', 'exists:tenant.taxes,id'],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $v): void {
            $saleType = (string) ($this->input('sale_type') ?: SalesInvoiceType::Clinical->value);
            $clientId = $this->input('client_id');

            if ($saleType === SalesInvoiceType::Clinical->value && empty($clientId)) {
                $v->errors()->add('client_id', __('Client is required for clinical sales invoices.'));
            }

            if ($saleType === SalesInvoiceType::Pharmacy->value) {
                $paymentMode = (string) ($this->input('payment_mode') ?: 'paid');
                if ($this->boolean('save_and_post') && in_array($paymentMode, ['partial', 'unpaid'], true) && empty($clientId)) {
                    $v->errors()->add('client_id', __('A registered client is required for partial or deferred payments.'));
                }
            }

            $items = $this->input('items', []);
            if (! is_array($items)) {
                return;
            }

            foreach ($items as $idx => $item) {
                $type = $item['item_type'] ?? null;
                if ($saleType === SalesInvoiceType::Pharmacy->value && $type !== SalesInvoiceItemType::PharmacyProduct->value) {
                    $v->errors()->add("items.{$idx}.item_type", __('Direct pharmacy sales can only include pharmacy products.'));
                }

                if ($type === SalesInvoiceItemType::PharmacyProduct->value) {
                    if (empty($item['product_id'])) {
                        $v->errors()->add("items.{$idx}.product_id", __('Product is required for pharmacy dispense items.'));
                    }
                    $qty = $item['quantity'] ?? null;
                    if (is_numeric($qty) && (float) $qty !== floor((float) $qty)) {
                        $v->errors()->add("items.{$idx}.quantity", __('Pharmacy dispense quantity must be a whole number of containers.'));
                    }
                }
            }
        });
    }
}
