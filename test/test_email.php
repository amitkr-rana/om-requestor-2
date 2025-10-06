<?php
/**
 * Email Test Script for Om Engineers
 * 
 * WARNING: This script is for testing purposes only.
 * Remove or restrict access to this file in production environments.
 */

// Start session for security features
session_start();

// Security: Rate limiting - allow only 5 emails per minute per session
if (!isset($_SESSION['email_attempts'])) {
    $_SESSION['email_attempts'] = 0;
    $_SESSION['last_email_time'] = time();
}

// Security: Check if too many attempts
$current_time = time();
if ($_SESSION['email_attempts'] >= 5 && ($current_time - $_SESSION['last_email_time']) < 60) {
    $error = "Rate limit exceeded. Please wait " . (60 - ($current_time - $_SESSION['last_email_time'])) . " seconds before trying again.";
    $_SESSION['email_attempts']++;
} else if ($current_time - $_SESSION['last_email_time'] >= 60) {
    // Reset counter after 1 minute
    $_SESSION['email_attempts'] = 0;
    $_SESSION['last_email_time'] = $current_time;
}

// Include required files
require_once __DIR__ . '/../includes/config.php';
require_once __DIR__ . '/../includes/email.php';

// Initialize variables
$to_email = '';
$message_body = '';
$success = false;
$error = '';
$email_result = null;

// Process form submission
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // Security: Check rate limit
    if ($_SESSION['email_attempts'] >= 5 && ($current_time - $_SESSION['last_email_time']) < 60) {
        $error = "Rate limit exceeded. Please wait before trying again.";
    } else {
        // Sanitize inputs
        $to_email = filter_var($_POST['to_email'] ?? '', FILTER_SANITIZE_EMAIL);
        $message_body = htmlspecialchars(strip_tags($_POST['message_body'] ?? ''), ENT_QUOTES, 'UTF-8');
        
        // Validate email
        if (empty($to_email) || !filter_var($to_email, FILTER_VALIDATE_EMAIL)) {
            $error = "Please enter a valid email address.";
        } elseif (empty($message_body)) {
            $error = "Please enter a message body.";
        } else {
            // Increment attempt counter
            $_SESSION['email_attempts']++;
            $_SESSION['last_email_time'] = $current_time;
            
            // Send test email
            $subject = "Test Email from Om Engineers System";
            $html_body = "
                <!DOCTYPE html>
                <html>
                <head>
                    <meta charset='UTF-8'>
                    <title>Test Email</title>
                    <style>
                        body { font-family: Arial, sans-serif; line-height: 1.6; color: #333; }
                        .header { background: linear-gradient(135deg, #667eea 0%, #764ba2 100%); color: white; padding: 20px; text-align: center; }
                        .content { background: white; padding: 20px; border: 1px solid #ddd; }
                        .footer { text-align: center; padding: 20px; color: #666; font-size: 12px; }
                    </style>
                </head>
                <body>
                    <div class='header'>
                        <h1>Om Engineers</h1>
                        <p>Test Email System</p>
                    </div>
                    <div class='content'>
                        <h2>Test Email Successful!</h2>
                        <p>This is a test email sent from the Om Engineers Vehicle Maintenance System.</p>
                        <div style='background: #f5f5f5; padding: 15px; border-radius: 5px; margin: 15px 0;'>
                            <h3>Message Content:</h3>
                            <p>" . nl2br(htmlspecialchars($message_body)) . "</p>
                        </div>
                        <p><strong>Sent via:</strong> " . (class_exists('PHPMailer\PHPMailer\PHPMailer') ? 'PHPMailer (SMTP)' : 'PHP mail() function') . "</p>
                    </div>
                    <div class='footer'>
                        <p>© " . date('Y') . " Om Engineers. All rights reserved.</p>
                        <p>This is an automated test message.</p>
                    </div>
                </body>
                </html>
            ";
            
            // Use the global email service instance
            global $emailService;
            $email_result = $emailService->sendEmail($to_email, $subject, $html_body);
            
            if ($email_result) {
                $success = true;
            } else {
                $error = "Failed to send email. Please check your SMTP configuration.";
            }
        }
    }
}

// Get SMTP configuration (without password)
$smtp_config = [
    'Host' => SMTP_HOST,
    'Port' => SMTP_PORT,
    'Username' => SMTP_USERNAME,
    'From Email' => FROM_EMAIL,
    'From Name' => FROM_NAME,
    'PHPMailer Available' => class_exists('PHPMailer\PHPMailer\PHPMailer') ? 'Yes' : 'No'
];
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Email Test - Om Engineers</title>
    <style>
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }
        
        body {
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            min-height: 100vh;
            padding: 20px;
        }
        
        .container {
            max-width: 800px;
            margin: 0 auto;
            background: white;
            border-radius: 10px;
            box-shadow: 0 10px 30px rgba(0,0,0,0.2);
            overflow: hidden;
        }
        
        .header {
            background: linear-gradient(135deg, #1976D2 0%, #0D47A1 100%);
            color: white;
            padding: 30px;
            text-align: center;
        }
        
        .header h1 {
            margin-bottom: 10px;
            font-size: 28px;
        }
        
        .warning {
            background: #ff9800;
            color: white;
            padding: 15px;
            text-align: center;
            font-weight: bold;
        }
        
        .content {
            padding: 30px;
        }
        
        .form-group {
            margin-bottom: 20px;
        }
        
        .form-group label {
            display: block;
            margin-bottom: 5px;
            font-weight: 600;
            color: #333;
        }
        
        .form-group input,
        .form-group textarea {
            width: 100%;
            padding: 12px;
            border: 2px solid #ddd;
            border-radius: 5px;
            font-size: 16px;
            transition: border-color 0.3s;
        }
        
        .form-group input:focus,
        .form-group textarea:focus {
            outline: none;
            border-color: #1976D2;
        }
        
        .form-group textarea {
            min-height: 120px;
            resize: vertical;
        }
        
        .btn {
            background: #1976D2;
            color: white;
            padding: 15px 30px;
            border: none;
            border-radius: 5px;
            font-size: 16px;
            font-weight: 600;
            cursor: pointer;
            transition: background 0.3s;
        }
        
        .btn:hover {
            background: #1565C0;
        }
        
        .btn:disabled {
            background: #ccc;
            cursor: not-allowed;
        }
        
        .alert {
            padding: 15px;
            border-radius: 5px;
            margin-bottom: 20px;
        }
        
        .alert-success {
            background: #4CAF50;
            color: white;
        }
        
        .alert-error {
            background: #f44336;
            color: white;
        }
        
        .config-panel {
            background: #f5f5f5;
            padding: 20px;
            border-radius: 5px;
            margin-top: 30px;
        }
        
        .config-panel h3 {
            margin-bottom: 15px;
            color: #333;
        }
        
        .config-item {
            display: flex;
            justify-content: space-between;
            padding: 8px 0;
            border-bottom: 1px solid #ddd;
        }
        
        .config-item:last-child {
            border-bottom: none;
        }
        
        .config-label {
            font-weight: 600;
            color: #666;
        }
        
        .config-value {
            color: #1976D2;
            font-family: monospace;
        }
        
        .rate-limit {
            background: #fff3e0;
            padding: 10px;
            border-radius: 5px;
            margin-top: 20px;
            font-size: 14px;
            color: #e65100;
        }
    </style>
</head>
<body>
    <div class="container">
        <div class="header">
            <h1>Email Test Console</h1>
            <p>Om Engineers Vehicle Maintenance System</p>
        </div>
        
        <div class="warning">
            ⚠️ WARNING: This is a testing tool. Use only for development and testing purposes.
        </div>
        
        <div class="content">
            <?php if ($success): ?>
                <div class="alert alert-success">
                    ✅ Email sent successfully to <?php echo htmlspecialchars($to_email); ?>!
                </div>
            <?php elseif (!empty($error)): ?>
                <div class="alert alert-error">
                    ❌ <?php echo htmlspecialchars($error); ?>
                </div>
            <?php endif; ?>
            
            <form method="POST">
                <div class="form-group">
                    <label for="to_email">Recipient Email Address:</label>
                    <input type="email" id="to_email" name="to_email" value="<?php echo htmlspecialchars($to_email); ?>" 
                           placeholder="recipient@example.com" required>
                </div>
                
                <div class="form-group">
                    <label for="message_body">Message Body:</label>
                    <textarea id="message_body" name="message_body" placeholder="Enter your test message here..." required><?php echo htmlspecialchars($message_body); ?></textarea>
                </div>
                
                <button type="submit" class="btn" 
                    <?php if ($_SESSION['email_attempts'] >= 5 && ($current_time - $_SESSION['last_email_time']) < 60): ?>
                        disabled
                    <?php endif; ?>>
                    Send Test Email
                </button>
            </form>
            
            <?php if ($_SESSION['email_attempts'] >= 5 && ($current_time - $_SESSION['last_email_time']) < 60): ?>
                <div class="rate-limit">
                    ⏰ Rate limited: <?php echo 60 - ($current_time - $_SESSION['last_email_time']); ?> seconds remaining
                </div>
            <?php endif; ?>
            
            <div class="config-panel">
                <h3>Current SMTP Configuration</h3>
                <?php foreach ($smtp_config as $label => $value): ?>
                    <div class="config-item">
                        <span class="config-label"><?php echo htmlspecialchars($label); ?>:</span>
                        <span class="config-value"><?php echo htmlspecialchars($value); ?></span>
                    </div>
                <?php endforeach; ?>
            </div>
            
            <div class="config-panel">
                <h3>Usage Information</h3>
                <div class="config-item">
                    <span class="config-label">Test Script URL:</span>
                    <span class="config-value"><?php echo SITE_URL . '/test/test_email.php'; ?></span>
                </div>
                <div class="config-item">
                    <span class="config-label">Email Attempts:</span>
                    <span class="config-value"><?php echo $_SESSION['email_attempts']; ?> / 5 (per minute)</span>
                </div>
                <div class="config-item">
                    <span class="config-label">Last Attempt:</span>
                    <span class="config-value"><?php echo date('Y-m-d H:i:s', $_SESSION['last_email_time']); ?></span>
                </div>
            </div>
        </div>
    </div>
</body>
</html>