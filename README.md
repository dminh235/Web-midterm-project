# EduSync — Student Management System

PHP/MySQL demonstration for Web Programming & Applications (503073), Topic 2: AJAX. Students and Grades offer Full-Page Reload, Fetch API and version-based Long Polling. Catalog management uses AJAX CRUD; Dashboard is server-rendered.

## Local setup (Windows / XAMPP)

1. Clone the repository and place it at `C:\xampp\htdocs\EduSync-AJAX` (or update `BASE_URL` in `config/app.php` to match your directory).
2. Start Apache and MySQL/MariaDB in XAMPP. Use a **new, empty** `student_management` database for a clean installation. Back up existing data; do not reimport schema over an existing working database.
3. In phpMyAdmin import `database/schema.sql`, then `database/seed.sql` into `student_management`.
4. Copy `config/database.local.example.php` to `config/database.local.php` and configure your local DB credentials. Do not commit the local configuration.
5. From the repository root run in PowerShell:

   ```powershell
   & 'C:\xampp\php\php.exe' database/seed_admin.php
   & 'C:\xampp\php\php.exe' database/generate_data.php --students=100
   ```

   On a database already containing student records, the generator refuses to run without `--reset`. This flag replaces **all Students and Grades** and preserves Admin/catalog; only use on a backed-up demo database.
6. Open `http://localhost/EduSync-AJAX/`. Sign in with the local demo account `admin` / `Admin@123`. Do not publish this demo account on the public Internet.

## Demo and experiments

- Students: search by ID/name; filter by major/class; sort/paginate; add, edit, delete and open Details.
- Grades: filter by student/major/class/subject, add/edit/delete, check Passed/Failed.
- Use the same filters and page size for equivalent search trials. Reload searches on submit; AJAX and Long Polling search automatically after a 300 ms debounce. For controlled submit trials, prepare the filters first, paste the same search term and submit before the debounce fires; confirm in DevTools that only the intended search request was sent. Repeat any trial with extra unintended requests.
- Open Grades in two tabs (observer Long Polling, writer AJAX). Change a grade and observe the new snapshot without F5. A shared version increments in the same DB transaction as every successful write. The poll endpoint releases the session lock before waiting.
- Use Chrome DevTools Network/Timing and DOM evidence to compare actual navigation, AJAX and waiting Long Polling. Include all requests needed for the update; retain raw measurements.
- To test dataset sizes use `database/generate_data.php --students=100|1000|10000 --reset` with one supported number at a time. Back up first.

See `DEPENDENCIES.md` for software requirements. All development is tracked with Git; the course report and experimental evidence are submitted separately.
