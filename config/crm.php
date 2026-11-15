<?php

use App\Telephony\Operators\VodafoneIdea;

/*
 * Softnite CRM — business rules in one place, so a developer can change them without hunting through code.
 */
return [

    /*
     * App languages. The code is used everywhere (users.locale, leads.language, campaign_scripts.language).
     * "name" is shown in that language itself so a person can find their own language.
     */
    'languages' => [
        'en' => ['name' => 'English', 'english' => 'English'],
        'hi' => ['name' => 'हिन्दी', 'english' => 'Hindi'],
        'kn' => ['name' => 'ಕನ್ನಡ', 'english' => 'Kannada'],
        'ta' => ['name' => 'தமிழ்', 'english' => 'Tamil'],
        'te' => ['name' => 'తెలుగు', 'english' => 'Telugu'],
        'ml' => ['name' => 'മലയാളം', 'english' => 'Malayalam'],
        'bn' => ['name' => 'বাংলা', 'english' => 'Bengali'],
        'or' => ['name' => 'ଓଡ଼ିଆ', 'english' => 'Odia'],
        'as' => ['name' => 'অসমীয়া', 'english' => 'Assamese'],
        'gu' => ['name' => 'ગુજરાતી', 'english' => 'Gujarati'],
        'mr' => ['name' => 'मराठी', 'english' => 'Marathi'],
        'pa' => ['name' => 'ਪੰਜਾਬੀ', 'english' => 'Punjabi'],
    ],

    /*
     * When a lead has no language, we guess it from the state (lower-case).
     * States not listed here are treated as Hindi.
     */
    'state_language' => [
        'karnataka' => 'kn',
        'tamil nadu' => 'ta', 'puducherry' => 'ta',
        'andhra pradesh' => 'te', 'telangana' => 'te',
        'kerala' => 'ml', 'lakshadweep' => 'ml',
        'west bengal' => 'bn', 'tripura' => 'bn',
        'odisha' => 'or', 'orissa' => 'or',
        'assam' => 'as',
        'gujarat' => 'gu',
        'maharashtra' => 'mr', 'goa' => 'mr',
        'punjab' => 'pa',
    ],

    /* What an agent records after talking to a lead. */
    'outcomes' => [
        'qualified' => 'Qualified',
        'reschedule' => 'Reschedule',
        'not_interested' => 'Not interested',
        'feedback' => 'Feedback',
        'not_connected' => 'Not connected',
        'not_answered' => 'Not answered',
    ],

    /* Call quality: 5 points, each out of 20 → total out of 100. */
    'quality_points' => [
        'opening' => 'Opening & greeting',
        'script' => 'Script & product knowledge',
        'language' => 'Language & tone',
        'objection' => 'Handling questions',
        'closing' => 'Closing & correct outcome',
    ],

    /* Office hours used for productivity / idle time (Admin can change them in Settings). */
    'work_day' => [
        'start' => '10:00',
        'end' => '18:30',
        'lunch_minutes' => 30,
    ],

    /*
     * Master Admin may open an Admin's account for support ("Login as Admin"). Every use is written
     * to master_audit_logs. Set CRM_MASTER_LOGIN_AS=false to switch it off completely.
     */
    'master_login_as' => env('CRM_MASTER_LOGIN_AS', true),

    /* Operators that send us call webhooks. Each one is a class in app/Telephony/Operators. */
    'operators' => [
        'vi' => VodafoneIdea::class,
    ],

    /* Sender IPs allowed to call the operator webhooks (empty = allow all, only for local testing). */
    'vi_allowed_ips' => array_filter(array_map('trim', explode(',', (string) env('VI_ALLOWED_IPS', '')))),
];
