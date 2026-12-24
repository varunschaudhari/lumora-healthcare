# 3. Folder structure

The standard Laravel layout, with the business logic in small, named classes so each part can be tested on its own. Front-end pages mirror the sidebar.

```text
lumora-healthcare/                  # the repository (the website lives in website/)
└── verification-app/
    ├── app/
    │   ├── Actions/                    # One class per business action, each in a DB transaction
    │   │   ├── Verifications/          #   CreateVerification, UpdateVerification, ChangeStatus, ReVerify
    │   │   ├── Pdf/                    #   GenerateVerificationPdf
    │   │   ├── Imports/                #   AnalyseUpload, ValidateImport, RunImportBatch
    │   │   └── Users/                  #   InviteEmployee, AssignPractices, DeactivateEmployee, ResetMfa
    │   ├── Enums/                      # VerificationStatus, FormType, EligibilityStatus, FailureReason,
    │   │                               #   BenefitCategory, FrequencyProcedure, Relationship, Role
    │   ├── Http/
    │   │   ├── Controllers/            # Thin: validate → call an Action → return an Inertia page
    │   │   ├── Middleware/             # EnsureMfaComplete, EnsureActiveUser, AbsoluteSessionTimeout, SecurityHeaders
    │   │   └── Requests/               # Form Requests: StoreShortVerification, StoreFullVerification, …
    │   ├── Models/                     # Eloquent models; practice-owned ones use BelongsToClient
    │   │   └── Concerns/BelongsToClient.php
    │   ├── Policies/                   # VerificationPolicy, PdfPolicy, ReportPolicy, UserPolicy, ImportPolicy
    │   ├── Services/
    │   │   ├── Access/ClientAccess.php # The one place that decides which practices a user sees
    │   │   ├── Audit/AuditLogger.php
    │   │   ├── Crypto/BlindIndex.php   # Keyed hashes for encrypted, searchable fields
    │   │   ├── Pdf/                    # mPDF wrapper, US Letter setup, SAMPLE stamp outside production
    │   │   ├── Import/                 # OpenSpout reader, column-mapping suggestions, duplicate finder
    │   │   ├── Search/UniversalSearch.php
    │   │   └── Reports/                # DashboardMetrics, EmployeeProductivity, PayerReport (SQL aggregates)
    │   └── Providers/
    ├── bootstrap/
    ├── config/                         # app, auth, fortify, session, database, filesystems, queue, lumora.php
    ├── database/
    │   ├── migrations/                 # One migration per table, in dependency order
    │   ├── factories/                  # Obviously fake data: "Sample, Jordan", member IDs starting DEMO-
    │   └── seeders/                    # Roles, demo practices, demo payers, demo users, demo verifications
    ├── docs/                           # These design documents, the runbook and the deployment guide
    ├── public/                         # The ONLY folder the web server serves (index.php, built assets)
    ├── resources/
    │   ├── js/
    │   │   ├── app.tsx                 # Inertia + React entry
    │   │   ├── components/
    │   │   │   ├── ui/                 # shadcn/ui components (button, input, select, table, dialog, …)
    │   │   │   ├── layout/             # AppShell, Sidebar, PageHeader
    │   │   │   ├── verification/       # PatientSection, InsuranceSection, EligibilitySection,
    │   │   │   │                       #   CoverageTable, FrequencyTable, StatusPicker, …
    │   │   │   └── charts/             # TrendChart, FailureReasonsChart
    │   │   ├── pages/                  # One folder per sidebar item
    │   │   │   ├── auth/               #   Login, TwoFactorChallenge, TwoFactorSetup, ResetPassword
    │   │   │   ├── dashboard/
    │   │   │   ├── verifications/      #   New, Edit, Show, Index
    │   │   │   ├── search/
    │   │   │   ├── reports/
    │   │   │   ├── employees/
    │   │   │   └── settings/           #   Practices, Payers, Import, Security
    │   │   ├── lib/                    # formatters (money, dates), validation messages
    │   │   └── types/                  # TypeScript types shared by pages
    │   ├── css/app.css                 # Tailwind entry, Lumora colours as theme tokens
    │   └── views/
    │       ├── app.blade.php           # Inertia root
    │       └── pdf/                    # verification-short.blade.php, verification-full.blade.php, partials/
    ├── routes/
    │   ├── web.php                     # All pages, grouped by auth + mfa + active middleware
    │   └── console.php                 # Scheduled tasks
    ├── storage/                        # Private: app/private (encrypted PDFs, uploads), logs
    ├── tests/
    │   ├── Feature/                    # Isolation, permissions, forms, status rules, PDF, search, reports, import
    │   └── Unit/                       # Enums, blind index, metric formulas, mapping suggestions
    │   (workflows live at the repository root: .github/workflows/app-ci.yml and deploy-app.yml,
    │    triggered only by changes under verification-app/)
    ├── docker-compose.yml              # PHP 8.3 + Node 22, MariaDB 10.11, Mailpit
    ├── .env.example                    # Every setting, with no secret values
    └── README.md
```

## Naming rules

- **Database:** snake_case tables and columns. Every practice-owned table has `client_id`.
- **PHP:** one class per file; Actions are verbs (`ChangeVerificationStatus`), and Services are nouns.
- **React:** PascalCase components; pages match the route name (`verifications/Show.tsx` for `/verifications/{id}`).
- **Routes:** resource style (`/verifications`, `/verifications/{verification}/pdf/{version}`), and every route is named.
