<?php

return [
    'crm_base' => getenv('CRM_BASE_URL') ?: '',
    'crm_user' => getenv('CRM_USER') ?: '',
    'crm_pass' => getenv('CRM_PASS') ?: '',
    'admin_email' => getenv('ADMIN_EMAIL') ?: '',
    'enquiry_notification_email' => getenv('ENQUIRY_NOTIFICATION_EMAIL') ?: '',
    'smtp_host' => getenv('SMTP_HOST') ?: 'smtp.gmail.com',
    'smtp_port' => (int) (getenv('SMTP_PORT') ?: 465),
    'smtp_user' => getenv('SMTP_USER') ?: '',
    'smtp_pass' => getenv('SMTP_PASS') ?: '',
    'smtp_secure' => getenv('SMTP_SECURE') ?: 'ssl',
    'enable_send_log' => getenv('ENABLE_SEND_LOG') === '1',
];
