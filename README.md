---
title: 'Project Invoice'
summary: 'A project management and invoicing platform for service businesses.'
description: 'Enables organisations to manage clients, track projects through a defined workflow, generate professional PDF documents (quotes, invoices, receipts, delivery notes), and monitor payments and profitability — all scoped per organisation with role-based access control.'
tech:
    - PHP 8.2+
    - CodeIgniter 4
    - CodeIgniter Shield
    - MySQL
    - TCPDF
    - Bootstrap 5
    - AdminLTE 4
    - HTMX
    - Alpine.js
    - JavaScript
    - 'HTML & CSS'
live_url: 'https://invoice.munyira.co.ke/'
github_url: 'https://github.com/jmunyira1/Project_Invoice'
featured: false
active: true
---

Project Invoice

A web-based platform for service businesses to manage clients, track projects, generate professional documents, and
monitor payments — all in one place.

Built with multi-tenancy at its core, every organisation operates in a fully isolated environment with role-based access
for owners and team members.

✨ Key Features

    Client Management
    Maintain a directory of clients with contact details and address. Each client profile shows full project history, total work value across all projects, and a quick-create button for new projects.

    Project Workflow
    Projects move through a defined status pipeline: Draft → Quoted → Active → Completed → Cancelled. Each project tracks deliverables, internal costs, documents and payments in one place, with real-time financial summaries showing project value, total costs, gross profit and outstanding balance.

    Deliverables & Internal Costs
    Add client-facing line items (deliverables) with quantity and unit price — these feed directly into generated documents. Record internal project costs separately; these are private and never shown to clients, giving you accurate margin visibility on every project.

    Document Generation (PDF via TCPDF)
    Generate professional A4 PDF documents directly from a project — Quotes, Invoices, Receipts, Delivery Notes and Statements. Documents are auto-numbered per organisation (e.g. INV-2501-001), viewed inline in the browser, downloadable, and can be marked as sent.

    Document Templates
    Multiple styled templates available for PDF generation, each with a distinct look. Templates can be previewed with live sample data before being set as the organisation default. The organisation name, logo, contact details and currency are applied automatically to every document.

    Payment Tracking
    Record payments against a project or link them to a specific invoice. Supports M-Pesa (with transaction code), cash, bank transfer, cheque and card. The system always shows the outstanding balance on every project and document.

    Financial Dashboard
    A live overview of business performance — total revenue collected, outstanding balance on sent invoices, active project count, current month income, recent payment activity, and a list of unpaid invoices with overdue highlighting.

    Organisation Settings
    Owners can configure the organisation profile — name, email, phone, address, currency and logo. The uploaded logo appears automatically on all generated PDFs.

    Team Management
    Invite team members and assign them as Owner or Member. Owners have full system access including settings. Members can manage clients, projects, documents and payments but cannot access organisation configuration.

    Multi-tenancy
    Every record is scoped to an organisation. Middleware enforces tenant isolation on every request, so no data leaks between organisations.

---

## Running it on your computer

You need PHP 8.2 or newer (with the `intl`, `mbstring`, `mysqli`, `curl` and `gd` extensions), Composer, Node.js 22 or
newer, and MySQL or MariaDB. With XAMPP, start MySQL first.

```bash
composer install
npm install
npm run build
```

1. Create an empty database called `project_invoice`.
2. Copy the file `env` to `.env`, and fill in the settings at the top.
3. Create the tables and the demo account. The password is the `SEED_ADMIN_PASSWORD` in `.env`; if that is empty, one is
   made up and printed.

```bash
php spark migrate
php spark db:seed DatabaseSeeder
php spark serve --port 8000
```

Then open http://localhost:8000 and log in as `admin@demo.com`.

- **While changing the design**, run `composer dev` instead of `php spark serve`: pages reload as you save.
- **Emails** are written to `writable/logs` instead of being sent, as long as `email.protocol = log`.
- **Tests:** create a database called `project_invoice_test`, then run `composer test`.
- Always use `php spark migrate`, never with `--all`: that would also run Shield's own migration, which this project
  replaces.

## Moving a live site from the Laravel version

The CodeIgniter version uses the same database. `php spark migrate` recognises a database of the Laravel version and
converts it: everyone keeps their account and password, and clients, projects, documents and payments stay as they are.
People have to log in once more, because the login sessions are not carried over.

Try it on a copy of the database first. Then, on the server:

1. **Make a backup** of the database and of the old site's folder.
2. **Put the new code in place.** Run `composer install --no-dev --optimize-autoloader`. Run `npm run build` on your own
   computer and upload the folder `public/build` (it is not in git). The web server's document root stays `public`, and
   it must be able to write to `writable` and `public/uploads`. PHP needs the `mysqli` and `intl` extensions, which the
   Laravel version did not.
3. **Copy the uploaded files** from the old site:

   | From (Laravel)                      | To                                |
   |-------------------------------------|-----------------------------------|
   | `storage/app/public/logos`          | `public/uploads/logos`            |
   | `storage/app/private/project-files` | `writable/uploads/project-files`  |

4. **Create `.env`** from the file `env`: `CI_ENVIRONMENT = production`, the site's address, the same database as before,
   and your mail server (needed for "Forgot password?").
5. **Convert the database:** `php spark migrate`
6. **Log in and look around.** Open a project, and an invoice's PDF.
7. **Delete the old site's `storage/app/public/documents`.** It holds a copy of every PDF the Laravel version made. This
   version makes PDFs when they are asked for, so nothing uses the copies.

**To go back to Laravel**, run `php spark migrate:rollback -b 0` and put the old code back. Everything that was added or
changed in the meantime is kept, including new passwords.

