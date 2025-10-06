<?php
// Email integration using PHPMailer
// For production scalability, install PHPMailer via Composer: composer require phpmailer/phpmailer

// Check if PHPMailer is available via Composer
use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\Exception as PHPMailerException;

class EmailService {
    private $smtp_host;
    private $smtp_port;
    private $smtp_username;
    private $smtp_password;
    private $from_email;
    private $from_name;
    private $use_phpmailer;
    private $log_file;

    public function __construct() {
        $this->smtp_host = SMTP_HOST;
        $this->smtp_port = SMTP_PORT;
        $this->smtp_username = SMTP_USERNAME;
        $this->smtp_password = SMTP_PASSWORD;
        $this->from_email = FROM_EMAIL;
        $this->from_name = FROM_NAME;

        // Check if PHPMailer is available
        $this->use_phpmailer = class_exists('PHPMailer\PHPMailer\PHPMailer');

        // Setup email log file
        $this->log_file = __DIR__ . '/../logs/email.log';
        $this->ensureLogDirectory();
    }

    /**
     * Ensure log directory exists
     */
    private function ensureLogDirectory() {
        $log_dir = dirname($this->log_file);
        if (!file_exists($log_dir)) {
            mkdir($log_dir, 0755, true);
        }
    }

    /**
     * Log email activity
     */
    private function logEmail($to, $subject, $status, $error = null) {
        $timestamp = date('Y-m-d H:i:s');
        $log_entry = sprintf(
            "[%s] To: %s | Subject: %s | Status: %s%s\n",
            $timestamp,
            $to,
            $subject,
            $status,
            $error ? " | Error: $error" : ""
        );

        error_log($log_entry, 3, $this->log_file);
        error_log("Email to {$to}: {$status}" . ($error ? " - {$error}" : ""));
    }

    /**
     * Send email using PHPMailer or fallback to PHP mail()
     */
    public function sendEmail($to, $subject, $htmlBody, $textBody = '') {
        // Validate email
        if (!filter_var($to, FILTER_VALIDATE_EMAIL)) {
            $this->logEmail($to, $subject, 'FAILED', 'Invalid email address');
            return false;
        }

        // Sanitize subject to prevent header injection
        $subject = str_replace(["\r", "\n"], '', $subject);

        if ($this->use_phpmailer) {
            return $this->sendWithPHPMailer($to, $subject, $htmlBody, $textBody);
        } else {
            return $this->sendWithMailFunction($to, $subject, $htmlBody, $textBody);
        }
    }

    /**
     * Send email using PHPMailer (recommended for production)
     */
    private function sendWithPHPMailer($to, $subject, $htmlBody, $textBody = '') {
        try {
            $mail = new PHPMailer(true);

            // Server settings
            $mail->isSMTP();
            $mail->Host = $this->smtp_host;
            $mail->SMTPAuth = true;
            $mail->Username = $this->smtp_username;
            $mail->Password = $this->smtp_password;
            $mail->SMTPSecure = PHPMailer::ENCRYPTION_STARTTLS;
            $mail->Port = $this->smtp_port;

            // Recipients
            $mail->setFrom($this->from_email, $this->from_name);
            $mail->addAddress($to);
            $mail->addReplyTo($this->from_email, $this->from_name);

            // Content
            $mail->isHTML(true);
            $mail->Subject = $subject;
            $mail->Body = $htmlBody;
            $mail->AltBody = $textBody ?: strip_tags($htmlBody);
            $mail->CharSet = 'UTF-8';

            $mail->send();
            $this->logEmail($to, $subject, 'SUCCESS (PHPMailer)');
            return true;
        } catch (PHPMailerException $e) {
            $this->logEmail($to, $subject, 'FAILED (PHPMailer)', $e->getMessage());
            return false;
        }
    }

    /**
     * Send email using PHP's mail() function (fallback)
     */
    private function sendWithMailFunction($to, $subject, $htmlBody, $textBody = '') {
        // Prepare headers
        $headers = [
            'MIME-Version: 1.0',
            'Content-Type: text/html; charset=UTF-8',
            'From: ' . $this->from_name . ' <' . $this->from_email . '>',
            'Reply-To: ' . $this->from_email,
            'X-Mailer: Om Engineers System'
        ];

        // Send email
        try {
            $result = @mail($to, $subject, $htmlBody, implode("\r\n", $headers));

            if ($result) {
                $this->logEmail($to, $subject, 'SUCCESS (mail function)');
            } else {
                $this->logEmail($to, $subject, 'FAILED (mail function)', 'mail() returned false');
            }

            return $result;
        } catch (Exception $e) {
            $this->logEmail($to, $subject, 'FAILED (mail function)', $e->getMessage());
            return false;
        }
    }

    /**
     * Send notification about new service request
     */
    public function sendNewRequestNotification($requestId, $vehicleRegNo, $problem, $requestorName) {
        $subject = 'New Service Request - ' . $vehicleRegNo;

        $htmlBody = $this->getEmailTemplate('new_request', [
            'request_id' => $requestId,
            'vehicle_registration' => $vehicleRegNo,
            'problem_description' => $problem,
            'requestor_name' => $requestorName,
            'dashboard_url' => SITE_URL . '/dashboard/admin_new.php'
        ]);

        return $this->sendEmail($this->from_email, $subject, $htmlBody);
    }

    /**
     * Send quotation to approver
     */
    public function sendQuotationToApprover($approverEmail, $approverName, $quotationId, $vehicleRegNo, $amount, $workDescription) {
        $subject = 'Quotation for Approval - ' . $vehicleRegNo . ' (₹' . number_format($amount, 2) . ')';

        $htmlBody = $this->getEmailTemplate('quotation_approval', [
            'approver_name' => $approverName,
            'quotation_id' => $quotationId,
            'vehicle_registration' => $vehicleRegNo,
            'amount' => $amount,
            'work_description' => $workDescription,
            'approval_url' => SITE_URL . '/dashboard/approver.php'
        ]);

        return $this->sendEmail($approverEmail, $subject, $htmlBody);
    }

    /**
     * Send approval decision notification
     */
    public function sendApprovalDecisionNotification($requestorEmail, $requestorName, $vehicleRegNo, $status, $amount, $notes = '') {
        $statusText = $status === 'approved' ? 'Approved' : 'Rejected';
        $subject = 'Quotation ' . $statusText . ' - ' . $vehicleRegNo;

        $htmlBody = $this->getEmailTemplate('approval_decision', [
            'requestor_name' => $requestorName,
            'vehicle_registration' => $vehicleRegNo,
            'status' => $status,
            'status_text' => $statusText,
            'amount' => $amount,
            'notes' => $notes,
            'dashboard_url' => SITE_URL . '/dashboard/requestor.php'
        ]);

        return $this->sendEmail($requestorEmail, $subject, $htmlBody);
    }

    /**
     * Send work completion notification
     */
    public function sendWorkCompletionNotification($requestorEmail, $requestorName, $vehicleRegNo, $amount) {
        $subject = 'Work Completed - ' . $vehicleRegNo;

        $htmlBody = $this->getEmailTemplate('work_completion', [
            'requestor_name' => $requestorName,
            'vehicle_registration' => $vehicleRegNo,
            'amount' => $amount,
            'dashboard_url' => SITE_URL . '/dashboard/requestor.php'
        ]);

        return $this->sendEmail($requestorEmail, $subject, $htmlBody);
    }

    /**
     * Send user onboarding email when admin creates a new user
     * IMPORTANT: For security, uses a password reset link instead of sending password in plain text
     */
    public function sendUserOnboardingEmail($userEmail, $userName, $username, $role, $organizationName, $temporaryPassword = null) {
        $subject = 'Welcome to Om Engineers - Your Account is Ready';

        // Build correct URL (remove /api if present in SITE_URL)
        $baseUrl = rtrim(str_replace('/api', '', SITE_URL), '/');

        // Determine dashboard URL based on role
        $dashboardUrl = $baseUrl;
        switch ($role) {
            case 'admin':
                $dashboardUrl = $baseUrl . '/dashboard/admin_new.php';
                break;
            case 'approver':
                $dashboardUrl = $baseUrl . '/dashboard/approver.php';
                break;
            case 'requestor':
                $dashboardUrl = $baseUrl . '/dashboard/requestor.php';
                break;
        }

        $htmlBody = $this->getEmailTemplate('user_onboarding', [
            'user_name' => $userName,
            'username' => $username,
            'role' => ucfirst($role),
            'organization_name' => $organizationName,
            'temporary_password' => $temporaryPassword,
            'login_url' => $baseUrl . '/index.php',
            'dashboard_url' => $dashboardUrl,
            'support_email' => $this->from_email,
            'current_year' => date('Y')
        ]);

        return $this->sendEmail($userEmail, $subject, $htmlBody);
    }

    /**
     * Send password reset email with magic link
     */
    public function sendPasswordResetEmail($user, $token) {
        // Build correct reset link (remove /api if present in SITE_URL)
        $baseUrl = rtrim(str_replace('/api', '', SITE_URL), '/');
        $resetLink = $baseUrl . '/reset_password.php?token=' . $token;
        $subject = 'Password Reset Request - ' . APP_NAME;

        $htmlBody = $this->getEmailTemplate('password_reset', [
            'user_name' => $user['full_name'],
            'username' => $user['username'],
            'reset_link' => $resetLink,
            'expiry_minutes' => PASSWORD_RESET_TOKEN_EXPIRY_MINUTES,
            'support_email' => $this->from_email,
            'current_year' => date('Y')
        ]);

        return $this->sendEmail($user['email'], $subject, $htmlBody);
    }

    /**
     * Send manual reset notification to admin
     */
    public function sendManualResetNotification($user, $requestId) {
        $subject = 'Manual Password Reset Request - ' . ($user['full_name'] ?? $user['username']);

        // Build correct URL (remove /api if present in SITE_URL)
        $baseUrl = rtrim(str_replace('/api', '', SITE_URL), '/');

        $htmlBody = $this->getEmailTemplate('manual_reset_notification', [
            'admin_name' => PASSWORD_RESET_ADMIN_NAME,
            'user_name' => $user['full_name'] ?? $user['username'],
            'username' => $user['username'],
            'user_email' => !empty($user['email']) ? $user['email'] : 'Not available',
            'user_phone' => !empty($user['phone']) ? $user['phone'] : 'Not available',
            'organization_name' => $user['organization_name'] ?? 'Not available',
            'request_id' => $requestId,
            'dashboard_url' => $baseUrl . '/index.php',
            'current_year' => date('Y')
        ]);

        return $this->sendEmail(PASSWORD_RESET_ADMIN_EMAIL, $subject, $htmlBody);
    }

    /**
     * Get email template
     */
    private function getEmailTemplate($templateName, $variables = []) {
        $templates = [
            'new_request' => $this->getNewRequestTemplate(),
            'quotation_approval' => $this->getQuotationApprovalTemplate(),
            'approval_decision' => $this->getApprovalDecisionTemplate(),
            'work_completion' => $this->getWorkCompletionTemplate(),
            'user_onboarding' => $this->getUserOnboardingTemplate(),
            'password_reset' => $this->getPasswordResetTemplate(),
            'manual_reset_notification' => $this->getManualResetNotificationTemplate()
        ];

        $template = $templates[$templateName] ?? '';

        // Replace variables in template
        foreach ($variables as $key => $value) {
            // Don't escape HTML for fields that might contain markup
            if (in_array($key, ['temporary_password'])) {
                $template = str_replace('{{' . $key . '}}', $value, $template);
            } else {
                $template = str_replace('{{' . $key . '}}', htmlspecialchars($value ?? ''), $template);
            }
        }

        return $template;
    }

    private function getNewRequestTemplate() {
        return '
        <!DOCTYPE html>
        <html>
        <head>
            <meta charset="UTF-8">
            <meta name="viewport" content="width=device-width, initial-scale=1.0">
            <title>New Service Request</title>
        </head>
        <body style="font-family: Arial, sans-serif; line-height: 1.6; color: #333; max-width: 600px; margin: 0 auto; padding: 20px;">
            <div style="background: linear-gradient(135deg, #667eea 0%, #764ba2 100%); color: white; padding: 30px; text-align: center; border-radius: 10px 10px 0 0;">
                <h1 style="margin: 0; font-size: 28px;">Om Engineers</h1>
                <p style="margin: 10px 0 0 0; opacity: 0.9;">Vehicle Maintenance System</p>
            </div>

            <div style="background: white; padding: 30px; border: 1px solid #ddd; border-top: none; border-radius: 0 0 10px 10px;">
                <h2 style="color: #1976D2; margin-top: 0;">New Service Request Received</h2>

                <p>A new service request has been submitted and requires your attention.</p>

                <div style="background: #f5f5f5; padding: 20px; border-radius: 5px; margin: 20px 0;">
                    <h3 style="margin-top: 0; color: #333;">Request Details:</h3>
                    <p><strong>Request ID:</strong> #{{request_id}}</p>
                    <p><strong>Vehicle:</strong> {{vehicle_registration}}</p>
                    <p><strong>Requestor:</strong> {{requestor_name}}</p>
                    <p><strong>Problem Description:</strong></p>
                    <p style="background: white; padding: 15px; border-left: 4px solid #1976D2; margin: 10px 0;">{{problem_description}}</p>
                </div>

                <div style="text-align: center; margin: 30px 0;">
                    <a href="{{dashboard_url}}" style="background: #1976D2; color: white; padding: 15px 30px; text-decoration: none; border-radius: 5px; display: inline-block; font-weight: bold;">View in Dashboard</a>
                </div>

                <p style="color: #666; font-size: 14px; margin-top: 30px;">
                    Please log in to your admin dashboard to create a quotation for this request.
                </p>
            </div>

            <div style="text-align: center; padding: 20px; color: #666; font-size: 12px;">
                <p>© ' . date('Y') . ' Om Engineers. All rights reserved.</p>
                <p>This is an automated message from the Vehicle Maintenance System.</p>
            </div>
        </body>
        </html>';
    }

    private function getQuotationApprovalTemplate() {
        return '
        <!DOCTYPE html>
        <html>
        <head>
            <meta charset="UTF-8">
            <meta name="viewport" content="width=device-width, initial-scale=1.0">
            <title>Quotation for Approval</title>
        </head>
        <body style="font-family: Arial, sans-serif; line-height: 1.6; color: #333; max-width: 600px; margin: 0 auto; padding: 20px;">
            <div style="background: linear-gradient(135deg, #667eea 0%, #764ba2 100%); color: white; padding: 30px; text-align: center; border-radius: 10px 10px 0 0;">
                <h1 style="margin: 0; font-size: 28px;">Om Engineers</h1>
                <p style="margin: 10px 0 0 0; opacity: 0.9;">Vehicle Maintenance System</p>
            </div>

            <div style="background: white; padding: 30px; border: 1px solid #ddd; border-top: none; border-radius: 0 0 10px 10px;">
                <h2 style="color: #1976D2; margin-top: 0;">Quotation Awaiting Your Approval</h2>

                <p>Dear {{approver_name}},</p>
                <p>A new quotation has been prepared and requires your approval.</p>

                <div style="background: #f5f5f5; padding: 20px; border-radius: 5px; margin: 20px 0;">
                    <h3 style="margin-top: 0; color: #333;">Quotation Details:</h3>
                    <p><strong>Quotation ID:</strong> #{{quotation_id}}</p>
                    <p><strong>Vehicle:</strong> {{vehicle_registration}}</p>
                    <p><strong>Quotation Amount:</strong> <span style="color: #1976D2; font-size: 18px; font-weight: bold;">₹{{amount}}</span></p>
                    <p><strong>Work Description:</strong></p>
                    <p style="background: white; padding: 15px; border-left: 4px solid #4CAF50; margin: 10px 0;">{{work_description}}</p>
                </div>

                <div style="text-align: center; margin: 30px 0;">
                    <a href="{{approval_url}}" style="background: #4CAF50; color: white; padding: 15px 30px; text-decoration: none; border-radius: 5px; display: inline-block; font-weight: bold;">Review & Approve</a>
                </div>

                <p style="color: #666; font-size: 14px; margin-top: 30px;">
                    Please log in to your dashboard to review the complete details and make your approval decision.
                </p>
            </div>

            <div style="text-align: center; padding: 20px; color: #666; font-size: 12px;">
                <p>© ' . date('Y') . ' Om Engineers. All rights reserved.</p>
                <p>This is an automated message from the Vehicle Maintenance System.</p>
            </div>
        </body>
        </html>';
    }

    private function getApprovalDecisionTemplate() {
        return '
        <!DOCTYPE html>
        <html>
        <head>
            <meta charset="UTF-8">
            <meta name="viewport" content="width=device-width, initial-scale=1.0">
            <title>Quotation {{status_text}}</title>
        </head>
        <body style="font-family: Arial, sans-serif; line-height: 1.6; color: #333; max-width: 600px; margin: 0 auto; padding: 20px;">
            <div style="background: linear-gradient(135deg, #667eea 0%, #764ba2 100%); color: white; padding: 30px; text-align: center; border-radius: 10px 10px 0 0;">
                <h1 style="margin: 0; font-size: 28px;">Om Engineers</h1>
                <p style="margin: 10px 0 0 0; opacity: 0.9;">Vehicle Maintenance System</p>
            </div>

            <div style="background: white; padding: 30px; border: 1px solid #ddd; border-top: none; border-radius: 0 0 10px 10px;">
                <h2 style="color: #1976D2; margin-top: 0;">Quotation {{status_text}}</h2>

                <p>Dear {{requestor_name}},</p>
                <p>Your quotation has been <strong>{{status_text}}</strong> by the approver.</p>

                <div style="background: #f5f5f5; padding: 20px; border-radius: 5px; margin: 20px 0;">
                    <h3 style="margin-top: 0; color: #333;">Quotation Details:</h3>
                    <p><strong>Vehicle:</strong> {{vehicle_registration}}</p>
                    <p><strong>Amount:</strong> <span style="color: #1976D2; font-size: 18px; font-weight: bold;">₹{{amount}}</span></p>
                    <p><strong>Status:</strong> <span style="font-weight: bold; text-transform: uppercase;">{{status_text}}</span></p>
                </div>

                <div style="background: #e3f2fd; padding: 15px; border-radius: 5px; margin: 20px 0;">
                    <p><strong>Next Steps:</strong></p>
                    <p>{{notes}}</p>
                </div>

                <div style="text-align: center; margin: 30px 0;">
                    <a href="{{dashboard_url}}" style="background: #1976D2; color: white; padding: 15px 30px; text-decoration: none; border-radius: 5px; display: inline-block; font-weight: bold;">View in Dashboard</a>
                </div>

                <p style="color: #666; font-size: 14px; margin-top: 30px;">
                    Thank you for using our vehicle maintenance service.
                </p>
            </div>

            <div style="text-align: center; padding: 20px; color: #666; font-size: 12px;">
                <p>© ' . date('Y') . ' Om Engineers. All rights reserved.</p>
                <p>This is an automated message from the Vehicle Maintenance System.</p>
            </div>
        </body>
        </html>';
    }

    private function getWorkCompletionTemplate() {
        return '
        <!DOCTYPE html>
        <html>
        <head>
            <meta charset="UTF-8">
            <meta name="viewport" content="width=device-width, initial-scale=1.0">
            <title>Work Completed</title>
        </head>
        <body style="font-family: Arial, sans-serif; line-height: 1.6; color: #333; max-width: 600px; margin: 0 auto; padding: 20px;">
            <div style="background: linear-gradient(135deg, #667eea 0%, #764ba2 100%); color: white; padding: 30px; text-align: center; border-radius: 10px 10px 0 0;">
                <h1 style="margin: 0; font-size: 28px;">Om Engineers</h1>
                <p style="margin: 10px 0 0 0; opacity: 0.9;">Vehicle Maintenance System</p>
            </div>

            <div style="background: white; padding: 30px; border: 1px solid #ddd; border-top: none; border-radius: 0 0 10px 10px;">
                <h2 style="color: #4CAF50; margin-top: 0;">Work Completed Successfully</h2>

                <p>Dear {{requestor_name}},</p>
                <p>We are pleased to inform you that the maintenance work for your vehicle has been completed.</p>

                <div style="background: #f5f5f5; padding: 20px; border-radius: 5px; margin: 20px 0;">
                    <h3 style="margin-top: 0; color: #333;">Work Summary:</h3>
                    <p><strong>Vehicle:</strong> {{vehicle_registration}}</p>
                    <p><strong>Total Amount:</strong> <span style="color: #4CAF50; font-size: 18px; font-weight: bold;">₹{{amount}}</span></p>
                    <p><strong>Payment Method:</strong> Cash</p>
                </div>

                <div style="background: #e8f5e8; padding: 15px; border-radius: 5px; margin: 20px 0;">
                    <p><strong>✓ Work Completed</strong></p>
                    <p>Your vehicle is ready for pickup. Please arrange payment upon collection.</p>
                </div>

                <div style="text-align: center; margin: 30px 0;">
                    <a href="{{dashboard_url}}" style="background: #4CAF50; color: white; padding: 15px 30px; text-decoration: none; border-radius: 5px; display: inline-block; font-weight: bold;">View Details</a>
                </div>

                <p style="color: #666; font-size: 14px; margin-top: 30px;">
                    Thank you for choosing Om Engineers for your vehicle maintenance needs.
                </p>
            </div>

            <div style="text-align: center; padding: 20px; color: #666; font-size: 12px;">
                <p>© ' . date('Y') . ' Om Engineers. All rights reserved.</p>
                <p>This is an automated message from the Vehicle Maintenance System.</p>
            </div>
        </body>
        </html>';
    }

    private function getUserOnboardingTemplate() {
        return '
        <!DOCTYPE html>
        <html>
        <head>
            <meta charset="UTF-8">
            <meta name="viewport" content="width=device-width, initial-scale=1.0">
            <title>Welcome to Om Engineers</title>
        </head>
        <body style="font-family: Arial, sans-serif; line-height: 1.6; color: #333; max-width: 600px; margin: 0 auto; padding: 20px; background-color: #f5f5f5;">
            <div style="background: linear-gradient(135deg, #667eea 0%, #764ba2 100%); color: white; padding: 40px; text-align: center; border-radius: 10px 10px 0 0;">
                <h1 style="margin: 0; font-size: 32px;">Welcome to Om Engineers!</h1>
                <p style="margin: 15px 0 0 0; font-size: 16px; opacity: 0.95;">Your account has been created successfully</p>
            </div>

            <div style="background: white; padding: 40px; border: 1px solid #ddd; border-top: none; border-radius: 0 0 10px 10px;">
                <h2 style="color: #1976D2; margin-top: 0; font-size: 24px;">Hello {{user_name}}!</h2>

                <p style="font-size: 16px; line-height: 1.8;">
                    An administrator has created an account for you in the <strong>Om Engineers Vehicle Maintenance System</strong>.
                    You can now access the platform to manage your vehicle maintenance requests and approvals.
                </p>

                <div style="background: #f8f9fa; padding: 25px; border-radius: 8px; margin: 25px 0; border-left: 4px solid #1976D2;">
                    <h3 style="margin-top: 0; color: #333; font-size: 18px;">Your Account Details</h3>
                    <table style="width: 100%; font-size: 15px;">
                        <tr>
                            <td style="padding: 8px 0; color: #666;"><strong>Full Name:</strong></td>
                            <td style="padding: 8px 0; color: #333;">{{user_name}}</td>
                        </tr>
                        <tr>
                            <td style="padding: 8px 0; color: #666;"><strong>Username:</strong></td>
                            <td style="padding: 8px 0; color: #333; font-weight: 600;">{{username}}</td>
                        </tr>
                        <tr>
                            <td style="padding: 8px 0; color: #666;"><strong>Organization:</strong></td>
                            <td style="padding: 8px 0; color: #333;">{{organization_name}}</td>
                        </tr>
                        <tr>
                            <td style="padding: 8px 0; color: #666;"><strong>Role:</strong></td>
                            <td style="padding: 8px 0;">
                                <span style="background: #e3f2fd; color: #1976D2; padding: 4px 12px; border-radius: 12px; font-weight: 600; font-size: 13px;">
                                    {{role}}
                                </span>
                            </td>
                        </tr>
                        {{temporary_password}}
                    </table>
                </div>

                <div style="background: #e8f5e9; padding: 20px; border-radius: 8px; margin: 25px 0; border-left: 4px solid #4CAF50;">
                    <h3 style="margin-top: 0; color: #2e7d32; font-size: 16px;">Getting Started</h3>
                    <ol style="margin: 10px 0; padding-left: 20px; color: #555;">
                        <li style="margin-bottom: 8px;">Click the button below to access your dashboard</li>
                        <li style="margin-bottom: 8px;">Log in using your username and password</li>
                        <li style="margin-bottom: 8px;">For security, please change your password after your first login</li>
                        <li style="margin-bottom: 8px;">Explore the features available for your role</li>
                    </ol>
                </div>

                <div style="text-align: center; margin: 35px 0;">
                    <a href="{{login_url}}" style="background: linear-gradient(135deg, #667eea 0%, #764ba2 100%); color: white; padding: 16px 40px; text-decoration: none; border-radius: 8px; display: inline-block; font-weight: bold; font-size: 16px; box-shadow: 0 4px 6px rgba(0,0,0,0.1);">
                        Access Your Dashboard
                    </a>
                </div>

                <div style="background: #fff3e0; padding: 20px; border-radius: 8px; margin: 25px 0; border-left: 4px solid #ff9800;">
                    <h3 style="margin-top: 0; color: #e65100; font-size: 16px;">Security Reminder</h3>
                    <ul style="margin: 10px 0; padding-left: 20px; color: #555; font-size: 14px;">
                        <li style="margin-bottom: 6px;">Never share your password with anyone</li>
                        <li style="margin-bottom: 6px;">Always log out after using shared computers</li>
                        <li style="margin-bottom: 6px;">Contact support immediately if you notice suspicious activity</li>
                    </ul>
                </div>

                <div style="border-top: 2px solid #e0e0e0; margin-top: 30px; padding-top: 20px;">
                    <h3 style="color: #1976D2; font-size: 16px; margin-top: 0;">Need Help?</h3>
                    <p style="color: #666; font-size: 14px; margin: 10px 0;">
                        If you have any questions or need assistance, please contact our support team:
                    </p>
                    <p style="color: #1976D2; font-size: 15px; margin: 10px 0;">
                        <strong>Email:</strong> <a href="mailto:{{support_email}}" style="color: #1976D2; text-decoration: none;">{{support_email}}</a>
                    </p>
                </div>

                <div style="margin-top: 30px; padding-top: 20px; border-top: 1px solid #e0e0e0; text-align: center; color: #999; font-size: 13px;">
                    <p style="margin: 5px 0;">
                        <strong>Login URL:</strong> <a href="{{login_url}}" style="color: #1976D2; text-decoration: none;">{{login_url}}</a>
                    </p>
                </div>
            </div>

            <div style="text-align: center; padding: 25px; color: #666; font-size: 12px;">
                <p style="margin: 5px 0;">&copy; {{current_year}} Om Engineers. All rights reserved.</p>
                <p style="margin: 5px 0;">Vehicle Maintenance Management System</p>
                <p style="margin: 5px 0; color: #999;">This is an automated message. Please do not reply to this email.</p>
            </div>
        </body>
        </html>';
    }

    private function getPasswordResetTemplate() {
        return '
        <!DOCTYPE html>
        <html>
        <head>
            <meta charset="UTF-8">
            <meta name="viewport" content="width=device-width, initial-scale=1.0">
            <title>Password Reset Request</title>
        </head>
        <body style="font-family: Arial, sans-serif; line-height: 1.6; color: #333; max-width: 600px; margin: 0 auto; padding: 20px; background-color: #f5f5f5;">
            <div style="background: linear-gradient(135deg, #667eea 0%, #764ba2 100%); color: white; padding: 40px; text-align: center; border-radius: 10px 10px 0 0;">
                <h1 style="margin: 0; font-size: 32px;">Password Reset Request</h1>
                <p style="margin: 15px 0 0 0; font-size: 16px; opacity: 0.95;">Om Engineers</p>
            </div>

            <div style="background: white; padding: 40px; border: 1px solid #ddd; border-top: none; border-radius: 0 0 10px 10px;">
                <h2 style="color: #1976D2; margin-top: 0; font-size: 24px;">Hello {{user_name}}!</h2>

                <p style="font-size: 16px; line-height: 1.8;">
                    We received a request to reset your password for your account <strong>{{username}}</strong>.
                </p>

                <p style="font-size: 16px; line-height: 1.8;">
                    Click the button below to reset your password. This link will expire in <strong>{{expiry_minutes}} minutes</strong>.
                </p>

                <div style="text-align: center; margin: 35px 0;">
                    <a href="{{reset_link}}" style="background: linear-gradient(135deg, #667eea 0%, #764ba2 100%); color: white; padding: 16px 40px; text-decoration: none; border-radius: 8px; display: inline-block; font-weight: bold; font-size: 16px; box-shadow: 0 4px 6px rgba(0,0,0,0.1);">
                        Reset My Password
                    </a>
                </div>

                <div style="background: #fff3e0; padding: 20px; border-radius: 8px; margin: 25px 0; border-left: 4px solid #ff9800;">
                    <h3 style="margin-top: 0; color: #e65100; font-size: 16px;">Security Notice</h3>
                    <ul style="margin: 10px 0; padding-left: 20px; color: #555; font-size: 14px;">
                        <li style="margin-bottom: 6px;">If you did not request this password reset, please ignore this email</li>
                        <li style="margin-bottom: 6px;">Your password will remain unchanged unless you click the link above</li>
                        <li style="margin-bottom: 6px;">Never share this link with anyone</li>
                        <li style="margin-bottom: 6px;">This link expires in {{expiry_minutes}} minutes for security</li>
                    </ul>
                </div>

                <div style="background: #e3f2fd; padding: 20px; border-radius: 8px; margin: 25px 0; border-left: 4px solid #1976D2;">
                    <p style="margin: 0; font-size: 14px; color: #555;">
                        <strong>Link not working?</strong> Copy and paste this URL into your browser:
                    </p>
                    <p style="margin: 10px 0 0 0; font-size: 13px; color: #1976D2; word-break: break-all;">
                        {{reset_link}}
                    </p>
                </div>

                <div style="border-top: 2px solid #e0e0e0; margin-top: 30px; padding-top: 20px;">
                    <h3 style="color: #1976D2; font-size: 16px; margin-top: 0;">Need Help?</h3>
                    <p style="color: #666; font-size: 14px; margin: 10px 0;">
                        If you have any questions or need assistance, please contact our support team:
                    </p>
                    <p style="color: #1976D2; font-size: 15px; margin: 10px 0;">
                        <strong>Email:</strong> <a href="mailto:{{support_email}}" style="color: #1976D2; text-decoration: none;">{{support_email}}</a>
                    </p>
                </div>
            </div>

            <div style="text-align: center; padding: 25px; color: #666; font-size: 12px;">
                <p style="margin: 5px 0;">&copy; {{current_year}} Om Engineers. All rights reserved.</p>
                <p style="margin: 5px 0;">Vehicle Maintenance Management System</p>
                <p style="margin: 5px 0; color: #999;">This is an automated message. Please do not reply to this email.</p>
            </div>
        </body>
        </html>';
    }

    private function getManualResetNotificationTemplate() {
        return '
        <!DOCTYPE html>
        <html>
        <head>
            <meta charset="UTF-8">
            <meta name="viewport" content="width=device-width, initial-scale=1.0">
            <title>Manual Password Reset Request</title>
        </head>
        <body style="font-family: Arial, sans-serif; line-height: 1.6; color: #333; max-width: 600px; margin: 0 auto; padding: 20px; background-color: #f5f5f5;">
            <div style="background: linear-gradient(135deg, #ff6b6b 0%, #ee5a6f 100%); color: white; padding: 40px; text-align: center; border-radius: 10px 10px 0 0;">
                <h1 style="margin: 0; font-size: 32px;">Manual Password Reset Required</h1>
                <p style="margin: 15px 0 0 0; font-size: 16px; opacity: 0.95;">Admin Action Needed</p>
            </div>

            <div style="background: white; padding: 40px; border: 1px solid #ddd; border-top: none; border-radius: 0 0 10px 10px;">
                <h2 style="color: #d32f2f; margin-top: 0; font-size: 24px;">Hello {{admin_name}},</h2>

                <p style="font-size: 16px; line-height: 1.8;">
                    A user has requested a password reset that requires manual intervention by an administrator.
                </p>

                <div style="background: #f8f9fa; padding: 25px; border-radius: 8px; margin: 25px 0; border-left: 4px solid #d32f2f;">
                    <h3 style="margin-top: 0; color: #333; font-size: 18px;">User Details</h3>
                    <table style="width: 100%; font-size: 15px;">
                        <tr>
                            <td style="padding: 8px 0; color: #666;"><strong>Request ID:</strong></td>
                            <td style="padding: 8px 0; color: #333; font-weight: 600;">#{{request_id}}</td>
                        </tr>
                        <tr>
                            <td style="padding: 8px 0; color: #666;"><strong>Full Name:</strong></td>
                            <td style="padding: 8px 0; color: #333;">{{user_name}}</td>
                        </tr>
                        <tr>
                            <td style="padding: 8px 0; color: #666;"><strong>Username:</strong></td>
                            <td style="padding: 8px 0; color: #333; font-weight: 600;">{{username}}</td>
                        </tr>
                        <tr>
                            <td style="padding: 8px 0; color: #666;"><strong>Email:</strong></td>
                            <td style="padding: 8px 0; color: #333;">{{user_email}}</td>
                        </tr>
                        <tr>
                            <td style="padding: 8px 0; color: #666;"><strong>Phone:</strong></td>
                            <td style="padding: 8px 0; color: #333;">{{user_phone}}</td>
                        </tr>
                        <tr>
                            <td style="padding: 8px 0; color: #666;"><strong>Organization:</strong></td>
                            <td style="padding: 8px 0; color: #333;">{{organization_name}}</td>
                        </tr>
                    </table>
                </div>

                <div style="background: #fff3e0; padding: 20px; border-radius: 8px; margin: 25px 0; border-left: 4px solid #ff9800;">
                    <h3 style="margin-top: 0; color: #e65100; font-size: 16px;">Action Required</h3>
                    <ol style="margin: 10px 0; padding-left: 20px; color: #555; font-size: 14px;">
                        <li style="margin-bottom: 8px;">Verify the user\'s identity through phone or in-person verification</li>
                        <li style="margin-bottom: 8px;">Log in to the admin dashboard</li>
                        <li style="margin-bottom: 8px;">Manually reset the user\'s password</li>
                        <li style="margin-bottom: 8px;">Contact the user through phone with the new credentials</li>
                    </ol>
                </div>

                <div style="text-align: center; margin: 35px 0;">
                    <a href="{{dashboard_url}}" style="background: linear-gradient(135deg, #ff6b6b 0%, #ee5a6f 100%); color: white; padding: 16px 40px; text-decoration: none; border-radius: 8px; display: inline-block; font-weight: bold; font-size: 16px; box-shadow: 0 4px 6px rgba(0,0,0,0.1);">
                        Login to Admin Panel
                    </a>
                </div>

                <div style="background: #e3f2fd; padding: 20px; border-radius: 8px; margin: 25px 0; border-left: 4px solid #1976D2;">
                    <p style="margin: 0; font-size: 14px; color: #555;">
                        <strong>Why manual reset?</strong> This user does not have an email address on file, so an automated password reset email cannot be sent.
                    </p>
                </div>
            </div>

            <div style="text-align: center; padding: 25px; color: #666; font-size: 12px;">
                <p style="margin: 5px 0;">&copy; {{current_year}} Om Engineers. All rights reserved.</p>
                <p style="margin: 5px 0;">Vehicle Maintenance Management System</p>
                <p style="margin: 5px 0; color: #999;">This is an automated notification.</p>
            </div>
        </body>
        </html>';
    }
}

// Global email service instance
$emailService = new EmailService();

// Helper function for backward compatibility
function sendEmail($to, $subject, $body, $isHTML = true) {
    global $emailService;
    return $emailService->sendEmail($to, $subject, $body);
}
?>