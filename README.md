# Town Hotel Kenitra

Town Hotel Kenitra takes a guest from reservation through check-in, checkout and payment. Reception and management work within their assigned hotel. Housekeeping staff sign in to a room board where they can update readiness. The application uses React, TypeScript, Laravel 12 with Sanctum, and MySQL 8. Rates and invoices use Moroccan dirhams (MAD).

## Staff roles

Staff sign in with their own work email and password. The account’s assigned role controls the screens and API operations available at its hotel.

| Role | Access |
| --- | --- |
| Hotel manager | All reception operations, plus **Team** to create staff accounts and change assignments between reception and housekeeping. |
| Receptionist | Reservations, arrivals, departures, guests, room readiness, invoices, payments and daily collections. |
| Housekeeping | The **Ménage** queue and room board for cleaning and maintenance updates. |

Sign in with your assigned staff account. Managers can open **Team** to create accounts for reception and housekeeping. Manager appointments are made outside the hotel team screen.

## Direct booking

Guests can open [Book a stay](http://127.0.0.1:5173/book), search by date and confirm a room type at its displayed rate. The guest receives a reference and pays at the hotel. The confirmed reservation appears in reception under **Direct**.

## Hotel operations

Open **Current guests** in reception to see who is checked in, ordered by room. After checkout, the stay appears in **Past reservations**, with the most recent checkout first. Search either list by guest name, room number or reservation reference.

- Under **Reservations → In-house**, select the guest's name and **Change room**. Reception can move the guest to a clean room at the booked rate for the remaining nights. Record any outstanding key return first. Choose cleaning or maintenance for the old room. The invoice shows the nights in each room and credits the original payments.
- In **Ménage**, assign a cleaner, start cleaning and mark the room clean. The queue lists the earliest upcoming arrivals first. Assigned staff and cleaning progress also appear on the room board. Managers can create housekeeping accounts in **Team**.
- In **Daily collections**, select the business date and enter the shift's opening float and counted cash. A closing saves the employee, expected cash and count. Later closings for that date include newly posted cash receipts. Each date is reconciled separately.
- In the manager's **Reports** view, select a period through today. Occupancy counts actual occupied nights against the current number of rooms. Room revenue uses the issue date of each non-void invoice and excludes tax and extras. Booking-source counts use the reservation creation date.

## Try a reservation

With the local servers running, open [staff sign-in](http://127.0.0.1:5173/login) and enter your receptionist or manager credentials.

1. Choose **New reservation** or select an open night in the reservation calendar. Enter the guest’s full name and phone number. For a returning guest, select their registered guest record.
2. Enter the arrival date, expected local arrival time, nights, adults and children. Check the departure date and room. Select the booking source, such as Booking.com or Expedia, and record any room payment already received with its method.
3. Review the nightly rate and stay total, then choose **Confirm reservation**. The booking appears in the **Reservation register**. The reservation system checks availability again when saving to prevent overlapping bookings for the same room.
4. For a stay arriving today, open **Overview → Today's arrivals** and choose **Check in**. The room becomes occupied. A check-in requires a clean, available room during the reserved dates.
5. On departure day, use **Today's departures → Check out**. For an early or overdue checkout, open **Reservations → In-house**. Checkout issues one invoice and sends the room to cleaning.
6. Open **Past reservations → Invoice / payment** to view the itemized stay. Enter an amount to record an installment or leave it blank to settle the remaining balance. Choose **Save as PDF** in the browser print dialog to download the invoice and its payment history.
7. In **Room board**, filter for **cleaning needed**. After housekeeping finishes, select **Mark clean** to make the room available again.

### Shift handover

Receptionists and managers can open **Shift handover** to leave a note for the next shift. Enter a reservation number to show the guest and room alongside the note, or leave it blank for a general desk task. Open notes appear in the front desk overview count. Choose **Mark handled** when the task is complete. The **Handled** tab keeps the original note, author, and the name and time of the first acknowledgment.

### Factures and ménage

**Factures** lists invoices issued at checkout. Search by guest name or invoice number. Select **Enregistrer un paiement** to record an installment or settle the balance in cash, by card, or by bank transfer. **Imprimer la facture** opens the itemized French invoice. Each recorded deposit or payment also has an **Imprimer le reçu** link in the guest account, invoice or **Daily collections**. Use **Imprimer ou enregistrer en PDF** on the document to choose a printer or save a PDF.

**Ménage** lists rooms awaiting cleaning. After cleaning a room, select **Mark clean** to return it to reception as available. Housekeeping staff land on this queue and can switch to **Room board** to manage maintenance holds.

### Walk a customer through the guest account

1. Check in a demo guest, then open **Reservations → In-house → Guest account**. The account starts with the room nights and booked rate.
2. Under **Extra charge**, post two breakfasts at 60.00 MAD each. The account adds 120.00 MAD before tax. Under **Deposit**, record 100.00 MAD in cash received at the desk. The account shows the receipt and reduces the balance.
3. Check out the guest. The invoice keeps the room and breakfast prices and credits the cash already received. Record part of the balance by transfer, then settle the remainder by card. The print view lists the amounts, methods and receipt numbers.
4. Open **Daily collections** and choose the business date. Compare cash with the till and card or transfer amounts with the terminal or bank report. Each receipt identifies the stay, local posting time and employee. Totals cover every page of receipts for that property.

Reception can record an advance at booking or open the reservation and select **Record payment** before arrival. In-house guests can also make deposits against their pre-tax charges. Receipts appear in daily collections and count toward the final invoice. The booking form’s **Paid in full** covers the quoted room price. Extras and tax are finalized at checkout. The front desk records funds collected externally. Previously settled invoices retain their paid balances.

### No-shows, guest flags and billing

- **Upcoming** includes all outstanding confirmed reservations, including overdue arrivals. Reception can cancel a confirmed reservation or mark it as a no-show from its arrival date. Releasing the booking keeps any cleaning, maintenance or occupancy hold on the room.
- Open **Guest book → Guest details** for completed stays and total MAD received on them, including partial payments. Adding a guest to the blacklist requires a reason. The booking form shows that reason and the API rejects new bookings until reception removes the flag.
- The invoice bills the originally booked nights and nightly rate, including on early checkout, plus posted extras. The hotel’s tax rate applies to that subtotal at issue time and defaults to zero. Issued line items and tax keep their original values when rates change.
- Stay dates use the Africa/Casablanca timezone. An in-house stay blocks overlapping reservations. A following guest can book the departure date and check in after the previous guest checks out and the room is cleaned.

### Demo artwork

The demo property's [courtyard image](frontend/public/amande-blue-courtyard.jpg) was generated with the built-in ImageGen tool using this prompt.

> Photorealistic editorial photograph for a boutique Marrakech riad: a bright whitewashed courtyard, striking cobalt blue arched doors and shutters, intricate blue-and-white Moroccan zellige, and a still blue pool. Crisp architectural details, natural daylight, restrained blue-and-white palette. Wide landscape composition with the doorway near the center for mobile crops. No people, text or logos.

## Project references

- [MVP, four staff roles and acceptance criteria](docs/design.md#the-first-useful-release)
- [System architecture and technology choices](docs/design.md#architecture)
- [Entity relationship diagram and database constraints](docs/design.md#relational-design)
- [OpenAPI specification for reception, housekeeping, guests and invoices](docs/openapi.yaml)
- [Laravel routes for availability and reservations](backend/routes/api.php)

## Folder structure

```text
hotelflow/
  frontend/                  React + TypeScript application
    src/App.tsx              Staff sign-in and routes
    src/Reception.tsx        Reception overview and room board
    src/GuestBook.tsx        Guest registration and search
    src/Reservations.tsx     Reservation register and stay transitions
    src/InvoiceDialog.tsx    Itemized invoice, payment and print link
    src/session.ts           CSRF and session requests
    src/ConnectionStatus.tsx API diagnostics and retry
    src/App.test.tsx         Diagnostic and sign-in workflows
    src/index.css            Responsive light and dark styles
    vite.config.ts           Local proxy from /api to Laravel
  backend/                   Laravel API
    app/Http/Controllers/    Staff sessions, reception and reservations
    app/Services/            Booking transactions and availability checks
    app/Models/              Eloquent models
    bootstrap/app.php        Registers API and web routes
    routes/api.php           Versioned API endpoints
    database/migrations/     Ordered database changes
    tests/Feature/           HTTP behavior tests in Pest
  docs/
    design.md                MVP, architecture, ERD and roadmap
    openapi.yaml             Machine-readable API specification
```

## Restart the prepared Windows demo

After a reboot, open PowerShell in `hotelflow`. Start the project's MySQL instance on port 33317 and the Laravel API on port 8000.

```powershell
$dbConfig = (Resolve-Path 'backend/storage/app/private/development-mysql/my.ini').Path
Start-Process -FilePath 'C:\Program Files\MySQL\MySQL Server 8.0\bin\mysqld.exe' -ArgumentList ('--defaults-file="' + $dbConfig + '"') -WindowStyle Hidden
cd backend
php artisan migrate
php artisan serve --host=127.0.0.1 --port=8000
```

In a second PowerShell terminal at `hotelflow`, start the frontend. Keep both terminals open while using the [reception desk](http://127.0.0.1:5173/reception).

```powershell
cd frontend
npm.cmd run dev
```

## Set up a fresh checkout

Start in the `hotelflow` directory. Commands below use PowerShell. Use `npm` in place of `npm.cmd` on macOS or Linux.

### 1. Check the toolchain

```powershell
php -v
php --ri pdo_mysql
composer --version
node --version
npm.cmd --version
```

Use PHP 8.2–8.5 with PDO MySQL, Composer 2, Node 22.12 or newer in the 22.x line, and MySQL 8 with InnoDB. This project uses Laravel 12 for the local PHP 8.2 runtime. Its security support ends February 24, 2027. Plan the PHP and Laravel upgrade before public deployment. [Laravel support policy](https://laravel.com/docs/12.x/releases#support-policy) · [Vite setup](https://vite.dev/guide/)

### 2. Prepare the API

```powershell
cd backend
composer install
if (!(Test-Path .env)) { Copy-Item .env.example .env }
```

On a fresh checkout run `php artisan key:generate` once. Keep the generated key in the local environment. The prepared workspace already has a development key.

Use an administrator session on your local **MySQL 8** server for the following one-time SQL. Check the first query before creating anything. Use an unused database and account name, and replace the password placeholder with a unique local password. If you already have a dedicated development database, reuse its assigned credentials.

```sql
SELECT VERSION(), @@port;
CREATE DATABASE hotelflow CHARACTER SET utf8mb4;
CREATE USER 'hotelflow_app'@'127.0.0.1' IDENTIFIED BY 'replace-with-a-local-password';
GRANT ALL PRIVILEGES ON hotelflow.* TO 'hotelflow_app'@'127.0.0.1';
```

In `backend/.env`, set `DB_HOST=127.0.0.1`, the server's `DB_PORT`, `DB_DATABASE=hotelflow`, `DB_USERNAME=hotelflow_app` and the matching `DB_PASSWORD`. Quote the password if it contains spaces or a hash. The application key and database password belong only in the ignored local file.

```powershell
php artisan config:clear
php artisan migrate
php artisan db:seed
php artisan migrate:status
php artisan test
php artisan serve --host=127.0.0.1 --port=8000
```

Expect the initial users, cache and jobs migrations to show **Ran**. Running `migrate` again should report `Nothing to migrate`. The public health response checks Laravel's HTTP path. The migration status check separately verifies that Laravel authenticated to MySQL.

### 3. Connect the browser

Open a second terminal at `hotelflow`.

```powershell
cd frontend
npx.cmd --yes npm@11 ci
npm.cmd test
npm.cmd run build
npm.cmd run dev
```

The local seeder creates six rooms and two development accounts. For reception, use `reception@example.test` with password `HotelFlow-Demo-204`. For management, use `manager@example.test` with password `HotelFlow-Manager-Demo-204`. These accounts work only in the local environment.

## Shut down the prepared demo

Press Ctrl+C in the Vite and Laravel terminals. From `hotelflow`, stop the dedicated MySQL instance cleanly with its local client configuration.

```powershell
$clientConfig = (Resolve-Path 'backend/storage/app/private/development-mysql/admin.ini').Path
& 'C:\Program Files\MySQL\MySQL Server 8.0\bin\mysqladmin.exe' "--defaults-file=$clientConfig" shutdown
```

## Diagnostics

Vite forwards `/api` and `/sanctum` requests to Laravel on port 8000. With both servers running, check the API directly and through the frontend proxy.

```powershell
Invoke-RestMethod http://127.0.0.1:8000/api/v1/health
Invoke-RestMethod http://127.0.0.1:5173/api/v1/health
```

Both must return `service = HotelFlow` and `status = ok`. Open **/status**, stop the API server, leave Vite running, and select **Check again**. Restart the API, select **Check again**, and confirm recovery.

| Symptom | What to inspect |
| --- | --- |
| Composer reports an unsupported PHP version or missing driver | Run `where.exe php`, `php --ini` and `php --ri pdo_mysql`. XAMPP's web server and terminal can load different PHP installations. |
| MySQL reports access denied or unknown database | Compare the host, port, schema and account in the SQL session with `.env`, then run `php artisan config:clear`. The XAMPP client may connect to a MariaDB instance on a different port. |
| Direct health succeeds but the page reports unavailable | Check the API proxy target in `vite.config.ts` and restart Vite after changing it. |
| Port already in use | Identify the listening process or choose another port. If changing the API port, update the Vite proxy too. |

Run `php artisan test` in `backend` for the SQLite feature suite and `npm.cmd test` in `frontend` for the staff UI workflows. With the local MySQL schema migrated, `php tests/Integration/booking-race.php` in `backend` checks concurrent booking attempts using two connections and removes its temporary hotel.
