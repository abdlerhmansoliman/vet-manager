<?php

declare(strict_types=1);

namespace App\Http\Requests\Reproductive;

use Illuminate\Foundation\Http\FormRequest;

class UploadReproductiveUltrasoundRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'file' => ['required', 'file', 'mimes:jpeg,png,webp,jpg', 'max:20480'],
            'title' => ['nullable', 'string', 'max:255'],
        ];
    }
}
