<?php

declare(strict_types=1);

return [
    'required' => 'حقل :attribute مطلوب.',
    'required_if' => 'حقل :attribute مطلوب عندما يكون :other مساوياً لـ :value.',
    'required_unless' => 'حقل :attribute مطلوب ما لم يكن :other ضمن :values.',
    'required_with' => 'حقل :attribute مطلوب عند وجود :values.',
    'required_without' => 'حقل :attribute مطلوب عند عدم وجود :values.',
    'string' => 'يجب أن يكون حقل :attribute نصاً.',
    'email' => 'يجب أن يكون حقل :attribute بريداً إلكترونياً صحيحاً.',
    'numeric' => 'يجب أن يكون حقل :attribute رقماً.',
    'integer' => 'يجب أن يكون حقل :attribute عدداً صحيحاً.',
    'boolean' => 'يجب أن تكون قيمة حقل :attribute صحيحة أو خاطئة.',
    'array' => 'يجب أن يكون حقل :attribute قائمة (مصفوفة).',
    'date' => 'يجب أن يكون حقل :attribute تاريخاً صحيحاً.',
    'after' => 'يجب أن يكون حقل :attribute تاريخاً بعد :date.',
    'after_or_equal' => 'يجب أن يكون حقل :attribute تاريخاً بعد أو يساوي :date.',
    'before' => 'يجب أن يكون حقل :attribute تاريخاً قبل :date.',
    'before_or_equal' => 'يجب أن يكون حقل :attribute تاريخاً قبل أو يساوي :date.',
    'gt' => [
        'numeric' => 'يجب أن تكون قيمة حقل :attribute أكبر من :value.',
    ],
    'gte' => [
        'numeric' => 'يجب أن تكون قيمة حقل :attribute أكبر من أو تساوي :value.',
    ],
    'lt' => [
        'numeric' => 'يجب أن تكون قيمة حقل :attribute أقل من :value.',
    ],
    'lte' => [
        'numeric' => 'يجب أن تكون قيمة حقل :attribute أقل من أو تساوي :value.',
    ],
    'between' => [
        'numeric' => 'يجب أن تكون قيمة حقل :attribute بين :min و :max.',
        'string' => 'يجب أن يكون طول حقل :attribute بين :min و :max حرفاً.',
    ],
    'size' => [
        'string' => 'يجب أن يحتوي حقل :attribute على :size حروف.',
    ],
    'digits' => 'يجب أن يتكون حقل :attribute من :digits أرقام.',
    'digits_between' => 'يجب أن يتكون حقل :attribute من :min إلى :max أرقام.',
    'max' => [
        'string' => 'يجب ألا يتجاوز حقل :attribute :max حرفاً.',
        'numeric' => 'يجب ألا تتجاوز قيمة حقل :attribute :max.',
        'array' => 'يجب ألا يحتوي حقل :attribute على أكثر من :max عناصر.',
        'file' => 'يجب ألا يتجاوز حجم حقل :attribute :max كيلوبايت.',
    ],
    'min' => [
        'string' => 'يجب أن يحتوي حقل :attribute على :min حروف على الأقل.',
        'numeric' => 'يجب أن تكون قيمة حقل :attribute :min على الأقل.',
        'array' => 'يجب أن يحتوي حقل :attribute على :min عناصر على الأقل.',
        'file' => 'يجب أن لا يقل حجم حقل :attribute عن :min كيلوبايت.',
    ],
    'unique' => 'قيمة حقل :attribute مستخدمة بالفعل مسبقاً.',
    'exists' => 'القيمة المحددة في حقل :attribute غير صالحة.',
    'uuid' => 'يجب أن يكون حقل :attribute معرف UUID صالحاً.',
    'in' => 'القيمة المحددة في حقل :attribute غير صالحة.',
    'confirmed' => 'تأكيد حقل :attribute غير متطابق.',
    'regex' => 'صيغة حقل :attribute غير صالحة.',
    'url' => 'يجب أن يكون حقل :attribute رابطاً صحيحاً.',
    'image' => 'يجب أن يكون حقل :attribute صورة.',
    'file' => 'يجب أن يكون حقل :attribute ملفاً.',
    'mimes' => 'يجب أن يكون حقل :attribute ملفاً من نوع: :values.',
    'mimetypes' => 'يجب أن يكون حقل :attribute ملفاً من نوع: :values.',
    'distinct' => 'يحتوي حقل :attribute على قيمة مكررة.',
    'enum' => 'القيمة المحددة في حقل :attribute غير صالحة.',

    'attributes' => require __DIR__.'/attributes.php',
];
