# PulseIQ user guide

PulseIQ is a quality management system for one site per installation. It brings controlled documents, audits, non-conformances, corrective actions, risk, training, assets, suppliers, customer feedback and reporting into the same workspace.

## 1. Start PulseIQ on Windows

### Start an existing installation

Open three PowerShell windows. Run one block in each window and leave the processes running.

**Window 1 · PulseIQ web server**

```powershell
Set-Location E:\PulseIQ
php artisan serve --host=127.0.0.1 --port=8010
```

Open [PulseIQ](http://127.0.0.1:8010) and sign in with your existing account. The address is local to this computer.

**Window 2 · Background worker**

```powershell
Set-Location E:\PulseIQ
php artisan queue:work --sleep=3 --tries=1
```

The worker builds the search index when documents are published. Keep it running while you test document search and Ask PulseIQ.

**Window 3 · Ollama, if it is stopped**

```powershell
ollama list
```

If the command lists models, Ollama is already running. If you get a connection error, start **Ollama** from the Start menu or run `ollama serve` in that window. The quality modules can run while Ollama is offline. AI search and answers need Ollama.

If the web server says port 8010 is in use, try opening PulseIQ first. An existing server may already be listening.

### Set up a fresh local copy

Have PHP 8.5, Composer, Node.js/npm and the PHP SQLite, ZIP and XML extensions available. Use these commands for a **new checkout with a new database**.

```powershell
Set-Location E:\PulseIQ
composer install
if (!(Test-Path .env)) { Copy-Item .env.example .env }
if (!(Test-Path database/database.sqlite)) { New-Item database/database.sqlite -ItemType File }
php artisan key:generate
php artisan migrate
npm ci
npm run build
```

Generate the application key once during initial setup. For an existing installation or restore, use the original key and preserve the database and private storage. If you need to change the local address, update `APP_URL` in `.env` so it matches the address you use.

For a fresh **local** database, PulseIQ's first-admin registration checks the `quality.local_setup_email` configuration value. The current config file does not expose it through `.env` by default. The installer can add `'local_setup_email' => env('QUALITY_LOCAL_SETUP_EMAIL'),` to `config/quality.php`, set that environment value to the nominated admin email, clear config cache, and have that person sign up from the local browser. Remove the bootstrap value after registration. On an existing installation, an admin assigns roles from the browser.

For ongoing development, `composer dev` is an alternative that starts Laravel, the worker and Vite together. Follow the address printed by that command. For a site using real documents from other computers, use a production host with HTTPS and supervised web, worker and scheduler processes. See [backup and recovery](#8-backup-recovery-and-release).

## 2. Find your way around

| Area                    | What you do there                                                                     |
| ----------------------- | ------------------------------------------------------------------------------------- |
| **Dashboard**           | See recent activity, your outstanding work, reminders and admin escalations.          |
| **Document inbox**      | Open review, publication and acknowledgment notifications and mark them read.         |
| **Document control**    | Upload, revise, approve, publish and distribute controlled files.                     |
| **Document search**     | Find passages in current published documents you may access.                          |
| **Ask PulseIQ**         | Ask a question and check the quote and exact revision cited in the answer.            |
| **NCR and CAPA**        | Record non-conformances, investigate, assign actions and verify effectiveness.        |
| **Audits**              | Schedule audits, answer checklists, raise findings and close completed audits.        |
| **Risk register**       | Assess risk, assign mitigations and record residual risk.                             |
| **People and training** | Assign training or qualifications, submit evidence and verify completion.             |
| **Assets**              | Track equipment, calibration, inspection and maintenance work.                        |
| **Suppliers**           | Record supplier assessments, reviews, performance and defects.                        |
| **Customers**           | Record feedback, responses and complaints linked to corrective action.                |
| **Reports**             | Review period activity and current workloads, drill into records and export evidence. |
| **Users and roles**     | Assign quality access to registered users.                                            |
| **AI settings**         | Choose, test, download and save local Ollama models.                                  |
| **Migration preview**   | Check a normalized document register and matching original files before a migration.  |
| **Workflow settings**   | Configure default deadlines, eligible approval roles and escalation thresholds.       |

The sidebar reflects your role. **Admin** manages quality workflows and settings. **Author** creates documents and manages their own. **Reviewer** can act on assigned reviews and other assigned work. **Reader** can open distributed documents and complete work assigned to them. A registered account awaiting a role has limited workspace access. Admins use **Administration → Users and roles** to make changes.

### Dashboard and inbox

Open the dashboard first to see handoffs and due work. Use a dashboard link to open the underlying record. Go to **Document inbox** for messages about reviews and controlled copies. Opening a notification and acknowledging receipt of a controlled document are separate actions.

![Dashboard showing recent activity and assigned work](docs/screenshots/dashboard.jpg)

![Document inbox with controlled-document notifications](docs/screenshots/document-inbox.jpg)

## 3. Control documents and search them

### Upload, review and publish

1. Open **Quality → Document control → New document**. Enter a unique code, title and revision summary, then attach the source file and create a draft.
2. On the draft, choose an eligible **Reviewer**, check the review due date and select **Send for review**.
3. The reviewer opens the assigned revision, downloads and checks the file, then saves **Approve revision** or **Request changes**. Record a note when requesting changes. The owner can upload a revised draft for another review.
4. After approval, choose the recipients and acknowledgment deadline, then select **Publish controlled copy**. Publication replaces any earlier current revision. The audit trail preserves the sequence of actions.
5. Recipients open **Download controlled copy**, read the document and acknowledge receipt. Admins and permitted document owners can see distribution status.

Independent approval is the default. An admin can enable **Allow admin self-approval** under **Workflow settings** for an authorised local test. Admins must also be eligible to review. PulseIQ records self-approval explicitly in the revision history.

![Document register with revision and workflow status](docs/screenshots/document-control.jpg)

### Bulk upload

1. Open **Document control → Bulk upload** and choose multiple PDFs, Word `.docx` files, Excel `.xlsx` files, PowerPoint `.pptx` files, CSV or TXT files. The page accepts up to 50 staged files and 2 MB per file. An embedding model must be configured.
2. Review the prefilled codes and titles, then select **Create drafts**. PulseIQ reports issues per file. Correct the failed rows and retry them.
3. Open each draft and follow the normal review and publication steps. Each published revision queues separately for indexing.

PDFs need extractable text and a working text extractor on the server. Scanned PDFs need OCR first. Original files stay in private document storage. SQLite holds the document and revision records, audit history, extracted passages and embeddings. An embedding is a list of numbers used to compare the question with document passages.

![Bulk upload screen](docs/screenshots/bulk-upload.jpg)

### Document search

1. Open **Quality → Document search** and enter a document code, phrase or question.
2. Read the matching passage and check its document code and revision. Use **Download revision** to open the source.
3. Admins can check **Index status**, select **Refresh status** to see progress, or **Queue unindexed revisions** to retry eligible files. **Rebuild index** refreshes already indexed revisions.

Only accessible published revisions contribute passages. Superseding a revision removes its previous index from the live search.

![Document search result showing a source passage and revision link](docs/screenshots/document-search.jpg)

### Ask PulseIQ

1. Open **Quality → Ask PulseIQ**.
2. Ask a question such as **“Where do I put failed micrometers?”** In the sample workspace, the relevant procedure is **PIQ-TEST-01-GAUGE-QUARANTINE**, which says **cabinet QS-12**.
3. Check the supporting quote, then open the cited revision before acting on an answer. If the accessible procedures do not give enough evidence, PulseIQ can return no answer.

The signed-in user's document permissions determine which passages are retrieved. PulseIQ sends the retrieved passages to the configured Ollama chat model and checks that each displayed quote appears in its source. This is retrieval-augmented generation, or RAG. Use the controlled procedure as the authoritative record.

![Ask PulseIQ with a sample answer and supporting revision](docs/screenshots/ask-pulseiq.jpg)

## 4. Run audits, NCRs and risk reviews

### Audits

1. Open **Quality → Audits**. An admin schedules an audit and enters its scope, auditor, date and checklist.
2. The assigned auditor records an outcome and evidence for every check. For a nonconforming result, raise a finding to create a linked NCR.
3. Close the audit after all checks are answered and all nonconforming checks have a linked NCR. Track those NCRs through their own closure workflow. An admin can download an **Evidence CSV** from the audit, including linked NCR and CAPA evidence.

![Audit register and scheduling controls](docs/screenshots/audits.jpg)

### NCR and CAPA

1. Open **Quality → NCR and CAPA**. Record what happened, its severity and the date, or open an NCR raised from an audit finding, supplier defect or customer complaint.
2. The manager records containment and root cause, then assigns corrective or preventive actions with deadlines. Each assignee records completion and evidence.
3. After actions are complete, request an effectiveness check with measurable criteria and an eligible verifier who did not perform the actions. An effective check closes the NCR. An ineffective check starts another action cycle.

![Register for non-conformances and corrective action](docs/screenshots/ncr-capa.jpg)

### Risk register

1. Open **Quality → Risk register** and record the risk, likelihood, impact and review date. You can also start from an audit finding.
2. Assign mitigation actions, set their deadlines and record completion evidence.
3. Record the residual likelihood and impact after mitigation. Choose to monitor the risk with another review date, or close it once its outstanding mitigations are complete.

![Risk register and severity filters](docs/screenshots/risk-register.jpg)

## 5. Run training, equipment and partner records

### People and training

1. Open **Operations → People and training** and assign a training record or qualification to a person, with requirements and a due date. For procedure-based training, open its current published revision and select **Assign training**.
2. The learner reads and acknowledges any linked controlled copy, then submits evidence. The reviewer verifies it or requests changes.
3. Use the renewal and review filters to find expiring qualifications and records linked to superseded procedures. Assign training on the current revision when needed.

![Training and qualification register](docs/screenshots/training.jpg)

### Assets

1. Open **Operations → Assets** and create the equipment record with its identifying details.
2. Schedule a calibration, inspection or maintenance activity and assign it. The assignee records the result and service evidence. Use recurring service dates where applicable.
3. Check the service history and hold status before release. A failed result can put equipment on hold until the applicable check passes.

![Assets register and service view filters](docs/screenshots/assets.jpg)

### Suppliers

1. Open **Operations → Suppliers**. Create the supplier record and use assessments to record the approval decision, next review date and evidence.
2. Record delivery and rejection figures to track supplier performance. Use the status and due dates to organise reviews.
3. If a supplier defect requires investigation, raise it from the supplier record to create a linked NCR.

![Supplier register with approval and review filters](docs/screenshots/suppliers.jpg)

### Customers

1. An admin opens **Operations → Customers**, creates the customer record, and logs feedback or a complaint with receipt date and response deadline.
2. Record what response was sent through your normal communication channel. PulseIQ records the response for the audit trail. Raise an NCR from a complaint when corrective action is needed.
3. Close the complaint once the response is recorded and any linked NCR and CAPA have been closed.

![Customer register and feedback entry point](docs/screenshots/customers.jpg)

## 6. Administer the workspace

### Reports

Open **Administration → Reports**. Select a date range and apply it. **Activity in period** counts events within those dates. **Current workload** shows what is outstanding now. Click a measure to see its records. Use **Save dates** to reuse a reporting period, and export the summary, open work, or filtered records as CSV.

![Reports with date filters and export controls](docs/screenshots/reports.jpg)

### Users and roles

Open **Administration → Users and roles**, find the registered user, select their role and save. Assign the lowest role that covers their work. A change to quality access is recorded by the application. Users can manage their own profile and sign-in settings from the account menu.

### AI settings

1. Open **Administration → AI settings** and select the chat and embedding models. The local installation was tested with `qwen3.5:4b` and `nomic-embed-text:latest`.
2. Use **Test chat model** and **Test embedding model**. The tested embedding model returns 768 dimensions. Select **Save models**.
3. **Download a model** can fetch an Ollama model by name and tag. Changing the embedding model queues published revisions to rebuild with matching vectors. Changing the chat model alone does not require re-indexing.

![Admin AI settings with separate chat and embedding selections](docs/screenshots/ai-settings.jpg)

### Workflow settings

Open **Administration → Workflow settings**. Choose who can approve and publish documents, who can perform CAPA effectiveness checks, and the default deadlines for reviews, acknowledgments and actions. Set how early dashboard reminders appear and how many overdue days trigger an escalation. Defaults apply to new assignments and users can edit due dates when assigning work.

![Workflow settings for document approvals, CAPA and deadlines](docs/screenshots/workflow-settings.jpg)

## 7. Preview and rehearse a migration

1. Open **Administration → Migration preview** and download **CSV template**. Use one row per revision. Fill `code`, `title`, `revision`, `status` and `filename`. Keep the headers, use exact filenames, and save as CSV UTF-8.
2. Upload the register and matching originals. The preview supports up to 250 register rows, with a 256 KB CSV limit. Attach up to 8 original files per preview, with a 2 MB per file limit and 6 MB total.
3. Select **Run preview**. Resolve missing files, duplicate codes and revisions, publication conflicts and text extraction issues. Download the reconciliation report if needed. The preview leaves live records untouched.
4. For an isolated document import rehearsal, a technical operator can run this from the project folder. It creates a separate SQLite database, copies the originals and indexes the revisions marked published in the register.

```powershell
php artisan quality:migration-rehearse "C:\Migration\register.csv" "C:\Migration\originals" --no-interaction
```

The command prints the private rehearsal folder and counts. Check `reconciliation.json` in that folder. The normalized CSV rehearsal covers document revisions and source files. Q-Pulse approval history, dates, permissions, and links to audits, NCRs and CAPA need a representative export and separate validation before cutover.

![Migration preview with CSV and file matching instructions](docs/screenshots/migration-preview.jpg)

## 8. Backup, recovery and release

Keep each site's database, private files and application key for that site together. The local configuration uses SQLite and saves original files under `storage/app/private/controlled-documents`. Keep the application key and environment configuration in the site's secure configuration backup.

| Command                                             | Purpose                                                                                                                              |
| --------------------------------------------------- | ------------------------------------------------------------------------------------------------------------------------------------ |
| `php artisan quality:readiness`                     | Checks production configuration, SQLite connectivity, private storage and backup settings.                                           |
| `php artisan quality:recovery`                      | Creates a verified private SQLite and controlled-file backup ZIP.                                                                    |
| `php artisan quality:recovery --verify=BACKUP.zip`  | Checks a ZIP in the private backup directory. Replace the example filename with the actual backup name.                              |
| `php artisan quality:recovery --restore=BACKUP.zip` | Restores into a fresh private folder and verifies the database and files. It leaves the running installation in place.               |
| `php artisan schedule:list`                         | Shows scheduled tasks. Enable `QUALITY_SCHEDULED_BACKUPS` and run Laravel's scheduler on the site host to execute scheduled backups. |

Before a site release, confirm HTTPS, worker and scheduler services, and a recovery test on the target host. Have the quality team run a document change, a real audit finding through CAPA, and a management review. If Q-Pulse history is needed at launch, obtain sign-off on the real export and its reconciliation separately.

## Troubleshooting

| What you see                                      | What to check                                                                                                                                                                       |
| ------------------------------------------------- | ----------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| **Site can't be reached**                         | Check the terminal that starts the web server. Open the address it prints. If dependencies are installed but the interface is missing, run `npm run build` from the project folder. |
| **I can sign in but can't see the workspace**     | Ask a PulseIQ admin to assign a role under **Users and roles**.                                                                                                                     |
| **A draft is missing from search**                | Finish review and publication. Drafts and superseded revisions are excluded from the live search index.                                                                             |
| **The index count isn't moving**                  | Check that the queue worker and Ollama are running and that the embedding model is saved. Refresh **Index status** and inspect any recorded failure.                                |
| **A PDF has no searchable text**                  | Check for selectable text. Use OCR for scanned pages and confirm the site's PDF extractor is configured.                                                                            |
| **Ask PulseIQ has no answer**                     | Check that the relevant approved revision is indexed and visible to your account. Try its exact document code in **Document search**.                                               |
| **Migration preview flags a code already in use** | Verify whether it is an existing document or a duplicate. Review the conflict before proceeding with an import.                                                                     |

For local troubleshooting, Laravel logs are under `storage/logs`. For engineering checks, run `php artisan test --compact` and `npm run types:check` from the project folder.
