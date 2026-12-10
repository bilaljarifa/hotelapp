# Town Hotel Kenitra · Product and system design

## The first useful release

A receptionist at the fictional Town Hotel Kenitra opens the arrivals list, finds Lina Azur's two-night stay, checks her into room 204, adds breakfast and takes a partial payment. At checkout, the invoice shows exactly what remains due. Housekeeping sees room 204 enter the cleaning queue. A manager at the fictional Hôtel Safran can use the same room number without seeing any of Town Hotel Kenitra's guests or receipts.

| Actor | MVP capability | How we will accept it |
| --- | --- | --- |
| Super Admin | Create hotels, appoint managers and manage platform defaults | Two hotels can onboard independently. Platform routes require a platform role. |
| Hotel Manager | Manage their staff, room types, prices, hotel settings and financial reports | A rate change applies to new quotes. A previously issued invoice keeps its original figures. |
| Receptionist | Search guests, see availability, book, amend, cancel, check in and check out, issue an invoice and record payments | The same room can accept adjacent stays. Two simultaneous requests for the last room produce one booking and one conflict. |
| Housekeeping | Receive tasks, mark rooms cleaned and report faults | Checkout moves the room to cleaning. Completing the task makes a fault-free room available. Guest contact details are restricted to reception and management. |

The first release includes a date-grid calendar with a keyboard-accessible reservation form, printable PDF invoices in MAD, configurable discounts and tax, a daily reception list, a manager dashboard and an audit trail. The portfolio version adds calendar drag-and-drop, room transfers and extensions, shift handovers, CSV exports, live updates and scheduled alerts. Core screens ship with English/French strings, keyboard navigation, responsive tables, filters and pagination. Use loading, empty, error and saved states on the same screens where the operation takes place. Introduce the collapsible sidebar and theme switch when staff navigation arrives in Phase 2.

## Architecture

```mermaid
flowchart LR
    Staff[Staff browser] --> SPA[React + TypeScript]
    SPA -->|JSON over HTTPS| API[Laravel REST API]
    API -->|Policies and transactions| DB[(MySQL InnoDB)]
    API -->|After commit in Phase 7| Queue[(Redis queue)]
    Queue --> Worker[Laravel queue worker]
    Worker --> Mail[Confirmation email]
    Worker --> Reverb[Laravel Reverb]
    Reverb -->|Private hotel channel| SPA
```

Keep one Laravel application. A check-in changes the reservation, the room and the activity log together. One database transaction gives the receptionist one outcome to handle. Controllers translate HTTP to an action, form requests validate input, policies check permissions, and a booking or billing service coordinates multi-record changes. Eloquent relationships and eager loading support paginated lists. Add a service when an operation has a business rule worth naming.

| Technology | First responsibility |
| --- | --- |
| React, TypeScript, Vite | Render the staff workspace, type component boundaries and provide the local dev server and production build. |
| Tailwind CSS, shadcn/ui, React Router | Share accessible controls, theme tokens and navigation across staff screens in Phase 2. |
| TanStack Query, React Hook Form | Cache server lists by hotel and filters, invalidate after writes, and map Laravel validation errors back to their fields. Clear cached staff data on logout or hotel switch. |
| Laravel Sanctum | Authenticate the first-party SPA with session cookies and CSRF protection. During development proxy the session and CSRF routes along with the API when adding sign-in. |
| MySQL | Own the reservation and billing facts, foreign keys, transactions and row locks. |
| Recharts | Plot the same hotel-scoped aggregates that supply the dashboard totals. |
| Redis, Laravel Queues, Reverb | Queue email, exports and notification delivery after commit. A private broadcast prompts authorized clients to refetch. |
| Pest, Vitest, OpenAPI, Docker, GitHub Actions | Check backend rules, test UI workflows, document the HTTP contract and reproduce the test environment in CI. |

### Which hotel owns a request?

The authenticated employee has one hotel and one role. A scoped query starts from that hotel before looking up a room, guest or reservation. A policy then checks whether that role can perform the action. A request body cannot select another tenant. Use 404 for a resource outside the hotel's scope, 403 for a denied operation on a visible resource, 422 for invalid input and 409 for a booking conflict. Platform admins use separate platform routes with explicit hotel selection and audit records. Introduce isolation with the first staff endpoints in Phase 2. Phase 7 extends the same checks to queues, exports, cache keys and broadcast subscriptions.

### What prevents two desks selling the same night?

A stay uses hotel-local dates in the interval `[arrival, departure)`. June 10–12 uses the nights of June 10 and 11. A June 12 arrival fits. Two stays overlap when `existing.arrival < requested.departure AND existing.departure > requested.arrival`. Confirmed and checked-in reservations block dates. Cleaning controls readiness for check-in. A maintenance hold blocks a new assignment until released.

In one MySQL transaction, lock the hotel's room row by primary key with `FOR UPDATE`. Read conflicting active reservations with a locking read, calculate the price on the server, insert the booking and audit entry, then commit. The room row exists even when there are zero reservations. Every schedule-changing path takes the same room lock. Transfers lock both rooms in ascending ID order, then recheck the reservation and both assignments. Retry bounded deadlocks and recheck the full transaction. Test with two independent MySQL connections synchronized at the booking operation. [MySQL locking reads](https://dev.mysql.com/doc/refman/8.4/en/innodb-locking-reads.html)

### What makes a bill reproducible?

Start with one guest, one assigned room and one invoice per reservation. Store amounts in integer MAD centimes and percentage rates in basis points. Snapshot the booked nightly rate. Snapshot quantities, unit amounts, discounts and tax on invoice items at issue. For each line apply the discount first, round tax half up to the nearest centime, then sum the lines. Validate that payments are positive and bounded by the remaining balance under an invoice row lock. Card payments store an external receipt reference. Keep card credentials out of the system.

Example with fictional settings: two nights at 600 MAD give 1,200 MAD. A 100 MAD discount and 10% tax give a total of 1,210 MAD. A 500 MAD deposit leaves 710 MAD. This calculation becomes a Pest test in Phase 5. Configure each hotel's actual tax policy before operational use.

For the dashboard, measure monthly billed revenue from issued invoices, cash collected from posted payments, and outstanding balances from their difference. Today's arrivals and departures use the hotel's timezone. Compute overnight occupancy as occupied room-nights divided by sellable room-nights for the same period. Define the history of room outages before reporting historical occupancy. Start with today's occupied and sellable room counts.

## Relational design

This diagram is the target for incremental Laravel migrations. The Phase 1 scaffold contains Laravel's framework migrations. Add each business table alongside its first tested use case.

```mermaid
erDiagram
    HOTELS o|--o{ USERS : employs
    ROLES ||--o{ USERS : grants
    HOTELS ||--o{ ROOM_TYPES : defines
    HOTELS ||--o{ ROOMS : owns
    ROOM_TYPES ||--o{ ROOMS : classifies
    HOTELS ||--o{ GUESTS : registers
    ROOMS ||--o{ RESERVATIONS : assigned
    GUESTS ||--o{ RESERVATIONS : books
    RESERVATIONS ||--o| INVOICES : billed
    INVOICES ||--o{ INVOICE_ITEMS : itemizes
    INVOICES ||--o{ PAYMENTS : receives
    ROOMS ||--o{ HOUSEKEEPING_TASKS : needs
    USERS o|--o{ HOUSEKEEPING_TASKS : assigned
    ROOMS ||--o{ MAINTENANCE_REQUESTS : has
    USERS ||--o{ MAINTENANCE_REQUESTS : reports
    USERS ||--o{ NOTIFICATIONS : receives
    HOTELS o|--o{ ACTIVITY_LOGS : scopes
    USERS o|--o{ ACTIVITY_LOGS : acts
    HOTELS ||--o{ SHIFT_HANDOVERS : records
    USERS ||--o{ SHIFT_HANDOVERS : writes
```

| Table | Important fields and constraints |
| --- | --- |
| hotels | id PK, unique slug, name, timezone, locale, currency, tax basis points, default discount. Start with MAD and Africa/Casablanca. |
| roles | id PK, unique stable code for each of the four roles. |
| users | id PK, role_id FK, hotel_id nullable FK, unique login email, password hash, active flag. Only platform admins have a null hotel. Enforce role/hotel pairing in account management. |
| room_types | id PK, hotel_id FK, category code (single, double, suite), base rate. Unique (hotel_id, code). |
| rooms | id PK, hotel_id FK, room_type_id FK, number, optional rate override, readiness/status. Unique (hotel_id, number). Add amenities and room_amenity lookup/join tables in Phase 3 for filterable shared amenities. |
| guests | id PK, hotel_id FK, name, optional contact email and phone. Index (hotel_id, last_name, first_name). Guests can share contact details. |
| reservations | id PK, hotel_id FK, guest_id FK, room_id FK, arrival, departure, lifecycle status, quoted nightly amount, actual check-in/out timestamps. Check departure > arrival. Index (hotel_id, room_id, status, arrival, departure) and hotel/date indexes for reception lists. |
| invoices | id PK, hotel_id FK, unique reservation_id FK, number, issue timestamp, currency, subtotal, discount, tax and total snapshots. Unique (hotel_id, number). Draft items can accumulate during the stay. |
| invoice_items | id PK, hotel_id FK, invoice_id FK, service date, description, quantity, unit amount, discount, tax rate and tax amount. Positive quantity and nonnegative charges. |
| payments | id PK, hotel_id FK, invoice_id FK, amount, method, posted_at, receipt reference, unique per-hotel request key for retry safety. |
| housekeeping_tasks | id PK, hotel_id FK, room_id FK, nullable assignee_id FK, status, due_at, completed_at. Index (hotel_id, assignee_id, status). |
| maintenance_requests | id PK, hotel_id FK, room_id FK, reporter_id FK, description, priority, status, opened_at, resolved_at. |
| notifications | id PK, hotel_id FK, recipient_id FK, kind, minimal payload, read_at. Index (hotel_id, recipient_id, read_at). |
| activity_logs | id PK, hotel_id nullable FK, actor_id nullable FK, action, subject type/id, occurred_at. Append-only. Null actor identifies a system job. Use record identifiers and omit guest contact values. |
| shift_handovers | id PK, hotel_id FK, author_id FK, shift_end_at, note. Keep notes operational and restrict reading to authorized reception staff. |

Use InnoDB foreign keys throughout. For relationships within a tenant, add a unique parent key on `(hotel_id, id)` and reference both columns in the child, e.g. `reservations(hotel_id, guest_id) → guests(hotel_id, id)`. That also stops a same-hotel reservation from pointing at another hotel's room. Keep audit events and issued financial records when staff or rooms are deactivated. Keep global platform settings in a separate platform_settings table when platform settings gain an editing screen. Store event timestamps in UTC and stay dates as DATE. Tenant keys make ownership explicit across joins. Price snapshots deliberately preserve historical facts.

The single-room MVP bills the quoted rate for the whole stay. Before enabling mid-stay transfers or rate changes, introduce dated room assignments and charge segments so historical nights stay attributed to the correct room and rate. Maintenance history needs dated outages for the same reason.

## Development roadmap

| Phase | Increment | Checkpoint before continuing |
| --- | --- | --- |
| 1 | MVP, diagrams, schema design, React/Laravel scaffold and MySQL setup | Build React, test the API and retry flow, migrate a fresh MySQL schema and reach the health route through Vite. |
| 2 | Hotels, roles, Sanctum login/logout, staff policies, platform onboarding | Test all four roles, a disabled login, guest 401, forbidden 403 and a second hotel's 404. |
| 3 | Room types, rooms, amenities, guests, search and paginated tables | Two hotels can reuse room 204. Edit a guest and verify scoped history and validation in English/French. |
| 4 | Reservation lifecycle, availability, calendar and confirmation | Test adjacent, overlapping, cancelled and simultaneous bookings. Calendar drag and form submission use the same booking service. |
| 5 | Reception, stay changes, handovers, invoices, payments and exports | Check in once, extend/move a stay, issue a PDF, record a partial payment and verify totals against the example. |
| 6 | Dashboard, cleaning, faults and room readiness | Reconcile totals with seeded stays and verify checkout → cleaning → available, including a maintenance hold. |
| 7 | Redis, queued mail/exports, Reverb, upcoming arrivals and overdue alerts | Verify private channels, idempotent delivery, rollback behavior and two-hotel isolation in workers. |
| 8 | Full regression suite, security review, Docker and GitHub Actions | Rebuild from a clean checkout, run MySQL concurrency tests in CI and rehearse restore and deployment. |
| 9 | Publish the portfolio demo and tell its story | Create limited fictional demo accounts, screenshots, narrated video, live URL, README and English LinkedIn announcement. |

Suggested first commits: `docs: define hotel operations MVP and tenant boundaries`, `chore: scaffold React and Laravel workspaces`, `test: verify API health and connection recovery`.
