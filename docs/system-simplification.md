# OHON Operations — Single organization, families, forms and incidents

## Operational model

`ohon:setup` creates the organization's only active record on a new instance. Existing deployments with one active organization adopt it automatically. Set `OHON_ORGANIZATION_ID` to the selected active UUID if an older installation has multiple active organizations. The application retains all existing organization IDs, center memberships, permissions, and records. Employees do not switch organizations. The organization manager can update its name, logo, email, phone, and profile information under Organization settings.

A beneficiary may remain an individual. Open Beneficiaries, select a person, and use Create / Manage Family to create an automatically referenced household. The first member becomes its head. Add an existing person by national ID or record a parent, spouse, or child by national ID. The family tab shows both parents, children, spouse, household members, the head, and the household address. Use the household page to change the head or confirm a removal. Transfers and removals close the prior membership and preserve it in history. Parentage is stored separately from membership. A married person cannot join their father's household. Family changes require the existing household management permission.

## Official XLSX workbook

Go to **Import and export → Download official Excel workbook** and select Arabic or English. Start with the downloaded file. Keep the Beneficiaries sheet first and Children second. Leave the Children sheet header in place when it has no records.

| Order | Beneficiaries (English) | المستفيدون (العربية) |
|---|---|---|
| 1 | Serial Number | الرقم التسلسلي |
| 2 | National ID | رقم الهوية |
| 3 | Full Name (Four Parts) | الاسم الرباعي |
| 4 | Marital Status | الحالة الاجتماعية |
| 5 | Mobile Number | رقم الجوال |
| 6 | City | المدينة |
| 7 | Neighborhood | الحي |
| 8 | Area | المنطقة |
| 9 | Detailed Address | العنوان التفصيلي |
| 10 | Date of Birth | تاريخ الميلاد |
| 11 | Wife's National ID | رقم هوية الزوجة |
| 12 | Father's National ID | رقم هوية الأب |

| Order | Children (English) | الأطفال (العربية) |
|---|---|---|
| 1 | Serial Number | الرقم التسلسلي |
| 2 | National ID | رقم الهوية |
| 3 | Full Name (Four Parts) | الاسم الرباعي |
| 4 | Date of Birth | تاريخ الميلاد |
| 5 | Father's National ID | رقم هوية الأب |
| 6 | Mother's National ID | رقم هوية الأم |

1. Format all identity columns as **Text** before typing or pasting. Excel may otherwise remove leading zeros. Format mobile numbers as text as well. Required fields are Serial Number, National ID, and Full Name. Use a unique serial within each sheet.
2. Use `single`, `married`, `divorced`, `widowed` or the equivalent Arabic labels. Dates accept native Excel dates or `YYYY-MM-DD`. Use existing geography names in their registered hierarchy. Unmatched geography is flagged in preview. Wife's National ID is allowed for married records.
3. Upload as a beneficiaries import. Review the counts, individual row numbers, names, geography, and relationship warnings. Select each existing record that you approve for update. Queue the errors report from the preview for a downloadable copy.
4. Confirm. The worker stages and validates rows, saves approved records, resolves available parent and spouse links across both sheets, and reports unresolved links. It never creates a person from a reference ID. The workbook has no household-membership column. Add household members explicitly from the beneficiary profile.
5. Review the final report and errors. Correct source records and re-import after establishing missing relatives. Existing approved rows do not clear values when a workbook cell is blank. Older CSV and legacy single-sheet imports remain accepted.

## Forms and operational incidents

Use **Forms** to build, preview, publish, pause, close, duplicate, and archive a form. Share its URL or open **Published forms** as an employee. Anonymous access is opt-in. Beneficiary lookup verifies a national ID for an authorized employee. Responses retain the submitted question revision and answers. Reviewers can filter, approve/reject, and export responses to Excel. A submitted form does not write to the beneficiary registry. General Forms currently use fixed field visibility and do not take file uploads.

Use **Operational incidents** to enter a title, description, category, priority, and optional links to a permitted center, campaign, beneficiary, or household. Attach a PDF, JPG, or PNG no larger than 4 MB. The incident manager assigns an employee, changes status from New through review and resolution, and records notes. Resolution or rejection requires a result. Internal notes stay visible to managers. Assignment, status and priority changes are recorded with their actor and time. Existing analytical reports remain available separately.

## Schema and release

Five forward migrations add the organization profile; marital status and normalized kinships; workbook row provenance and relationship warnings; forms/submissions; and incidents/events. Existing household history and organization foreign keys are retained. There are no new package dependencies.

Build Vite assets. Apply the additive migrations, run `php artisan ohon:sync-permissions`, and restart the worker using the existing queues (`php artisan queue:work database --queue=imports,exports --timeout=240 --tries=3`). Verify migrations in an isolated PostgreSQL database before updating a running installation.
