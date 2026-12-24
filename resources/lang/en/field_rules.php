<?php

/*
 * Messages for config/field_rules.php (server and browser). :attribute is the field's name.
 */
return [
    'person_name' => ':attribute can have only letters, spaces and . \' - (no numbers).',
    'title' => ':attribute must contain letters. Allowed: letters, numbers, spaces and & . , ( ) / \' + -',
    'code' => ':attribute can have only letters, numbers and - _ / .',
    'slug_code' => ':attribute can have only small letters, numbers and _ and must start with a letter (e.g. hr_admin).',
    'leave_code' => ':attribute can have only letters (e.g. EL, CL), up to 10.',
    'uan' => ':attribute must be exactly 12 digits.',
    'aadhaar' => ':attribute must be 12 digits and cannot start with 0 or 1.',
    'pf_member' => ':attribute should be letters and numbers ending in at least 4 digits (e.g. DLCPM00265020000001234).',
    'pan' => ':attribute should look like ABCDE1234F (5 letters, 4 digits, 1 letter).',
    'esic_ip' => ':attribute must be exactly 10 digits.',
    'bank_account' => ':attribute must be 6 to 18 digits.',
    'ifsc' => ':attribute should look like SBIN0001234 (4 letters, 0, then 6 letters/digits).',
    'phone' => ':attribute should be a phone number (digits, + and - only).',
    'mobile' => ':attribute should be a 10-digit mobile number starting with 6, 7, 8 or 9.',
    'pincode' => ':attribute should be a 6-digit PIN code.',
    'hex_color' => ':attribute should be a colour like #d93d2f.',
];
