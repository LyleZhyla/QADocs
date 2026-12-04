# QA-Docs

QA-Docs is a modern PHP and MySQL document-control portal designed for the Quality Assurance Office and participating units of Tarlac Agricultural University. It turns paper routing into a centralized workflow for controlled references, editable template requests, review comments, approvals, version history, and Quality Manual monitoring.

## Included workflows

- Role-based access for administrators, Document Control Officers (DCO), Document Control Coordinators (DCC), and office users
- Searchable centralized document repository with status, confidentiality, and version history
- Document registration, secure file upload, revision upload, comments, review decisions, and audit trail
- Editable-template request and DCO release workflow
- Real-time Quality Manual section dashboard
- QA activities calendar for audits, reviews, training, and deadlines
- Filterable reports and analytics with print and CSV export
- User and role administration
- Responsive interface for desktop, tablet, and mobile browsers

## Requirements

- PHP 8.1 or newer with PDO MySQL and Fileinfo enabled
- MySQL 8+ or MariaDB 10.4+
- Apache (XAMPP is supported)

## Quick setup with XAMPP

1. Clone the repository into `C:\xampp\htdocs\QADocs`.
2. Start **Apache** and **MySQL** from the XAMPP Control Panel.
3. Open `http://localhost/QADocs/install.php`.
4. Select **Create database and sample data**.
5. Sign in at `http://localhost/QADocs`.

The guided installer is restricted to localhost. It recreates the QA-Docs tables, so do not run it against a database containing production data.

## Initial administrator

The installer creates a first-use Quality Assurance administrator account. Its credentials are supplied directly to the authorized system owner and are not displayed on the sign-in page. Replace the initial password before production deployment.

## Configuration

The default configuration matches this XAMPP installation (`root` with a blank local password on port `3307`). For a custom environment, set these environment variables before launching Apache:

```text
DB_HOST=127.0.0.1
DB_PORT=3307
DB_NAME=qadocs
DB_USER=root
DB_PASS=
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
- Reports enforce office-level access for DCC and office users; Admin and DCO accounts may view all offices.
- CSV report exports require CSRF validation, neutralize spreadsheet formulas, and are recorded in the audit trail.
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

