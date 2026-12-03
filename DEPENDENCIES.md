# Dependencies

- PHP 8.2+ (tested development environment reported PHP 8.2.12 via XAMPP). Extensions: PDO, pdo_mysql, session, JSON, ctype, standard string/regex functions.
- Apache 2.4 (XAMPP), MySQL 8 or MariaDB 10.4+ with InnoDB, foreign keys and transactions. Development environment reported MariaDB 10.4.32.
- Bootstrap 5.3.3 CSS and JS bundle are vendored under `assets/vendor/bootstrap/`; see the bundled LICENSE and file headers for version and licensing.
- Chrome or another modern browser with Fetch, AbortController, URLSearchParams and CSS container queries. DevTools is required for the experiment.
- No Composer or npm install is required for the application. No remote CDN dependency is needed.

Record the exact Apache, browser, OS and database versions from the machine used for the final experiment in the report. The above requirements are not a substitute for final environment verification.
