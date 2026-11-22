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

    /*
     * Call quality: 5 points, each 1 to 20 marks → total out of 100.
     * Incoming calls have "call missing" (counted by the software) in place of "script".
     */
    'quality_points' => [
        'pronunciation' => 'Pronunciation',
        'script' => 'Following the script',
        'qa' => 'Following the Q&A',
        'heard' => 'Heard properly',
        'closing' => 'Lead closing',
    ],

    /* Videos a partner shares with its agents. The server must allow uploads of this size (deploy/server). */
    'training_videos' => ['keep_days' => 90, 'max_mb' => 100],

    /* PDF, audio and video the Admin gives to its agents: largest file. */
    'training' => ['max_mb' => 100],

    /* Office hours used for productivity / idle time (Admin can change them in Settings). */
    'work_day' => [
        'start' => '10:00',
        'end' => '18:30',
        'lunch_minutes' => 30,
    ],

    /*
     * Salary rules (India). Admin can change PT in Settings because it differs by state (Rajasthan has none).
     *   PF  : 12% of basic, basic = basic_percent of earned salary, PF wage capped at pf_wage_cap
     *   ESI : 0.75% of earned salary, only when the monthly salary is up to esi_limit
     *   PT  : flat amount when earned salary is at least pt_from (Settings)
     *   TDS : the agent's own TDS % (salary profile)
     */
    'payroll' => [
        'basic_percent' => 50,
        'pf_percent' => 12,
        'pf_wage_cap' => 15000,
        'esi_percent' => 0.75,
        'esi_limit' => 21000,
        'pt_amount' => 0,
        'pt_from' => 15000,
    ],

    /*
     * AI review of calls (Phase 2). Each Admin switches it on and saves its own keys in Settings → AI.
     * Model: Claude Opus 5.5 by default; set CRM_AI_MODEL to use another Claude model.
     */
    'ai' => [
        'model' => env('CRM_AI_MODEL', 'claude-opus-5-5'),
    ],

    /*
     * Video calls (Phase 4) go straight from browser to browser. STUN helps the browsers find each other;
     * on the live server also set a TURN server (e.g. coturn) for offices behind strict firewalls.
     * The manager's browser records the call in 5-second pieces on this server; when the call ends the file is moved
     * to Cloudflare R2 (disk "r2", config/filesystems.php) and deleted after keep_days (php artisan video:clean).
     */
    'video' => [
        'group_max' => 10, // people in one group video call (LiveKit)
        'keep_days' => (int) env('CRM_VIDEO_KEEP_DAYS', 15),
        'disk' => env('R2_BUCKET') ? 'r2' : 'local', // where finished recordings live
        'max_recording_mb' => (int) env('CRM_VIDEO_MAX_MB', 500),
        'ice_servers' => array_values(array_filter([
            ['urls' => env('CRM_STUN_URL', 'stun:stun.l.google.com:19302')],
            env('CRM_TURN_URL') ? ['urls' => env('CRM_TURN_URL'), 'username' => env('CRM_TURN_USER'), 'credential' => env('CRM_TURN_PASSWORD')] : null,
        ])),
    ],

    /* Indian states with their GST state code (first 2 digits of a GSTIN). */
    'gst_states' => [
        '01' => 'Jammu and Kashmir', '02' => 'Himachal Pradesh', '03' => 'Punjab', '04' => 'Chandigarh', '05' => 'Uttarakhand',
        '06' => 'Haryana', '07' => 'Delhi', '08' => 'Rajasthan', '09' => 'Uttar Pradesh', '10' => 'Bihar', '11' => 'Sikkim',
        '12' => 'Arunachal Pradesh', '13' => 'Nagaland', '14' => 'Manipur', '15' => 'Mizoram', '16' => 'Tripura',
        '17' => 'Meghalaya', '18' => 'Assam', '19' => 'West Bengal', '20' => 'Jharkhand', '21' => 'Odisha',
        '22' => 'Chhattisgarh', '23' => 'Madhya Pradesh', '24' => 'Gujarat', '26' => 'Dadra and Nagar Haveli and Daman and Diu',
        '27' => 'Maharashtra', '29' => 'Karnataka', '30' => 'Goa', '31' => 'Lakshadweep', '32' => 'Kerala', '33' => 'Tamil Nadu',
        '34' => 'Puducherry', '35' => 'Andaman and Nicobar Islands', '36' => 'Telangana', '37' => 'Andhra Pradesh', '38' => 'Ladakh',
    ],

    /* GST on partner invoices. */
    'gst_percent' => 18,

    /*
     * Master Admin may open an Admin's account for support ("Login as Admin"). Every use is written
     * to master_audit_logs. Set CRM_MASTER_LOGIN_AS=false to switch it off completely.
     */
    'master_login_as' => env('CRM_MASTER_LOGIN_AS', true),

    /* Operators that send us call webhooks. Each one is a class in app/Telephony/Operators. */
    'operators' => [
        'vi' => VodafoneIdea::class,
    ],

    /* Sender IPs allowed to call the operator webhooks (empty = only a local computer, see SenderCheck). */
    'vi_allowed_ips' => array_filter(array_map('trim', explode(',', (string) env('VI_ALLOWED_IPS', '')))),
];
