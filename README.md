# Enterprise AI Hub

**Investigate factory jobs across production, purchasing, maintenance, quality and finance from one dashboard.** Search job and department records, open the evidence behind an answer, and use an Ollama model to help interpret supported questions.

[Quick start](#quick-start) · [User guide](#user-guide) · [Integration guide](#integration-guide) · [Deploying](#deploying)

![Factory dashboard showing the department navigation and sample factory activity](docs/images/dashboard.jpg)

## Quick start

Use a local checkout with PHP 8.5, Composer, Node.js 24 or newer, npm, and the PDO SQLite extension. Ollama is needed for model-assisted answers. The app also includes database-backed record views and job investigation.

```sh
composer setup
php artisan db:seed
php artisan serve
```

Run the setup command on a fresh local installation. It installs dependencies, creates and configures the local environment, runs migrations and builds the frontend. Open [the local app](http://localhost:8000) and sign in with the seeded demo account `manager@alder-span.example` and password `password`. The demo represents one fictional factory, Alder Span Engineering, with 150 linked job scenarios spanning eight departments. Use the demo accounts and data on a local instance.

## User guide

### Investigate a job or ask across jobs

1. Open **Investigate a job** in the sidebar.
2. Ask a question in plain English. Include a job code when the question is about one job.
3. Select **Investigate**. Follow the progress message while the app looks up records and, for supported questions, waits for Ollama.
4. Open the linked job, purchase order, work order or quality record to check the evidence. Finance and other restricted departments follow your account's access permissions.

Use a department page when the question belongs to one team. For a broader question, include a date range or a supplier, machine or job code if you know it. If a department is restricted, ask a Manager to review your access. If a search returns no records, check the identifier on the relevant department page.

Try these with the demo data.

| Question | What to look for |
| --- | --- |
| Why did JOB-1042 finish late and go over budget? | Delivery delay, machine downtime, rework and job costs. |
| Give me an overview of JOB-1100. | The matching records across departments. |
| How many jobs are on the system? | A count across the production records. |
| Which suppliers delivered late most often? | Open **Purchasing** and check the orders behind the answer. |

![Investigate workspace for entering cross-department factory questions](docs/images/investigate.jpg)

### Choose a model and manage access

Choose an available Ollama model from the app's model selector. Managers can open **Ollama models** to choose the default or pull a model by tag. If the catalog is empty, check that the app server can reach Ollama.

Under **Administration → Users & permissions**, a Manager can select a user's role and save it, or use **Department access** to restrict a department. The last Manager cannot be demoted. Finance and HR are Manager-only in the demo.

## Integration guide

The app uses Laravel 13, Vue and Inertia 3. Start with a separate database and a small export from one source system, then verify the results before connecting scheduled imports.

### 1. Connect Ollama

Set these variables in the Laravel deployment environment. The base URL must be reachable from the Laravel server.

```dotenv
OLLAMA_URL=http://127.0.0.1:11434
OLLAMA_PURCHASING_MODEL=qwen3.5:4b
```

Pull the model on the Ollama host or use **Ollama models** as a Manager. When Laravel runs in a container, use the address of the Ollama service on the application network. Confirm the model appears in the selector and ask a test question.

![Manager Ollama settings showing model selection and import controls](docs/images/ollama-settings.jpg)

### 2. Map your factory records

Implement an import or sync for your ERP, maintenance, quality or other source systems. The repository includes a demo seeder and a shared record schema. Live connectors are integration work.

| Application table | Map from your system |
| --- | --- |
| `factories` | The site code, display name and date range covered by the data. |
| `factory_agents` | The department slug, record type and access level. Preserve the application slugs used by tool queries. |
| `factory_records` | A stable, globally unique record code, agent slug, job code where applicable, record date, title, status and JSON details. |

Use the same job code across departments so a purchase order, work order and cost report can be linked to the production job. Store dates as ISO dates and check that dates display in UK format. Preserve the detail keys and types consumed by the existing tools. For example, production queries read `Due date`, `Planned hours` and `Actual hours`. Use idempotent upserts so rerunning an import updates the same records.

Start with the [schema migrations](database/migrations), [demo field mappings](database/seeders/FactoryDemoSeeder.php) and [MCP tools](app/Mcp/Tools). Use read-only source credentials for an inbound sync and keep credentials in the deployment environment.

For example, an ERP job can map to the following `factory_records` row. A related purchase order should use its own unique `code` and the same `job_code`.

```json
{
  "code": "JOB-2042",
  "agent_slug": "production",
  "job_code": "JOB-2042",
  "recorded_on": "2026-11-30",
  "title": "Valve housing",
  "status": "Completed late",
  "details": {
    "Due date": "2026-11-25",
    "Planned hours": 80,
    "Actual hours": 92
  }
}
```

Create the factory and department rows before importing records. On a test database, import the same batch twice and confirm the record count stays the same. Then change one source record and confirm the next import updates it. Reject or report rows with missing identifiers, invalid dates or unknown department slugs before scheduling the sync.

![Production record view for checking imported job dates and hours](docs/images/production-records.jpg)

### 3. Verify retrieval and permissions

- Trace one imported job from its production record through the related departments. Compare dates, quantities and costs against the source system.
- Check a Manager account and an Operator account against the same restricted record.
- The [Laravel MCP route](routes/ai.php) is `POST /mcp/factory`. It uses the Laravel web session and verified-user middleware. External MCP clients need an authentication setup compatible with the deployment. The app also uses the MCP tools internally. Retrieval reads structured database records.

## Deploying

GitHub hosts the source. Deploy the app to a Laravel-capable host with its web root set to `public/`. Use a production database, HTTPS and mail delivery. Set `APP_ENV=production`, `APP_DEBUG=false` and the deployment URL. Back up the database and run `php artisan migrate --force` during deployment.

On a fresh database, temporarily enable `FACTORY_PUBLIC_REGISTRATION=true` and register the first account before opening the site to users. That account becomes a **Manager**. Later signups become Operators. With public registration disabled, a server administrator can provision the first Manager interactively.

```sh
php artisan factory:create-user owner@example.com "Factory Manager" --manager
```

Run `npm run build` when deploying frontend changes. Keep live database files, environment files and logs out of the repository.

## Licence

[MIT](LICENSE)
