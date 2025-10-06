# Email Module Setup Guide

## Overview

The Om Engineers Vehicle Maintenance System includes a scalable email module that supports:

- User onboarding emails when admins create new accounts
- Quotation approval notifications
- Service request notifications
- Work completion notifications
- Comprehensive email logging
- Support for both PHPMailer (production) and PHP mail() (fallback)

## Current Configuration

### SMTP Settings

The email module is currently configured to use Hostinger SMTP. Settings are in `includes/config.php`:

```php
define('SMTP_HOST', 'smtp.hostinger.com');
define('SMTP_PORT', 587);
define('SMTP_USERNAME', 'admin@om-engineers.org');
define('SMTP_PASSWORD', 'Amit@31122001');
define('FROM_EMAIL', 'admin@om-engineers.org');
define('FROM_NAME', 'Om Engineers');
```

### Email Implementation

- **Location**: `C:\xampp\htdocs\om-requestor\includes\email.php`
- **Current Mode**: PHP mail() function (fallback mode)
- **Logging**: Emails are logged to `C:\xampp\htdocs\om-requestor\logs\email.log`

## Upgrading to PHPMailer (Recommended for Production)

For better reliability and scalability, install PHPMailer via Composer:

### Step 1: Install Composer

If you don't have Composer installed:
1. Download from https://getcomposer.org/download/
2. Run the installer
3. Add Composer to your system PATH

### Step 2: Install PHPMailer

Navigate to the project directory and run:

```bash
cd C:\xampp\htdocs\om-requestor
composer require phpmailer/phpmailer
```

This will:
- Create a `vendor` directory
- Download PHPMailer library
- Create `composer.json` and `composer.lock` files
- Automatically enable PHPMailer support in the email module

### Step 3: Update .gitignore

Add to your `.gitignore` file:

```
vendor/
composer.lock
```

Keep `composer.json` in version control.

### Step 4: Verify Installation

After installing PHPMailer, the email module will automatically detect and use it. Check the email logs to confirm:

```
[2025-10-04 10:30:15] To: user@example.com | Subject: Welcome to Om Engineers | Status: SUCCESS (PHPMailer)
```

## Email Module Features

### 1. User Onboarding Emails

When an admin creates a new user, an automatic welcome email is sent containing:
- Full name and username
- Organization name
- Role assignment
- Temporary password (if email provided)
- Login URL and dashboard link
- Security reminders
- Support contact information

**Implementation**: See `C:\xampp\htdocs\om-requestor\api\users.php` line 247-298

### 2. Email Templates

All email templates use responsive HTML design and include:
- Company branding
- Clear call-to-action buttons
- Important information highlighting
- Mobile-friendly layout

**Available Templates**:
- `user_onboarding` - New user welcome email
- `new_request` - Service request notification
- `quotation_approval` - Quotation for approval
- `approval_decision` - Approval/rejection notification
- `work_completion` - Work completed notification

### 3. Email Logging

All email attempts are logged with:
- Timestamp
- Recipient email
- Subject
- Status (SUCCESS/FAILED)
- Error message (if failed)
- Delivery method (PHPMailer or mail function)

**Log Location**: `C:\xampp\htdocs\om-requestor\logs\email.log`

**Example Log Entry**:
```
[2025-10-04 14:30:45] To: john@example.com | Subject: Welcome to Om Engineers | Status: SUCCESS (mail function)
```

### 4. Error Handling

The email module is designed to be non-blocking:
- If an email fails to send, user creation still succeeds
- Errors are logged but don't interrupt the workflow
- Administrators are informed via system logs

## Configuration for Different Email Providers

### Gmail SMTP

```php
define('SMTP_HOST', 'smtp.gmail.com');
define('SMTP_PORT', 587);
define('SMTP_USERNAME', 'your-email@gmail.com');
define('SMTP_PASSWORD', 'your-app-password'); // Use App Password, not regular password
define('FROM_EMAIL', 'your-email@gmail.com');
define('FROM_NAME', 'Om Engineers');
```

**Note**: Enable 2-factor authentication and create an App Password in Google Account settings.

### SendGrid SMTP

```php
define('SMTP_HOST', 'smtp.sendgrid.net');
define('SMTP_PORT', 587);
define('SMTP_USERNAME', 'apikey');
define('SMTP_PASSWORD', 'your-sendgrid-api-key');
define('FROM_EMAIL', 'verified-sender@yourdomain.com');
define('FROM_NAME', 'Om Engineers');
```

### AWS SES SMTP

```php
define('SMTP_HOST', 'email-smtp.us-east-1.amazonaws.com');
define('SMTP_PORT', 587);
define('SMTP_USERNAME', 'your-aws-smtp-username');
define('SMTP_PASSWORD', 'your-aws-smtp-password');
define('FROM_EMAIL', 'verified-email@yourdomain.com');
define('FROM_NAME', 'Om Engineers');
```

### Hostinger SMTP (Current)

```php
define('SMTP_HOST', 'smtp.hostinger.com');
define('SMTP_PORT', 587);
define('SMTP_USERNAME', 'admin@om-engineers.org');
define('SMTP_PASSWORD', 'your-password');
define('FROM_EMAIL', 'admin@om-engineers.org');
define('FROM_NAME', 'Om Engineers');
```

## Testing Email Functionality

### Manual Test Script

Create a test file at `C:\xampp\htdocs\om-requestor\test\test_email.php`:

```php
<?php
require_once '../includes/config.php';
require_once '../includes/database.php';
require_once '../includes/email.php';

// Test onboarding email
$result = $emailService->sendUserOnboardingEmail(
    'test@example.com',           // Recipient email
    'Test User',                   // Full name
    'testuser',                    // Username
    'requestor',                   // Role
    'Test Organization',           // Organization name
    '<tr><td>Password:</td><td><code>Test123!</code></td></tr>'  // Password HTML
);

echo $result ? "Email sent successfully!\n" : "Email failed to send.\n";
echo "Check logs at: C:\xampp\htdocs\om-requestor\logs\email.log\n";
?>
```

Run the test:
```bash
php test/test_email.php
```

### Testing via User Creation

1. Log in as an admin
2. Navigate to User Management
3. Click "Add User"
4. Fill in the form with a valid email address
5. Submit the form
6. Check the email inbox for the welcome email
7. Verify the email log at `logs/email.log`

## Security Considerations

### 1. Password Handling

**Current Implementation**: Temporary password is sent in the welcome email.

**Best Practice Recommendation**: For enhanced security, consider implementing:
- Password reset token instead of plain password
- Time-limited activation links
- Force password change on first login

### 2. Email Validation

- All email addresses are validated using `filter_var($email, FILTER_VALIDATE_EMAIL)`
- Email subjects are sanitized to prevent header injection attacks
- HTML content is properly escaped in templates

### 3. Sensitive Data

**Warning**: The current config.php contains the SMTP password in plain text. For production:

1. Move sensitive credentials to environment variables:
   ```php
   define('SMTP_PASSWORD', getenv('SMTP_PASSWORD'));
   ```

2. Create a `.env` file (add to .gitignore):
   ```
   SMTP_PASSWORD=your-password-here
   ```

3. Use a library like `vlucas/phpdotenv` to load environment variables

## Troubleshooting

### Emails Not Sending

1. **Check SMTP credentials**
   - Verify username and password in `includes/config.php`
   - Test SMTP connection using telnet or online tools

2. **Check email logs**
   ```bash
   tail -f C:\xampp\htdocs\om-requestor\logs\email.log
   ```

3. **Check PHP error logs**
   - Look in XAMPP error logs or PHP error log

4. **Test with a simple script**
   - Use the manual test script above
   - Try sending to different email addresses

### Emails Going to Spam

1. **Configure SPF record** for your domain
2. **Configure DKIM** signing (requires email provider support)
3. **Use a verified sender domain**
4. **Avoid spam trigger words** in subject and content
5. **Include unsubscribe option** (for bulk emails)

### PHPMailer Not Loading

1. **Verify Composer installation**:
   ```bash
   composer --version
   ```

2. **Check vendor directory exists**:
   ```bash
   ls vendor/phpmailer/phpmailer
   ```

3. **Verify autoloader is included**:
   - Check if `vendor/autoload.php` exists
   - The system automatically includes it when available

4. **Reinstall PHPMailer**:
   ```bash
   composer remove phpmailer/phpmailer
   composer require phpmailer/phpmailer
   ```

## Scaling for High Volume

For high-volume email sending (1000+ emails/day):

### 1. Email Queue System

Implement a queue system to send emails asynchronously:

```php
// Instead of sending immediately
$emailService->sendEmail($to, $subject, $body);

// Queue the email
$db->query("INSERT INTO email_queue (to_email, subject, body, created_at)
            VALUES (?, ?, ?, NOW())", [$to, $subject, $body]);
```

Create a cron job to process the queue:
```bash
*/5 * * * * php /path/to/process_email_queue.php
```

### 2. Use Email Service Provider

Consider using:
- **SendGrid** (40,000 free emails/month)
- **Amazon SES** (62,000 free emails/month for EC2)
- **Mailgun** (5,000 free emails/month)

### 3. Rate Limiting

Implement rate limiting to avoid hitting SMTP limits:

```php
// Example: Max 100 emails per hour
$recentEmails = $db->fetch("SELECT COUNT(*) as count FROM email_log
                            WHERE sent_at > DATE_SUB(NOW(), INTERVAL 1 HOUR)");
if ($recentEmails['count'] >= 100) {
    // Queue email instead of sending immediately
}
```

## API Reference

### EmailService Class Methods

#### sendEmail($to, $subject, $htmlBody, $textBody = '')
Send an email to a single recipient.

**Parameters**:
- `$to` (string): Recipient email address
- `$subject` (string): Email subject
- `$htmlBody` (string): HTML email body
- `$textBody` (string, optional): Plain text version

**Returns**: boolean - true on success, false on failure

#### sendUserOnboardingEmail($userEmail, $userName, $username, $role, $organizationName, $temporaryPassword)
Send a welcome email to a newly created user.

**Parameters**:
- `$userEmail` (string): User's email address
- `$userName` (string): User's full name
- `$username` (string): Login username
- `$role` (string): User's role (admin/approver/requestor)
- `$organizationName` (string): Organization name
- `$temporaryPassword` (string, optional): HTML for password display

**Returns**: boolean - true on success, false on failure

## Support

For technical support or questions about the email module:

- **Email**: admin@om-engineers.org
- **System Logs**: `C:\xampp\htdocs\om-requestor\logs\email.log`
- **Error Logs**: Check XAMPP/PHP error logs

## Version History

- **v1.0** (2025-10-04): Initial implementation with user onboarding emails
  - Basic email service with PHPMailer support
  - User onboarding email template
  - Email logging system
  - Integration with user creation flow
