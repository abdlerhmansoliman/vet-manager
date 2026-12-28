<?php

declare(strict_types=1);

namespace App\Http\Requests\Billing;

use App\Models\User;
use Illuminate\Foundation\Http\FormRequest;

class ManagePurchaseInvoiceRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->user();

        return $user instanceof User && $user->hasPermission('billing.manage');
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [];
    }
}
