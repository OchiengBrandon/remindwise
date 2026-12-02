<?php

declare(strict_types=1);

/*
| Core setting definitions (spec 02 §6). Each row: key => [type, default, scopes, label en, label sw, extras].
| Scopes: P platform, T tenant, B branch, U user. Extras may hold options, section, is_public,
| is_secret, ui_hint, requires_feature, description. Modules add their own definitions in their seeders.
*/

$langs = ['choices' => [['value' => 'en', 'label' => 'English'], ['value' => 'sw', 'label' => 'Kiswahili']]];
$density = ['choices' => [['value' => 'comfortable', 'label' => 'Comfortable'], ['value' => 'compact', 'label' => 'Compact']]];
$appearance = ['choices' => [['value' => 'system', 'label' => 'System'], ['value' => 'light', 'label' => 'Light'], ['value' => 'dark', 'label' => 'Dark']]];
$fonts = ['choices' => [['value' => 'Inter', 'label' => 'Inter'], ['value' => 'Geist', 'label' => 'Geist']]];
$quietBehaviour = ['choices' => [['value' => 'defer', 'label' => 'Defer to the end of quiet hours'], ['value' => 'skip', 'label' => 'Skip the message']]];
$reentry = ['choices' => [['value' => 'once_per_context', 'label' => 'Once per record'], ['value' => 'always', 'label' => 'Every time'], ['value' => 'never_while_active', 'label' => 'Not while a run is active']]];
$channels = ['choices' => [['value' => 'in_app', 'label' => 'In-app'], ['value' => 'email', 'label' => 'Email'], ['value' => 'sms', 'label' => 'SMS']]];
$resolution = ['choices' => [['value' => 'path', 'label' => 'Path (/t/slug)'], ['value' => 'subdomain', 'label' => 'Subdomain (slug.domain)']]];
$public = ['is_public' => true];

return [
    'platform' => [
        'platform.product_name' => ['string', 'Remindwise', 'P', 'Product name', 'Jina la bidhaa', $public],
        'platform.product_logo' => ['image', null, 'P', 'Product logo', 'Nembo ya bidhaa', ['options' => ['nullable' => true], ...$public]],
        'platform.product_favicon' => ['image', null, 'P', 'Product favicon', 'Favicon ya bidhaa', ['options' => ['nullable' => true], ...$public]],
        'platform.support_email' => ['email', null, 'P', 'Support email', 'Barua pepe ya msaada', ['options' => ['nullable' => true], ...$public]],
        'platform.support_phone' => ['phone', null, 'P', 'Support phone', 'Simu ya msaada', ['options' => ['nullable' => true], ...$public]],
        'platform.root_domain' => ['string', null, 'P', 'Root domain', 'Kikoa kikuu', ['options' => ['nullable' => true, 'regex' => '/^([a-z0-9-]+\.)+[a-z]{2,}$/']]],
        'platform.legal_footer' => ['text', null, 'P', 'Legal footer', 'Kijachini cha kisheria', ['options' => ['nullable' => true], ...$public]],
        'platform.default_business_type' => ['string', 'generic', 'P', 'Default business type', 'Aina ya biashara chaguo-msingi', []],
        'tenancy.resolution_mode' => ['enum', 'path', 'P', 'Workspace addresses', 'Anwani za maeneo ya kazi', ['options' => $resolution]],
    ],
    'general' => [
        'general.business_name' => ['string', null, 'T', 'Business name', 'Jina la biashara', ['options' => ['nullable' => true], ...$public]],
        'general.legal_name' => ['string', null, 'T', 'Legal name', 'Jina rasmi', ['options' => ['nullable' => true]]],
        'general.logo' => ['image', null, 'TB', 'Logo', 'Nembo', ['options' => ['nullable' => true], ...$public]],
        'general.favicon' => ['image', null, 'T', 'Favicon', 'Favicon', ['options' => ['nullable' => true], ...$public]],
        'general.support_phone' => ['phone', null, 'TB', 'Support phone', 'Simu ya msaada', ['options' => ['nullable' => true]]],
        'general.support_email' => ['email', null, 'TB', 'Support email', 'Barua pepe ya msaada', ['options' => ['nullable' => true]]],
        'general.website' => ['url', null, 'T', 'Website', 'Tovuti', ['options' => ['nullable' => true]]],
        'general.address' => ['text', null, 'TB', 'Address', 'Anwani', ['options' => ['nullable' => true]]],
        'general.kra_pin' => ['string', null, 'T', 'KRA PIN', 'PIN ya KRA', ['options' => ['nullable' => true, 'regex' => '/^[A-Z]\d{9}[A-Z]$/']]],
    ],
    'localisation' => [
        'localisation.timezone' => ['timezone', 'Africa/Nairobi', 'PTBU', 'Timezone', 'Saa za eneo', $public],
        'localisation.locale' => ['enum', 'en', 'PTU', 'Language', 'Lugha', ['options' => $langs, ...$public]],
        'localisation.secondary_locale' => ['enum', 'sw', 'PT', 'Second language', 'Lugha ya pili', ['options' => $langs + ['nullable' => true]]],
        'localisation.country' => ['string', 'KE', 'PT', 'Country', 'Nchi', ['options' => ['regex' => '/^[A-Z]{2}$/'], ...$public]],
        'localisation.currency' => ['currency', 'KES', 'PT', 'Currency', 'Sarafu', $public],
        'localisation.date_format' => ['string', 'd M Y', 'PTU', 'Date format', 'Muundo wa tarehe', ['options' => ['max_length' => 20], ...$public]],
        'localisation.time_format' => ['string', 'H:i', 'PTU', 'Time format', 'Muundo wa saa', ['options' => ['max_length' => 20], ...$public]],
        'localisation.first_day_of_week' => ['int', 1, 'PTU', 'First day of the week', 'Siku ya kwanza ya wiki', ['options' => ['min' => 1, 'max' => 7], ...$public]],
        'localisation.number_format' => ['enum', 'en-KE', 'PTU', 'Number format', 'Muundo wa namba', ['options' => ['choices' => ['en-KE', 'en-US', 'en-GB', 'fr-FR', 'de-DE']], ...$public]],
    ],
    'branding' => [
        'branding.primary_color' => ['color', '#0EA5E9', 'PT', 'Primary colour', 'Rangi kuu', $public],
        'branding.accent_color' => ['color', '#8B5CF6', 'PT', 'Accent colour', 'Rangi ya pili', $public],
        'branding.radius' => ['int', 12, 'PT', 'Corner radius', 'Mviringo wa pembe', ['options' => ['min' => 0, 'max' => 24], 'ui_hint' => ['unit' => 'px'], ...$public]],
        'branding.font_family' => ['enum', 'Inter', 'PT', 'Font', 'Fonti', ['options' => $fonts, ...$public]],
        'branding.density' => ['enum', 'comfortable', 'PTU', 'Density', 'Msongamano', ['options' => $density, ...$public]],
        'branding.dark_mode_default' => ['enum', 'system', 'PTU', 'Default appearance', 'Mwonekano chaguo-msingi', ['options' => $appearance, ...$public]],
        'branding.login_background' => ['image', null, 'PT', 'Sign-in background', 'Mandhari ya kuingia', ['options' => ['nullable' => true], ...$public]],
    ],
    'records' => [
        'records.patient_number_format' => ['string', '{PREFIX}-{YYYY}-{SEQ:5}', 'T', 'Record number format', 'Muundo wa namba ya rekodi', []],
        'records.patient_number_prefix' => ['string', 'P', 'TB', 'Record number prefix', 'Kiambishi cha namba', ['options' => ['max_length' => 10]]],
        'records.duplicate_check_fields' => ['multi_enum', ['phone', 'name'], 'T', 'Duplicate check fields', 'Sehemu za kukagua nakala', ['options' => ['choices' => ['phone', 'email', 'name', 'date_of_birth', 'national_id']]]],
        'records.merge_requires_permission' => ['bool', true, 'T', 'Merging needs permission', 'Kuunganisha kunahitaji ruhusa', []],
    ],
    'terminology' => [
        'terminology.person.one' => ['string', 'Customer', 'PT', 'Person (singular)', 'Mtu (umoja)', $public],
        'terminology.person.other' => ['string', 'Customers', 'PT', 'People (plural)', 'Watu (wingi)', $public],
        'terminology.appointment.one' => ['string', 'Booking', 'PT', 'Appointment (singular)', 'Miadi (umoja)', $public],
        'terminology.appointment.other' => ['string', 'Bookings', 'PT', 'Appointments (plural)', 'Miadi (wingi)', $public],
        'terminology.order.one' => ['string', 'Order', 'PT', 'Order (singular)', 'Oda (umoja)', $public],
        'terminology.order.other' => ['string', 'Orders', 'PT', 'Orders (plural)', 'Oda (wingi)', $public],
        'terminology.practitioner.one' => ['string', 'Staff', 'PT', 'Practitioner', 'Mhudumu', $public],
    ],
    'lists' => [
        'records.genders' => ['json', [['value' => 'female', 'label' => 'Female'], ['value' => 'male', 'label' => 'Male'], ['value' => 'other', 'label' => 'Other']], 'PT', 'Gender options', 'Chaguo za jinsia', $public],
        'records.insurance_schemes' => ['json', [], 'PT', 'Insurance schemes', 'Mipango ya bima', $public],
        'records.sources' => ['json', [['value' => 'walk_in', 'label' => 'Walk-in'], ['value' => 'referral', 'label' => 'Referral'], ['value' => 'import', 'label' => 'Import'], ['value' => 'phone', 'label' => 'Phone call']], 'PT', 'How people found us', 'Walivyotupata', $public],
        'scheduling.statuses' => ['json', [
            ['key' => 'booked', 'label' => 'Booked', 'color' => '#64748B', 'stage' => 'open'],
            ['key' => 'confirmed', 'label' => 'Confirmed', 'color' => '#0EA5E9', 'stage' => 'open', 'confirms' => true],
            ['key' => 'arrived', 'label' => 'Arrived', 'color' => '#8B5CF6', 'stage' => 'open', 'checks_in' => true],
            ['key' => 'in_progress', 'label' => 'With practitioner', 'color' => '#F59E0B', 'stage' => 'open'],
            ['key' => 'completed', 'label' => 'Completed', 'color' => '#10B981', 'stage' => 'completed'],
            ['key' => 'no_show', 'label' => 'No-show', 'color' => '#EF4444', 'stage' => 'no_show'],
            ['key' => 'cancelled', 'label' => 'Cancelled', 'color' => '#94A3B8', 'stage' => 'cancelled'],
        ], 'PT', 'Appointment statuses', 'Hali za miadi', $public],
        'scheduling.cancellation_reasons' => ['json', [['value' => 'patient_request', 'label' => 'Requested by client'], ['value' => 'clinic', 'label' => 'Cancelled by us'], ['value' => 'rescheduled', 'label' => 'Rescheduled'], ['value' => 'other', 'label' => 'Other']], 'PT', 'Cancellation reasons', 'Sababu za kughairi', $public],
        'scheduling.recall_intervals' => ['json', [['value' => 'P3M', 'label' => '3 months'], ['value' => 'P6M', 'label' => '6 months'], ['value' => 'P1Y', 'label' => '1 year'], ['value' => 'P2Y', 'label' => '2 years']], 'PT', 'Recall intervals', 'Vipindi vya kurudi', $public],
        'orders.stages' => ['json', [
            ['key' => 'new', 'label' => 'New', 'color' => '#64748B', 'stage' => 'open'],
            ['key' => 'in_progress', 'label' => 'In progress', 'color' => '#F59E0B', 'stage' => 'open'],
            ['key' => 'ready', 'label' => 'Ready', 'color' => '#10B981', 'stage' => 'ready'],
            ['key' => 'completed', 'label' => 'Completed', 'color' => '#0EA5E9', 'stage' => 'collected'],
            ['key' => 'cancelled', 'label' => 'Cancelled', 'color' => '#94A3B8', 'stage' => 'cancelled'],
        ], 'PT', 'Order stages', 'Hatua za oda', $public],
        'orders.fields' => ['json', [['key' => 'description', 'label' => 'Description', 'type' => 'text']], 'PT', 'Order fields', 'Sehemu za oda', $public],
        'orders.number_format' => ['string', '{PREFIX}-{YYYY}-{SEQ:5}', 'PT', 'Order number format', 'Muundo wa namba ya oda', []],
        'orders.number_prefix' => ['string', 'ORD', 'PT', 'Order number prefix', 'Kiambishi cha namba ya oda', ['options' => ['max_length' => 10]]],
    ],
    'messaging' => [
        'messaging.quiet_hours.enabled' => ['bool', true, 'PTB', 'Quiet hours', 'Saa za utulivu', ['section' => 'quiet_hours']],
        'messaging.quiet_hours.window' => ['time_range', ['start' => '20:00', 'end' => '07:00'], 'PTB', 'Quiet hours window', 'Muda wa utulivu', ['section' => 'quiet_hours']],
        'messaging.quiet_hours.days' => ['weekdays', [1, 2, 3, 4, 5, 6, 7], 'PTB', 'Quiet hours apply on', 'Siku za utulivu', ['section' => 'quiet_hours']],
        'messaging.quiet_hours.categories' => ['multi_enum', ['reminder', 'marketing', 'survey'], 'PTB', 'Message types held during quiet hours', 'Aina za ujumbe zinazosubiri', ['section' => 'quiet_hours', 'options' => ['choices' => ['transactional', 'reminder', 'marketing', 'survey']]]],
        'messaging.quiet_hours.behaviour' => ['enum', 'defer', 'PTB', 'During quiet hours', 'Wakati wa utulivu', ['section' => 'quiet_hours', 'options' => $quietBehaviour]],
        'messaging.frequency_cap.daily' => ['int', 3, 'PT', 'Messages per person per day', 'Ujumbe kwa mtu kwa siku', ['section' => 'frequency_cap', 'options' => ['min' => 0, 'max' => 50]]],
        'messaging.frequency_cap.weekly_marketing' => ['int', 2, 'PT', 'Marketing messages per week', 'Ujumbe wa matangazo kwa wiki', ['section' => 'frequency_cap', 'options' => ['min' => 0, 'max' => 50]]],
        'messaging.opt_out.keywords' => ['keyword_list', ['STOP', 'UNSUBSCRIBE', 'ACHA'], 'PT', 'Opt-out keywords', 'Maneno ya kujiondoa', ['section' => 'keywords']],
        'messaging.opt_out.categories' => ['multi_enum', ['marketing', 'survey', 'reminder'], 'PT', 'What an opt-out keyword stops', 'Kinachozuiwa na neno la kujiondoa', ['section' => 'keywords', 'options' => ['choices' => ['transactional', 'reminder', 'marketing', 'survey']]]],
        'messaging.opt_in.keywords' => ['keyword_list', ['START', 'SUBSCRIBE', 'ANZA'], 'PT', 'Opt-in keywords', 'Maneno ya kujiunga', ['section' => 'keywords']],
        'messaging.confirm.keywords' => ['keyword_list', ['YES', 'Y', 'NDIO', 'CONFIRM'], 'PT', 'Confirm keywords', 'Maneno ya kuthibitisha', ['section' => 'keywords']],
        'messaging.decline.keywords' => ['keyword_list', ['NO', 'N', 'HAPANA'], 'PT', 'Decline keywords', 'Maneno ya kukataa', ['section' => 'keywords']],
        'messaging.reschedule.keywords' => ['keyword_list', ['R', 'RESCHEDULE', 'BADILISHA'], 'PT', 'Reschedule keywords', 'Maneno ya kubadilisha', ['section' => 'keywords']],
        'messaging.retry.max_attempts' => ['int', 3, 'P', 'Delivery attempts', 'Majaribio ya kutuma', ['section' => 'retry', 'options' => ['min' => 1, 'max' => 10]]],
        'messaging.retry.backoff' => ['json', [60, 300, 1800], 'P', 'Retry delays (seconds)', 'Muda wa kusubiri (sekunde)', ['section' => 'retry']],
        'messaging.paused' => ['bool', false, 'PT', 'Pause all messaging', 'Simamisha ujumbe wote', []],
    ],
    'sms' => [
        'sms.default_sender_id' => ['string', null, 'TB', 'Default sender ID', 'Kitambulisho cha mtumaji', ['options' => ['nullable' => true, 'max_length' => 11]]],
        'sms.max_segments' => ['int', 3, 'PT', 'Maximum SMS parts', 'Sehemu za SMS za juu', ['options' => ['min' => 1, 'max' => 10]]],
        'sms.allow_unicode' => ['bool', true, 'PT', 'Allow Unicode SMS', 'Ruhusu SMS za Unicode', []],
        'sms.gsm_fix_on_save' => ['bool', true, 'PT', 'Replace non-GSM characters when saving', 'Badilisha herufi zisizo za GSM', []],
        'sms.flash_allowed' => ['bool', false, 'PT', 'Allow flash SMS', 'Ruhusu SMS za ghafla', []],
        'sms.dlr_unknown_after' => ['duration', 'PT72H', 'P', 'Mark delivery unknown after', 'Weka hali isiyojulikana baada ya', []],
        'sms.link_shortener.enabled' => ['bool', true, 'PT', 'Shorten links', 'Fupisha viungo', ['section' => 'links']],
        'sms.link_shortener.domain' => ['string', null, 'PT', 'Short link domain', 'Kikoa cha viungo vifupi', ['section' => 'links', 'options' => ['nullable' => true]]],
        'sms.marketing_footer' => ['string', 'STOP to opt out', 'PT', 'Marketing footer', 'Kijachini cha matangazo', ['options' => ['max_length' => 40]]],
    ],
    'workflows' => [
        'workflows.max_steps_per_run' => ['int', 200, 'PT', 'Maximum steps per run', 'Hatua za juu kwa kila mzunguko', ['options' => ['min' => 10, 'max' => 2000], 'requires_feature' => 'workflows']],
        'workflows.date_scan_interval' => ['int', 5, 'P', 'Date trigger scan interval (minutes)', 'Muda wa kukagua tarehe (dakika)', ['options' => ['min' => 1, 'max' => 60]]],
        'workflows.date_scan_lookback' => ['duration', 'PT6H', 'P', 'Date trigger look-back', 'Kuangalia nyuma kwa tarehe', []],
        'workflows.default_reentry' => ['enum', 'once_per_context', 'PT', 'Default re-entry', 'Kuingia tena chaguo-msingi', ['options' => $reentry, 'requires_feature' => 'workflows']],
        'workflows.simulator_real_send_allowed_roles' => ['json', [], 'T', 'Roles allowed to send real messages from the simulator', 'Majukumu yanayoruhusiwa kutuma kutoka kwa kiigaji', ['requires_feature' => 'workflows']],
    ],
    'recurring' => [
        'recurring.skip_public_holidays' => ['bool', true, 'PTB', 'Skip public holidays', 'Ruka sikukuu', ['requires_feature' => 'recurring']],
        'recurring.holiday_calendar' => ['string', 'KE', 'PT', 'Holiday calendar', 'Kalenda ya sikukuu', ['requires_feature' => 'recurring']],
        'recurring.max_occurrences_preview' => ['int', 20, 'P', 'Occurrences shown in previews', 'Matukio katika hakikisho', ['options' => ['min' => 5, 'max' => 100]]],
    ],
    'scheduling' => [
        'scheduling.slot_minutes' => ['int', 15, 'PTB', 'Slot length (minutes)', 'Urefu wa nafasi (dakika)', ['options' => ['min' => 5, 'max' => 240, 'step' => 5]]],
        'scheduling.working_hours' => ['json', ['1' => ['08:00', '17:00'], '2' => ['08:00', '17:00'], '3' => ['08:00', '17:00'], '4' => ['08:00', '17:00'], '5' => ['08:00', '17:00'], '6' => ['09:00', '13:00']], 'TB', 'Working hours', 'Saa za kazi', ['ui_hint' => ['component' => 'working_hours']]],
        'scheduling.no_show_grace' => ['duration', 'PT30M', 'TB', 'No-show grace period', 'Muda wa kusubiri asiyefika', []],
        'scheduling.allow_overbooking' => ['bool', false, 'TB', 'Allow overbooking', 'Ruhusu kujaza kupita kiasi', []],
    ],
    'privacy' => [
        'privacy.clinical_fields_in_messages' => ['bool', false, 'PT', 'Allow clinical fields in messages', 'Ruhusu taarifa za kitabibu kwenye ujumbe', []],
        'privacy.retention.messages_days' => ['int', 730, 'PT', 'Keep messages (days)', 'Hifadhi ujumbe (siku)', ['section' => 'retention', 'options' => ['min' => 30]]],
        'privacy.retention.webhook_logs_days' => ['int', 30, 'P', 'Keep webhook logs (days)', 'Hifadhi kumbukumbu za webhook (siku)', ['section' => 'retention', 'options' => ['min' => 1]]],
        'privacy.retention.audit_days' => ['int', 2555, 'PT', 'Keep audit log (days)', 'Hifadhi kumbukumbu za ukaguzi (siku)', ['section' => 'retention', 'options' => ['min' => 365]]],
        'privacy.consent.defaults' => ['json', ['transactional' => true, 'reminder' => true, 'marketing' => false, 'survey' => true], 'PT', 'Consent assumed when none is recorded', 'Idhini inayodhaniwa', []],
        'privacy.consent.marketing_required' => ['bool', true, 'PT', 'Marketing needs consent', 'Matangazo yanahitaji idhini', []],
        'privacy.dpa_notice_text' => ['text', null, 'PT', 'Data protection notice', 'Taarifa ya ulinzi wa data', ['options' => ['nullable' => true]]],
    ],
    'security' => [
        'security.login_max_attempts' => ['int', 5, 'P', 'Sign-in attempts before lockout', 'Majaribio ya kuingia', ['options' => ['min' => 3, 'max' => 20]]],
        'security.login_decay_seconds' => ['int', 60, 'P', 'Lockout length (seconds)', 'Muda wa kufungiwa (sekunde)', ['options' => ['min' => 30, 'max' => 3600]]],
        'security.password.min_length' => ['int', 10, 'PT', 'Minimum password length', 'Urefu wa chini wa nenosiri', ['section' => 'password', 'options' => ['min' => 8, 'max' => 64]]],
        'security.password.require_mixed' => ['bool', true, 'PT', 'Require upper and lower case', 'Hitaji herufi kubwa na ndogo', ['section' => 'password']],
        'security.password.require_numbers' => ['bool', true, 'PT', 'Require numbers', 'Hitaji namba', ['section' => 'password']],
        'security.password.require_symbols' => ['bool', false, 'PT', 'Require symbols', 'Hitaji alama', ['section' => 'password']],
        'security.password.uncompromised' => ['bool', false, 'PT', 'Reject leaked passwords', 'Kataa nenosiri lililovuja', ['section' => 'password']],
        'security.require_2fa_roles' => ['json', [], 'T', 'Roles that must use two-factor', 'Majukumu yanayohitaji hatua mbili', ['ui_hint' => ['component' => 'role_multi']]],
        'security.session_lifetime' => ['int', 120, 'PT', 'Sign out after inactivity (minutes)', 'Toka baada ya kutotumika (dakika)', ['options' => ['min' => 5, 'max' => 1440]]],
        'security.invitation_ttl_hours' => ['int', 168, 'PT', 'Invitations expire after (hours)', 'Mialiko huisha baada ya (saa)', ['options' => ['min' => 1, 'max' => 720]]],
        'security.impersonation_max_minutes' => ['int', 60, 'P', 'Longest impersonation (minutes)', 'Muda mrefu wa kuigiza (dakika)', ['options' => ['min' => 5, 'max' => 480]]],
        'security.ip_allowlist' => ['json', [], 'PT', 'Allowed IP ranges (empty = any)', 'Anwani za IP zinazoruhusiwa', []],
    ],
    'billing' => [
        'billing.low_balance_threshold' => ['int', 50000, 'PT', 'Low balance alert (minor units)', 'Tahadhari ya salio la chini', []],
        'billing.block_when_insufficient' => ['bool', true, 'PT', 'Stop sending when credit runs out', 'Acha kutuma salio likiisha', []],
        'billing.refund_on_reject' => ['bool', true, 'P', 'Refund rejected messages', 'Rudisha gharama za ujumbe uliokataliwa', []],
    ],
    'notifications' => [
        'notifications.staff_channels' => ['multi_enum', ['in_app', 'email'], 'PTU', 'Staff notification channels', 'Njia za arifa kwa wafanyakazi', ['options' => $channels]],
        'notifications.digest_time' => ['time', '07:30', 'PTU', 'Daily digest time', 'Saa ya muhtasari wa kila siku', []],
        'notifications.live_poll_seconds' => ['int', 15, 'P', 'Live update interval on shared hosting (seconds)', 'Muda wa kusasisha (sekunde)', ['options' => ['min' => 5, 'max' => 120]]],
    ],
    'api' => [
        'api.rate_limit_per_minute' => ['int', 120, 'PT', 'API requests per minute', 'Maombi ya API kwa dakika', ['options' => ['min' => 10, 'max' => 10000], 'requires_feature' => 'api']],
        'api.token_default_ttl_days' => ['int', 365, 'PT', 'API token lifetime (days)', 'Muda wa tokeni ya API (siku)', ['options' => ['min' => 1, 'max' => 3650], 'requires_feature' => 'api']],
    ],
    'ops' => [
        'ops.heartbeat_stale_minutes' => ['int', 3, 'P', 'Scheduler heartbeat considered stale after (minutes)', 'Mapigo ya kipanga ratiba yamechelewa baada ya (dakika)', ['options' => ['min' => 1, 'max' => 60]]],
        'ops.queue_lag_warning_seconds' => ['int', 120, 'P', 'Queue wait warning (seconds)', 'Onyo la kusubiri foleni (sekunde)', ['options' => ['min' => 10]]],
        'ops.queue_lag_failing_seconds' => ['int', 600, 'P', 'Queue wait failure (seconds)', 'Kushindwa kwa kusubiri foleni (sekunde)', ['options' => ['min' => 30]]],
        'ops.failed_jobs_window_hours' => ['int', 24, 'P', 'Failed jobs window (hours)', 'Kipindi cha kazi zilizoshindwa (saa)', ['options' => ['min' => 1]]],
        'ops.failed_jobs_warning' => ['int', 1, 'P', 'Failed jobs warning count', 'Idadi ya onyo ya kazi zilizoshindwa', ['options' => ['min' => 1]]],
        'ops.failed_jobs_failing' => ['int', 50, 'P', 'Failed jobs failure count', 'Idadi ya kushindwa ya kazi', ['options' => ['min' => 1]]],
        'ops.failed_jobs_retention_hours' => ['int', 720, 'P', 'Keep failed jobs (hours)', 'Hifadhi kazi zilizoshindwa (saa)', ['options' => ['min' => 24]]],
        'ops.disk_free_warning_percent' => ['int', 10, 'P', 'Free disk warning (%)', 'Onyo la nafasi ya diski (%)', ['options' => ['min' => 1, 'max' => 50]]],
        'ops.health_token' => ['secret', null, 'P', 'Health check token', 'Tokeni ya ukaguzi wa afya', ['options' => ['nullable' => true]]],
        'ops.deploy_hook_ips' => ['json', [], 'P', 'Deploy hook allowed IPs', 'IP zinazoruhusiwa kwa deploy', []],
    ],
    'features' => array_map(
        static fn (array $f): array => ['bool', $f[0], 'PT', $f[1], $f[2], []],
        [
            'features.workflows' => [true, 'Workflows', 'Mitiririko ya kazi'],
            'features.recurring' => [true, 'Recurring messages', 'Ujumbe unaojirudia'],
            'features.campaigns' => [true, 'Campaigns', 'Kampeni'],
            'features.inbox' => [true, 'Inbox', 'Kikasha'],
            'features.email' => [true, 'Email', 'Barua pepe'],
            'features.link_tracking' => [true, 'Link tracking', 'Ufuatiliaji wa viungo'],
            'features.surveys' => [true, 'Surveys', 'Tafiti'],
            'features.integrations' => [true, 'Integrations', 'Miunganisho'],
            'features.api' => [true, 'API access', 'Ufikiaji wa API'],
            'features.mpesa_topup' => [true, 'M-Pesa top-up', 'Kuongeza salio kwa M-Pesa'],
            'features.custom_entities' => [false, 'Custom entities', 'Vitu maalum'],
            'features.google_calendar' => [false, 'Google Calendar', 'Kalenda ya Google'],
        ],
    ),
];
