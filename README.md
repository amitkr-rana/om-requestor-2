# Om Engineers - Vehicle Maintenance Management Platform

A multi-tenant web application that streamlines vehicle service requests, quotation lifecycles, approvals, inventory, and billing for Om Engineers and partner organizations.

## Highlights
- **Role-driven workflows** for `admin`, `requestor`, and `approver` personas with tailored dashboards in `dashboard/`.
- **Quotation orchestration** via `dashboard/quotation_creator.php` and `dashboard/quotation_manager.php`, including advanced status tracking (`pending`, `sent`, `repair_in_progress`, `bill_generated`, `paid`, etc.).
- **Inventory operations** managed through `dashboard/inventory_manager.php` with direct database integration.
- **Financial visibility** covering billing (`api/billing_new.php`) and reporting dashboards with PDF export powered by `reports/pdf_generator.php`.
- **Security-enabled foundation** with CSRF tokens, password hashing, and activity logging in `includes/functions.php`.

## Role Matrix
| Role | Primary Screens | Capabilities |
| --- | --- | --- |
| Admin | `dashboard/admin_new.php`, `dashboard/users.php`, `dashboard/inventory_manager.php` | Manage organizations, users, quotations, inventory, billing, and system reports. |
| Requestor | `dashboard/quotation_manager.php`, `dashboard/vehicles_requestor.php` | Register vehicles, log service requests, review quotation outcomes. |
| Approver | `dashboard/approver.php` | Examine quotations, make approval decisions (single/bulk), provide notes. |

## Architecture Overview
- **Presentation layer** served from PHP views under `dashboard/` with responsive styles in `assets/css/` and Material-inspired UX.
- **AJAX-first interactions** orchestrated via `assets/js/main.js`, invoking JSON endpoints inside `api/`.
- **Data access** abstracted through PDO helpers defined in `includes/database.php` and reused by feature modules.
- **Auditability** ensured with logging helpers (`logQuotationHistory()`, `logUserActivity()`, `logInventoryTransaction()`) centralised in `includes/functions.php`.

## Technology Stack
- **Backend**: PHP 8.0+ (uses `str_starts_with()` and other PHP 8 features) with PDO
- **Database**: MySQL 8.x
- **Frontend**: HTML5, CSS (Material Design 3 themed), vanilla JavaScript
- **Exports**: Custom PDF/HTML generation in `reports/pdf_generator.php`
- **Email**: Lightweight SMTP integration in `includes/email.php` (PHP `mail()` wrapper)

## Project Layout
```
om-requestor/
├── index.php
├── api/
│   ├── auth.php
│   ├── users.php
│   ├── quotations_new.php
│   ├── quotation_creator.php
│   ├── billing_new.php
│   └── ...
├── assets/
│   ├── css/
│   ├── js/
│   └── image/
├── dashboard/
│   ├── admin_new.php
│   ├── approver.php
│   ├── quotation_manager.php
│   ├── quotation_creator.php
│   ├── inventory_manager.php
│   ├── reports_dashboard.php
│   └── ...
├── database/
│   ├── new_schema.sql
│   ├── quotation_creator_updates.sql
│   └── ...
├── includes/
│   ├── config.php
│   ├── database.php
│   ├── functions.php
│   ├── email.php
│   └── quotation_pdf.php
├── reports/
│   └── pdf_generator.php
└── README.md
```

## Getting Started

### Prerequisites
- **PHP 8.0+** with PDO-MySQL extension
- **MySQL 8.0+** (or compatible MariaDB 10.4+)
- **Web server** (Apache, Nginx, or PHP built-in server)
- **SMTP credentials** for outbound email notifications (optional in development)

### Installation
1. **Clone the repository**
   ```bash
   git clone <repository-url>
   cd om-requestor
   ```
2. **Create a copy of `includes/config.php` for local use** (recommend storing credentials in environment variables and loading them within this file instead of hardcoding secrets).
3. **Install PHP dependencies** (no Composer packages are required; all dependencies are included).

### Database Setup
- **Initial bootstrap**
  ```bash
  mysql -u <username> -p <database_name> < database/new_schema.sql
  ```
- **Apply optional feature scripts** in `database/` (e.g. `quotation_creator_updates.sql`, `standalone_quotations_update.sql`) when enabling newer modules.
- Update admin/requestor/approver seed records as needed for your environment.

### Configuration
- **Database credentials**: Set `DB_HOST`, `DB_NAME`, `DB_USER`, `DB_PASS` inside `includes/config.php` or load them from environment variables.
- **SMTP settings**: Configure `SMTP_HOST`, `SMTP_PORT`, `SMTP_USERNAME`, `SMTP_PASSWORD`, `FROM_EMAIL`, and `FROM_NAME` for notification delivery.
- **Session & app settings**: Adjust `SESSION_LIFETIME`, timezone, and pagination constants as required.

### Running Locally
- Using PHP built-in server (for quick testing):
  ```bash
  php -S 127.0.0.1:8000 -t c:\xampp\htdocs\om-requestor
  ```
- With Apache/XAMPP: symlink or copy the repository under the web root (e.g. `c:/xampp/htdocs/om-requestor`) and browse to `http://localhost/om-requestor/`.

## Operational Notes
- **Quotation lifecycle**: The new schema stores records in `quotations_new` and associated tables; legacy tables remain for backward compatibility.
- **Inventory integration**: Inventory allocations log movements through `inventory_transactions` while keeping running balances in `inventory.current_stock`.
- **PDF exports**: `reports/pdf_generator.php` produces printable quotations and reports leveraging HTML templates.
- **Dark mode support**: `assets/js/theme-detection.js` manages theme persistence across pages.

## Security Considerations
- **Built-in protections**: CSRF tokens via `csrfField()` and password hashing via `password_hash()`/`password_verify()` are already enforced.
- **Secrets management**: Avoid committing actual SMTP or database passwords; inject them via environment variables or web-server level configuration.
- **HTTPS & headers**: Enforce HTTPS in production and set security headers (HSTS, CSP, X-Frame-Options) at the web server layer.
- **Session hardening**: Consider enabling `session.cookie_secure`, `session.cookie_httponly`, and shorter lifetimes for high-security deployments.
- **Audit logging**: Review entries generated by `logUserActivity()` and `logQuotationHistory()` for compliance and monitoring.

## Maintenance & Extensibility
- **Extending roles**: Update permission checks in `includes/functions.php`, add dashboards under `dashboard/`, and expand enumerations in the database.
- **Automations**: Cron jobs or background workers can invoke APIs (e.g. for reminders) using `api/` endpoints with authenticated sessions.
- **Testing**: Integrate unit or feature tests (PHPUnit/Playwright) as future enhancements; currently manual regression is required.

## Deployment Checklist
- **Credentials rotated** and stored securely (no plaintext in `includes/config.php`).
- **Error reporting disabled** (`display_errors = 0`) outside development.
- **HTTPS enforced** with valid certificates.
- **Database migrations executed** in sequence across environments.
- **Backups scheduled** for both database and uploaded assets.

## Support & Contact
- Email: `admin@om-engineers.org`
- Organization: Om Engineers / Sammaan Foundation