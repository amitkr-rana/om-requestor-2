# Email Module - Quick Start Guide

## For Developers: Get Email Working in 5 Minutes

---

## Current Status

✓ Email module implemented and integrated
✓ Onboarding emails configured
✓ Logging system active
⚠ Requires PHPMailer for production use

---

## Quick Install (Production)

### 1. Install PHPMailer

```bash
cd C:\xampp\htdocs\om-requestor
composer require phpmailer/phpmailer
```

That's it! The email module will automatically detect and use PHPMailer.

---

## Test Email System

### Browser Test

Visit: `http://localhost/om-requestor/test/test_email.php?email=YOUR_EMAIL@example.com`

### Command Line Test

```bash
cd C:\xampp\htdocs\om-requestor
php test/test_email.php
```

---

## Check Email Logs

```bash
# View all logs
cat logs/email.log

# View recent logs
tail -20 logs/email.log

# Watch logs in real-time
tail -f logs/email.log

# Check for failures
grep "FAILED" logs/email.log
```

---

## Send Email Programmatically

### Method 1: User Onboarding Email (Automatic)

Automatically sent when admin creates user via `api/users.php`:

```php
// Already implemented! Just create a user with an email address.
// Email sent automatically if email is provided.
```

### Method 2: User Onboarding Email (Manual)

```php
require_once 'includes/email.php';
global $emailService;

$emailService->sendUserOnboardingEmail(
    'user@example.com',    // Email
    'John Doe',            // Full name
    'johndoe',             // Username
    'requestor',           // Role
    'Acme Corp',           // Organization
    $passwordHtml          // Password HTML (optional)
);
```

### Method 3: Custom Email

```php
require_once 'includes/email.php';
global $emailService;

$htmlBody = '<h1>Hello</h1><p>This is a test email.</p>';
$emailService->sendEmail('recipient@example.com', 'Subject', $htmlBody);
```

---

## Available Email Templates

1. **user_onboarding** - Welcome email for new users
2. **new_request** - Service request notification
3. **quotation_approval** - Quotation for approval
4. **approval_decision** - Approval/rejection notification
5. **work_completion** - Work completed notification

---

## Configuration

### Current Settings

```php
SMTP Host: smtp.hostinger.com
SMTP Port: 587
Username: admin@om-engineers.org
From: Om Engineers <admin@om-engineers.org>
```

### Change SMTP Provider

Edit `includes/config.php`:

```php
define('SMTP_HOST', 'smtp.gmail.com');
define('SMTP_PORT', 587);
define('SMTP_USERNAME', 'your@gmail.com');
define('SMTP_PASSWORD', 'your-app-password');
```

See `EMAIL_SETUP.md` for provider-specific configs.

---

## Troubleshooting

### Emails Not Sending?

1. **Check logs**: `cat logs/email.log`
2. **Verify SMTP credentials**: `includes/config.php`
3. **Test with test script**: `php test/test_email.php`
4. **Check PHP mail is configured**: `php -i | grep mail`

### Using Gmail?

1. Enable 2-factor authentication
2. Generate App Password
3. Use App Password, not regular password

### Emails Going to Spam?

1. Configure SPF record for your domain
2. Configure DKIM
3. Use verified sender domain
4. Check email content for spam triggers

---

## File Locations

| Component | Path |
|-----------|------|
| Email Module | `includes/email.php` |
| Configuration | `includes/config.php` |
| User API | `api/users.php` |
| Email Logs | `logs/email.log` |
| Test Script | `test/test_email.php` |
| Setup Guide | `docs/EMAIL_SETUP.md` |

---

## Common Tasks

### Add New Email Template

1. Create template method in `includes/email.php`:
   ```php
   private function getMyNewTemplate() {
       return '<html>...{{variable}}...</html>';
   }
   ```

2. Add to template array:
   ```php
   'my_new_template' => $this->getMyNewTemplate()
   ```

3. Create send method:
   ```php
   public function sendMyNewEmail($to, $data) {
       $html = $this->getEmailTemplate('my_new_template', $data);
       return $this->sendEmail($to, 'Subject', $html);
   }
   ```

### Rotate Log Files

```bash
# Archive old logs
mv logs/email.log logs/email.log.old

# Create new log file
touch logs/email.log
```

### Monitor Email Volume

```bash
# Count emails sent today
grep "$(date +%Y-%m-%d)" logs/email.log | wc -l

# Count successful emails
grep "SUCCESS" logs/email.log | wc -l

# Count failed emails
grep "FAILED" logs/email.log | wc -l
```

---

## Need More Help?

- **Full Documentation**: `docs/EMAIL_SETUP.md`
- **Implementation Details**: `docs/IMPLEMENTATION_SUMMARY.md`
- **Support Email**: admin@om-engineers.org

---

*Quick Start Guide v1.0 - October 4, 2025*
