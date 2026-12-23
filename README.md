---
title: 'Project Invoice'
summary: 'Invoicing, expenses and accounts for small service businesses.'
description: 'Runs the daily business of a small company: quotes, invoices, receipts and delivery notes as PDFs, sent by WhatsApp or email; payments, expenses, suppliers and the balance of M-Pesa, bank and cash; services that prepare their own monthly or yearly invoices; projects with their costs and profit; and reports for profit, debts and tax. Every organisation has its own records, with role-based access control.'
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

# Project Invoice

A web-based platform for small service businesses: invoice clients, keep track of what comes in and goes out, and see
what is left. It works on a computer and on a phone.

## What it does

**Selling**

- **Quotes, invoices, receipts, delivery notes and statements** as A4 PDFs in three designs, with your logo and numbers
  such as INV-2612-001. An invoice can belong to a project or stand on its own.
- **Sending:** share the PDF itself to WhatsApp, email or any other app, send a link or an email with the PDF, or print
  it. Reminders for unpaid invoices go by WhatsApp or email.
- **Products and services** with their price and what they cost you, so that each invoice shows you (not your client)
  what you make on it.
- **Repeat services**, such as hosting: the invoice for every month, quarter or year is prepared for you to check and
  send.
- **Projects** with deliverables, a payment plan, files and expenses, and the profit on each.

**Money**

- **Payments** in full, in parts or in advance, over one or several invoices, with receipts and refunds. Tax that a
  client kept back is recorded with its certificate.
- **Expenses**, paid at once, later or in parts, with a photo of the receipt. For a project, an invoice or the business
  itself, in shillings or in another currency. Rent, internet and the like come back by themselves.
- **Suppliers and freelancers**, how to pay them, and what you still owe them.
- **Accounts** for M-Pesa, bank and cash: every shilling in and out, transfers and their charges, money you put in or take
  out, and a check against the real balance.

**Knowing where you stand**

- **Dashboard:** the money you have, this month's profit, who owes you, what you owe, and a list of what needs doing.
- **Reports:** profit, money in and out, sales, who owes you, what you owe and a tax summary, each also as an Excel file.
  All records together can be downloaded as one Excel file too.
- **Kenyan tax:** KRA PINs, VAT and eTIMS numbers have their place, and VAT and eTIMS are off until you need them. The app
  sends nothing to KRA and does not work out what tax you owe.

**Records you can rely on:** a document that was sent and money that was recorded cannot be deleted, only cancelled with a
reason, so the numbers stay complete.

**People:** owners see everything. Members work with clients, projects, documents, payments and expenses, but do not see
accounts and reports and cannot change the organisation's settings. Every organisation only ever sees its own records.

## Running it on your computer

You need PHP 8.2 or newer (with the `intl`, `mbstring`, `mysqli`, `curl`, `gd` and `zip` extensions), Composer, Node.js 22
or newer, and MySQL or MariaDB. With XAMPP, start MySQL first.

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

## On a live site

- **Once a day**, let the server run `php spark app:daily`. It prepares the invoices of repeat services and adds expenses
  that come back. Opening the dashboard does the same, so without it things only wait until you log in. As a cron job:

  ```
  0 6 * * * cd /path/to/the/site && php spark app:daily
  ```

- **Emails** with invoices and reminders need your mail server in `.env`: see the lines about email in the file `env`.
- **Backups:** these are your business records. Regularly copy the database and the folders `writable/uploads` (receipts
  and project files) and `public/uploads` (logos) to another place.
- **Dates** follow Kenyan time. For another country, set `app.appTimezone` in `.env`.

## Moving a live site from the Laravel version

The CodeIgniter version uses the same database. `php spark migrate` recognises a database of the Laravel version and
converts it. Everyone keeps their account and password, but has to log in once more. Clients, projects and documents stay
as they are, and the costs of a project become expenses.

Three mistakes of the Laravel version are corrected, so **some figures change**: money given back counted as income, a
payment recorded without choosing its invoice left that invoice unpaid, and an invoice could be paid more than its total.

Try it on a copy of the database first. Then, on the server:

1. **Make a backup** of the database and of the old site's folder.
2. **Put the new code in place.** Run `composer install --no-dev --optimize-autoloader`. Run `npm run build` on your own
   computer and upload the folder `public/build` (it is not in git). The web server's document root stays `public`, and
   it must be able to write to `writable` and `public/uploads`. PHP needs the `mysqli`, `intl` and `zip` extensions, which
   the Laravel version did not.
3. **Copy the uploaded files** from the old site:

   | From (Laravel)                      | To                                |
   |-------------------------------------|-----------------------------------|
   | `storage/app/public/logos`          | `public/uploads/logos`            |
   | `storage/app/private/project-files` | `writable/uploads/project-files`  |

4. **Create `.env`** from the file `env`: `CI_ENVIRONMENT = production`, the site's address, the same database as before,
   and your mail server.
5. **Convert the database:** `php spark migrate`
6. **Log in and look around.** Open a project, and an invoice's PDF.
7. **Fill in what is new:** how much is in M-Pesa, the bank and cash today, how clients can pay you (both under Accounts),
   and how many days they have to pay (in Settings). The accounts count from that day on.
8. **Set up the daily job** described above.
9. **Delete the old site's `storage/app/public/documents`.** It holds a copy of every PDF the Laravel version made. This
   version makes PDFs when they are asked for, so nothing uses the copies.

**To go back to Laravel** soon after, restore the backup and the old code. Later on, make a new backup, run
`php spark migrate:rollback -b 0` and put the old code back. This keeps the clients, projects, documents, payments and
passwords of the meantime, but **loses what Laravel has no place for**: accounts, suppliers, products, repeat services,
expenses without a project, and everything that was cancelled. Documents and payments without a project are put in one
called "Sales without a project".
