<?php

/*
 * One place for what a field may contain. The same rules are used by the server
 * (App\Rules\FieldRule in every form request) and in the browser (public/js/form-validation.js
 * checks while typing). Messages are in resources/lang/en/field_rules.php.
 *
 * pattern: regular expression without delimiters (works in PHP and JavaScript).
 * strip:   characters removed before checking (people type spaces, slashes, dashes).
 */
return [
    // Names of people: letters, spaces and . ' - only (no numbers).
    'person_name' => ['pattern' => "^[A-Za-z][A-Za-z .'\\-]*$"],

    // Names of things (department, designation, holiday, leave, rule…): must have a letter.
    'title' => ['pattern' => "^(?=.*[A-Za-z])[A-Za-z0-9 &.,()\\/'+\\-]+$"],

    // Codes typed by people (employee code, department code…).
    'code' => ['pattern' => '^[A-Za-z0-9][A-Za-z0-9 _.\\/\\-]*$'],

    // System codes (role code, salary rule code): small letters, numbers and _.
    'slug_code' => ['pattern' => '^[a-z][a-z0-9_]*$'],

    // Leave type code: EL, CL, ML, CO…
    'leave_code' => ['pattern' => '^[A-Za-z]{1,10}$'],

    'uan' => ['pattern' => '^[0-9]{12}$', 'strip' => '\\s'],
    'aadhaar' => ['pattern' => '^[2-9][0-9]{11}$', 'strip' => '[\\s\\-]'],
    'pf_member' => ['pattern' => '^[A-Za-z0-9]*[0-9]{4}$', 'strip' => '[\\s\\/\\-]'],
    'pan' => ['pattern' => '^[A-Za-z]{5}[0-9]{4}[A-Za-z]$', 'strip' => '[\\s\\-]'],
    'esic_ip' => ['pattern' => '^[0-9]{10}$', 'strip' => '[\\s\\-]'],
    'bank_account' => ['pattern' => '^[0-9]{6,18}$', 'strip' => '[\\s\\-]'],
    'ifsc' => ['pattern' => '^[A-Za-z]{4}0[A-Za-z0-9]{6}$', 'strip' => '[\\s\\-]'],
    'phone' => ['pattern' => '^\\+?[0-9][0-9 \\-]{6,14}$'],
    'mobile' => ['pattern' => '^[6-9][0-9]{9}$', 'strip' => '[\\s\\-]'],
    'pincode' => ['pattern' => '^[1-9][0-9]{5}$', 'strip' => '\\s'],
    'hex_color' => ['pattern' => '^#[0-9A-Fa-f]{6}$'],
];
