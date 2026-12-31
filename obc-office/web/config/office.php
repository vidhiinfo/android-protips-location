<?php

/*
| Everything here is a DEFAULT. Admins override these values from Settings in the web
| app (stored in the `settings` table), so normally you never need to edit this file.
*/

$allModules = ['dashboard', 'members', 'biodata', 'mplads', 'parliament', 'transfers', 'railway_eq', 'directory', 'import', 'schedule', 'visitors', 'petitions', 'tasks',
    'contacts', 'letters', 'greetings', 'circulars', 'programs', 'users', 'masters', 'settings', 'audit', 'mobile_app'];

$grant = fn (array $map) => array_replace(array_fill_keys($allModules, 'none'), $map);

return [

    /*
    | Module registry: key => label, group, icon (emoji keeps it dependency-free) and route.
    | "levels" says which permission levels make sense for the module.
    */
    'modules' => [
        'dashboard' => ['label' => 'Dashboard', 'group' => 'Overview', 'icon' => '📊', 'route' => 'dashboard', 'levels' => ['none', 'view']],
        'members' => ['label' => 'Bearers & Workers', 'group' => 'Organisation', 'icon' => '👥', 'route' => 'members.index', 'levels' => ['none', 'view', 'manage']],
        'parliament' => ['label' => 'Parliament Questions', 'group' => "President's Office", 'icon' => '🎙️', 'route' => 'parliament.index', 'levels' => ['none', 'view', 'manage']],
        'railway_eq' => ['label' => 'Railway EQ Requests', 'group' => "President's Office", 'icon' => '🚆', 'route' => 'railway-eq.index', 'levels' => ['none', 'view', 'manage']],
        'transfers' => ['label' => 'Transfer Requests', 'group' => "President's Office", 'icon' => '🔁', 'route' => 'transfers.index', 'levels' => ['none', 'view', 'manage']],
        'mplads' => ['label' => 'MPLADS Works', 'group' => "President's Office", 'icon' => '🏗️', 'route' => 'mplads.index', 'levels' => ['none', 'view', 'manage']],
        'biodata' => ['label' => 'Biodata Register', 'group' => "President's Office", 'icon' => '📄', 'route' => 'biodata.index', 'levels' => ['none', 'view', 'manage']],
        'directory' => ['label' => 'Photo Directory', 'group' => 'Organisation', 'icon' => '🪪', 'route' => 'directory', 'levels' => ['none', 'view']],
        'import' => ['label' => 'Import / Export', 'group' => 'Organisation', 'icon' => '📥', 'route' => 'import.form', 'levels' => ['none', 'manage']],
        'programs' => ['label' => 'Programmes & Reports', 'group' => 'Organisation', 'icon' => '📣', 'route' => 'programs.index', 'levels' => ['none', 'view', 'manage']],
        'circulars' => ['label' => 'Circulars', 'group' => 'Organisation', 'icon' => '📜', 'route' => 'circulars.index', 'levels' => ['none', 'view', 'manage']],
        'schedule' => ['label' => 'Schedule & Tours', 'group' => "President's Office", 'icon' => '📅', 'route' => 'schedule.index', 'levels' => ['none', 'view', 'manage']],
        'visitors' => ['label' => 'Visitors', 'group' => "President's Office", 'icon' => '🚪', 'route' => 'visitors.index', 'levels' => ['none', 'view', 'manage']],
        'petitions' => ['label' => 'Petitions', 'group' => "President's Office", 'icon' => '📨', 'route' => 'petitions.index', 'levels' => ['none', 'view', 'manage']],
        'tasks' => ['label' => 'Tasks', 'group' => "President's Office", 'icon' => '✅', 'route' => 'tasks.index', 'levels' => ['none', 'view', 'manage']],
        'contacts' => ['label' => 'VIP Contacts', 'group' => "President's Office", 'icon' => '📇', 'route' => 'contacts.index', 'levels' => ['none', 'view', 'manage']],
        'letters' => ['label' => 'Letters Register', 'group' => "President's Office", 'icon' => '✉️', 'route' => 'letters.index', 'levels' => ['none', 'view', 'manage']],
        'greetings' => ['label' => 'Greetings', 'group' => "President's Office", 'icon' => '🎉', 'route' => 'greetings', 'levels' => ['none', 'view']],
        'mobile_app' => ['label' => 'Mobile App', 'group' => 'Administration', 'icon' => '📱', 'route' => 'mobile-app.index', 'levels' => ['none', 'view', 'manage']],
        'users' => ['label' => 'Users', 'group' => 'Administration', 'icon' => '🔐', 'route' => 'users.index', 'levels' => ['none', 'manage']],
        'masters' => ['label' => 'States, Districts & Posts', 'group' => 'Administration', 'icon' => '🗺️', 'route' => 'masters.index', 'levels' => ['none', 'manage']],
        'settings' => ['label' => 'Settings', 'group' => 'Administration', 'icon' => '⚙️', 'route' => 'settings.index', 'levels' => ['none', 'manage']],
        'audit' => ['label' => 'Audit Log', 'group' => 'Administration', 'icon' => '🧾', 'route' => 'audit.index', 'levels' => ['none', 'view']],
    ],

    'defaults' => [
        // Branding
        'org_name' => env('OFFICE_ORG_NAME', 'OBC Morcha — National Office'),
        'org_short_name' => 'OBC Morcha',
        'president_name' => env('OFFICE_PRESIDENT_NAME', 'National President'),
        'logo_path' => null,
        'theme_color' => '#ea580c',
        'footer_text' => 'Confidential — for official party use only',

        // Leader profile shown on the login page (Settings → General → Leader profile)
        'leader_name' => 'श्री अमरपाल मौर्य',
        'leader_designation' => "सांसद (राज्यसभा)\nराष्ट्रीय अध्यक्ष, भारतीय जनता पार्टी ओबीसी मोर्चा",
        'leader_photo_path' => null,
        'leader_on_login' => true,
        'login_tagline' => '',
        'letterhead_address' => '',     // printed at the bottom of letters (office address)
        'letterhead_contact' => '',     // printed under the letterhead (phone / email)          // optional line under the designations, e.g. a slogan
        'login_bg_path' => null,        // optional background photo for the login page's left side

        // Messages ({name}, {designation}, {signature}, {org} are replaced)
        'greeting_signature' => 'National President, OBC Morcha',
        'birthday_template' => "Dear {name} ji,\nHeartiest wishes on your birthday! May you be blessed with good health and continue serving the people with the same dedication.\n\n— {signature}",
        'anniversary_template' => "Dear {name} ji,\nWarm wishes on your wedding anniversary!\n\n— {signature}",
        'greeting_days_ahead' => 7,

        // Petitions
        'petition_prefix' => 'PET',
        'petition_default_due_days' => 15,
        'petition_closed_status' => 'closed',

        // Members
        'member_required_fields' => ['name', 'mobile', 'level', 'designation_id'],
        'require_consent' => true,
        // When true, records added by state/district admins start as "proposed" until the national office approves.
        'state_entries_need_approval' => true,
        'photo_max_px' => 600,
        'duplicate_check_mobile' => true,

        // Mobile app distribution (Administration → Mobile App)
        'app_public' => true,        // public install page at /app
        'app_apk_path' => null,
        'app_version' => null,
        'app_notes' => '',
        'app_size' => null,
        'app_uploaded_at' => null,
        'app_downloads' => 0,

        // Railway emergency quota (EQ) letters
        'eq_prefix' => 'EQ',
        'railway_eq_template' => "महोदय,\n\nनिम्नलिखित यात्री(यों) की यात्रा अत्यंत आवश्यक है। कृपया आपातकालीन कोटा (EQ) के अंतर्गत नीचे दिए गए विवरण के अनुसार बर्थ/सीट की पुष्टि करने का कष्ट करें।\n\nयात्रा का कारण: {reason}",

        // Transfer requests
        'transfer_prefix' => 'TR',
        'transfer_reply_due_days' => 21,
        'transfer_letter_template' => "महोदय,\n\n{employee}, {post}, {department}, वर्तमान में {current} में कार्यरत हैं। उनके द्वारा {reason} के आधार पर {desired} स्थानांतरण हेतु अनुरोध किया गया है।\n\nअतः अनुरोध है कि उक्त प्रकरण पर नियमानुसार सहानुभूतिपूर्वक विचार कर आवश्यक कार्यवाही करने तथा कृत कार्यवाही से इस कार्यालय को अवगत कराने का कष्ट करें।\n\nसादर,",
        'transfer_reminder_template' => "महोदय,\n\nकृपया इस कार्यालय के पत्र संख्या {letter_no} दिनांक {letter_date} का संदर्भ ग्रहण करें, जिसके द्वारा {employee}, {post} के {desired} स्थानांतरण के संबंध में अनुरोध किया गया था।\n\nउक्त पत्र पर कृत कार्यवाही की सूचना अभी तक अप्राप्त है। कृपया शीघ्र अवगत कराने का कष्ट करें।\n\nसादर,",

        // Parliament questions
        'parliament_prefix' => 'PQ',
        'voice_language' => 'hi-IN',   // default language for voice input: hi-IN (Hindi) or en-IN (English)

        // MPLADS (works recommended under the MP Local Area Development Scheme)
        'mplads_prefix' => 'MPL',
        'mplads_annual_entitlement' => 50000000,   // ₹5 crore per financial year
        'mplads_reply_due_days' => 15,             // default reply deadline for outgoing letters
        'mplads_letter_template' => "महोदय,\n\nसांसद स्थानीय क्षेत्र विकास योजना (MPLADS) के अंतर्गत वित्तीय वर्ष {fy} हेतु निम्नलिखित कार्य की संस्तुति की जाती है:\n\nकार्य का नाम: {work}\nस्थान: {location}\nअनुमानित लागत: {amount}\n\nकृपया उक्त कार्य का प्राक्कलन तैयार कर तकनीकी एवं वित्तीय स्वीकृति की कार्यवाही शीघ्र करने तथा कृत कार्यवाही से इस कार्यालय को अवगत कराने का कष्ट करें।\n\nसादर,",
        'mplads_reminder_template' => "महोदय,\n\nकृपया इस कार्यालय के पत्र संख्या {letter_no} दिनांक {letter_date} का संदर्भ ग्रहण करें, जिसके द्वारा MPLADS के अंतर्गत \"{work}\" ({location}) की संस्तुति की गई थी।\n\nउक्त पत्र के संबंध में कृत कार्यवाही की सूचना अभी तक अप्राप्त है। कृपया कार्य की अद्यतन स्थिति से शीघ्र अवगत कराने का कष्ट करें।\n\nसादर,",

        // Biodata
        'biodata_prefix' => 'BIO',
        'biodata_required_fields' => ['received_from'],
        'biodata_max_file_mb' => 10,

        // Formats
        'date_format' => 'd M Y',
        'datetime_format' => 'd M Y, h:i A',
        'per_page' => 25,

        // Module on/off switches (off hides it for everyone, including admins)
        'modules_enabled' => array_fill_keys($allModules, true),

        // Role → module → none | view | manage. super_admin always has full access (cannot be locked out).
        'permissions' => [
            'national_staff' => $grant([
                'dashboard' => 'view', 'members' => 'manage', 'biodata' => 'manage',
                'directory' => 'view', 'import' => 'manage', 'programs' => 'manage', 'circulars' => 'manage', 'schedule' => 'manage', 'visitors' => 'manage',
                'petitions' => 'manage', 'tasks' => 'manage', 'contacts' => 'manage', 'letters' => 'manage',
                'greetings' => 'view', 'masters' => 'manage', 'mobile_app' => 'view', 'mplads' => 'manage', 'parliament' => 'manage', 'transfers' => 'manage', 'railway_eq' => 'manage',
            ]),
            'state_admin' => $grant([
                'dashboard' => 'view', 'members' => 'manage', 'directory' => 'view', 'import' => 'manage',
                'programs' => 'view', 'circulars' => 'view', 'tasks' => 'view', 'mobile_app' => 'view',
            ]),
            'district_admin' => $grant([
                'dashboard' => 'view', 'members' => 'manage', 'directory' => 'view',
                'programs' => 'view', 'circulars' => 'view', 'tasks' => 'view', 'mobile_app' => 'view',
            ]),
        ],
    ],
];
