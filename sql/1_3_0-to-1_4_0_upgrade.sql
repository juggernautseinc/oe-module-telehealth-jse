-- Seed telehealth calendar categories for existing installations.
-- Idempotent via #IfNotRow on pc_constant_id (unique).

#IfNotRow openemr_postcalendar_categories pc_constant_id telehealthnewpatient
INSERT INTO `openemr_postcalendar_categories` (
    `pc_constant_id`, `pc_catname`, `pc_catcolor`, `pc_catdesc`,
    `pc_recurrtype`, `pc_enddate`, `pc_recurrspec`, `pc_recurrfreq`, `pc_duration`,
    `pc_end_date_flag`, `pc_end_date_type`, `pc_end_date_freq`, `pc_end_all_day`,
    `pc_dailylimit`, `pc_cattype`, `pc_active`, `pc_seq`, `aco_spec`
) VALUES (
    'telehealthnewpatient',
    'Telehealth New Patient',
    '#ffcc66',
    'Telehealth new patient',
    0,
    NULL,
    'a:5:{s:17:"event_repeat_freq";s:1:"0";s:22:"event_repeat_freq_type";s:1:"0";s:19:"event_repeat_on_num";s:1:"1";s:19:"event_repeat_on_day";s:1:"0";s:20:"event_repeat_on_freq";s:1:"0";}',
    0,
    1800,
    0,
    0,
    0,
    0,
    0,
    0,
    1,
    25,
    'encounters|notes'
);
#EndIf

#IfNotRow openemr_postcalendar_categories pc_constant_id telehealthestablished
INSERT INTO `openemr_postcalendar_categories` (
    `pc_constant_id`, `pc_catname`, `pc_catcolor`, `pc_catdesc`,
    `pc_recurrtype`, `pc_enddate`, `pc_recurrspec`, `pc_recurrfreq`, `pc_duration`,
    `pc_end_date_flag`, `pc_end_date_type`, `pc_end_date_freq`, `pc_end_all_day`,
    `pc_dailylimit`, `pc_cattype`, `pc_active`, `pc_seq`, `aco_spec`
) VALUES (
    'telehealthestablished',
    'Telehealth Established',
    '#ffff00',
    'Telehealth Established',
    0,
    NULL,
    'a:5:{s:17:"event_repeat_freq";s:1:"0";s:22:"event_repeat_freq_type";s:1:"0";s:19:"event_repeat_on_num";s:1:"1";s:19:"event_repeat_on_day";s:1:"0";s:20:"event_repeat_on_freq";s:1:"0";}',
    0,
    1800,
    0,
    0,
    0,
    0,
    0,
    0,
    1,
    26,
    'encounters|notes'
);
#EndIf
