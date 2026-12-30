<?php

declare(strict_types=1);

return [
    'required' => 'The :attribute field is required.',
    'required_if' => 'The :attribute field is required when :other is :value.',
    'required_unless' => 'The :attribute field is required unless :other is in :values.',
    'required_with' => 'The :attribute field is required when :values is present.',
    'required_without' => 'The :attribute field is required when :values is not present.',
    'string' => 'The :attribute field must be a string.',
    'email' => 'The :attribute field must be a valid email address.',
    'numeric' => 'The :attribute field must be a number.',
    'integer' => 'The :attribute field must be an integer.',
    'boolean' => 'The :attribute field must be true or false.',
    'array' => 'The :attribute field must be an array.',
    'date' => 'The :attribute field must be a valid date.',
    'after' => 'The :attribute field must be a date after :date.',
    'after_or_equal' => 'The :attribute field must be a date after or equal to :date.',
    'before' => 'The :attribute field must be a date before :date.',
    'before_or_equal' => 'The :attribute field must be a date before or equal to :date.',
    'gt' => [
        'numeric' => 'The :attribute field must be greater than :value.',
    ],
    'gte' => [
        'numeric' => 'The :attribute field must be greater than or equal to :value.',
    ],
    'lt' => [
        'numeric' => 'The :attribute field must be less than :value.',
    ],
    'lte' => [
        'numeric' => 'The :attribute field must be less than or equal to :value.',
    ],
    'between' => [
        'numeric' => 'The :attribute field must be between :min and :max.',
        'string' => 'The :attribute field must be between :min and :max characters.',
    ],
    'size' => [
        'string' => 'The :attribute field must be :size characters.',
    ],
    'digits' => 'The :attribute field must be :digits digits.',
    'digits_between' => 'The :attribute field must be between :min and :max digits.',
    'max' => [
        'string' => 'The :attribute field must not exceed :max characters.',
        'numeric' => 'The :attribute field must not be greater than :max.',
        'array' => 'The :attribute field must not have more than :max items.',
        'file' => 'The :attribute field must not be greater than :max kilobytes.',
    ],
    'min' => [
        'string' => 'The :attribute field must be at least :min characters.',
        'numeric' => 'The :attribute field must be at least :min.',
        'array' => 'The :attribute field must have at least :min items.',
        'file' => 'The :attribute field must be at least :min kilobytes.',
    ],
    'unique' => 'The :attribute has already been taken.',
    'exists' => 'The selected :attribute is invalid.',
    'uuid' => 'The :attribute field must be a valid UUID.',
    'in' => 'The selected :attribute is invalid.',
    'confirmed' => 'The :attribute field confirmation does not match.',
    'regex' => 'The :attribute field format is invalid.',
    'url' => 'The :attribute field must be a valid URL.',
    'image' => 'The :attribute field must be an image.',
    'file' => 'The :attribute field must be a file.',
    'mimes' => 'The :attribute field must be a file of type: :values.',
    'mimetypes' => 'The :attribute field must be a file of type: :values.',
    'distinct' => 'The :attribute field has a duplicate value.',
    'enum' => 'The selected :attribute is invalid.',

    'attributes' => require __DIR__.'/attributes.php',
];
