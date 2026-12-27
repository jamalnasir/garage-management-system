# Garage Management System

Workshop management for one auto repair garage. It replaces the paper job
card: the front desk checks a vehicle in, the workshop moves it across a board
as the work progresses, and the customer approves the estimate and pays from a
link. Stock, purchasing, invoicing and reports are built around that flow.

It is made for a single garage in any country. Currency, tax, time zone and
document wording are settings, not code.

Built with Laravel 13, MySQL 9 and Tailwind CSS. Runs in Docker.

## Contents

- [What it does](#what-it-does)
- [Getting started](#getting-started)
- [Everyday commands](#everyday-commands)
- [Optional services](#optional-services): email, card payments, text
  messages, the assistant, the vehicle list
- [Running it for real](#running-it-for-real)
- [Backups](#backups)
- [Configuration](#configuration)
- [Containers](#containers)
- [Project layout](#project-layout)
- [Community](#community)

## What it does

### At the front desk and in the workshop

- **Today page.** What is waiting on someone: late jobs, vehicles ready for
  collection, estimates without an answer, overdue invoices, low stock, open
  complaints.
- **Workshop board.** Every vehicle in the garage, grouped by stage from
  checked in to ready for pickup. Drag a job to move it.
- **Job cards.** The customer's complaint, the diagnosis, odometer, promised
  time and technician, with a history of every change and note.
- **Check-in report.** Fuel level, existing damage marked on a diagram,
  photos and the customer's signature.
- **Inspections and quality check.** Technicians rate each point of the
  garage's checklist, with notes and photos. A final checklist must pass
  before a job can be marked ready, unless the owner turns that rule off.
- **Time clock.** Technicians start and stop a clock on each job, and the job
  card shows time worked against hours sold.
- **Appointments.** Book a vehicle in; the customer gets a confirmation and a
  reminder the day before. On the day the booking becomes a job card.

### Estimates, invoices and money

- **Estimates.** Price labour and parts, then email the estimate. The customer
  opens a link, with no account, and approves or declines each line. Each
  version sent is kept, with a validity date and a proforma invoice.
- **Price list, packages and contracts.** Common jobs with a labour price,
  hours and the parts they use. A package sells several for one price. A
  maintenance contract is paid once and covers a set number of visits.
- **Invoices and payments.** Bill the approved lines with discount and tax.
  Take deposits and part-payments, issue credit notes, email the PDF, and
  chase overdue invoices by hand or on a schedule.
- **Insurance claims.** The insurer is billed for the work less the excess and
  the owner for the excess, as two linked invoices. A claim records its
  assessor, its stage and the amount authorised.
- **Warranty.** Services and parts carry a guarantee period. Work that comes
  back is checked in against the original invoice, with its cause and any
  claim on the supplier.
- **Expenses and petty cash.** Costs by category with a receipt attached, and
  a cash book with a running balance.
- **Reports.** Sales, cost and profit for any period, profit by job and by
  service, technician output, turnaround times, money owed, and a tax report.
  Everything exports as CSV for an accountant.

### Customers

- **Customers and vehicles.** Search by name, phone or registration. Each
  vehicle keeps its service history.
- **Fleets.** Company accounts with payment terms, a credit limit, an account
  discount and order numbers. Vehicles carry a unit number and driver, and
  each fleet has an overview of spend by vehicle.
- **Complaints.** Recorded against a customer and closed with what was done.
- **Service reminders.** Each delivered vehicle gets a next-service date, and
  its owner is emailed as it approaches.

### What customers see

- **Online booking.** A public page where customers ask for a time. Nothing
  is booked until the front desk accepts.
- **Estimate and invoice pages.** Opened from a link, with online card payment
  when Stripe is set up.
- **Customer portal.** Customers sign in with a one-time link, with no
  password, to see their vehicles, jobs, estimates and invoices, ask for an
  appointment and send a complaint.
- **Text updates.** SMS or WhatsApp when a vehicle is checked in, when the
  estimate is ready and when it is ready for pickup.

### Parts and purchasing

- **Parts and stock.** A catalogue with quantity on hand, cost and selling
  price, manufacturer numbers and barcode labels. Every movement is kept, low
  stock is flagged, and a stock count page checks the shelf against the
  records.
- **Purchasing.** Raise purchase orders, record deliveries against them, pay
  supplier bills in full or in parts, and send parts back.

### Running the workshop

- **Planner and bays.** Jobs and appointments are planned into a bay for a
  start time and a number of hours. The planner shows how full each day is
  against the hours the technicians can work.
- **Technicians.** Skills, attendance, weekly timesheets, and a comparison of
  hours at work, hours on jobs and hours billed. Optional commission on
  labour.
- **Equipment.** Lifts and tools with their service and calibration dates.

### For the owner

- **Settings for any country.** Name, logo, currency, time zone, tax name and
  rate, whether prices include tax, and the wording on invoices.
- **Staff roles.**

  | Role            | Can do                                                         |
  |-----------------|----------------------------------------------------------------|
  | Owner           | Everything, plus reports, staff, settings, cancelling invoices |
  | Service advisor | Customers, job cards, estimates, invoices, parts and stock     |
  | Technician      | See the board; move, annotate and take parts for their jobs    |
  | Parts and stock | Parts, stock counts, orders, deliveries and suppliers only     |

  The owner can also let a service advisor see reports.
- **Audit log.** Who added, changed or removed payments, invoices, prices,
  customers, staff and settings, with the values before and after.
- **Two-step sign-in.** Any member of staff can protect their account with a
  code from an authenticator app.
- **Backups.** The database and uploaded files are backed up every night.
- **Assistant.** Optional. Suggests work for a complaint, explains an estimate
  in plain words and drafts replies to complaints, using an AI provider of
  your choice. Staff approve everything it writes.

## Getting started

You need [Docker](https://docs.docker.com/get-docker/) with Compose. Nothing
else has to be installed on your machine.

```sh
git clone <repository-url> garage
cd garage
docker compose up -d
```

The first start takes a few minutes. It builds the PHP image, installs the
Composer and npm packages, creates `.env` from `.env.example`, generates the
application key and runs the migrations.

Then load the sample data and the list of vehicle makes and models:

```sh
docker compose exec app php artisan db:seed
docker compose exec app php artisan garage:import-vehicles
```

Open <http://localhost:8080> and sign in:

| Role            | Email                 | Password   |
|-----------------|-----------------------|------------|
| Owner           | `owner@garage.test`   | `password` |
| Service advisor | `advisor@garage.test` | `password` |
| Technician      | `tech1@garage.test`   | `password` |
| Parts and stock | `parts@garage.test`   | `password` |

The sample accounts are for trying it out. For a real garage, skip the seeder
and create the first owner yourself:

```sh
docker compose exec app php artisan garage:create-owner
```

### Linux hosts

Files created inside the container should belong to your user. Add your user
and group id to `.env` before the first start:

```sh
echo "HOST_UID=$(id -u)" >> .env
echo "HOST_GID=$(id -g)" >> .env
```

### Networks that inspect HTTPS

If the image build fails with a certificate error, a proxy or antivirus on your
network is re-signing HTTPS traffic. Copy its root certificate into
`docker/certs/` as a `.crt` file and build again. Files in that directory are
ignored by git.

## Everyday commands

```sh
docker compose exec app php artisan test           # run the test suite
docker compose exec app vendor/bin/pint            # fix code style
docker compose exec app php artisan migrate        # apply new migrations
docker compose exec app php artisan tinker         # poke at the data
docker compose exec app php artisan garage:backup  # back up now
docker compose logs -f app                         # follow the PHP logs
docker compose down                                # stop everything
docker compose down -v                             # stop and delete the database
```

## Optional services

Everything below is off or harmless until you set it up. Keys go in `.env`;
nothing sensitive is entered in the application itself.

### Email

Estimates, invoices, reminders and sign-in links are sent over SMTP. The
defaults in `.env.example` point at a mail catcher listening on port 1025 of
the host machine, so nothing leaves your computer during development. Any
catcher works, for example MailCatch or Mailpit. `MAIL_USERNAME` only names
the inbox inside the catcher.

For real delivery, set the `MAIL_*` variables to your provider's SMTP details.

Reminders are sent every morning at 09:00 by the `scheduler` container. To
send them now:

```sh
docker compose exec app php artisan garage:send-reminders
```

### Online payments

Card payments use [Stripe Checkout](https://stripe.com/payments/checkout).
They are off until two values are set in `.env`:

| Variable                | Where to find it                                       |
|-------------------------|--------------------------------------------------------|
| `STRIPE_SECRET`         | Stripe dashboard, Developers, API keys                 |
| `STRIPE_WEBHOOK_SECRET` | Stripe dashboard, Developers, Webhooks, signing secret |

Add a webhook endpoint in Stripe pointing at `https://your-domain/webhooks/stripe`
and subscribe it to `checkout.session.completed`. When a customer pays, Stripe
calls that address and the payment is recorded against the invoice. Start with
Stripe's test-mode keys.

On a development machine Stripe cannot reach `localhost`. Use the Stripe CLI
to forward events: `stripe listen --forward-to localhost:8080/webhooks/stripe`.

### Text messages

Automatic texts go through [Twilio](https://www.twilio.com). Set these in
`.env`, then choose SMS or WhatsApp under Settings, Messages to customers:

| Variable               | Meaning                                    |
|------------------------|--------------------------------------------|
| `TWILIO_SID`           | Account SID                                |
| `TWILIO_TOKEN`         | Auth token                                 |
| `TWILIO_FROM`          | Your Twilio number, for SMS                |
| `TWILIO_WHATSAPP_FROM` | Your WhatsApp-enabled sender, for WhatsApp |

SMS needs nothing else. WhatsApp only lets a business open a conversation
with wording it has had approved, so each message needs a template created in
Twilio and its id (starting `HX`) set in `.env`. The templates receive these
variables, in order:

| Variable in `.env`                   | Sent when           | Template variables                        |
|--------------------------------------|---------------------|-------------------------------------------|
| `TWILIO_WHATSAPP_CHECKED_IN`         | Vehicle checked in  | garage, vehicle, registration, job number |
| `TWILIO_WHATSAPP_ESTIMATE_READY`     | Estimate sent       | garage, vehicle, link                     |
| `TWILIO_WHATSAPP_READY`              | Ready, not invoiced | garage, vehicle, registration             |
| `TWILIO_WHATSAPP_READY_WITH_INVOICE` | Ready, invoiced     | garage, vehicle, registration, link       |
| `TWILIO_WHATSAPP_REVIEW`             | Day after delivery  | garage, review link                       |

Customer phone numbers must include the country code, or the garage's calling
code must be set in Settings. Customers can be opted out one by one.

### Assistant

The assistant is off until the owner chooses a provider under Settings,
Assistant, and the key for that provider is set in `.env`:

| Provider           | Set in `.env`                                        | Model                                       |
|--------------------|------------------------------------------------------|---------------------------------------------|
| Anthropic (Claude) | `ANTHROPIC_API_KEY`                                  | `claude-opus-5-6` unless another is entered |
| OpenAI             | `OPENAI_API_KEY`                                     | enter a model name in Settings              |
| DeepSeek           | `DEEPSEEK_API_KEY`                                   | `deepseek-chat` unless another is entered   |
| Another service    | `AI_CUSTOM_URL`, and `AI_CUSTOM_KEY` if it needs one | enter a model name in Settings              |

The last row covers any service that accepts OpenAI's chat format, which
includes a model run on your own machine. With Ollama on the Docker host, for
example, set `AI_CUSTOM_URL=http://host.docker.internal:11434/v1` and leave
the key empty.

What it does, and what it sends:

- **Suggested work.** On a job card's estimate, it matches the complaint to
  services on the price list. It is sent the complaint, the diagnosis, the
  vehicle's make, model, year and odometer, and the names of the services.
- **Plain-words explanation.** It drafts a few sentences explaining the
  estimate. Staff edit and save it, and only the saved text reaches the
  customer.
- **Complaint replies.** It drafts a reply for staff to copy, edit and send.

The name, phone number and email address on a customer's record are never
sent. Free text is sent exactly as typed, so a phone number someone wrote
into a complaint would reach the provider. Each request is counted, and the Settings page shows the month's use, because
providers charge for it. With a provider other than your own machine, the
text above leaves your server, so check that provider's terms first.

### Vehicle list

The makes and models offered on the vehicle form come from a list shipped
with the application, about 60 makes and 700 models, loaded by
`garage:import-vehicles`. The same command can add models from the public
vehicle database of the US road-safety agency,
[NHTSA vPIC](https://vpic.nhtsa.dot.gov/api/), which is free to use and mostly
covers vehicles sold in North America:

```sh
docker compose exec app php artisan garage:import-vehicles --nhtsa
```

The VIN lookup on the vehicle form uses the same service, so the VIN being
looked up is sent to NHTSA. Nothing else about the vehicle or its owner is.

Engine versions are not part of either source. Add the ones you see often
under Set up, Vehicle list. Complete engine-level data for every market is
only available from licensed catalogues such as TecDoc.

## Running it for real

The setup above is for development. For a garage to use the system, build the
production images, which have the assets compiled, debugging off and the code
cached:

```sh
cp .env.production.example .env.production      # then fill it in
docker compose -f compose.production.yaml --env-file .env.production build
docker compose -f compose.production.yaml --env-file .env.production run --rm app php artisan key:generate --show
```

Put the key that prints into `APP_KEY` in `.env.production`, then start it and
create the owner's account:

```sh
docker compose -f compose.production.yaml --env-file .env.production up -d
docker compose -f compose.production.yaml --env-file .env.production exec app php artisan garage:create-owner
```

Before the garage relies on it:

- **Put HTTPS in front.** The web server listens on port 80 without
  encryption. Use a reverse proxy that handles certificates, such as Caddy,
  Traefik or nginx, and set `APP_URL` to the `https://` address.
- **Keep `.env.production` out of version control.** It holds the application
  key and passwords.
- **Store a copy of `APP_KEY` somewhere safe.** Without it, two-step sign-in
  secrets cannot be read.
- **Copy backups off the server.** See below.

Database migrations run each time the `app` container starts.

## Backups

A backup is made every night at 02:00 and kept for 14 days
(`GARAGE_BACKUP_KEEP_DAYS`). Each one is two files in `storage/app/backups`:
the database as compressed SQL, and the uploaded photos, receipts and logo as
an archive. The owner can make one at any time and download them under
Set up, Backups.

The backups sit on the same server as the data, so copy them elsewhere
regularly. To put one back, with the application stopped:

```sh
gunzip -c garage-2027-01-31-020000-database.sql.gz | docker compose exec -T db sh -c 'mysql -uroot -p"$MYSQL_ROOT_PASSWORD" "$MYSQL_DATABASE"'
docker compose exec -T app tar -xzf - -C storage/app/private < garage-2027-01-31-020000-files.tar.gz
```

Restoring replaces everything in the database with what was in the backup.

## Configuration

Day-to-day settings are changed by the owner on the **Settings** page: garage
name, logo, address and phone, currency, time zone, tax, invoice heading,
reminders, online booking, the customer portal and the assistant. The matching
`GARAGE_*` variables in `.env` only provide the values a new installation
starts with.

Document prefixes are fixed in `.env`, because changing them would renumber
documents:

| Variable                       | Default | Used for                          |
|--------------------------------|---------|-----------------------------------|
| `GARAGE_JOB_PREFIX`            | `JC`    | Job cards, as in `JC-00042`       |
| `GARAGE_INVOICE_PREFIX`        | `INV`   | Invoices                          |
| `GARAGE_CREDIT_NOTE_PREFIX`    | `CN`    | Credit notes                      |
| `GARAGE_PURCHASE_ORDER_PREFIX` | `PO`    | Purchase orders                   |
| `GARAGE_CONTRACT_PREFIX`       | `MC`    | Maintenance contracts             |

## Containers

The development setup runs five containers:

| Service     | Image                | Purpose                                      | Host port |
|-------------|----------------------|----------------------------------------------|-----------|
| `app`       | PHP 8.6 FPM (Alpine) | Runs the Laravel application                 |           |
| `web`       | nginx                | Serves `public/` and passes requests to PHP  | 8080      |
| `db`        | MySQL 9.7            | Database                                     | 33060     |
| `scheduler` | PHP 8.6 CLI          | Sends daily reminders, makes nightly backups |           |
| `vite`      | Node LTS             | Builds CSS and JS with hot reload            | 5173      |

Ports can be changed in `.env` (`APP_PORT`, `FORWARD_DB_PORT`, `VITE_PORT`).

Composer and npm packages are kept in Docker volumes instead of the project
folder, because reading thousands of small files through a host mount is slow
on Windows and macOS. If your editor needs `vendor/` for autocompletion, copy
it out once with `docker compose cp app:/var/www/html/vendor ./vendor`.

The production setup in `compose.production.yaml` has no `vite` container:
the assets are compiled into the image.

## Project layout

```
app/Models            Customers, vehicles, job cards, invoices, parts and the rest
app/Http/Controllers  One controller per screen or action
app/Http/Requests     Form validation
app/Support           Money, totals, reports, backups and other shared logic
app/Enums             Roles, job statuses, payment methods and similar lists
app/Mail              Emails to customers and suppliers
app/Messaging         Text messages through Twilio
app/Payments          Card payments through Stripe
app/Ai                The assistant and its providers
app/Policies          Who may work on a job card
app/Console/Commands  Reminders, backups, the vehicle import, creating an owner
resources/views       Blade templates
resources/js          Small scripts: the board, tabs, menus, pickers
database/migrations   The database schema
docker/               nginx and PHP configuration for the containers
tests/Feature         Tests for each area of the application
```

## Community

This is a community project and help is welcome, from garages as much as from
developers.

- [Contributing](CONTRIBUTING.md): how to report a bug, suggest a feature or
  send a change.
- [Code of conduct](CODE_OF_CONDUCT.md): how we treat each other.
- [Security](SECURITY.md): how to report a vulnerability in private, and how
  to run the system safely.
- [Accessibility](ACCESSIBILITY.md): what we aim for, what is missing, and a
  checklist for changes to a screen.

## License

MIT. See [LICENSE](LICENSE).
