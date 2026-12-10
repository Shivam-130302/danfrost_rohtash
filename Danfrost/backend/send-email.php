<?php
/**
 * Danfrost Contact Form Handler
 * Sends emails via SMTP and logs to terminal/file
 */

// Start output buffering to prevent any output before JSON
ob_start();

// Enable error logging but disable display
error_reporting(0); // Suppress all errors from output
ini_set('display_errors', 0);
ini_set('log_errors', 1);
ini_set('error_log', getenv('VERCEL') === '1' ? 'php://stderr' : __DIR__ . '/email-error.log');

header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Headers: Content-Type');
header('Access-Control-Allow-Methods: POST, OPTIONS');
header('Content-Type: application/json');

// Log function - write to file only, don't echo
function logToTerminal($message) {
    $timestamp = date('Y-m-d H:i:s');
    $logMessage = "[$timestamp] $message\n";
    
    // Write to file
    if (getenv('VERCEL') !== '1') {
        file_put_contents(__DIR__ . '/form-submissions.log', $logMessage, FILE_APPEND);
    }
    
    // Also write to error log for terminal visibility
    error_log($logMessage);
    
    // DO NOT ECHO - corrupts JSON response
}

// Handle CORS preflight
if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    echo json_encode(['success' => true]);
    exit;
}

// Email configuration
$SMTP_HOST = getenv('SMTP_HOST') ?: 'smtp.gmail.com';
$SMTP_PORT = (int) (getenv('SMTP_PORT') ?: 465);
$SMTP_USER = getenv('SMTP_USER') ?: '';
$SMTP_PASS = getenv('SMTP_PASS') ?: '';
$SMTP_SECURE = getenv('SMTP_SECURE') ?: 'ssl';
$ADMIN_EMAIL = getenv('ADMIN_EMAIL') ?: '';
$notificationSetting = getenv('ENQUIRY_NOTIFICATION_EMAIL');
$notificationRecipients = preg_split('/[,;]+/', $notificationSetting !== false && trim($notificationSetting) !== ''
    ? $notificationSetting
    : $ADMIN_EMAIL);
$notificationRecipients = array_values(array_unique(array_filter(array_map('trim', $notificationRecipients), function ($recipient) {
    return filter_var($recipient, FILTER_VALIDATE_EMAIL) !== false;
})));
$FROM_NAME = 'Danfrost';

// Get form data
$raw = file_get_contents('php://input');

$data = json_decode($raw, true);
if (!$data || empty($data)) {
    $data = $_POST;
    if (empty($data)) {
        $data = $_GET;
    }
}

// Extract data with fallbacks
$name = isset($data['name']) ? trim($data['name']) : '';
$company = isset($data['company']) ? trim($data['company']) : '';
$email = isset($data['email']) ? trim($data['email']) : '';
$phone = isset($data['phone']) ? trim($data['phone']) : '';
$message = isset($data['message']) ? trim($data['message']) : '';
$product = isset($data['product']) ? trim($data['product']) : '';
$productId = isset($data['productId']) ? trim((string) $data['productId']) : '';
$subject = isset($data['subject']) ? trim($data['subject']) : ($product !== '' ? $product : 'Contact Form Submission');
$source = isset($data['source']) ? trim($data['source']) : 'Website form';
$pageUrl = isset($data['pageUrl']) ? trim($data['pageUrl']) : '';
$page = isset($data['page']) ? trim($data['page']) : '';
$referrer = isset($_SERVER['HTTP_REFERER']) ? (string) $_SERVER['HTTP_REFERER'] : '';
if ($pageUrl === '' && filter_var($referrer, FILTER_VALIDATE_URL)) {
    $pageUrl = $referrer;
}
if ($page === '') {
    $page = $pageUrl !== '' ? (parse_url($pageUrl, PHP_URL_PATH) ?: '') : '';
}

foreach ([
    'name' => $name, 'company' => $company, 'subject' => $subject, 'product' => $product,
    'productId' => $productId, 'source' => $source, 'page' => $page, 'pageUrl' => $pageUrl,
    'message' => $message,
] as $field => $value) {
    $limit = $field === 'message' ? 10000 : ($field === 'pageUrl' ? 2048 : 500);
    if (strlen($value) > $limit) {
        http_response_code(422);
        echo json_encode(['success' => false, 'errors' => [ucfirst($field) . ' is too long.']]);
        exit;
    }
}

// Server-side validation and normalization
function normalize_phone_digits($phone) {
    return preg_replace('/\D+/', '', $phone);
}

$normalized_phone = normalize_phone_digits($phone);
$errors = [];

if (empty($name) || strlen($name) < 2) {
    $errors[] = 'Please enter a valid name';
}

if (empty($email) || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
    $errors[] = 'Please enter a valid email address';
}

if (empty($normalized_phone) || strlen($normalized_phone) < 10) {
    $errors[] = 'Please enter a valid mobile number (at least 10 digits)';
} else {
    $last10 = substr($normalized_phone, -10);
    if (!preg_match('/^[0-9]{10}$/', $last10)) {
        $errors[] = 'Please enter a valid 10 digit mobile number';
    }
}

// No message length validation required by request — accept any message

if (!empty($errors)) {
    ob_end_clean();
    http_response_code(400);
    echo json_encode([ 'success' => false, 'errors' => $errors ]);
    exit;
}

// Normalize phone to last 10 digits for storage/sending
$phone = substr($normalized_phone, -10);

require_once __DIR__ . '/cms-storage.php';
try {
    cms_record_enquiry([
        'name' => $name,
        'company' => $company,
        'email' => $email,
        'phone' => $phone,
        'subject' => $subject,
        'product' => $product,
        'productId' => $productId,
        'message' => $message,
        'source' => $source,
        'page' => $page,
        'pageUrl' => $pageUrl,
    ]);
} catch (Throwable $error) {
    error_log('[Danfrost CMS] Enquiry could not be stored: ' . $error->getMessage());
    ob_end_clean();
    http_response_code(500);
    echo json_encode([
        'success' => false,
        'message' => 'Your enquiry could not be saved. Please try again later.',
    ]);
    exit;
}

// Generate email HTML
function generateAdminEmail($name, $email, $phone, $message, $subject, $company = '', $product = '', $productId = '', $source = '', $pageUrl = '') {
    $time = date('d M Y, h:i A');
    $ip = $_SERVER['REMOTE_ADDR'] ?? 'Unknown';
    $userAgent = $_SERVER['HTTP_USER_AGENT'] ?? 'Unknown';
    
    return '
<!DOCTYPE html>
<html>
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <style>
        * { margin: 0; padding: 0; box-sizing: border-box; }
        body { 
            font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, Helvetica, Arial, sans-serif;
            line-height: 1.6;
            color: #333;
            background: #f5f7fa;
            padding: 20px;
        }
        .email-container { 
            max-width: 650px;
            margin: 0 auto;
            background: white;
            border-radius: 16px;
            overflow: hidden;
            box-shadow: 0 8px 30px rgba(0,0,0,0.08);
        }
        .header {
            background: linear-gradient(135deg, #0078B8 0%, #004d7a 100%);
            color: white;
            padding: 40px 35px;
            text-align: center;
            position: relative;
            overflow: hidden;
        }
        .header::before {
            content: "";
            position: absolute;
            top: -50%;
            right: -20%;
            width: 200px;
            height: 200px;
            background: rgba(255,255,255,0.1);
            border-radius: 50%;
        }
        .header-icon {
            width: 70px;
            height: 70px;
            background: rgba(255,255,255,0.2);
            border-radius: 50%;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            margin-bottom: 15px;
            font-size: 32px;
        }
        .header h1 {
            margin: 0;
            font-size: 26px;
            font-weight: 700;
            letter-spacing: -0.5px;
        }
        .header p {
            margin: 8px 0 0 0;
            opacity: 0.95;
            font-size: 15px;
        }
        .badge {
            display: inline-block;
            background: rgba(255,255,255,0.25);
            padding: 6px 16px;
            border-radius: 20px;
            font-size: 13px;
            font-weight: 600;
            margin-top: 12px;
        }
        .content {
            padding: 40px 35px;
        }
        .info-grid {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 20px;
            margin-bottom: 30px;
        }
        .info-card {
            background: #f8fafb;
            padding: 20px;
            border-radius: 12px;
            border-left: 4px solid #0078B8;
        }
        .info-card.full {
            grid-column: 1 / -1;
        }
        .info-label {
            font-size: 12px;
            font-weight: 700;
            color: #0078B8;
            text-transform: uppercase;
            letter-spacing: 0.5px;
            margin-bottom: 8px;
            display: flex;
            align-items: center;
            gap: 6px;
        }
        .info-value {
            color: #2c3e50;
            font-size: 16px;
            font-weight: 500;
            word-break: break-word;
        }
        .info-value a {
            color: #0078B8;
            text-decoration: none;
        }
        .info-value a:hover {
            text-decoration: underline;
        }
        .message-section {
            background: linear-gradient(to bottom, #f0f9ff, #e0f2fe);
            padding: 25px;
            border-radius: 12px;
            border: 2px solid #bae6fd;
            margin: 25px 0;
        }
        .message-label {
            font-size: 13px;
            font-weight: 700;
            color: #0369a1;
            text-transform: uppercase;
            margin-bottom: 12px;
            letter-spacing: 0.5px;
        }
        .message-text {
            color: #0c4a6e;
            font-size: 15px;
            line-height: 1.7;
            white-space: pre-wrap;
        }
        .metadata {
            background: #fafbfc;
            padding: 20px;
            border-radius: 10px;
            margin-top: 25px;
        }
        .meta-row {
            display: flex;
            justify-content: space-between;
            padding: 8px 0;
            border-bottom: 1px solid #e1e8ed;
            font-size: 13px;
        }
        .meta-row:last-child {
            border-bottom: none;
        }
        .meta-label {
            color: #64748b;
            font-weight: 600;
        }
        .meta-value {
            color: #475569;
            text-align: right;
        }
        .footer {
            background: #f8fafb;
            padding: 25px 35px;
            text-align: center;
            color: #64748b;
            font-size: 13px;
        }
        .footer-logo {
            font-size: 18px;
            font-weight: 700;
            color: #0078B8;
            margin-bottom: 8px;
        }
        .cta-button {
            display: inline-block;
            background: #0078B8;
            color: white;
            padding: 12px 28px;
            border-radius: 8px;
            text-decoration: none;
            font-weight: 600;
            margin: 20px 0;
        }
        
        @media (max-width: 600px) {
            .info-grid {
                grid-template-columns: 1fr;
            }
            .header, .content {
                padding: 30px 20px;
            }
        }
    </style>
</head>
<body>
    <div class="email-container">
        <div class="header">
            <div class="header-icon">📧</div>
            <h1>New Enquiry Received!</h1>
            <p>Someone is interested in your products/services</p>
            <div class="badge">⚡ Priority: High</div>
        </div>
        
        <div class="content">
            <div class="info-grid">
                <div class="info-card">
                    <div class="info-label">👤 Full Name</div>
                    <div class="info-value">' . htmlspecialchars($name) . '</div>
                </div>
                
                <div class="info-card">
                    <div class="info-label">📧 Email Address</div>
                    <div class="info-value">
                        <a href="mailto:' . htmlspecialchars($email) . '">' . htmlspecialchars($email) . '</a>
                    </div>
                </div>
                
                <div class="info-card">
                    <div class="info-label">📱 Phone Number</div>
                    <div class="info-value">
                        ' . ($phone ? '<a href="tel:' . htmlspecialchars($phone) . '">' . htmlspecialchars($phone) . '</a>' : '<span style="color: #94a3b8;">Not provided</span>') . '
                    </div>
                </div>
                
                <div class="info-card">
                    <div class="info-label">🎯 Product Interest</div>
                    <div class="info-value">' . htmlspecialchars($product !== '' ? $product : $subject) . '</div>
                </div>
                ' . ($productId !== '' ? '<div class="info-card"><div class="info-label">Product ID</div><div class="info-value">' . htmlspecialchars($productId) . '</div></div>' : '') . '
                ' . ($company !== '' ? '<div class="info-card"><div class="info-label">Company</div><div class="info-value">' . htmlspecialchars($company) . '</div></div>' : '') . '
                ' . ($source !== '' ? '<div class="info-card"><div class="info-label">Source</div><div class="info-value">' . htmlspecialchars($source) . '</div></div>' : '') . '
            </div>
            
            ' . ($message ? '
            <div class="message-section">
                <div class="message-label">💬 Customer Message</div>
                <div class="message-text">' . nl2br(htmlspecialchars($message)) . '</div>
            </div>
            ' : '') . '
            ' . ($pageUrl ? '<p>Page: ' . htmlspecialchars($pageUrl) . '</p>' : '') . '
            
            <div class="metadata">
                <div class="meta-row">
                    <span class="meta-label">🕒 Received On</span>
                    <span class="meta-value">' . $time . '</span>
                </div>
                <div class="meta-row">
                    <span class="meta-label">🌐 IP Address</span>
                    <span class="meta-value">' . htmlspecialchars($ip) . '</span>
                </div>
                <div class="meta-row">
                    <span class="meta-label">💻 Browser</span>
                    <span class="meta-value">' . htmlspecialchars(substr($userAgent, 0, 50)) . '...</span>
                </div>
            </div>
            
            <center>
                <a href="mailto:' . htmlspecialchars($email) . '" class="cta-button">Reply to Customer ➜</a>
            </center>
        </div>
        
        <div class="footer">
            <div class="footer-logo">Danfrost Private Limited</div>
            <p>This is an automated notification from your website contact form.</p>
            <p style="margin-top: 8px;">B-114, Mohammadpur, New Delhi 110066, India</p>
        </div>
    </div>
</body>
</html>';
}

function generateCustomerEmail($name, $message) {
    return '
<!DOCTYPE html>
<html>
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <style>
        * { margin: 0; padding: 0; box-sizing: border-box; }
        body { 
            font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, Helvetica, Arial, sans-serif;
            line-height: 1.6;
            color: #333;
            background: #f5f7fa;
            padding: 20px;
        }
        .email-container { 
            max-width: 650px;
            margin: 0 auto;
            background: white;
            border-radius: 16px;
            overflow: hidden;
            box-shadow: 0 8px 30px rgba(0,0,0,0.08);
        }
        .header {
            background: linear-gradient(135deg, #0078B8 0%, #004d7a 100%);
            color: white;
            padding: 50px 35px;
            text-align: center;
            position: relative;
            overflow: hidden;
        }
        .header::before {
            content: "";
            position: absolute;
            top: -50%;
            left: -20%;
            width: 300px;
            height: 300px;
            background: rgba(255,255,255,0.08);
            border-radius: 50%;
        }
        .header::after {
            content: "";
            position: absolute;
            bottom: -30%;
            right: -10%;
            width: 200px;
            height: 200px;
            background: rgba(255,255,255,0.06);
            border-radius: 50%;
        }
        .check-icon {
            width: 80px;
            height: 80px;
            background: rgba(255,255,255,0.2);
            border-radius: 50%;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            margin-bottom: 20px;
            font-size: 40px;
            position: relative;
            z-index: 1;
        }
        .header h1 {
            margin: 0;
            font-size: 28px;
            font-weight: 700;
            letter-spacing: -0.5px;
            position: relative;
            z-index: 1;
        }
        .header p {
            margin: 12px 0 0 0;
            font-size: 16px;
            opacity: 0.95;
            position: relative;
            z-index: 1;
        }
        .content {
            padding: 45px 35px;
        }
        .greeting {
            font-size: 18px;
            color: #2c3e50;
            margin-bottom: 20px;
            font-weight: 600;
        }
        .main-text {
            color: #475569;
            font-size: 15px;
            line-height: 1.8;
            margin-bottom: 25px;
        }
        .message-box {
            background: linear-gradient(to right, #f0f9ff, #e0f2fe);
            padding: 25px;
            border-radius: 12px;
            border-left: 4px solid #0078B8;
            margin: 30px 0;
        }
        .message-label {
            font-size: 13px;
            font-weight: 700;
            color: #0369a1;
            text-transform: uppercase;
            margin-bottom: 12px;
            letter-spacing: 0.5px;
        }
        .message-text {
            color: #0c4a6e;
            font-size: 15px;
            line-height: 1.7;
            white-space: pre-wrap;
        }
        .info-cards {
            display: grid;
            grid-template-columns: repeat(2, 1fr);
            gap: 15px;
            margin: 30px 0;
        }
        .info-card {
            background: #f8fafb;
            padding: 20px;
            border-radius: 10px;
            text-align: center;
            border: 2px solid #e1e8ed;
        }
        .info-card-icon {
            font-size: 28px;
            margin-bottom: 10px;
        }
        .info-card-label {
            font-size: 12px;
            color: #64748b;
            font-weight: 600;
            text-transform: uppercase;
            margin-bottom: 5px;
            letter-spacing: 0.5px;
        }
        .info-card-value {
            font-size: 15px;
            color: #1e293b;
            font-weight: 700;
        }
        .info-card-value a {
            color: #0078B8;
            text-decoration: none;
        }
        .contact-section {
            background: linear-gradient(135deg, #f0f9ff 0%, #e0f2fe 100%);
            padding: 30px;
            border-radius: 12px;
            margin: 30px 0;
            border: 2px solid #bae6fd;
        }
        .contact-title {
            font-size: 18px;
            font-weight: 700;
            color: #0c4a6e;
            margin-bottom: 20px;
            text-align: center;
        }
        .contact-grid {
            display: grid;
            grid-template-columns: repeat(2, 1fr);
            gap: 15px;
        }
        .contact-item {
            background: white;
            padding: 15px;
            border-radius: 8px;
            display: flex;
            align-items: center;
            gap: 12px;
        }
        .contact-icon {
            font-size: 24px;
            flex-shrink: 0;
        }
        .contact-details {
            flex: 1;
        }
        .contact-label {
            font-size: 11px;
            color: #64748b;
            font-weight: 600;
            text-transform: uppercase;
            margin-bottom: 3px;
        }
        .contact-value {
            font-size: 14px;
            color: #1e293b;
            font-weight: 600;
        }
        .contact-value a {
            color: #0078B8;
            text-decoration: none;
        }
        .cta-section {
            text-align: center;
            margin: 35px 0 25px;
        }
        .cta-button {
            display: inline-block;
            background: linear-gradient(135deg, #0078B8 0%, #004d7a 100%);
            color: white;
            padding: 15px 35px;
            border-radius: 10px;
            text-decoration: none;
            font-weight: 600;
            font-size: 16px;
            box-shadow: 0 4px 15px rgba(0, 120, 184, 0.3);
            transition: all 0.3s ease;
        }
        .highlight-box {
            background: #fef3c7;
            border: 2px solid #fbbf24;
            padding: 20px;
            border-radius: 10px;
            margin: 25px 0;
            text-align: center;
        }
        .highlight-icon {
            font-size: 32px;
            margin-bottom: 10px;
        }
        .highlight-text {
            color: #78350f;
            font-size: 15px;
            font-weight: 600;
            line-height: 1.6;
        }
        .footer {
            background: linear-gradient(to bottom, #f8fafb, #f1f5f9);
            padding: 35px;
            text-align: center;
            border-top: 3px solid #e1e8ed;
        }
        .footer-logo {
            font-size: 22px;
            font-weight: 700;
            color: #0078B8;
            margin-bottom: 15px;
        }
        .footer-tagline {
            color: #64748b;
            font-size: 14px;
            margin-bottom: 20px;
            font-style: italic;
        }
        .footer-address {
            color: #475569;
            font-size: 13px;
            line-height: 1.8;
            margin: 15px 0;
        }
        .social-links {
            margin: 20px 0;
        }
        .social-links a {
            display: inline-block;
            width: 36px;
            height: 36px;
            background: #0078B8;
            color: white;
            border-radius: 50%;
            margin: 0 5px;
            line-height: 36px;
            text-decoration: none;
            transition: all 0.3s ease;
        }
        .footer-note {
            color: #94a3b8;
            font-size: 12px;
            margin-top: 20px;
            padding-top: 20px;
            border-top: 1px solid #e1e8ed;
        }
        
        @media (max-width: 600px) {
            body { padding: 10px; }
            .header, .content { padding: 30px 20px; }
            .info-cards,
            .contact-grid {
                grid-template-columns: 1fr;
            }
            .contact-item {
                justify-content: center;
                text-align: center;
                flex-direction: column;
            }
        }
    </style>
</head>
<body>
    <div class="email-container">
        <div class="header">
            <div class="check-icon">✅</div>
            <h1>Thank You for Contacting Us!</h1>
            <p>Your enquiry has been successfully received</p>
        </div>
        
        <div class="content">
            <div class="greeting">Hello ' . htmlspecialchars($name) . '! 👋</div>
            
            <div class="main-text">
                Thank you for reaching out to <strong>Danfrost Private Limited</strong>. We appreciate your interest in our products and services.
            </div>
            
            <div class="highlight-box">
                <div class="highlight-icon">⚡</div>
                <div class="highlight-text">
                    Our team will review your enquiry and get back to you within <strong>24 hours</strong>.
                </div>
            </div>
            
            ' . ($message ? '
            <div class="message-box">
                <div class="message-label">📋 Your Message</div>
                <div class="message-text">' . nl2br(htmlspecialchars($message)) . '</div>
            </div>
            ' : '') . '
            
            <div class="contact-section">
                <div class="contact-title">Contact Information</div>
                <div class="contact-grid">
                    <div class="contact-item">
                        <div class="contact-icon">📍</div>
                        <div class="contact-details">
                            <div class="contact-label">Address</div>
                            <div class="contact-value">B-114, Mohammadpur<br>New Delhi 110066</div>
                        </div>
                    </div>
                    
                    <div class="contact-item">
                        <div class="contact-icon">📞</div>
                        <div class="contact-details">
                            <div class="contact-label">Phone</div>
                            <div class="contact-value">
                                <a href="tel:9811308829">9811308829</a>
                            </div>
                        </div>
                    </div>
                    
                    <div class="contact-item">
                        <div class="contact-icon">📧</div>
                        <div class="contact-details">
                            <div class="contact-label">Email</div>
                            <div class="contact-value">
                                <a href="mailto:Rohtash@danfrost.in">Rohtash@danfrost.in</a>
                            </div>
                        </div>
                    </div>
                    
                    <div class="contact-item">
                        <div class="contact-icon">🕒</div>
                        <div class="contact-details">
                            <div class="contact-label">Working Hours</div>
                            <div class="contact-value">Mon-Sat<br>9:00 AM - 7:00 PM</div>
                        </div>
                    </div>
                </div>
            </div>
            
            <div class="info-cards">
                <div class="info-card">
                    <div class="info-card-icon">💧</div>
                    <div class="info-card-label">Water Solutions</div>
                    <div class="info-card-value">RO & Water Systems</div>
                </div>
                <div class="info-card">
                    <div class="info-card-icon">🍽️</div>
                    <div class="info-card-label">Kitchen Equipment</div>
                    <div class="info-card-value">Commercial Grade</div>
                </div>
                <div class="info-card">
                    <div class="info-card-icon">🔧</div>
                    <div class="info-card-label">Spare Parts</div>
                    <div class="info-card-value">Genuine & Quality</div>
                </div>
                <div class="info-card">
                    <div class="info-card-icon">⚙️</div>
                    <div class="info-card-label">Service</div>
                    <div class="info-card-value">Expert Support</div>
                </div>
            </div>
            
            <div class="cta-section">
                <a href="mailto:Rohtash@danfrost.in" class="cta-button">Reply to This Email ➜</a>
            </div>
            
            <div class="main-text" style="margin-top: 30px;">
                If you have any urgent queries, feel free to call us directly at <strong><a href="tel:9811308829" style="color: #0078B8; text-decoration: none;">9811308829</a></strong>.
            </div>
            
            <div class="main-text" style="margin-top: 20px; padding-top: 20px; border-top: 2px solid #e1e8ed;">
                <strong>Best regards,</strong><br>
                The Danfrost Team
            </div>
        </div>
        
        <div class="footer">
            <div class="footer-logo">DANFROST</div>
            <div class="footer-tagline">Your Trusted Partner in Water & Kitchen Solutions</div>
            
            <div class="footer-address">
                <strong>Danfrost Private Limited</strong><br>
                B-114, Mohammadpur, New Delhi 110066, India<br>
                Phone: <a href="tel:9811308829" style="color: #0078B8; text-decoration: none;">9811308829</a><br>
                Email: <a href="mailto:Rohtash@danfrost.in" style="color: #0078B8; text-decoration: none;">Rohtash@danfrost.in</a>
            </div>
            
            <div class="footer-note">
                © 2026 Danfrost Private Limited. All Rights Reserved.<br>
                You received this email because you submitted an enquiry on our website.
            </div>
        </div>
    </div>
</body>
</html>';
}

// Try to send via SMTP
function sendViaSMTP($to, $toName, $subject, $body, $replyTo = null) {
    global $SMTP_HOST, $SMTP_PORT, $SMTP_USER, $SMTP_PASS, $SMTP_SECURE, $FROM_NAME;
    
    logToTerminal("Attempting SMTP connection to $SMTP_HOST:$SMTP_PORT");
    
    $prefix = ($SMTP_SECURE === 'ssl') ? 'ssl://' : '';
    $socket = @stream_socket_client(
        "$prefix$SMTP_HOST:$SMTP_PORT",
        $errno,
        $errstr,
        30
    );
    
    if (!$socket) {
        logToTerminal("ERROR: SMTP connection failed - $errstr ($errno)");
        return false;
    }
    
    logToTerminal("✓ SMTP connection established");
    
    $read = function() use ($socket) {
        $response = '';
        while ($line = fgets($socket, 515)) {
            $response .= $line;
            if (preg_match('/^\d{3} /', $line)) break;
        }
        logToTerminal('SMTP response received.');
        return $response;
    };
    
    $write = function($cmd) use ($socket) {
        fwrite($socket, $cmd . "\r\n");
    };
    
    try {
        $expect = function($response, $allowedCodes) {
            $code = substr(trim($response), 0, 3);
            if (!in_array($code, $allowedCodes, true)) {
                throw new RuntimeException('SMTP server rejected a delivery command.');
            }
        };
        $expect($read(), ['220']);
        $write("EHLO " . gethostname());
        $expect($read(), ['250']);
        
        $write("AUTH LOGIN");
        $expect($read(), ['334']);
        $write(base64_encode($SMTP_USER));
        $expect($read(), ['334']);
        $write(base64_encode($SMTP_PASS));
        $auth = $read();
        
        $expect($auth, ['235']);
        
        logToTerminal("✓ SMTP authentication successful");
        
        $write("MAIL FROM:<$SMTP_USER>");
        $expect($read(), ['250']);
        $write("RCPT TO:<$to>");
        $expect($read(), ['250', '251']);
        $write("DATA");
        $expect($read(), ['354']);
        
        $headers = "From: $FROM_NAME <$SMTP_USER>\r\n";
        $headers .= "To: $toName <$to>\r\n";
        $headers .= "Subject: $subject\r\n";
        if ($replyTo) {
            $headers .= "Reply-To: $replyTo\r\n";
        }
        $headers .= "MIME-Version: 1.0\r\n";
        $headers .= "Content-Type: text/html; charset=UTF-8\r\n";
        $headers .= "\r\n";
        
        $write($headers . $body . "\r\n.");
        $expect($read(), ['250']);
        $write("QUIT");
        $read();
        
        fclose($socket);
        logToTerminal('Email sent successfully via SMTP.');
        return true;
        
    } catch (Exception $e) {
        logToTerminal('SMTP delivery failed.');
        if (is_resource($socket)) {
            fclose($socket);
        }
        return false;
    }
}

// Send notifications only after the enquiry has been stored successfully.
$adminEmailBody = generateAdminEmail($name, $email, $phone, $message, $subject, $company, $product, $productId, $source, $pageUrl);
$customerEmailBody = generateCustomerEmail($name, $message);
$safeName = preg_replace('/[\r\n]+/', ' ', $name);
$adminSubject = 'New contact: ' . $safeName;
$adminSent = false;
$customerSent = false;
$smtpConfigured = $SMTP_HOST !== '' && $SMTP_USER !== '' && $SMTP_PASS !== '';

if ($smtpConfigured) {
    foreach ($notificationRecipients as $recipient) {
        $adminSent = sendViaSMTP($recipient, 'Danfrost Admin', $adminSubject, $adminEmailBody, $email) || $adminSent;
    }
    $customerSent = sendViaSMTP($email, $safeName, 'Thank You for Contacting Danfrost!', $customerEmailBody);
}

if (!$adminSent || !$customerSent) {
    $adminHeaders = "From: $FROM_NAME <$SMTP_USER>\r\n";
    $adminHeaders .= "Reply-To: $email\r\n";
    $adminHeaders .= "MIME-Version: 1.0\r\n";
    $adminHeaders .= "Content-Type: text/html; charset=UTF-8\r\n";
    $customerHeaders = "From: $FROM_NAME <$SMTP_USER>\r\n";
    $customerHeaders .= "MIME-Version: 1.0\r\n";
    $customerHeaders .= "Content-Type: text/html; charset=UTF-8\r\n";

    foreach ($notificationRecipients as $recipient) {
        if (!$adminSent) {
            $adminSent = @mail($recipient, $adminSubject, $adminEmailBody, $adminHeaders) || $adminSent;
        }
    }
    if (!$customerSent) {
        $customerSent = @mail($email, 'Thank You for Contacting Danfrost!', $customerEmailBody, $customerHeaders);
    }
}

logToTerminal('Enquiry stored; notification status: ' . ($adminSent ? 'sent' : 'not sent') . '.');
ob_end_clean();
echo json_encode([
    'success' => true,
    'message' => 'Thank you! Your enquiry has been received. We will get back to you soon.',
    'notification_sent' => $adminSent,
    'customer_confirmation_sent' => $customerSent,
]);
?>
