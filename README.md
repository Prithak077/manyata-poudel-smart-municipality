# Smart Municipality – Online Municipality Service Portal (Nepal)

**Student:** Manyata Poudel
**Type:** Academic project – e-governance web application
**Stack:** Core PHP 8 · MySQL / MariaDB · Bootstrap 5 · HTML · CSS · JavaScript · XAMPP

Smart Municipality lets citizens of a Nepali municipality apply online for:

- a **birth certificate** (birth registration)
- a **death certificate** (death registration)
- a **recommendation letter** from the ward office

Citizens upload their documents and track each application. Municipality staff verify the documents, spot duplicate registrations, and approve or reject each application with a reason. Approved certificates can be downloaded as PDFs, and anyone can check online that a certificate is genuine.

Every page reads and writes real MySQL data. The project has no sample records or placeholder buttons.

---

## 1. Requirements

| Software | Version |
|---|---|
| XAMPP (Apache + PHP + MariaDB/MySQL) | XAMPP 8.x with **PHP 8.0 or newer** (tested on PHP 8.2.4, MariaDB 10.4.28) |
| A web browser | Chrome, Edge or Firefox (current versions) |

The project needs no Composer, npm or internet connection. Bootstrap and the icons are included in `assets/vendor/`.

## 2. Installation on XAMPP (step by step)

1. **Copy the project folder.** Put the `smart_municipality` folder inside `C:\xampp\htdocs\`, so you have `C:\xampp\htdocs\smart_municipality\index.php`.
2. **Start the servers.** Open the **XAMPP Control Panel** and click **Start** next to **Apache** and **MySQL**.
3. **Create the database.**
   1. Open <http://localhost/phpmyadmin>.
   2. Click the **Import** tab, then **Choose File**.
   3. Select `smart_municipality/database/smart_municipality.sql`, then click **Import** (at the bottom of the page).

   This creates the `smart_municipality` database, all 13 tables, the three services with their document lists, and the first administrator account.
4. **Open the portal** at <http://localhost/smart_municipality/>.

### Login for the first administrator

| Email | Password |
|---|---|
| `admin@smartmunicipality.gov.np` | `Admin@12345` |

Change this password after the first login under **My Profile → Change password**.

Citizens create their own accounts with **Register** on the home page.

### Database settings

`config/config.php` defaults to the standard XAMPP setup:

```php
DB_HOST = 127.0.0.1   DB_PORT = 3306   DB_USER = root   DB_PASS = (empty)   DB_NAME = smart_municipality
```

If your MySQL uses a different port or password, edit those lines in `config/config.php`.

### Troubleshooting

| Problem | Fix |
|---|---|
| MySQL will not start in XAMPP, or reports that port 3306 is busy | Another MySQL (for example the `MySQL80` Windows service) is using port 3306. Either stop that service (Windows **Services** app → MySQL80 → Stop), or change XAMPP's port: open XAMPP → MySQL **Config** → `my.ini`, set `port=3307`, then set `DB_PORT` to `3307` in `config/config.php`. |
| "Cannot connect to the database" | MySQL is not running, or the SQL file was not imported. Repeat steps 2 and 3. |
| Uploads fail for larger files | Each document must be 2 MB or less. The project's `.htaccess` raises PHP's limits automatically. |
| A 404 page appears on every link | The folder name must be `smart_municipality`. If you rename it, update the `ErrorDocument` line in `.htaccess`. |

---

## 3. Features

### Citizens
- Register with citizenship number, mobile number and address (all 77 districts are listed), and log in.
- Dashboard with application counts, alerts when the office needs documents, and the latest notifications.
- Apply for a birth certificate, death certificate or recommendation letter. Each service has its own form and its own document list.
- Upload documents (PDF, JPG or PNG, up to 2 MB each).
- See status, documents, the office's remarks and a full status history for each application.
- Re-upload rejected documents when the office asks for them.
- Download the approved certificate as a PDF.
- In-app notifications for every status change.
- Edit contact details and change the password.

### Administrators (municipality staff)
- Dashboard with counts by status, a work queue (oldest first, late items flagged) and recent decisions.
- Application list with search, filters (status, service, date range) and CSV export.
- Verify or reject each document, with a remark.
- Duplicate detection panel (described below).
- Decisions: start review, ask for documents, approve (issues a certificate number), or reject with a required reason.
- Manage citizens: search, deactivate or activate an account, and reset a password at the counter.
- Manage services: fee, processing days, open or closed, and which documents are required.
- Reports: monthly chart, status by service, approval rate, average days to decide, officer workload, and births/deaths by ward.
- The super admin can create other administrator accounts.

### Public (no login)
- Track an application by reference number. This shows only the status, never personal data.
- Verify a certificate by its number.

### Duplicate detection
1. When an application is submitted, a fingerprint (`duplicate_key`) is made from the fields that identify the event:
   - Birth: child's name, date of birth and mother's name.
   - Death: the deceased's citizenship number, or name and date of death.
   - Recommendation: citizen, type and purpose.

   A second open or approved application with the same fingerprint is **refused**, with the earlier reference number shown.
2. The admin page also lists **possible** duplicates:
   - the same date of birth with the same child or the same parents
   - the same deceased name or citizenship number
   - the same recommendation type from the same citizen within 30 days
   - **identical uploaded files**, matched by their SHA-256 hash

   Approval is blocked until the officer confirms they have checked them, and refused if the same event is already approved.

## 4. Security

| Area | How it is handled |
|---|---|
| SQL injection | Every query uses PDO prepared statements, with emulated prepares turned off. |
| Passwords | `password_hash()` / `password_verify()` (bcrypt), rehashed automatically when the algorithm changes. |
| Sessions | HttpOnly, SameSite=Lax cookies; strict mode; new session ID at login; logout after 30 minutes idle. |
| CSRF | A secret token on every POST form, checked with `hash_equals()`; logout is POST-only. |
| Roles | `require_login('citizen' / 'admin')` on every page; citizens can open only their own applications, files and certificates; only the super admin manages admins. |
| Brute force | 5 failed logins per email and IP lock the account for 15 minutes. The same message is shown for a wrong email or a wrong password. |
| XSS | All output is escaped with `htmlspecialchars()`. |
| Uploads | Extension whitelist; real type checked from the file contents (`finfo`, PDF header, image check); 2 MB limit; random file names; `uploads/` blocked by `.htaccess`; files served only through `download.php` after an ownership check. |
| Validation | HTML5 + JavaScript in the browser, and every rule checked again in PHP on the server. |
| Other | Security headers (X-Frame-Options, nosniff, Referrer-Policy); `config/`, `includes/`, `database/` blocked from the web; CSV export protected against formula injection. |

## 5. Folder structure

```
smart_municipality/
├── index.php              Home page (services, live statistics, tracking box)
├── register.php           Citizen registration
├── login.php / logout.php
├── track.php              Public application tracking
├── verify.php             Public certificate verification
├── certificate.php        Certificate PDF download (citizen / admin)
├── download.php           Protected document download
├── 404.php
├── citizen/               dashboard, apply, applications, view_application, notifications, profile
├── admin/                 dashboard, applications, view_application, citizens, services,
│                          reports, admins, notifications, profile
├── includes/
│   ├── bootstrap.php      Loaded by every page: config, session, headers, helpers
│   ├── functions.php      Database, output, CSRF, validation, notifications
│   ├── auth.php           Login, roles, lockout
│   ├── applications.php   Application logic, duplicate detection, status changes
│   ├── uploads.php        Secure file uploads
│   ├── pdf.php            Small PDF writer (no external library)
│   ├── certificate.php    Certificate layout
│   └── header/footer/sidebar/... page layout pieces
├── config/config.php      Database and municipality settings
├── assets/                css/style.css, js/app.js, img/logo.svg, vendor/ (Bootstrap 5, icons)
├── uploads/               Uploaded documents (not web-accessible)
├── database/smart_municipality.sql
├── docs/                  Project documentation (ER diagram, DFD, architecture, testing) + screenshots
└── tests/e2e.mjs          Automated end-to-end test (83 checks)
```

## 6. Running the automated tests (optional)

The tests need Node.js 18 or newer. They use a **fresh database**, because they create their own accounts and applications.

```
mysql -u root < database/smart_municipality.sql
node tests/e2e.mjs http://localhost/smart_municipality
```

Expected result: `83 passed, 0 failed`. Afterwards, import the SQL file again to start with a clean database.

## 7. Documentation

See **[docs/DOCUMENTATION.md](docs/DOCUMENTATION.md)** for the full academic documentation:

- system architecture
- ER diagram and data dictionary
- normalisation
- DFD levels 0 and 1
- application state diagram
- security design
- test cases and results
- screenshots

---

© Manyata Poudel. Academic project.
