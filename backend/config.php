<?php
// config.php
// Lightweight configuration for forwarding form submissions to CRM.
// Recommended: set environment variables in Hostinger (CRM_BASE_URL, CRM_USER, CRM_PASS, ADMIN_EMAIL)

return [
    // CRM endpoint base
    // 'crm_base' => 'https://sudarshan.bizpluscrm.com/api/Leads/Website',
    // 'crm_user' => 'Website',
    // 'crm_pass' => 'WebsiteAPI',

    // Admin email (notifications)
    // 'admin_email' => 'info@sudarshanfurnishings.com',

    'admin_email' => 'rohtash@danfrost.in',

    // SMTP settings (Gmail configuration)
    'smtp_host' => 'smtp.gmail.com',
    'smtp_port' => 465,
    'smtp_user' => 'rohtash@danfrost.in',
    'smtp_pass' => 'etlw bepv hald xsiz',
    'smtp_secure' => 'ssl',

    // Enable server-side logging of submissions
    'enable_send_log' => true,
];

?>