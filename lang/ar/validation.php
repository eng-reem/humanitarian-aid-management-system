<?php

// Arabic validation messages for the rules used in this application.
// Anything not listed falls back to English.
return [
    'accepted' => 'يجب الموافقة على :attribute.',
    'after_or_equal' => 'يجب أن يكون :attribute بعد أو يساوي :date.',
    'before_or_equal' => 'يجب أن يكون :attribute قبل أو يساوي :date.',
    'between' => ['numeric' => 'يجب أن يكون :attribute بين :min و :max.', 'string' => 'يجب أن يكون طول :attribute بين :min و :max حرفاً.'],
    'boolean' => 'قيمة :attribute يجب أن تكون نعم أو لا.',
    'confirmed' => 'تأكيد :attribute غير مطابق.',
    'date' => ':attribute ليس تاريخاً صحيحاً.',
    'digits' => 'يجب أن يتكون :attribute من :digits أرقام.',
    'email' => 'يجب أن يكون :attribute بريداً إلكترونياً صحيحاً.',
    'exists' => 'قيمة :attribute غير موجودة.',
    'file' => 'يجب أن يكون :attribute ملفاً.',
    'in' => 'قيمة :attribute غير مقبولة.',
    'integer' => 'يجب أن يكون :attribute رقماً صحيحاً.',
    'lte' => ['numeric' => 'يجب ألا يتجاوز :attribute :value.'],
    'max' => ['numeric' => 'يجب ألا يتجاوز :attribute :max.', 'string' => 'يجب ألا يتجاوز :attribute :max حرفاً.', 'file' => 'يجب ألا يتجاوز حجم :attribute :max كيلوبايت.'],
    'mimes' => 'يجب أن يكون :attribute ملفاً من نوع: :values.',
    'min' => ['numeric' => 'يجب أن يكون :attribute :min على الأقل.', 'string' => 'يجب أن يكون :attribute :min أحرف على الأقل.'],
    'not_in' => 'قيمة :attribute غير مقبولة.',
    'numeric' => 'يجب أن يكون :attribute رقماً.',
    'required' => 'حقل :attribute مطلوب.',
    'required_if' => 'حقل :attribute مطلوب عندما يكون :other :value.',
    'string' => 'يجب أن يكون :attribute نصاً.',
    'unique' => ':attribute مستخدم مسبقاً.',

    'values' => [
        'displacement_status' => ['displaced' => 'نازح'],
    ],

    'attributes' => [
        'head_name' => 'اسم رب الأسرة', 'head_gender' => 'الجنس', 'head_birth_year' => 'سنة الميلاد', 'phone' => 'الهاتف',
        'national_id' => 'رقم الهوية', 'governorate' => 'محافظة السكن الأصلي', 'district' => 'منطقة السكن الأصلي', 'address' => 'العنوان',
        'displacement_status' => 'حالة النزوح', 'current_governorate' => 'محافظة الإقامة الحالية', 'current_locality' => 'منطقة الإقامة الحالية',
        'shelter_type' => 'نوع المأوى', 'shelter_name' => 'اسم المأوى', 'displaced_since' => 'تاريخ النزوح', 'size' => 'عدد الأفراد',
        'females' => 'الإناث', 'males' => 'الذكور', 'children_under_5' => 'الأطفال دون 5', 'elderly' => 'كبار السن',
        'disabled_members' => 'ذوو الإعاقة', 'consent' => 'موافقة الأسرة', 'office_id' => 'المكتب', 'file' => 'الملف',
        'quantity' => 'الكمية', 'reference' => 'المرجع', 'source' => 'المورّد', 'note' => 'السبب', 'name' => 'الاسم',
        'email' => 'البريد الإلكتروني', 'password' => 'كلمة المرور', 'description' => 'الوصف', 'title' => 'العنوان',
        'location' => 'المكان', 'planned_date' => 'التاريخ المخطط', 'code' => 'الرمز', 'locality' => 'المنطقة',
    ],
];
