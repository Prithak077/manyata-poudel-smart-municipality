# Smart Municipality – Online Municipality Service Portal

**Project documentation**

| | |
|---|---|
| **Student** | Manyata Poudel |
| **Project** | Smart Municipality – Online Municipality Service Portal (Nepal) |
| **Technology** | Core PHP 8, MySQL/MariaDB, Bootstrap 5, HTML5, CSS3, JavaScript |
| **Environment** | XAMPP (Apache 2.4, PHP 8.2, MariaDB 10.4) on Windows |

---

## Contents

1. [Introduction](#1-introduction)
2. [Requirements](#2-requirements)
3. [System architecture](#3-system-architecture)
4. [Database design](#4-database-design)
5. [Data flow diagrams](#5-data-flow-diagrams)
6. [Application workflow](#6-application-workflow)
7. [Module description](#7-module-description)
8. [Security design](#8-security-design)
9. [Testing](#9-testing)
10. [Screenshots](#10-screenshots)
11. [Limitations and future work](#11-limitations-and-future-work)
12. [Conclusion](#12-conclusion)

---

## 1. Introduction

### 1.1 Background

In most Nepali municipalities, a citizen who needs a birth certificate, a death certificate or a recommendation letter has to visit the ward office in person, often more than once:

1. to collect the form
2. to submit it with photocopies
3. to come back when a document is missing
4. to collect the certificate

Applications are kept on paper, so it is hard to find out what happened to one, hard to notice when the same birth or death is registered twice, and hard for the office to report how much work it handles.

### 1.2 Objectives

1. Let citizens register and apply online for birth registration, death registration and ward recommendation letters.
2. Let citizens upload supporting documents and follow their application without visiting the office.
3. Give municipality staff one place to verify documents, ask for missing ones, and approve or reject applications with a recorded reason.
4. Detect duplicate registrations automatically.
5. Issue a downloadable certificate that anyone can verify online.
6. Keep a full history of every decision, and produce reports from live data.
7. Protect citizens' personal data with secure authentication, role-based access and safe file handling.

### 1.3 Scope

| In scope | Out of scope |
|---|---|
| Citizen and admin roles, registration, login | Online payment of fees (fees are paid at the counter) |
| Birth, death and recommendation-letter applications | Integration with the national Vital Event Registration system |
| Document upload, verification, re-submission | Bikram Sambat (BS) calendar conversion (dates are in AD) |
| Duplicate detection, approval/rejection with reasons | SMS and email delivery (notifications are in-app) |
| In-app notifications, PDF certificates, public verification | Nepali-language interface |
| Reports and CSV export | |

---

## 2. Requirements

### 2.1 Functional requirements

| ID | Requirement |
|---|---|
| FR-01 | A citizen can register with name, gender, date of birth, citizenship number, mobile number, address, email and password. |
| FR-02 | Citizens and administrators can log in and log out. Each role sees only its own area. |
| FR-03 | A citizen can apply for a birth certificate, a death certificate or a recommendation letter, filling in a form specific to the service. |
| FR-04 | A citizen must upload every document the service marks as required (PDF, JPG or PNG, ≤ 2 MB). |
| FR-05 | Each application gets a unique reference number, and its status can be tracked by the citizen and publicly. |
| FR-06 | An administrator can view, search, filter and export applications. |
| FR-07 | An administrator can verify or reject each document, giving a remark for a rejection. |
| FR-08 | An administrator can ask the citizen for documents. The citizen can then upload replacements, which sends the application back for verification. |
| FR-09 | An administrator can approve an application only when every document is verified. Approval issues a certificate number. |
| FR-10 | An administrator can reject an application only with a written reason, which the citizen sees. |
| FR-11 | The system refuses a second application for the same event, and warns the administrator about possible duplicates. |
| FR-12 | Every status change is stored with time, user and remarks, and shown as a timeline. |
| FR-13 | The citizen receives a notification for every status change; administrators receive one for every new or re-submitted application. |
| FR-14 | The citizen (and the admin) can download the approved certificate as a PDF. |
| FR-15 | Anyone can check whether a certificate number is genuine. |
| FR-16 | Administrators can manage citizens (activate, deactivate, reset password), services (fee, time, open or closed, required documents) and, for the super admin, administrator accounts. |
| FR-17 | Administrators can view reports: monthly applications, status by service, approval rate, average decision time, officer workload, and births/deaths by ward. |

### 2.2 Non-functional requirements

| Category | Requirement |
|---|---|
| Security | Prepared statements, hashed passwords, CSRF tokens, session protection, role checks, safe uploads (Section 8). |
| Usability | Clear forms with inline validation messages, a responsive layout for phones, and accessible labels and focus states. |
| Reliability | Database transactions for multi-table writes; uploaded files are removed again if a transaction fails. |
| Performance | Indexed columns for every search and join; paginated lists. |
| Portability | Runs on a default XAMPP installation with no extra libraries or internet connection. |
| Maintainability | Shared logic in `includes/`, settings in `config/config.php`, and comments explaining each part. |

---

## 3. System architecture

### 3.1 Three-tier architecture

The application follows a **three-tier architecture**: presentation, application logic and data.

```mermaid
flowchart TB
    subgraph Client["Presentation tier – web browser"]
        B["HTML5 + Bootstrap 5 pages<br/>CSS (style.css) · JavaScript (app.js)<br/>client-side validation"]
    end
    subgraph Server["Application tier – Apache + PHP 8 (XAMPP)"]
        direction TB
        P["Page controllers<br/>index · register · login · track · verify<br/>citizen/* · admin/*"]
        I["Shared modules (includes/)<br/>bootstrap · auth · functions · applications<br/>uploads · pdf · certificate"]
        D["Protected endpoints<br/>download.php · certificate.php"]
        P --> I
        D --> I
    end
    subgraph Data["Data tier"]
        M[("MySQL / MariaDB<br/>smart_municipality<br/>13 tables")]
        F[("uploads/ folder<br/>random file names<br/>blocked from the web")]
    end
    B -- "HTTP request (GET/POST, multipart uploads)" --> P
    B -- "document / certificate request" --> D
    P -- "HTML response" --> B
    D -- "file stream / PDF" --> B
    I -- "PDO prepared statements" --> M
    I -- "move_uploaded_file / readfile" --> F
```

### 3.2 Request life cycle

Every page begins with `require 'includes/bootstrap.php'`, which:

1. loads `config/config.php` (database, municipality details, upload rules)
2. sends security headers
3. starts a hardened session and applies the 30-minute idle timeout
4. loads the helper modules

The page then:

1. calls `require_login('citizen')` or `require_login('admin')` if it is protected
2. checks the CSRF token on POST
3. validates the input
4. writes to the database inside a transaction
5. sets a flash message and redirects (Post/Redirect/Get), or renders HTML between `includes/header.php` and `includes/footer.php`

### 3.3 Folder structure

| Folder / file | Purpose |
|---|---|
| `index.php`, `register.php`, `login.php`, `logout.php`, `track.php`, `verify.php`, `404.php` | Public pages |
| `citizen/` | Citizen area: dashboard, apply, applications, application details, notifications, profile |
| `admin/` | Admin area: dashboard, applications, review, citizens, services, reports, administrators, notifications, profile |
| `download.php`, `certificate.php` | Protected file and PDF delivery |
| `includes/` | Shared PHP modules and layout pieces (blocked from direct web access) |
| `config/config.php` | Settings (blocked from the web) |
| `assets/` | CSS, JavaScript, logo, Bootstrap 5 and Bootstrap Icons (stored locally) |
| `uploads/` | Uploaded documents (blocked from the web) |
| `database/smart_municipality.sql` | Schema and setup data |
| `docs/`, `tests/` | Documentation and automated tests |

### 3.4 Technology choices

| Technology | Reason |
|---|---|
| Core PHP 8 (no framework) | Required by the brief. Every mechanism (routing, sessions, validation) is visible and explainable. |
| PDO (MySQL driver) | Prepared statements with real server-side binding, and exceptions on errors. |
| MySQL / MariaDB (InnoDB) | Foreign keys, transactions and ENUM types for status values. |
| Bootstrap 5 | Responsive grid and accessible components, styled into a blue-and-white government theme. |
| Own PDF writer (`includes/pdf.php`) | Produces real PDF certificates with no Composer packages or PHP extensions, so it works on any XAMPP. |

---

## 4. Database design

### 4.1 Entity-relationship diagram

```mermaid
erDiagram
    USERS ||--o| CITIZENS : "has profile"
    USERS ||--o| ADMINISTRATORS : "has profile"
    USERS ||--o{ NOTIFICATIONS : receives
    USERS ||--o{ STATUS_HISTORY : "changes status"
    CITIZENS ||--o{ APPLICATIONS : submits
    SERVICES ||--o{ APPLICATIONS : "is requested in"
    SERVICES ||--o{ DOCUMENT_TYPES : requires
    ADMINISTRATORS ||--o{ APPLICATIONS : processes
    ADMINISTRATORS ||--o{ DOCUMENTS : verifies
    APPLICATIONS ||--o{ DOCUMENTS : has
    DOCUMENT_TYPES ||--o{ DOCUMENTS : classifies
    APPLICATIONS ||--o{ STATUS_HISTORY : "has history"
    APPLICATIONS ||--o| BIRTH_DETAILS : "details (birth)"
    APPLICATIONS ||--o| DEATH_DETAILS : "details (death)"
    APPLICATIONS ||--o| RECOMMENDATION_DETAILS : "details (recommendation)"

    USERS {
        int id PK
        varchar email UK
        varchar password_hash
        enum role "citizen | admin"
        tinyint is_active
        datetime last_login_at
    }
    CITIZENS {
        int id PK
        int user_id FK, UK
        varchar full_name
        enum gender
        date date_of_birth
        varchar phone UK
        varchar citizenship_no UK
        varchar district
        varchar municipality
        tinyint ward_no
        varchar tole
    }
    ADMINISTRATORS {
        int id PK
        int user_id FK, UK
        varchar full_name
        varchar designation
        varchar phone
        tinyint is_super
    }
    SERVICES {
        int id PK
        varchar code UK
        varchar name
        text description
        decimal fee
        tinyint processing_days
        tinyint is_active
    }
    DOCUMENT_TYPES {
        int id PK
        int service_id FK
        varchar name
        tinyint is_required
        tinyint is_active
    }
    APPLICATIONS {
        int id PK
        varchar reference_no UK
        int citizen_id FK
        int service_id FK
        enum status
        char duplicate_key
        text admin_remarks
        text rejection_reason
        varchar certificate_no UK
        int processed_by FK
        datetime submitted_at
        datetime decided_at
    }
    BIRTH_DETAILS {
        int application_id PK, FK
        varchar child_name
        date date_of_birth
        varchar father_name
        varchar mother_name
        tinyint ward_no
    }
    DEATH_DETAILS {
        int application_id PK, FK
        varchar deceased_name
        varchar deceased_citizenship_no
        date date_of_death
        varchar cause_of_death
        tinyint ward_no
    }
    RECOMMENDATION_DETAILS {
        int application_id PK, FK
        varchar recommendation_type
        varchar purpose
        varchar addressed_to
        text details
    }
    DOCUMENTS {
        int id PK
        int application_id FK
        int document_type_id FK
        varchar stored_name UK
        varchar mime_type
        int file_size
        char sha256
        enum status "pending | verified | rejected"
        varchar remarks
        int verified_by FK
    }
    STATUS_HISTORY {
        int id PK
        int application_id FK
        varchar old_status
        varchar new_status
        text remarks
        int changed_by FK
        datetime changed_at
    }
    NOTIFICATIONS {
        int id PK
        int user_id FK
        varchar title
        text message
        varchar link
        tinyint is_read
    }
```

`login_attempts` (email, IP address, time) stands alone. It is used only to slow down password guessing.

### 4.2 Data dictionary

| Table | Purpose | Key constraints |
|---|---|---|
| `users` | One login account per person; `role` decides the profile table | PK `id`; UNIQUE `email` |
| `citizens` | Personal details of a registered citizen | FK `user_id → users` (CASCADE); UNIQUE `user_id`, `phone`, `citizenship_no` |
| `administrators` | Municipality staff; `is_super` may manage admins | FK `user_id → users`; UNIQUE `user_id` |
| `services` | Birth, death and recommendation services with fee and processing days | UNIQUE `code` |
| `document_types` | Documents each service asks for, required or optional | FK `service_id → services` |
| `applications` | One row per request: status, remarks, decision, certificate | UNIQUE `reference_no`, `certificate_no`; FK `citizen_id`, `service_id` (RESTRICT), `processed_by` (SET NULL); INDEX `status`, `duplicate_key`, `submitted_at` |
| `birth_details` / `death_details` / `recommendation_details` | Service-specific fields (1:1 with `applications`) | PK = FK `application_id` (CASCADE) |
| `documents` | Uploaded files: random stored name, MIME type, size, SHA-256, verification status | FK `application_id` (CASCADE), `document_type_id`, `verified_by`; INDEX `sha256` |
| `status_history` | Every status change with user, time and remarks | FK `application_id` (CASCADE), `changed_by` |
| `notifications` | In-app messages | FK `user_id` (CASCADE); INDEX (`user_id`, `is_read`) |
| `login_attempts` | Failed logins for lockout | INDEX (`email`, `ip_address`, `attempted_at`) |

### 4.3 Normalisation

- **1NF.** Every column holds one atomic value:
  - Documents are separate rows in `documents`, not a list inside `applications`.
  - Status changes are separate rows in `status_history`.
- **2NF.** Every table has a single-column surrogate key, so no attribute depends on part of a key.
- **3NF.** No column depends on another non-key column:
  - Citizen and administrator details live in their own tables, linked to `users` by `user_id`, instead of being repeated in `users` or `applications`.
  - Service name, fee and processing days live in `services`, not in each application.
  - Document requirements live in `document_types`.
  - Fields that apply to only one service are in separate 1:1 detail tables, instead of many nullable columns in `applications`.
- **Deliberate redundancy.** `applications.duplicate_key` can be derived from the detail tables. It is stored, and indexed, so that duplicate checks are a fast single lookup.

---

## 5. Data flow diagrams

### 5.1 DFD level 0 (context diagram)

```mermaid
flowchart LR
    C["Citizen"]
    A["Administrator<br/>(municipality staff)"]
    P["Public / third party<br/>(bank, school, office)"]
    S(("0<br/>Smart Municipality<br/>Portal"))
    C -- "registration details, login,<br/>application forms, documents,<br/>re-uploaded documents" --> S
    S -- "reference number, status,<br/>notifications, remarks,<br/>certificate PDF" --> C
    A -- "login, document verification,<br/>decisions and reasons,<br/>service settings, account actions" --> S
    S -- "application queue, documents,<br/>duplicate warnings, reports, CSV" --> A
    P -- "reference number,<br/>certificate number" --> S
    S -- "application status,<br/>certificate validity" --> P
```

### 5.2 DFD level 1

For readability the level 1 diagram is drawn in two parts: the citizen side and the administrator side. Both parts use the same processes and data stores.

**Level 1 (a) – citizen and public side**

```mermaid
flowchart LR
    C["Citizen"]
    P["Public"]
    P1(("1.0<br/>Authenticate"))
    P2(("2.0<br/>Submit<br/>application"))
    P4(("4.0<br/>Track &<br/>notify"))
    P5(("5.0<br/>Issue / verify<br/>certificate"))
    D1[("D1 users, citizens")]
    D7[("D7 login_attempts")]
    D2[("D2 services, document_types")]
    D3[("D3 applications + details")]
    D4[("D4 documents + files")]
    D5[("D5 status_history")]
    D6[("D6 notifications")]

    C -- "registration, credentials" --> P1
    P1 --> D1
    P1 --> D7
    C -- "form data, documents" --> P2
    D2 -- "required documents" --> P2
    P2 -- "application, duplicate_key" --> D3
    P2 -- "files, SHA-256" --> D4
    P2 -- "history, notices" --> D5
    D5 --> P4
    D6 --> P4
    P4 -- "status, timeline, notifications" --> C
    P -- "reference no." --> P4
    D3 -- "approved application" --> P5
    P5 -- "certificate PDF" --> C
    P -- "certificate no." --> P5
    P5 -- "valid / not valid" --> P
```

**Level 1 (b) – administrator side**

```mermaid
flowchart LR
    A["Administrator"]
    P1(("1.0<br/>Authenticate"))
    P3(("3.0<br/>Verify documents<br/>& decide"))
    P6(("6.0<br/>Reports &<br/>administration"))
    D1[("D1 users, citizens, administrators")]
    D2[("D2 services, document_types")]
    D3[("D3 applications + details")]
    D4[("D4 documents + files")]
    D5[("D5 status_history")]
    D6[("D6 notifications")]

    A -- "credentials" --> P1
    P1 --> D1
    A -- "verify / reject, decision, reason" --> P3
    D3 -- "application, possible duplicates" --> P3
    D4 -- "documents" --> P3
    P3 -- "status, certificate no." --> D3
    P3 -- "document status" --> D4
    P3 -- "history entry" --> D5
    P3 -- "notice to citizen" --> D6
    A -- "settings, account actions" --> P6
    P6 --> D1
    P6 --> D2
    D3 -- "statistics" --> P6
    P6 -- "reports, CSV" --> A
```

---

## 6. Application workflow

### 6.1 Status state diagram

```mermaid
stateDiagram-v2
    [*] --> pending : citizen submits (duplicate check passed)
    pending --> under_review : admin verifies a document or starts review
    pending --> documents_required : admin asks for documents
    under_review --> documents_required : admin asks for documents (rejected document or note)
    documents_required --> pending : citizen uploads replacements
    documents_required --> under_review : admin resumes review
    pending --> approved : all documents verified
    under_review --> approved : all documents verified + duplicates checked
    pending --> rejected : reason required
    under_review --> rejected : reason required
    documents_required --> rejected : reason required
    approved --> [*] : certificate issued
    rejected --> [*]
```

The allowed transitions are enforced on the server by `allowed_admin_transitions()` in `includes/applications.php`. An approved or rejected application cannot change status again.

### 6.2 Sequence: apply, verify, approve

```mermaid
sequenceDiagram
    actor C as Citizen
    participant W as PHP pages
    participant DB as MySQL
    actor A as Administrator
    C->>W: POST apply.php (form + files + CSRF token)
    W->>W: validate fields, check file type/size
    W->>DB: look up duplicate_key
    W->>DB: transaction: insert application, details, documents, history, notifications
    W-->>C: redirect: "Submitted. Reference SM-BIR-…"
    A->>W: open view_application.php
    W->>DB: load application, documents, possible duplicates
    A->>W: verify / reject each document
    W->>DB: update documents, status → under_review
    A->>W: decision = approved
    W->>W: all documents verified? duplicates confirmed?
    W->>DB: status = approved, certificate_no, decided_at, history, notification
    C->>W: GET certificate.php?id=…
    W->>W: owner check, build PDF
    W-->>C: certificate PDF
```

### 6.3 Duplicate detection algorithm

1. **On submission**, `duplicate_key()` builds an SHA-1 fingerprint from the fields that identify the event:

   | Service | Fingerprint fields |
   |---|---|
   | Birth | normalised child name + date of birth + normalised mother's name |
   | Death | citizenship number of the deceased; if that is empty, normalised name + date of death |
   | Recommendation | citizen ID + type + normalised purpose |

   Normalised means lower-cased, with repeated spaces collapsed. If an application with the same key exists and is not rejected, the submission is refused, and the earlier reference number is shown.
2. **On review**, `find_possible_duplicates()` lists softer matches for the officer:
   - the same fingerprint, including rejected applications
   - a birth with the same date of birth and the same child name or the same parents
   - a death with the same deceased name or citizenship number
   - a recommendation of the same type from the same citizen within 30 days
   - any application containing a file with the **same SHA-256 hash** as one of this application's files
3. **On approval**:
   - If an application for the same event is already approved, approval is refused.
   - If there are only possible duplicates, the officer must tick "I have checked the possible duplicates".

---

## 7. Module description

| Module | Pages | Description |
|---|---|---|
| Public | `index.php`, `track.php`, `verify.php` | Live statistics, list of services with fees and documents, tracking by reference number (status only, no personal data), certificate verification. |
| Authentication | `register.php`, `login.php`, `logout.php`, `includes/auth.php` | Registration with server-side validation and uniqueness checks; login with lockout; role-based redirect; POST-only logout. |
| Citizen dashboard | `citizen/dashboard.php` | Counts by status, alerts for requested documents, recent applications, latest notifications, quick-apply links. |
| Apply | `citizen/apply.php` | Service selection, service-specific forms, required-document uploads, duplicate check, transactional save. |
| My applications | `citizen/applications.php`, `citizen/view_application.php` | Filterable list; details, documents, office remarks, timeline; re-upload form; certificate download. |
| Admin dashboard | `admin/dashboard.php` | KPIs, oldest-first work queue with late items flagged, decisions, per-service bars. |
| Application management | `admin/applications.php`, `admin/view_application.php` | Search, filters, CSV export; document verification; duplicate panel; decisions with enforced rules. |
| Citizens | `admin/citizens.php` | Search; activate or deactivate; counter password reset. |
| Services | `admin/services.php` | Fee, processing days, open or closed; add, remove or switch required documents. |
| Reports | `admin/reports.php` | Monthly stacked chart, status by service, approval rate, average days to decide, officer workload, births/deaths by ward; printable. |
| Administrators | `admin/admins.php` | Super admin creates, activates and deactivates staff accounts. |
| Notifications | `citizen/notifications.php`, `admin/notifications.php` | List, open (marks read), mark all read, delete read. |
| Certificates | `certificate.php`, `includes/certificate.php`, `includes/pdf.php` | A4 PDF with certificate number, details, officer name and designation, and a verification link. |

---

## 8. Security design

| Threat | Countermeasure | Where |
|---|---|---|
| SQL injection | PDO prepared statements everywhere; `ATTR_EMULATE_PREPARES = false`; the only interpolated values are integer pagination limits | `functions.php → q()` |
| Password theft | `password_hash()` (bcrypt), `password_verify()`, automatic rehash; passwords never stored or logged in plain text | `register.php`, `login.php`, `password_form.php` |
| Brute-force login | 5 failures per email and IP lock login for 15 minutes; one message for wrong email or wrong password | `auth.php → login_locked()` |
| Session hijacking and fixation | HttpOnly, SameSite=Lax cookie (Secure on HTTPS); `use_strict_mode`; `session_regenerate_id()` on login, logout and password change; 30-minute idle timeout; account re-checked on every request (deactivation takes effect at once) | `bootstrap.php`, `auth.php` |
| CSRF | 256-bit token per session in every POST form, compared with `hash_equals()`; logout is POST-only | `functions.php → verify_csrf()` |
| Privilege escalation, IDOR | `require_login(role)` on every protected page; `can_access_application()` on every application, document and certificate request; super-admin check for admin management | `auth.php`, `applications.php`, `download.php`, `certificate.php` |
| XSS | All output through `e()` (`htmlspecialchars`, ENT_QUOTES, UTF-8); notification links accepted only inside the user's own area | all pages |
| Malicious uploads | Extension whitelist; MIME type from content (`finfo`); PDF header and image-structure checks; 2 MB limit; random 32-hex file names; `uploads/.htaccess` denies all and disables PHP; files sent only via `download.php`, with a sandbox CSP for images | `uploads.php`, `download.php` |
| Information disclosure | `config/`, `includes/`, `database/` and `.sql/.md` files blocked; no directory listing; public tracking shows status only | `.htaccess` files |
| Clickjacking, MIME sniffing | `X-Frame-Options: SAMEORIGIN`, `X-Content-Type-Options: nosniff`, `Referrer-Policy` | `bootstrap.php` |
| CSV formula injection | Values starting with `= + - @` are prefixed with `'` in exports | `admin/applications.php` |
| Data integrity | Foreign keys, UNIQUE constraints, ENUMs, transactions with rollback (and removal of files already saved) | SQL schema, `apply.php`, `view_application.php` |

---

## 9. Testing

### 9.1 Test environment

| Item | Value |
|---|---|
| Operating system | Windows 11 |
| Web server | Apache 2.4 (XAMPP), and PHP's built-in server |
| PHP | 8.2.4 |
| Database | MariaDB 10.4.28 |
| Browser | Google Chrome (headless, for layout and console checks) |
| Automated tests | `tests/e2e.mjs`, Node.js, acting as several users over real HTTP |

### 9.2 Testing methods

1. **Syntax check.** `php -l` on every PHP file: no errors.
2. **Automated end-to-end tests.** 83 checks, run against Apache at `http://localhost/smart_municipality` with a freshly imported database. Several simulated users take part: two citizens, the super admin, a new officer, a guest, and an attacker.
3. **Web server access tests.** Direct requests for protected paths return **403**:
   - an uploaded file in `uploads/`
   - `database/smart_municipality.sql`
   - `config/config.php`
   - `includes/functions.php`
   - `README.md`
   - directory listings

   An unknown page returns the custom **404** page.
4. **UI tests.** Every page was rendered in headless Chrome:
   - at desktop (1440 px) and phone (390 px) widths
   - checked for JavaScript errors (none) and horizontal overflow (none)
   - screenshots inspected
5. **Certificate check.** The generated birth, death and recommendation PDFs were opened and inspected.

### 9.3 Test cases and results

| # | Test case | Expected result | Result |
|---|---|---|---|
| **Registration & login** ||||
| 1 | Register with valid details | Account created, logged in, citizen dashboard shown | Pass |
| 2 | Register with an email already used | "An account with this email already exists" | Pass |
| 3 | Register with mobile `12345` | Nepali mobile number error | Pass |
| 4 | Register with password `short` | "at least 8 characters" error | Pass |
| 5 | Register with date of birth in 2020 | "at least 16" error | Pass |
| 6 | Admin login with wrong password | "Incorrect email or password" | Pass |
| 7 | Login with `' OR '1'='1' --` (SQL injection) | Refused, no login | Pass |
| 8 | Admin login with correct password | Admin dashboard | Pass |
| 9 | 5 wrong passwords, then the correct one | "Too many failed attempts" | Pass |
| 10 | Logout, then open the dashboard | Redirected to login | Pass |
| **Applications & uploads** ||||
| 11 | Submit a birth application with 3 documents | Reference number shown, status Pending, 3 documents | Pass |
| 12 | Submit the same birth again | Refused, earlier reference number shown | Pass |
| 13 | Upload a text file renamed `.pdf` | "content does not match" / "not a valid PDF" | Pass |
| 14 | Upload `shell.php` | "only PDF, JPG and PNG" | Pass |
| 15 | Upload a 2.5 MB file | "larger than 2 MB" | Pass |
| 16 | Leave out a required document | "Upload: Father's citizenship certificate" | Pass |
| 17 | Date of birth in the future | "not in the future" | Pass |
| 18 | POST without a CSRF token | Refused, nothing saved | Pass |
| 19 | Submit death and recommendation applications | Saved with reference numbers | Pass |
| 20 | Second open recommendation of the same type and purpose | Refused as a duplicate | Pass |
| 21 | Second death registration with the same citizenship number | Refused as a duplicate | Pass |
| **Access control** ||||
| 22 | Citizen B opens citizen A's application | "Application not found" | Pass |
| 23 | Citizen B downloads citizen A's document | 404 | Pass |
| 24 | Owner downloads their own document | 200, real PDF | Pass |
| 25 | Citizen opens an admin page | Redirected, "no permission" | Pass |
| 26 | Guest opens a dashboard or document | Redirected to login | Pass |
| 27 | Certificate requested before approval | "available only after approval" | Pass |
| 28 | Citizen B downloads A's certificate | Refused | Pass |
| 29 | Officer (not super admin) opens Administrators | Refused | Pass |
| 30 | Script in a citizen's address is shown to the admin | Shown as text (escaped), not run | Pass |
| **Verification workflow** ||||
| 31 | Approve before verifying documents | "Verify every document before approving" | Pass |
| 32 | Verify a document | Status becomes Under Review | Pass |
| 33 | Reject a document without a remark | "Write why the document is rejected" | Pass |
| 34 | Reject a document with a remark, ask for documents | Status Documents Required, citizen notified | Pass |
| 35 | Citizen sees the alert and notification, re-uploads | Status back to Pending, admins notified | Pass |
| 36 | Verify all, approve | Status Approved, certificate number issued | Pass |
| 37 | Citizen downloads the certificate | Valid PDF containing the certificate number | Pass |
| 38 | Public verification with a real or a fake number | "Valid certificate" / "Not valid" | Pass |
| 39 | Public tracking with a real or unknown reference | Status without personal data / "not found" | Pass |
| **Duplicate detection** ||||
| 40 | Citizen B applies for the same child with the same hospital file | Accepted for review; admin sees the duplicate panel (same date and child, identical document file) | Pass |
| 41 | Approve without confirming duplicates | "tick the confirmation box" | Pass |
| 42 | Reject without a reason | "A reason is required" | Pass |
| 43 | Reject with a reason | Rejected; citizen sees the reason | Pass |
| 44 | Change a rejected application | "not allowed" | Pass |
| **Administration** ||||
| 45 | Change a service fee | Saved; home page shows Rs. 250.00 | Pass |
| 46 | Add and remove a required document type | Appears on the home page; removed | Pass |
| 47 | Deactivate a citizen | Cannot log in; open session ended | Pass |
| 48 | Reset a citizen's password | Temporary password works | Pass |
| 49 | Citizen changes password and profile | Saved | Pass |
| 50 | Super admin creates an officer | Officer can log in to the admin area | Pass |
| 51 | Reports page and CSV export | Figures shown; CSV downloaded | Pass |
| 52 | Mark all notifications read | Unread count becomes 0 | Pass |

These 52 cases are covered by the **83 automated assertions** in `tests/e2e.mjs`. Final run against XAMPP Apache: **83 passed, 0 failed**.

### 9.4 Bugs found and fixed during testing

| Bug | Cause | Fix |
|---|---|---|
| The admin sidebar was transparent on large screens | Bootstrap's `.offcanvas-lg` forces a transparent background above the `lg` breakpoint | Background set with higher priority in `style.css` |
| The sidebar colour stopped at screen height on long pages | The sidebar is `sticky` with viewport height | Dark column painted on the layout container as well |
| Uploading files larger than PHP's `post_max_size` showed "form expired" | PHP empties `$_POST` (and the CSRF token) when the whole request is too large | Detected before the CSRF check, with a clear "files too large" message |
| PDF documents did not display inline | A `sandbox` CSP header blocks the browser's PDF viewer | Sandbox applied to images only |

---

## 10. Screenshots

| | |
|---|---|
| ![Home page](screenshots/01-home.png) **Home page** | ![Registration](screenshots/02-register.png) **Citizen registration** |
| ![Citizen dashboard](screenshots/04-citizen-dashboard.png) **Citizen dashboard** | ![Birth application form](screenshots/05-apply-birth.png) **Birth certificate application** |
| ![Citizen application](screenshots/06-citizen-application.png) **Application details (rejected, with reason)** | ![Admin dashboard](screenshots/07-admin-dashboard.png) **Admin dashboard** |
| ![Applications](screenshots/08-admin-applications.png) **Application list with filters** | ![Duplicate detection](screenshots/09-admin-review-duplicate.png) **Review with duplicate warning** |
| ![Approved review](screenshots/10-admin-review-approved.png) **Approved application** | ![Services](screenshots/11-admin-services.png) **Services and required documents** |
| ![Reports](screenshots/12-admin-reports.png) **Reports** | ![Tracking](screenshots/13-public-tracking.png) **Public tracking** |
| ![Verification](screenshots/14-certificate-verification.png) **Certificate verification** | ![Mobile](screenshots/15-mobile-home.png) **Mobile view** |

Sample certificates produced by the system:
- [sample-birth-certificate.pdf](screenshots/sample-birth-certificate.pdf)
- [sample-recommendation-letter.pdf](screenshots/sample-recommendation-letter.pdf)

---

## 11. Limitations and future work

| Limitation | Possible enhancement |
|---|---|
| Dates are in AD only | Add Bikram Sambat (BS) conversion and show both dates on certificates |
| Notifications are in-app only | Send SMS (through a Nepali SMS gateway) and email |
| Fees are paid at the counter | Integrate eSewa, Khalti or ConnectIPS online payment |
| English interface | Add a Nepali-language interface |
| The office seal is a printed placeholder | Add a QR code and digital signature to certificates |
| Self-service password reset is not available | Add a reset via SMS or email one-time code |
| Single municipality | Add a municipality table to serve several local governments |

## 12. Conclusion

Smart Municipality meets the objectives set in Section 1.2:

- Citizens can register, apply for three municipal services, upload documents, follow progress, and download a verifiable certificate without visiting the office.
- Municipality staff verify documents, are warned about duplicate registrations, record a reason for every decision, and see live reports.
- The system is built with Core PHP and MySQL using prepared statements, hashed passwords, CSRF protection, role-based access and safe file handling.
- It was tested with 83 automated end-to-end checks on XAMPP Apache, all passing.
