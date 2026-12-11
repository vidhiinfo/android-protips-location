<?php

/*
| Voter Information System settings. Values come from .env (see .env.example).
*/
return [

    // UI languages: code => [native name, English name, right-to-left]
    'languages' => [
        'en' => ['English', 'English', false],
        'hi' => ['हिन्दी', 'Hindi', false],
        'bn' => ['বাংলা', 'Bengali', false],
        'ur' => ['اردو', 'Urdu', true],
        'mr' => ['मराठी', 'Marathi', false],
        'gu' => ['ગુજરાતી', 'Gujarati', false],
        'pa' => ['ਪੰਜਾਬੀ', 'Punjabi', false],
        'ta' => ['தமிழ்', 'Tamil', false],
        'te' => ['తెలుగు', 'Telugu', false],
    ],

    // first administrator, created automatically when no user can manage users
    'admin' => [
        'username' => env('ADMIN_USER', 'admin'),
        'password' => env('ADMIN_PASSWORD', 'admin@123'),
    ],

    // users: "app" = tables app_users / roles / role_permissions / user_roles; "external" = your existing tables
    // mobile app store links shown on the /mobile-app page (empty = not published yet)
    'app' => ['play_url' => env('APP_PLAY_URL'), 'app_store_url' => env('APP_STORE_URL')],

    // printed at the bottom of every voter slip (Voters > Slips)
    'slip_note' => env('SLIP_NOTE', 'Poll: 7:00 AM to 6:00 PM. Carry your EPIC card or another approved photo ID.'),

    'security' => [
        'user_source' => env('USER_SOURCE', 'app'),
        // two-step login: none (each user may switch it on) | admins (users who manage users) | all
        'otp_required' => env('OTP_REQUIRED', 'none'),
        'otp_trust_days' => (int) env('OTP_TRUST_DAYS', 30),   // a device can skip the code for this many days
        // field workers (logins without user administration) stay logged in this many days, so they can work offline;
        // administrators are logged out after SESSION_LIFETIME minutes without activity, as before
        'field_session_days' => (int) env('FIELD_SESSION_DAYS', 3),
        'office_session_minutes' => (int) env('SESSION_LIFETIME', 120),
        'external' => [
            // columns: username, password, enabled [, assembly_no] [, full_name]
            'users_query' => env('USERS_QUERY', 'select username, password, enabled, assembly_no, full_name from users where username = ?'),
            // one role name per row
            'roles_query' => env('ROLES_QUERY', 'select r.role_name from user_roles ur join users u on u.id = ur.user_id join roles r on r.id = ur.role_id where u.username = ?'),
            // "SUPERVISOR=ADMIN,FIELD_STAFF=VIEWER"
            'role_map' => env('USERS_ROLE_MAP', ''),
            // optional separate database connection name from config/database.php (empty = default)
            'connection' => env('USERS_DB_CONNECTION', ''),
            // how the password column is stored: bcrypt (also {bcrypt} prefixed) | sha256 | md5 | noop (plain text, not recommended)
            'password_encoding' => env('USERS_PASSWORD_ENCODING', 'bcrypt'),
        ],
    ],

    'export' => [
        // PDF / print of voter lists needs about 4.5 MB of PHP memory per 1,000 rows
        'pdf_max_rows' => (int) env('PDF_MAX_ROWS', 5000),
    ],

    // database backup to storage/app/backups (Admin > Backups): daily cron "php artisan vis:backup", or once a day after a page visit
    'backup' => [
        'keep' => (int) env('BACKUP_KEEP', 14),                 // number of backups kept (one a day = two weeks)
        'every_hours' => (int) env('BACKUP_EVERY_HOURS', 24),
        'on_visit' => (bool) env('BACKUP_ON_VISIT', true),      // fallback when there is no cron job
    ],

    // seconds that drop-down lists and header counts (read from the whole assembly) are kept; 0 = always fresh
    'lookup_cache_seconds' => (int) env('LOOKUP_CACHE_SECONDS', 300),

    // seconds a quick search of the voter list may run before it is stopped (protects shared hosting); 0 = no limit
    'search_seconds' => (int) env('SEARCH_SECONDS', 8),

    // State summary across division installations (see docs: each division serves /state-feed, the state site collects them)
    'state' => [
        'feed_token' => env('STATE_FEED_TOKEN', ''),         // division site: secret the state site must send; empty = no feed
        'feed_name' => env('STATE_FEED_NAME', ''),           // division site: name shown on the state summary (default: product name)
        'feed_seconds' => (int) env('STATE_FEED_SECONDS', 120),
        'sources' => env('STATE_SOURCES', ''),               // state site: "Name|https://url|TOKEN;Name|https://url|TOKEN"
        'refresh_seconds' => (int) env('STATE_REFRESH_SECONDS', 180),
    ],

    // consent and privacy (DPDP Act 2023)
    'privacy' => [
        'consent_required' => (bool) env('PRIVACY_CONSENT_REQUIRED', false),   // true: messages only to voters who agreed to be contacted
        'request_due_days' => (int) env('PRIVACY_REQUEST_DAYS', 30),         // target time to complete a privacy request
        'message_retention_days' => (int) env('MESSAGE_RETENTION_DAYS', 365), // message texts and numbers removed from the outbox after this
    ],

    // false hides Ward No everywhere (lists, forms, filters, exports, access areas), e.g. where the rolls have no wards
    'show_ward_no' => (bool) env('SHOW_WARD_NO', true),

    // map of surveyed houses (Field survey > Map). Tiles are images only; no voter data is sent to the map server.
    'map' => [
        'tiles' => env('MAP_TILES', 'https://tile.openstreetmap.org/{z}/{x}/{y}.png'),
        'attribution' => env('MAP_ATTRIBUTION', '&copy; OpenStreetMap contributors'),
    ],

    'survey' => [
        // offline survey: days a downloaded booth may stay on the phone before it must be downloaded again
        'offline_days' => (int) env('OFFLINE_KEEP_DAYS', 3),
        // offline field app: most booths one phone may download at a time
        'field_max_booths' => (int) env('FIELD_MAX_BOOTHS', 5),
    ],

    'outreach' => [
        // Reports > Birthdays (Admin > Settings): how many days ahead the list starts, and the Hindi wish letter
        'birthday_days_ahead' => 7,
        'birthday_bell' => 'weekly',   // birthday reminder in the bell: weekly, daily or none
        'birthday_from' => '',
        'birthday_popup' => true,
        // Reports > First-time voters: greeting letter (heading and text; {name} {age} {booth} {assembly}), on the letterhead when uploaded
        'first_voter_heading' => 'पहली बार मतदाता बनने पर हार्दिक बधाई',
        'first_voter_whatsapp' => "प्रिय {name} जी,\nपहली बार मतदाता बनने पर हार्दिक बधाई! 🎉\nआपके लिए शुभकामना पत्र: {link}\n– {from}",
        'first_voter_letter' => "लोकतंत्र के इस महापर्व में आपका हार्दिक स्वागत है! मतदाता सूची में पहली बार नाम जुड़ने पर आपको हार्दिक बधाई।\n\nआपका एक वोट क्षेत्र और देश के भविष्य को दिशा देता है। आने वाले चुनाव में अपने मताधिकार का प्रयोग अवश्य करें और अपने मित्रों को भी मतदान के लिए प्रेरित करें।\n\nक्षेत्र के विकास के लिए आपके सुझाव और सहयोग का सदैव स्वागत है।",
        // Reports > Address labels: default A4 sticker sheet (labels per sheet) and the state line (empty = from Masters > Assemblies)
        'label_sheet' => '14',
        'label_state' => '',   // birthdays window once after login (today and the next 7 days)
        // letterhead for birthday letters: uploaded in Admin > Settings (kept in the database, table app_files);
        // the letter is written between these blank margins (mm) so it does not cover the printed header and footer
        'birthday_letterhead' => '',
        'letterhead_top_mm' => 45,
        'letterhead_bottom_mm' => 28,
        // WhatsApp button in Reports > Birthdays: message typed in for the worker; {link} = the voter's letter (works this many days)
        'birthday_whatsapp' => "आदरणीय {name} जी,\nआपको जन्मदिन की हार्दिक शुभकामनाएँ! 🎂\nआपके लिए शुभकामना पत्र: {link}\n– {from}",
        'birthday_link_days' => 10,
        // Reports > Festival greetings: WhatsApp message per house ({link} = the house's card); bell reminder this many days before (0 = off)
        'festival_whatsapp' => "आदरणीय {name},\n{festival} की हार्दिक शुभकामनाएँ! 🙏\nआपके लिए शुभकामना पत्र: {link}\n– {from}",
        'festival_bell_days' => 7,
        'birthday_letter' => "आपको जन्मदिन की हार्दिक शुभकामनाएँ!\n\nईश्वर से प्रार्थना है कि आपका जीवन सदा सुख, उत्तम स्वास्थ्य, समृद्धि और खुशियों से भरा रहे। आपके {age}वें जन्मदिन ({date}) के इस शुभ अवसर पर आपको और आपके पूरे परिवार को मेरी ओर से ढेर सारी बधाई।\n\nआपका स्नेह और सहयोग हमारी सबसे बड़ी शक्ति है। किसी भी कार्य या समस्या के लिए हमारे द्वार आपके लिए सदैव खुले हैं।",
    ],
    'org' => [
        'mandals_from_wards' => false,   // Admin > Settings: each ward is a mandal (Delhi sites, where the roll gives the ward)
        // Starting list put into empty Caste / Sub Caste masters: a file in db/ (e.g. caste-masters-delhi.sql) or "none" for empty masters
        'caste_default_list' => env('CASTE_DEFAULT_LIST', 'caste-masters-delhi.sql'),
    ],
    'tools' => [
        // Smart tools (Admin > Settings > Smart tools); these only set the server default
        'scan' => filter_var(env('SCAN_ENABLED', true), FILTER_VALIDATE_BOOL),    // camera: voter slip barcode, voter card QR, printed EPIC number
        'voice' => filter_var(env('VOICE_ENABLED', false), FILTER_VALIDATE_BOOL), // microphone: speech to text (browser speech service, needs internet)
        'voice_names' => 'en-IN',   // language of the voter names in the roll: speaking into a search box gives text in this language
    ],

    'planner' => [
        // Votes-to-win planner (Results > Votes-to-win planner); all of these can be changed in Admin > Settings
        'enabled' => filter_var(env('PLANNER_ENABLED', true), FILTER_VALIDATE_BOOL),   // false hides the menu entry and the page
        'our_party' => env('PLANNER_OUR_PARTY', ''),            // party short name as in the results, e.g. INC; empty = last winner
        'safety_margin' => (int) env('PLANNER_SAFETY_MARGIN', 3), // points above the best rival's last share
        'supporter_turnout' => (int) env('PLANNER_SUPPORTER_TURNOUT', 80), // % of survey supporters expected to vote
        'default_turnout' => 65,   // % used where last election's booth turnout is not known or does not fit today's roll
    ],

    'tasks' => [
        // daily reminder to workers (SMS / WhatsApp through the messaging gateway) for tasks due today or overdue: none | sms | whatsapp
        'reminder_channel' => env('TASK_REMINDER_CHANNEL', 'none'),
        'reminder_from' => env('TASK_REMINDER_FROM', '08:00'),
    ],

    'grievance' => [
        // told when a grievance is overdue (Grievances > Deadlines names who): none | sms | whatsapp
        'alert_channel' => env('GRIEVANCE_ALERT_CHANNEL', 'none'),
    ],

    'branding' => [
        'banner_image' => env('BRAND_BANNER', '/images/login-banner.svg'),
        'organisation' => env('BRAND_ORGANISATION', ''),
        'organisation_local' => env('BRAND_ORGANISATION_LOCAL', ''),   // the same line for screens not in English (e.g. Hindi); empty = the line above
        'logo' => env('BRAND_LOGO', ''),
        // product name on the login page, menu bar, page titles and the installed phone app (empty = "Voter Information System")
        'app_name' => env('BRAND_APP_NAME', ''),
        'app_name_local' => env('BRAND_APP_NAME_LOCAL', ''),   // shown when the screen language is not English
        'short_name' => env('BRAND_SHORT_NAME', ''),           // under the phone app icon (about 12 letters)
        'owner' => env('BRAND_OWNER', ''),                     // company that owns the solution: "Powered by ..." and the copyright line
        // assembly = one or more assembly constituencies; loksabha = a Lok Sabha seat with its assembly segments
        // (own login page colour, "Lok Sabha" badge, headline and "Assembly segment" wording)
        'level' => env('BRAND_LEVEL', 'assembly'),
        'constituency' => env('BRAND_CONSTITUENCY', ''),
        // Login page look (all changeable in Admin > Settings): colour theme and an own headline / tagline
        'login_theme' => env('BRAND_LOGIN_THEME', 'auto'),            // auto (blue; teal for Lok Sabha) | blue | teal | saffron | maroon | green
        'login_title' => env('BRAND_LOGIN_TITLE', ''),                // empty = the standard headline
        'login_title_local' => env('BRAND_LOGIN_TITLE_LOCAL', ''),    // shown when the screen language is not English
        'login_tagline' => env('BRAND_LOGIN_TAGLINE', ''),
        'login_tagline_local' => env('BRAND_LOGIN_TAGLINE_LOCAL', ''),       // e.g. "New Delhi (PC 4)", shown in the login badge
        'app_icon' => '',   // icon of the home-screen app ("Add to Home screen"), uploaded in Admin > Settings; empty = standard icon
        'rep_photo' => env('BRAND_REP_PHOTO', ''),              // photo of the MP / MLA in a circle on the login page (uploaded in Admin > Settings)
    ],

    'messaging' => [
        // false hides SMS / WhatsApp everywhere (menu, buttons, greetings, inbox, OTP by SMS, reminders) and sends nothing.
        // Nothing is deleted: set it back to true and everything reappears as it was.
        'enabled' => (bool) env('MESSAGING_ENABLED', true),
        'sms_provider' => env('SMS_PROVIDER', 'log'),          // log | twilio | http
        'whatsapp_provider' => env('WHATSAPP_PROVIDER', 'log'), // log | twilio | meta
        'country_code' => env('MSG_COUNTRY_CODE', '+91'),
        'rate_per_second' => (int) env('MSG_RATE', 5),
        'send_from' => env('MSG_SEND_FROM', '09:00'),           // TRAI: promotional SMS 09:00-21:00
        'send_until' => env('MSG_SEND_UNTIL', '21:00'),
        'time_zone' => env('MSG_TIME_ZONE', 'Asia/Kolkata'),
        'enforce_silence_period' => (bool) env('MSG_SILENCE_PERIOD', true),
        'max_attempts' => (int) env('MSG_MAX_ATTEMPTS', 3),
        // secret part of the provider callback URLs (delivery receipts, replies): /hooks/<WEBHOOK_TOKEN>/... (at least 16 characters; empty = off)
        'webhook_token' => env('WEBHOOK_TOKEN', ''),
        // seconds one cron run may spend sending (cron runs every minute)
        'run_seconds' => (int) env('MSG_RUN_SECONDS', 50),
        'twilio' => [
            'account_sid' => env('TWILIO_ACCOUNT_SID', ''),
            'auth_token' => env('TWILIO_AUTH_TOKEN', ''),
            'sms_from' => env('TWILIO_SMS_FROM', ''),
            'whatsapp_from' => env('TWILIO_WHATSAPP_FROM', ''),
            'base_url' => env('TWILIO_BASE_URL', 'https://api.twilio.com'),
        ],
        'meta' => [
            'phone_number_id' => env('WHATSAPP_PHONE_NUMBER_ID', ''),
            'access_token' => env('WHATSAPP_ACCESS_TOKEN', ''),
            'api_version' => env('WHATSAPP_API_VERSION', 'v21.0'),
            'base_url' => env('WHATSAPP_BASE_URL', 'https://graph.facebook.com'),
            'verify_token' => env('WHATSAPP_VERIFY_TOKEN', ''),   // typed in Meta's webhook settings
            'app_secret' => env('WHATSAPP_APP_SECRET', ''),       // checks the signature of Meta's calls
        ],
        'http' => [
            'method' => env('SMS_HTTP_METHOD', 'GET'),
            'url' => env('SMS_HTTP_URL', ''),
            'body' => env('SMS_HTTP_BODY', ''),
            'content_type' => env('SMS_HTTP_CONTENT_TYPE', 'application/x-www-form-urlencoded'),
            'auth_header' => env('SMS_HTTP_AUTH_HEADER', ''),
            'sender_id' => env('SMS_SENDER_ID', ''),
            'entity_id' => env('SMS_DLT_ENTITY_ID', ''),
            'success_contains' => env('SMS_HTTP_SUCCESS', ''),
        ],
    ],
];
