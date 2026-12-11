# Smart Village — Digital Maintenance and Management System

A web application that connects **villagers**, the **Gram Panchayat** and **maintenance
teams** around one shared complaint register. A resident reports a broken road, leaking
handpump, blocked drain or dead streetlight with a photograph and location; the Panchayat
assigns it to a crew with a priority; the crew updates the work and uploads a completion
photograph; the resident watches the status change in real time and rates the work.

Built for a hackathon demo with real village participation — a field visit, an awareness
session with residents, and collected feedback are recorded in the app itself.

**Stack:** HTML5 · CSS3 (custom design system, no framework) · JavaScript (ES modules) ·
PHP 8 (REST API) · MySQL / MariaDB (PDO, prepared statements).

---

## Quick start

### Option A — XAMPP / WAMP / MAMP (the usual demo setup)

1. Copy the project folder into the web root, e.g. `C:\xampp\htdocs\smart-village`.
2. Start **Apache** and **MySQL** from the XAMPP control panel.
3. Import the schema: open `http://localhost/phpmyadmin`, create/select the
   `smart_village` database and import `database/schema.sql`.
4. Create `config/config.local.php` (see below) with your MySQL credentials.
5. Open `http://localhost/smart-village/public/` in your browser.

### Option B — PHP's built-in server (no Apache needed)

```bash
bash scripts/db-init.sh        # create the database, load the schema, seed demo data
bash scripts/serve.sh 4000     # start the web server
```

Then open <http://localhost:4000>.

### Database configuration

`config/config.php` holds the defaults and reads environment variables when present
(`SV_DB_HOST`, `SV_DB_PORT`, `SV_DB_NAME`, `SV_DB_USER`, `SV_DB_PASS`). For a real server,
copy `config/config.php` to `config/config.local.php` and edit the credentials — that file
takes precedence and is git-ignored, so real passwords are never committed.

```php
<?php
return [
    'db' => [
        'host' => '127.0.0.1', 'port' => '3306', 'name' => 'smart_village',
        'user' => 'root', 'pass' => '', 'charset' => 'utf8mb4',
    ],
    'app' => [
        'name' => 'Smart Village',
        'tagline' => 'Digital Maintenance and Management System',
        'sla_hours' => 48,
        'upload_dir' => __DIR__ . '/../public/uploads',
        'max_upload' => 5 * 1024 * 1024,
    ],
];
```

---

## Demo accounts

All demo accounts use the password **`village@123`**.

| Role | Email | What you can do |
| --- | --- | --- |
| Villager | `villager@example.com` | Report a complaint, track it, rate the work |
| Panchayat | `panchayat@example.com` | Dashboard, assign teams, set priority and SLA |
| Maintenance team | `team@example.com` | Accept jobs, start work, resolve with a photo |

Extra accounts: `ramesh@example.com`, `anita@example.com`, `priya@example.com` (villagers),
`road.crew@example.com`, `sanitation@example.com`, `lighting@example.com` (other crews).

A suggested demo path: sign in as the villager and report a complaint → sign in as the
Panchayat and assign it to a crew → sign in as the crew, start the work and resolve it with
a completion photograph → sign back in as the villager to see the timeline and rate it.

---

## How the system works

**Three roles, one register**

| Role | Home screen | Core actions |
| --- | --- | --- |
| Villager | My complaints | Report an issue (category, ward, landmark, photo, GPS), track status, rate the work |
| Panchayat | Dashboard | See every complaint, filter by status/ward/category, assign a team, set priority |
| Maintenance crew | Jobs board | Accept an assigned job, mark work in progress, resolve it with a note and photo |

**Complaint lifecycle**

`submitted → assigned → in_progress → resolved`
(rejected is possible when a report is not valid for the Panchayat to act on)

Every transition is written to `complaint_updates`, which is what the resident sees as a
timeline on the complaint detail page. Resident photos and completion photos are shown
side by side so the before/after of the repair is visible.

**Responibility is measured.** Every complaint carries a 48-hour SLA deadline. The
dashboard reports how many jobs were closed within the deadline, how many were late, the
average repair time in hours, the resolution rate, the resident rating and breakdowns by
category, ward, team and month.

**Field visit and awareness.** `visit.html` records the village visit plan, the digital
awareness session plan and collects feedback from residents — including anonymous feedback
from people who used the system at the panchayat office rather than online. That feedback
is mixed into the same ratings the dashboard shows.

---

## Project structure

```
smart-village/
├── api/                     REST endpoints (JSON in, JSON out)
│   ├── register.php         create a villager account
│   ├── login.php  logout.php  me.php
│   ├── complaints.php       list (role-scoped + filters) / create
│   ├── complaint.php        one complaint + its timeline
│   ├── assign.php           Panchayat assigns a team, priority and SLA
│   ├── status.php           crew starts / resolves work (photo required to resolve)
│   ├── stats.php            dashboard KPIs, charts, teams
│   └── feedback.php         resident rating + field-visit feedback
├── includes/
│   ├── bootstrap.php        config, session, PDO connection
│   └── helpers.php          JSON responses, validation, uploads, ticket codes
├── config/
│   ├── config.php           defaults + environment overrides
│   └── config.local.php     your credentials (git-ignored)
├── database/schema.sql      full MySQL schema
├── public/                  web root
│   ├── index.html           landing page with live stats
│   ├── login.html  register.html
│   ├── report.html          report a complaint
│   ├── my-complaints.html   resident's register
│   ├── complaint.html       status timeline + rating
│   ├── admin.html           Panchayat dashboard
│   ├── team.html            crew job board
│   ├── visit.html           field visit + awareness + feedback
│   ├── css/style.css        design system (light + dark theme, responsive)
│   ├── js/core.js           API client, session, toasts, shared components
│   ├── router.php           router for `php -S`
│   └── uploads/             complaint and completion photographs
├── scripts/
│   ├── start-server.sh      start the database and the web server
│   ├── start-db.sh  serve.sh  db-init.sh
│   ├── php.sh               resolves the PHP binary
│   ├── migrate.php  seed.php
│   ├── check.sh             static validation (PHP lint, JS syntax, asset + HTTP checks)
│   └── test-api.sh          end-to-end API test across all three roles
└── storage/logs/            server and application logs (git-ignored)
```

---

## API reference

All endpoints accept and return JSON. Authentication is a PHP session cookie; every
response is `{ "ok": true, ... }` or `{ "ok": false, "error": "message" }`.

| Method | Endpoint | Role | Purpose |
| --- | --- | --- | --- |
| POST | `/api/register.php` | public | Create a villager account |
| POST | `/api/login.php` | public | Sign in, returns the user and role |
| POST | `/api/logout.php` | any | End the session |
| GET | `/api/me.php` | any | Current session, plus the team list |
| GET | `/api/complaints.php` | any | List complaints scoped to the caller's role; supports `status`, `category`, `ward` filters |
| POST | `/api/complaints.php` | villager | Report a complaint (JSON body or multipart with `photo`) |
| GET | `/api/complaint.php?id=` | any | One complaint with its timeline and photos |
| POST | `/api/assign.php` | panchayat | Assign a team, set priority and reissue the SLA |
| POST | `/api/status.php` | team | Move a job to `in_progress` or `resolved` (a note and completion photo are required to resolve) |
| GET | `/api/stats.php` | any | KPIs, monthly series, category/ward/team breakdowns |
| POST | `/api/feedback.php` | any | Rating for a complaint; anonymous is allowed for `field_visit` feedback |

Example — report a complaint:

```bash
curl -c jar.txt -X POST http://localhost:4000/api/register.php \
  -H 'Content-Type: application/json' \
  -d '{"name":"Sunita Devi","email":"sunita@example.com","phone":"9876500010","password":"village@123","password_confirm":"village@123","ward":"Ward 1"}'
```

---

## Security notes

- Passwords are stored as bcrypt hashes (`password_hash` / `password_verify`).
- Every query uses PDO prepared statements — no string-concatenated SQL.
- All write endpoints re-check the caller's role server-side; the UI hiding a button is
  never the only protection.
- Uploads are restricted to JPG, PNG and WEBP, capped at 5 MB, given random filenames and
  stored outside the executable include paths. `public/uploads/.htaccess` stops Apache
  from executing anything in that directory.
- Every response is returned as JSON with the correct content type; errors never leak SQL
  details (`display_errors` is off in `includes/bootstrap.php`).
- Sessions store only the user id and role; the password hash is never exposed by any
  endpoint.

Before deploying publicly: turn on HTTPS, set a real `Session.cookie_secure`, disable the
demo accounts, and move `config/config.local.php` outside the repository.

---

## Checks and tests

```bash
bun run build     # PHP lint + JS syntax + page/asset validation
bun run check     # the above plus live HTTP checks against the running server
bun run test      # end-to-end API flow across all three roles
bun run db:seed   # reset the demo data
```

`scripts/test-api.sh` walks the whole journey — register → report → Panchayat assigns →
crew starts and resolves with a photograph → the resident sees the timeline and rates it —
and also asserts that a villager cannot assign work, that anonymous users cannot list or
update complaints, and that short descriptions are rejected.

---

## Field visit and awareness session

The demo is not only a screen recording. The plan behind the project:

1. **Visit the village** and talk to residents about how problems are reported today —
   usually a phone call to the sarpanch, which works but is hard to track and easy to lose.
2. **Demonstrate the system** live: register a complaint on the spot with a photograph of
   the actual problem, assign it in the Panchayat dashboard and close it with a
   completion photo.
3. **Run a digital awareness session** at the community hall — how to register, how to
   report, how to track a ticket, and why the completion photograph matters.
4. **Collect feedback** in the app (anonymous field-visit feedback is supported) and use it
   to improve the wording of the form and the language of the interface.

The `visit.html` page holds the session plan and the feedback summary, so the outcome of
the visit is part of the project's evidence rather than a separate document.
