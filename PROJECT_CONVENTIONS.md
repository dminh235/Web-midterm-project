
# EduSync-AJAX — Project Conventions (v1.1)

Technical conventions, API contracts, and team collaboration guidelines for the **EduSync-AJAX** academic management system comparing **Full-Page Reload**, **AJAX Fetch**, and **HTTP Long Polling** architectures.

---

## 1. Environment & Base Configuration

* **Project Name:** `EduSync-AJAX`
* **Repository:** `https://github.com/dminh235/Web-midterm-project.git`
* **Local Deployment Path (XAMPP):** `C:\xampp\htdocs\EduSync-AJAX`
* **Application Base Path (`BASE_URL`):** `/EduSync-AJAX`
* **Technology Stack:**
  * **Backend:** PHP 8.x (`strict_types=1`), PDO with MySQL/MariaDB.
  * **Frontend:** HTML5, Bootstrap 5, Vanilla JavaScript (ES6+, Fetch API, `AbortController`).
  * **Web Server:** Apache (XAMPP).

---

## 2. Directory Structure & File Ownership

```text
EduSync-AJAX/
├── api/                     # RESTful JSON endpoints
│   ├── dashboard.php        # [A] Dashboard KPI & summary statistics API
│   ├── grades.php           # [B] Grade CRUD REST API
│   ├── poll.php             # [B] HTTP Long Polling endpoint tracking data_version
│   ├── students.php         # [A] Student CRUD REST API (search, filter, sort, pagination)
│   └── ...                  # [B] Read-only catalog APIs (majors, classes, subjects)
├── assets/
│   ├── css/
│   │   └── style.css        # [Shared] Common stylesheet & status badges
│   └── js/
│       ├── benchmarks.js    # [A] RTT latency, payload size & JSON report exporter
│       ├── common.js        # [Shared] Shared frontend utilities
│       ├── dashboard.js     # [A] Dashboard state updates for ajax/polling modes
│       ├── grades.js        # [B] Grade management frontend logic
│       ├── polling.js       # [B] Shared Long Polling core (EduSync.createPoller)
│       └── students.js      # [A] Student management frontend logic
├── benchmarks/
│   └── index.php            # [A] Empirical performance benchmark interface
├── config/
│   ├── app.php              # [Shared] Application constants (BASE_URL, session config)
│   └── database.php         # [Shared] Singleton PDO database connection
├── dashboard/
│   └── index.php            # [A] Academic overview dashboard view
├── database/
│   ├── schema.sql           # [Shared] Database schema DDL
│   ├── seed.sql             # [Shared] Initial seed dataset
│   └── generate_data.php    # [A] CLI dataset generator (100 / 1,000 / 10,000 students)
├── grades/
│   └── index.php            # [B] Grade management interface (reload / ajax / polling)
├── includes/
│   ├── auth.php             # [Shared] Admin session authentication & CSRF helpers
│   ├── bootstrap.php        # [Shared] Core bootstrapper (config, session, helpers, DB)
│   ├── footer.php           # [Shared] Shared footer & Bootstrap/common JS includes
│   ├── header.php           # [Shared] Shared HTML head & CSS includes
│   ├── helpers.php          # [Shared] Core helpers: url(), e(), jsonResponse(), readJson()
│   ├── mode_switch.php      # [Shared] Communication mode switcher (reload / ajax / polling)
│   └── sidebar.php          # [Shared] Main navigation sidebar
├── services/
│   ├── dashboard_service.php# [A] KPI aggregations, score distribution & top students queries
│   ├── grade_service.php    # [B] Grade business logic & queries
│   ├── student_service.php  # [A] Student search, filtering, pagination & CRUD queries
│   └── version_service.php  # [Shared] Global data_version reader & atomic incrementer
├── students/
│   └── index.php            # [A] Student management interface (reload / ajax / polling)
├── index.php                # [Shared] Default entry point (redirects to Dashboard/Login)
├── login.php                # [Shared] Administrator login page
├── logout.php               # [Shared] Session logout handler
├── PROJECT_CONVENTIONS.md   # [Shared] Project technical conventions
└── README.md                # [Shared] Setup & usage documentation
```

### File Boundary Rules (Mandatory)

1. **Member A (`huynhbduy` — branch `feature/student-management`):** Owns all files tagged `[A]`.
2. **Member B (`dminh235` — branch `feature/grade-long-polling`):** Owns all files tagged `[B]`.
3. **No Cross-Module Edits:** Member A must not modify `assets/js/polling.js`, `api/poll.php`, `grades/*`, or `assets/js/grades.js` (and vice versa). Any changes to `[Shared]` files must be agreed upon and merged through `main` before use.

---

## 3. PHP Coding Standards, Database & Security

### 3.1. Strict Typing & 3-Tier Architecture

* Every `.php` file must begin with strict typing enabled:
  ```php
  <?php
  declare(strict_types=1);
  ```
* Maintain strict separation across three layers:
  * **View / Controller (`students/index.php`, `dashboard/index.php`, `grades/index.php`):** Parses request parameters, enforces authentication, invokes `services/`, and renders HTML.
  * **API Endpoints (`api/*.php`):** Enforces auth and CSRF checks, calls `services/`, and outputs JSON via `jsonResponse()`.
  * **Service Layer (`services/*.php`):** Encapsulates all SQL queries and domain logic; never echoes HTML or calls `exit` directly.

### 3.2. Standardized Helpers (`includes/helpers.php`)

* **Internal URLs:** Always build internal links and asset paths using `url('/students/index.php')` instead of hardcoding `/EduSync-AJAX/...`.
* **XSS Prevention:** Escape all dynamic output rendered into HTML using `e($value)` (`htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8')`).
* **JSON Input Parsing:** API endpoints must parse request payloads via `readJson()` and reject malformed JSON payloads.

### 3.3. Database & Data Integrity Rules

* Configure PDO with `PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION` and `PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC`.
* **SQL Injection Prevention:** Bind 100% of user-supplied values via PDO Prepared Statements (`prepare()` + `execute()`). For clauses that cannot be parameterized such as `ORDER BY` (`sort`, `order`), validate against an explicit allowlist (`in_array($sort, $allowedSorts, true)`).
* **Academic Domain Rules:**
  * Grading scale: `0.00` to `10.00` (rounded to 2 decimal places).
  * Passing threshold: `score >= 5.0` (**Passed** — `badge-passed`), `score < 5.0` (**Failed** — `badge-failed`).
* **Atomic `data_version` Updates:**
  * Every mutation (`INSERT`, `UPDATE`, `DELETE`) on `students` or `grades` (including CLI resets via `generate_data.php --reset`) must increment the version counter in `services/version_service.php` **within the same database transaction**.

### 3.4. Authentication & CSRF Protection

* **Admin Authorization:**
  * HTML pages call `requireAdmin(false)` (redirects unauthenticated requests to `login.php`).
  * JSON API endpoints call `requireAdmin(true)` (returns HTTP `401` JSON for unauthenticated requests).
* **CSRF Validation:**
  * HTML forms (`method="POST"`) in `reload` mode must include `<input type="hidden" name="csrf_token" value="<?= e(csrfToken()) ?>">`.
  * State-changing API requests (`POST`, `PUT`, `PATCH`, `DELETE`) must send the `X-CSRF-Token` header matching the active session token.

---

## 4. RESTful JSON API Standards

### 4.1. Unified Response Envelope

All endpoints under `api/*.php` must return `Content-Type: application/json; charset=utf-8` via `jsonResponse(array $body, int $status)`:

```json
{
  "success": true,
  "message": "Students retrieved successfully.",
  "data": {
    "items": [],
    "pagination": {
      "page": 1,
      "page_size": 10,
      "total_items": 100,
      "total_pages": 10
    },
    "data_version": 6
  }
}
```

### 4.2. HTTP Status Codes

| Status Code                   | Meaning            | Usage                                                                                         |
| :---------------------------- | :----------------- | :-------------------------------------------------------------------------------------------- |
| `200 OK`                    | Success            | `GET` list/summary, `PUT`/`PATCH` update, `DELETE` removal, or `poll.php` response. |
| `201 Created`               | Resource Created   | `POST` creation of a new student or grade record.                                           |
| `400 Bad Request`           | Malformed Request  | Invalid JSON syntax or missing required request structure.                                    |
| `401 Unauthorized`          | Unauthenticated    | Missing or expired Admin session when calling an API endpoint.                                |
| `403 Forbidden`             | Access Denied      | Missing or invalid `X-CSRF-Token` header.                                                   |
| `404 Not Found`             | Resource Not Found | Target `student_id` or grade record does not exist.                                         |
| `405 Method Not Allowed`    | Unsupported Method | HTTP method not supported by the endpoint (must send `Allow` header).                       |
| `409 Conflict`              | Data Conflict      | Duplicate primary key (`student_id`), duplicate email, or foreign key violation.            |
| `422 Unprocessable Entity`  | Validation Error   | Score out of `0–10` range, invalid email format, or invalid `class_id`.                  |
| `500 Internal Server Error` | Server Error       | Unhandled database exception or internal server failure.                                      |

### 4.3. Standard Collection Query Parameters (`GET`)

* `search`: Keyword search across ID, full name, or email.
* `major_id`, `class_id`, `subject_id`: Positive integer filter identifiers.
* `sort`: Allowlisted column name for sorting (default: `student_id`).
* `order`: Sort direction `asc` or `desc` (default: `asc`).
* `page`: 1-based page index (default: `1`).
* `page_size`: Number of records per page (`10`, `25`, `50`, `100`; default: `10`).

---

## 5. Communication Modes Convention (`reload`, `ajax`, `polling`)

All multi-mode pages (`students/index.php`, `grades/index.php`, `dashboard/index.php`) accept `?method=reload|ajax|polling` (default: `reload`).

### 5.1. `reload` Mode (Full-Page Reload)

* Search, filtering, sorting, and pagination execute via standard `GET` form submissions and links that reload the entire HTML document.
* Create, Update, and Delete actions execute via standard `POST` forms using the **PRG (Post/Redirect/Get)** pattern with session flash alerts.
* Long Polling scripts must not be started in this mode.

### 5.2. `ajax` Mode (AJAX JSON Fetch)

* Intercepts filter form submissions, pagination links, and CRUD modal submissions.
* Sends asynchronous `fetch()` requests to `api/*.php`, updates only the relevant DOM nodes (`<tbody>`, pagination controls, `v{data_version}` badge), and synchronizes URL query parameters via `window.history.replaceState()`.
* Must not open connections to `api/poll.php`.

### 5.3. `polling` Mode (HTTP Long Polling — `v1.1` Integration Contract)

1. **Script Loading Order in PHP Views:**
   `assets/js/polling.js` **must** be loaded before the module-specific JavaScript file:
   ```php
   <?php require_once __DIR__ . '/../includes/footer.php'; ?>
   <script src="<?= e(url('/assets/js/polling.js')) ?>"></script>
   <script src="<?= e(url('/assets/js/students.js')) ?>"></script>
   ```
2. **Shared Poller Core (`EduSync.createPoller`):**
   Modules **must not** implement custom `setTimeout` or `AbortController` polling loops. Instead, integrate via `window.EduSync.createPoller`:
   ```javascript
   const poller = window.EduSync.createPoller({
       pollUrl: config.pollApiUrl,
       getVersion: () => state.version,
       refresh: async (payload) => {
           // Update state.version and re-fetch list API
           // Must preserve active search, filters, sort, order, page, and page_size
       },
       onStatus: (status) => {
           // Update UI connection status badge
       }
   });
   poller.start();
   ```
3. **State Preservation on Sync:**
   When `refresh` triggers due to a remote `data_version` increment, the table refresh must preserve the user's current `search` query, `major_id`/`class_id`/`subject_id` filters, `sort`, `order`, `page`, and `page_size`.
4. **Lifecycle & Connection Management:**
   * Call `poller.stop()` immediately when switching modes (`a[href*="method="]`) or leaving the page (`beforeunload`, `pagehide`).
   * On temporary network or server interruption, reflect the reconnecting state via `onStatus` and automatically resume polling once connectivity returns.

---

## 6. Data Generation & Benchmarking Standards

### 6.1. CLI Dataset Generator (`database/generate_data.php`)

Run from the project root directory to generate standardized benchmark datasets:

```cmd
php database/generate_data.php --students=100 --reset
php database/generate_data.php --students=1000 --reset
php database/generate_data.php --students=10000 --reset
```

* Generates `N` deterministic student records along with **3 subject grade records per student** (`300`, `3,000`, and `30,000` `grades` rows respectively) and increments `data_version`.

### 6.2. Benchmark Metrics (`benchmarks/index.php`)

* Evaluates all three architectures under identical page sizes (`10`, `25`, `50`, `100` rows) and iteration counts (`3`, `5`, `10` runs):
  * **Full-Page Reload:** Measures latency and full HTML document byte size from `students/index.php?method=reload`.
  * **AJAX Fetch:** Measures latency and JSON payload byte size from `api/students.php`.
  * **Long Polling:** Measures latency and JSON version metadata byte size from `api/poll.php`.
* Exports standardized JSON reports (`edusync-benchmark-{N}students.json`) capturing `Min RTT (ms)`, `Avg RTT (ms)`, `Max RTT (ms)`, `Avg Payload (Bytes)`, and `Bandwidth Saved (%)` relative to Full-Page Reload.

---

## 7. Git Workflow, Commits & Pull Requests

### 7.1. Branch Strategy

* `main`: Protected integration branch; must always remain runnable and conflict-free. Never push directly to `main`.
* `feature/student-management`: Development branch for Member A.
* `feature/grade-long-polling`: Development branch for Member B.

### 7.2. Commit Message Format

Follow Conventional Commits with clear scope identifiers:

* `feat(<scope>): <description>` — New feature (e.g., `feat(analytics): implement Dashboard and Benchmarks modules`)
* `fix(<scope>): <description>` — Bug fix (e.g., `fix(benchmarks): handle missing poll endpoint gracefully`)
* `refactor(<scope>): <description>` — Code refactoring without behavior change (e.g., `refactor(students): integrate shared EduSync.createPoller`)
* `docs(<scope>): <description>` — Documentation updates (`README.md`, `PROJECT_CONVENTIONS.md`)

### 7.3. Pre-PR Checklist

1. Verify PHP syntax across all modified PHP files:
   ```cmd
   php -l path\to\file.php
   ```
2. Sync the latest `main` branch and resolve any conflicts locally before opening a PR:
   ```cmd
   git fetch origin
   git merge origin/main
   ```
3. Test all three modes (`reload`, `ajax`, `polling`) in the browser after a hard refresh (`Ctrl + F5`).
4. Open a Pull Request targeting `main`, merge using **Create a merge commit**, and keep the feature branch active for subsequent tasks.
