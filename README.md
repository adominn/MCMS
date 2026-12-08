# UTeM Micro-Credential Management System (MCMS)
**Centre for Open and Distance Learning (CODL) · Universiti Teknikal Malaysia Melaka (UTeM)**

The official academic gateway for proposal governance, quality verification, verifiable digital credentials, and Academic Bank of Credit (ABC) articulation.

---

## 🏛️ Project Overview

This repository contains the complete specification, clickable prototype, and production implementation of the **UTeM Micro-Credential Management System (MCMS)**, built in strict adherence to:
- *Garis Panduan Pembangunan dan Pengendalian Program Micro-Credential UTeM* (Senate-approved)
- MQA Guidelines to Good Practices: Micro-Credentials (GGP: MC, including Appendix 2 MMS)
- Academic Bank of Credit (ABC) regulations for credit accumulation and transfer
- Linear-Precision v3 (light-only) design system (`DESIGN.md`: Electric Cobalt `#0052ff`, Deep Cobalt Navy `#0b1a3d` sidebar, crisp `#090a0f` card borders)

---

## 📁 Repository Structure

```
.
├── app/                  # Full-stack Laravel 13 modular monolith web application
│   ├── app/Modules/      # Modular monolith domains (Curriculum, Offering, Enrolment, Credentials, CreditBank, Monitoring, etc.)
│   ├── database/         # Migrations, seeders (31 test personas, UCreds reference catalogue, demo SQL snapshot)
│   ├── resources/views/  # Plain Blade templates (157 views, Linear-Precision v3)
│   ├── tests/            # Automated test suite (40 Pest feature test files & Playwright E2E)
│   └── docker-compose.yml # MySQL 8.4 LTS & PostgreSQL 16 services
├── Asset/                # Official branding, logos (CODL, UTeM)
├── Document/             # Official specification & audit document suite:
│   ├── Audit/            # Role-Based Audit v1.0 & Guide Compliance and Verification Audit (v2.0 – v2.4)
│   ├── Decision log/     # Glossary & Decision Log (v0.2 – v1.4, D-01 through D-90)
│   ├── Diagrams/         # System Flow Maps (v1 – v4), ERD Book v2 (106 tables), Interactive ERD Viewer v2 & DBML
│   ├── PRD/              # Product Requirements Document (v1.0 – v1.6)
│   ├── SDD/              # Software Design Description (v1.0 – v1.7)
│   ├── SRS/              # Software Requirements Specification (v1.0 – v1.7)
│   └── UIUX Spec/        # UI/UX Specification (v1.0 – v1.8)
├── UIUX/                 # Clickable, high-fidelity UI/UX HTML prototype (v2)
├── DESIGN.md             # Linear-Precision v3 (light-only) design tokens and layout rules
├── HANDOVER.md           # Engineering history, module mapping, and architectural milestones
└── MC UTeM Guide.pdf     # Garis Panduan Micro-Credential UTeM (Senate Guide)
```

---

## 🚀 Quickstart Guide (Local Setup)

### Prerequisites
- **Git**
- **PHP 8.3+** with extensions enabled: `sodium` *(required for Ed25519 digital credentials)*, `pdo_mysql`, `mbstring`, `openssl`, `fileinfo`, `xml`, `curl`, `zip`
  - *Windows tip:* Open your `php.ini` and make sure `extension=sodium` and `extension=pdo_mysql` are uncommented.
- **Composer 2.x**
- **Docker Desktop** (for MySQL 8.4 — or a local MySQL 8.x instance)
- **Node.js 20+ & npm** *(optional — only required for Playwright E2E tests; the app serves plain CSS/JS from `public/` without needing `npm run dev`)*

### 1. Clone the Repository
```bash
git clone https://github.com/adominn/MCMS.git
cd MCMS/app
```

### 2. Start MySQL (Docker Recommended, or Local MySQL)
**Option A — Docker Desktop (recommended):**
```bash
docker compose up -d mysql
```
Wait ~10–15 seconds on first startup for MySQL 8.4 to finish initializing.
- Default port: `3306` · Credentials: `mcms` / `mcms`
- Automatically creates databases: `mcms` (default app DB), `mcms_demo`, `mcms_test` (Pest tests), `mcms_e2e`, and `mcms_scenario`.
- *If you already run local MySQL/XAMPP on port `3306`, stop it first or map a different host port in `docker-compose.yml` and `.env`.*

**Option B — Existing Local MySQL 8.x (XAMPP / Laragon / Homebrew, without Docker):**
- Create database `mcms` (and `mcms_test` if running Pest tests) with `utf8mb4_unicode_ci`, then update `DB_USERNAME` / `DB_PASSWORD` in `app/.env` after Step 3.

### 3. Install PHP Dependencies & Configure `.env`
```bash
composer install
php -r "file_exists('.env') || copy('.env.example', '.env');"
php artisan key:generate
```
*(The default `.env.example` already points to `127.0.0.1:3306`, database `mcms`, user `mcms`, password `mcms`, and sets `MCMS_STUB_IDP=true` so the Test Persona sign-in selector works immediately.)*

### 4. Run Migrations & Seed Test Data
Run the migrations and base reference seeders:
```bash
php artisan migrate:fresh --seed
```
Then load the **full cross-faculty testing dataset** (7 UTeM PTJs, 31 personas, approved & draft proposals with CLO→Module→MLO mappings, assessment types, downloadable supporting evidence PDFs, running & completed cohorts with UCred marks/attendance, issued Ed25519 credentials & MMS, ACR credit ledgers, ABC deposits, and transfer applications):
```bash
php artisan db:seed --class=ComprehensiveTestingSeeder
```
*Alternative (SQL snapshot):* Instead of running the seeder, you can import `database/mcms_demo.sql` directly into MySQL (works regardless of your cloned folder name):
- **macOS / Linux / Git Bash:**
  ```bash
  docker compose exec -T mysql mysql -u mcms -pmcms mcms < database/mcms_demo.sql
  ```
- **Windows PowerShell:**
  ```powershell
  Get-Content database/mcms_demo.sql -Raw | docker compose exec -T mysql mysql -u mcms -pmcms mcms
  ```

### 5. Serve the Application
```bash
php artisan serve --port=8110
```
Open **[http://localhost:8110](http://localhost:8110)** in your browser.

---

## 🛠️ Common Setup Troubleshooting
- **`Call to undefined function sodium_crypto_sign_keypair()`**: Enable `extension=sodium` in your `php.ini` and verify with `php -m | grep sodium` (or `php -m | Select-String sodium` in PowerShell).
- **`SQLSTATE[HY000] [2002] Connection refused`**: Wait a few seconds after `docker compose up -d mysql` and check `docker compose ps` to confirm `mysql` is running on port `3306`.
- **Port `3306` already in use**: Stop any local MySQL/XAMPP service, or change `ports: ["3307:3306"]` in `app/docker-compose.yml` and set `DB_PORT=3307` in `app/.env`.
- **Resetting test data anytime**: Re-run `php artisan migrate:fresh --seed` followed by `php artisan db:seed --class=ComprehensiveTestingSeeder`.

---

## 👥 Authentication & Test Personas

During development and demonstration, click **"Select a Test Persona"** on the sign-in page to authenticate as any of the seeded users (password: `password` if using direct form login):
- **Participant / Learner** (`Amir Hakimi`, `Hana Sofea`, `Amirul Hakim`) — My Learning Hub, My Credit (5-tab ACR & ABC hub), digital credentials & MMS, credit transfer
- **Course Coordinator / Lecturer** (`Dr. Aina Zulkifli`, `Dr. Lim Wei Jie`) — My Micro-Credentials Hub, proposals (3 unbundling models, CLO→Module→MLO mapping, unified evidence), cohort marks & results, UCred CSV import, CQI
- **Deputy Dean (Academic) / PTj Authority** (`Hakim Rahman`) — Faculty proposal endorsement, offering readiness confirmation, credit transfer & pathway reviews
- **Academic Authority (Senate)** (`Prof. Dr. Zulkifli Ahmad`) — Final Senate approval for new MCs, material changes, and stackable pathways
- **Quality Assurance Officer** (`Dr. Norazlina Mohd`) — MQA Quality Verification (QV) sampling audits and CQI sign-off
- **Records Custodian & Authorized ABC Depositor** (`Hasnah Abu Bakar`, `Nurul Izzah`) — Credential & MMS issuance/revisions, ACR verification, external ABC batch export & deposit receipts
- **CODL Administrator** (`Farid Hashim`) — Reference data, functional authority levels, UCreds exchange, audit trail verification

*For staff personas, enter any 6 digits at the second-factor OTP prompt (e.g., `123456`).*

---

## 🧪 Testing & Quality Assurance

### Pest Feature Test Suite (Backend)
Run the automated feature tests covering SRS functional requirements, governance rules, RBAC checks, Learner/Lecturer MC Hubs, and unbundling models:
```bash
cd app
php vendor/bin/pest
```

### Playwright E2E Flows (Frontend)
```bash
cd app
npm install
npm run test:e2e
```

---

## 🔒 Security & Privacy Notice
- Sensitive configuration and keys are kept in `.env` (excluded via `.gitignore`).
- Never commit live credentials, API keys, or production session data.
- Use `.env.example` as the canonical environment template.
