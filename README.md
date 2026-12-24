# OHON · Humanitarian Aid Distribution

OHON helps field teams decide who can collect aid, where to collect it and what remains available. Staff at several distribution centres share one local server, so they can keep working when internet access is unreliable.

**Laravel 12 · PHP 8.2 · PostgreSQL · Blade · Tailwind CSS · Arabic and English**

[Run the demo](#run-the-demo) · [Explore the code](#explore-the-code) · [Testing](#testing) · [الدليل بالعربية](README.ar.md)

![OHON distribution desk showing a fictional household and its remaining shelter kit allocation](docs/screenshots/distribution.png)

*The distribution desk shows the household, assigned centre and remaining quantity before staff confirm a handover. All screenshots use fictional records.*

## From registration to receipt

1. **Register a household.** Staff can enter names in Arabic and English, link family members or review a registration submitted through a public form. A spreadsheet preview flags identity conflicts before an import changes records.
2. **Plan a campaign.** Choose eligible areas, calculate allocations per person or household, then assign collection centres and dates within daily capacity.
3. **Check previous assistance.** If a family received the same type of aid through another campaign in the organisation, staff see the earlier delivery. An organisation manager must record a reason to authorise an exception.
4. **Record the handover.** Staff find the recipient by ID or QR code and issue a receipt. A cancellation preserves the original record. The manager can record a stock return when the goods actually come back.

| Campaign and centre assignments | Spreadsheet review before import |
| --- | --- |
| [![An active shelter campaign with household allocations and centre assignments](docs/screenshots/campaign.png)](docs/screenshots/campaign.png) | [![Import preview showing valid rows, duplicate IDs and family relationship checks](docs/screenshots/import-review.png)](docs/screenshots/import-review.png) |

## Explore the code

OHON stands for **Offline Humanitarian Operations Network**. One Laravel application serves an organisation and its centres over a local network. Each workstation needs a connection to that server. The interface switches between right-to-left Arabic and left-to-right English.

| Engineering decision | Implementation |
| --- | --- |
| Keep household membership history when reviewing prior assistance | [Assistance history](app/Modules/Distribution/Services/AssistanceHistory.php) and [previous assistance](app/Modules/Distribution/Services/PreviousAssistance.php) |
| Separate eligibility calculations from centre and date assignments | [Eligibility rules](app/Modules/Campaigns/Services/EligibilityRules.php) and [assignment service](app/Modules/Distribution/Services/AssignmentService.php) |
| Keep receipt lines, allocation changes and stock movements consistent | [Distribution service](app/Modules/Distribution/Services/DistributionService.php) and [cancellation service](app/Modules/Distribution/Services/CancelDelivery.php) |
| Move large spreadsheet operations out of HTTP requests | [Import workflow](app/Modules/Imports/Services/ImportService.php) and [queue jobs](app/Jobs) |

## Run the demo

Use a new local installation with an empty PostgreSQL database. The demo adds fictional people and an active campaign to the organisation you create.

**Requirements** · PHP 8.2 with PostgreSQL, mbstring, ZIP and XMLReader support, Composer 2, PostgreSQL 16, Node.js 22.12+ and npm. The commands below use PowerShell.

### 1. Install dependencies

```powershell
git clone https://github.com/realhamzaa/OHON.git
cd OHON
composer install
Copy-Item .env.example .env
php artisan key:generate
npm ci
npm run build
```

### 2. Connect a local database

Create an empty database such as `ohon_demo`. Edit `.env` to match your local PostgreSQL installation. Set `DB_USERNAME` and `DB_PASSWORD` locally and keep the file private.

```dotenv
APP_NAME=OHON
APP_URL=http://127.0.0.1:8000
DB_CONNECTION=pgsql
DB_HOST=127.0.0.1
DB_PORT=5432
DB_DATABASE=ohon_demo
QUEUE_CONNECTION=database
DB_QUEUE_RETRY_AFTER=300
```

### 3. Create the organisation and sample campaign

```powershell
php artisan migrate
php artisan ohon:setup admin@example.com --username=admin --name="Demo Admin" --org="OHON Demo" --center="Main Centre"
php artisan ohon:demo admin@example.com --mark-organization
php artisan serve --host=127.0.0.1 --port=8000
```

Set the temporary password when prompted. Open [the local app](http://127.0.0.1:8000), sign in with `admin@example.com` and change the password on first login. The demo command prints sample IDs for 25 people.

Open **Distribution point** at [`/pos`](http://127.0.0.1:8000/pos), choose the active demo campaign and the Gaza City centre (مركز توزيع مدينة غزة), then search for `DEMO-000001`. Review the household allocation and confirm a delivery. Look up the same ID again to check the remaining balance.

### 4. Process large files

Start the database queue worker in a second terminal. Run the scheduler in a third terminal to process scheduled tasks such as the cleanup of expired exports. Configure the backup settings in the [deployment guide](docs/DEPLOYMENT-AR.md) before enabling scheduled backups.

```powershell
php artisan queue:work database --queue=imports,exports,default --timeout=240
```

```powershell
php artisan schedule:work
```

## Testing

The default suite uses SQLite in memory and requires the PDO SQLite extension. For PostgreSQL, create a separate database named `ohon_test` and use the dedicated configuration. Keep test credentials separate from operational data.

```powershell
php artisan test
php artisan test --configuration=phpunit.pgsql.xml
```

Start with the [demo data tests](tests/Feature/DemoDataTest.php), [distribution tests](tests/Feature/DistributionTest.php) and [centre access tests](tests/Feature/CenterManagerTest.php).

## Deployment and documentation

The development server is intended for local evaluation. For a shared installation, review the Arabic guides for [architecture and data flow](docs/ARCHITECTURE-AR.md), [LAN deployment](docs/DEPLOYMENT-AR.md) and [deployment checks](docs/DEPLOYMENT-CHECKLIST-AR.md). Run `php artisan ohon:check` to inspect server readiness.
