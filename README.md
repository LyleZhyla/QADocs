# QA-Docs

QA-Docs is a modern PHP and MySQL document-control portal designed for the Quality Assurance Office and participating units of Tarlac Agricultural University. It turns paper routing into a centralized workflow for controlled references, editable template requests, review comments, approvals, version history, and Quality Manual monitoring.

## Included workflows

- Five-role access for Office Users, Document Control Coordinators (DCC), Document Control Officers (DCO), the QA Director, and System Administrators
- Searchable centralized document repository with status, confidentiality, and version history
- Document registration, secure file upload, DCC internal review, DCO technical review/endorsement, QA Director final approval, release, archiving, and audit trail
- Editable-template request and DCO release workflow
- Real-time Quality Manual section dashboard
- QA activities calendar for audits, reviews, training, and deadlines
- Fourteen filterable operational and compliance reports with Excel, PDF, Word, CSV, and print export
- User and role administration
- Responsive interface for desktop, tablet, and mobile browsers

## Requirements

- PHP 8.1 or newer with PDO MySQL and Fileinfo enabled
- MySQL 8+ or MariaDB 10.4+
- Apache (XAMPP is supported)

## Quick setup with XAMPP

1. Clone the repository into `C:\xampp\htdocs\QADocs`.
2. Start **Apache** and **MySQL** from the XAMPP Control Panel.
3. Open `http://localhost/QADocs`.
4. QA-Docs automatically detects MySQL on port `3306` or `3307`, creates its database, and loads the initial data on first use.
5. Sign in using an authorized seeded account, then change its initial password.

No guided installation step is required. The localhost-only installer remains available as a destructive recovery tool and must not be run against a database containing production data.

The development seed includes clearly labeled `DEMO-*` documents and connected users, revisions, approvals, workflow history, requests, activities, and audit events so every report type has presentation-ready sample records. Seeding is transactional and idempotent, and never replaces existing records.

## Initial administrator

The automatic first-run setup creates the seeded QA accounts. Their initial credentials must be supplied only to the authorized system owner and are not displayed on the sign-in page. Replace every initial password before production deployment.

## Configuration

The default configuration supports standard XAMPP (`root` with a blank local password) and automatically checks ports `3306` and `3307`. For a custom environment, set these environment variables before launching Apache:

```text
DB_HOST=127.0.0.1
DB_PORT=3306
DB_NAME=qadocs
DB_USER=root
DB_PASS=
AUTO_SETUP=1
APP_URL=http://localhost/QADocs
```

An example is included in `.env.example`. The application reads server environment variables directly and does not commit credentials.

## Manual database setup

If you prefer phpMyAdmin or the MySQL command line:

1. Create a database named `qadocs` with `utf8mb4_unicode_ci` collation.
2. Import `database/schema.sql`.
3. Ensure `storage/uploads` is writable by Apache.

## Security notes

- All database access uses PDO prepared statements.
- State-changing requests require CSRF tokens.
- Passwords are stored with PHP's password hashing API.
- Uploaded files are MIME-checked, renamed, and kept outside the public asset folders.
- Downloads are served through an authenticated controller.
- Final approval is enforced in the backend as a QA Director-only action; approved versions are locked and every status transition is recorded.
- Reports enforce office-level access for DCC and office users; Admin, DCO, and QA Director accounts may view all offices.
- Report exports require CSRF validation, neutralize spreadsheet formulas where applicable, and are recorded in the audit trail.
- Browser responses include anti-framing, MIME-sniffing, referrer, permissions, and HTTPS transport headers.
- The default sample credentials are for development only and must be replaced before deployment.

## Project structure

```text
app/          Authentication, database, helpers, and form actions
assets/       Responsive CSS and browser interactions
config/       Application configuration
database/     MySQL schema and initial reference data
storage/      Protected uploaded files and logs
views/        Layouts and role-aware application pages
index.php     Front controller
install.php   Local-only guided installer
download.php  Authenticated file delivery
```

