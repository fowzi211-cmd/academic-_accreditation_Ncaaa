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

## One entry page for several universities

Each university has its own copy, address and accounts. On the copy you run yourself, an administrator lists them under Administration > University portal. Visitors then choose their university at `/portal`, without an account, and go to its sign-in page. The list is public, so hide a university that does not want to be shown. While the list is empty, `/portal` opens the sign-in page of the copy itself.

## Payment settings

An administrator stores the provider, currency, mode and keys under Administration > Payment settings, after confirming the account password. Secret keys are encrypted with a key derived from `audit_key` in `quality_system_config/application.php` and are never shown again. If `audit_key` is lost or changed, enter them again.

Moyasar is connected; the other providers can be stored but not used yet. To start:

1. Choose Moyasar, enter the test keys from the Moyasar account, allow online payment and save.
2. Under Administration > Payment requests, create a request and pay it with a test card from the Moyasar documentation.
3. Enter the live keys and switch the mode to live when the test works and Moyasar has activated the account.

Payers enter their card on Moyasar's page, never on the platform. A request is marked as paid only after the platform asks Moyasar about it. If the copy opens from the internet, enter its address in the settings: the payer then returns to it and Moyasar reports payments to `/pay/.../notice`. Without an address, use "Update state" in the list. The server needs outgoing access to `https://api.moyasar.com` and the PHP extension `curl`. Refunds are made in the Moyasar account, and a payment request does not replace a tax invoice.

## E-mail alerts

The platform can write to each member about the work waiting for them: what is late, due within seven days or waiting for their decision. Planners also see how much work of their members is late and how much has no responsible person. Nobody without such work gets a message.

1. Get an address for sending, the server name, port and encryption from the IT department. The server must accept a user name and password, or be an internal server that needs none. Services that only accept sign-in through a browser (OAuth) are not supported; some others need an app password.
2. Enter them under Administration > E-mail settings, save, and send a test message to your own address.
3. Choose the days and the hour, and turn the alerts on.

Members choose every sending day, once a week or never, and their language, under E-mail alerts in their account menu.

- The scheduled task of step 6 sends the messages: every five minutes it runs `scripts/monitor_health.ps1`, which calls `scripts/send_mail_alerts.php`. Elsewhere, run that script every few minutes. The settings page warns when it has not run.
- Each person gets at most one message a day. When the server cannot be reached, the platform tries again every half hour on the same day. A single refused message is tried three times.
- Messages leave the platform with titles of work and dates, so use the institution's own mail server.
- The mail password is encrypted like the payment keys and is never sent without encryption. The certificate of the server must be valid for its name.
- Lines about sent messages are removed after 180 days.

## A copy for demonstrations

To show the platform with content, make a separate installation with steps 1 to 3, skip `/setup`, and run

```
php scripts/demo_data.php
```

It fills the copy with an invented Arabic university: one program with its study plan and course specifications, a closed and a current academic year, indicators, course reports, committees with signed minutes and an open vote, policies approved in a meeting, proof in every state of review, activities, improvement actions and tasks. Dates follow the day it runs. It prints one account for each role and a random password that is shown once and not stored.

- It refuses to run where any account exists, so it cannot touch an installation in use. There is no command that removes the data: delete the demonstration installation and make a new one.
- Everything is invented. Never enter real data in the copy, and never turn it into the university's own installation.

## For developers

`database/baseline/structure.php` holds the tables of an empty installation and names the migrations it already contains. Newer migrations run on top of it, so a schema change needs only a migration, as before.
