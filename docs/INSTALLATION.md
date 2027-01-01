# Installing a copy for a new university

Needed on the server: PHP 8.2 or newer with PDO MySQL, `mbstring`, `zip` and `fileinfo`, MariaDB 10.4 or newer, a web server, and Composer. The Windows service, backup and monitoring scripts expect the project in `C:\quality_system`.

1. Copy the project to the server and run `composer install --no-dev` inside it.
2. Run `php scripts/new_installation.php`. Optional values, in order: database address, port, database name, administrator account (`127.0.0.1 3306 quality_system root`). It asks once for the password of that administrator account and does not store it. It then
   - creates the database and two accounts limited to it, one for the application (rows only) and one for updates and backups;
   - writes the private configuration to `quality_system_config` next to the project folder;
   - creates all tables and the accreditation standards and criteria;
   - prints a one-time **setup code**.
   It refuses to run where a configuration or database of that name exists.
3. Keep `quality_system_config` and `quality_system_storage` outside the web root and readable only by the service accounts. Configure the web server from `deployment/apache`, with a certificate for the server's own address. `QUALITY_CONFIG_DIR` and `QUALITY_STORAGE_ROOT` move these folders elsewhere; set them for the web server and for the command line.
4. Open `/setup` over HTTPS. Enter the university, college, department, first program, academic year, administrator account and the setup code. The page closes for good once the first account exists.
5. Sign in, then add users, assign responsibilities under Accreditation gaps, and add further programs.
6. Turn on the scheduled backup with `scripts/install_scheduled_maintenance.ps1`.

Later updates: back up, replace the code, then run `php database/migrate.php`.

## For developers

`database/baseline/structure.php` holds the tables of an empty installation and names the migrations it already contains. Newer migrations run on top of it, so a schema change needs only a migration, as before.
