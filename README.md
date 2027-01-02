# Garage Management System

Workshop management for an auto repair garage. It replaces the paper job
card: the front desk checks a vehicle in, the workshop moves it across a
board as the work progresses, and the customer approves the estimate and
pays from a link. Stock, purchasing, invoicing and reports are built around
that flow.

Free and open source, made for a single garage in any country. Currency,
tax, time zone and document wording are settings, not code.

![The workshop board: every vehicle in the garage, grouped by stage](docs/screenshots/board.png)

## Contents

- [Live demo](#live-demo)
- [Screenshots](#screenshots)
- [Key features](#key-features)
- [Technology stack](#technology-stack)
- [Getting started](#getting-started)
- [Installation](#installation)
- [Configuration](#configuration)
- [Usage examples](#usage-examples)
- [Architecture](#architecture)
- [Documentation](#documentation)
- [Roadmap](#roadmap)
- [Contributing](#contributing)
- [Licence](#licence)
- [Support](#support)

## Live demo

There is no hosted demo yet. You can run your own in a few minutes with
Docker, filled with sample customers, vehicles and jobs. See
[Getting started](#getting-started).

## Screenshots

All screenshots use the sample data that ships with the project.

| | |
|---|---|
| ![Today page](docs/screenshots/today.png) | ![Job card](docs/screenshots/job-card.png) |
| **Today.** What is waiting on someone: late jobs, vehicles to collect, estimates without an answer, overdue invoices, low stock. | **Job card.** The customer's complaint, the stage the job is at, check-in, inspection, estimate, time and history. |
| ![Invoice](docs/screenshots/invoice.png) | ![Workshop board](docs/screenshots/board.png) |
| **Invoice.** Part-payments, a PDF, and a link the customer can open and pay from without an account. | **Board.** Drag a job from one stage to the next. |

## Key features

- **Workshop board and job cards.** Every vehicle by stage, from checked in
  to ready for pickup, with a history of every change.
- **Check-in report.** Fuel level, damage marked on a diagram, photos and
  the customer's signature.
- **Estimates the customer approves online.** Each line approved or declined
  from a link, with no account.
- **Invoices and payments.** Deposits, part-payments, credit notes, PDF by
  email, reminders for overdue invoices, and optional card payment.
- **Appointments and online booking.** A public booking page, confirmations
  and reminders.
- **Customer portal.** Customers sign in with a one-time link to see their
  vehicles, jobs, estimates and invoices.
- **Parts, stock and purchasing.** Stock levels, barcode labels, stock
  counts, purchase orders, deliveries and supplier bills.
- **Planner, bays and technicians.** Plan jobs into bays, clock time on
  jobs, and compare hours worked with hours billed.
- **Fleets, insurance claims, warranty and maintenance contracts.**
- **Reports.** Sales, profit, turnaround, money owed and tax, with CSV
  export for an accountant.
- **Roles, audit log, two-step sign-in and nightly backups.**
- **Works in any country.** Currency, tax and wording are settings.
- **Optional assistant.** Suggests work for a complaint and drafts text for
  staff to approve, using an AI provider of your choice or a model on your
  own machine.

The full list is in [docs/features.md](docs/features.md).

## Technology stack

| Part           | Technology                                             |
|----------------|--------------------------------------------------------|
| Application    | PHP 8.6, Laravel 13                                    |
| Database       | MySQL 9                                                |
| Screens        | Blade templates, Tailwind CSS 4, small plain scripts   |
| Build          | Vite                                                   |
| Web server     | nginx                                                  |
| Runs in        | Docker with Compose                                    |
| Tests          | PHPUnit, with Laravel Pint for code style              |
| Optional       | Stripe (cards), Twilio (SMS and WhatsApp), SMTP email, an AI provider |

There is no JavaScript framework. Pages are ordinary HTML that work without
scripts.

## Getting started

You need [Docker](https://docs.docker.com/get-docker/) with Compose. Nothing
else has to be installed on your machine.

```sh
git clone https://github.com/jamalnasir/garage-management-system.git garage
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

The sample accounts are for trying it out. Never load them on a system a
garage uses.

Problems on Linux, or behind a network that inspects HTTPS? See the setup
notes in [docs/development.md](docs/development.md#setup-notes).

## Installation

The setup above is for development. For a garage to use the system, build
the production images, which have the assets compiled and debugging off:

```sh
cp .env.production.example .env.production      # then fill it in
docker compose -f compose.production.yaml --env-file .env.production build
docker compose -f compose.production.yaml --env-file .env.production run --rm app php artisan key:generate --show
```

Put the key that prints into `APP_KEY` in `.env.production`, then start it
and create the owner's account:

```sh
docker compose -f compose.production.yaml --env-file .env.production up -d
docker compose -f compose.production.yaml --env-file .env.production exec app php artisan garage:create-owner
```

Before the garage relies on it, put HTTPS in front, keep a copy of `APP_KEY`
somewhere safe and copy the backups off the server. The full steps are in
[docs/production.md](docs/production.md), and the safety checklist is in
[SECURITY.md](SECURITY.md#if-you-run-this-for-a-garage).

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

Email, card payments, text messages and the assistant are off until their
keys are set in `.env`. Each one is explained in
[docs/optional-services.md](docs/optional-services.md).

## Usage examples

### One job, from arrival to payment

1. **Check in.** The service advisor chooses **Check in a vehicle**, picks
   the customer and vehicle, and writes down the complaint. On the check-in
   report they record fuel, existing damage and photos, and the customer
   signs.
2. **Diagnose.** The technician moves the job to **Diagnosis** on the board,
   starts the clock and records what they found.
3. **Estimate.** The advisor adds labour and parts from the price list and
   emails the estimate. The job waits under **Waiting for approval**.
4. **Approve.** The customer opens the link and approves or declines each
   line. No account is needed.
5. **Work.** The technician does the approved work, takes parts from stock
   and runs the quality check. The job moves to **Ready for pickup** and the
   customer is told.
6. **Invoice and pay.** The advisor issues the invoice. The customer pays at
   the desk or from the link, and the job is handed over.

### Everyday commands

```sh
docker compose exec app php artisan garage:send-reminders   # send today's reminders now
docker compose exec app php artisan garage:backup           # back up now
docker compose exec app php artisan test                    # run the test suite
docker compose down                                         # stop everything
```

More are listed in [docs/development.md](docs/development.md#everyday-commands).

## Architecture

A single Laravel application that renders its pages on the server. There is
no separate API or front-end application.

```
Browser ──> web (nginx) ──> app (PHP, Laravel) ──> db (MySQL)
                                  │
            scheduler ────────────┤   reminders at 09:00, backups at 02:00
                                  │
                                  └──> optional: SMTP, Stripe, Twilio, AI provider
```

- **Staff** sign in and work according to one of four roles: owner, service
  advisor, technician, parts and stock.
- **Customers** never need a password. They use signed links for estimates
  and invoices, and a one-time sign-in link for the portal.
- **Code** follows plain Laravel: one controller per screen or action, form
  requests for validation, enums for fixed lists, shared logic in
  `app/Support`.

The containers and the project layout are described in
[docs/development.md](docs/development.md#containers).

## Documentation

| Page | What it covers |
|------|----------------|
| [Features](docs/features.md) | Everything the system does, by area |
| [Optional services](docs/optional-services.md) | Email, Stripe, Twilio, the assistant, the vehicle list, and what data each one receives |
| [Running it for a garage](docs/production.md) | The production setup, backups and restoring |
| [Development](docs/development.md) | Commands, containers, project layout |
| [Contributing](CONTRIBUTING.md) | Reporting bugs, suggesting features, sending changes |
| [Security](SECURITY.md) | Reporting a vulnerability in private, and running the system safely |
| [Accessibility](ACCESSIBILITY.md) | What we aim for, what is missing, a checklist for screen changes |
| [Code of conduct](CODE_OF_CONDUCT.md) | How we treat each other |

## Roadmap

These are directions, not promises, and there are no dates. Tell us what
matters to your garage by opening an issue.

- **Accessibility.** Close the gaps listed in
  [ACCESSIBILITY.md](ACCESSIBILITY.md#known-gaps), starting with a keyboard
  way to move jobs on the board and a "skip to content" link.
- **Translations.** The screens are in English only. Make them translatable,
  including right-to-left languages.
- **A hosted demo**, reset regularly, so people can try it without Docker.
- **Automated checks** on every pull request: tests, code style and basic
  accessibility.

## Contributing

Help is welcome, from garages as much as from developers. Telling us how
your workshop does things is as useful as code. Start with
[CONTRIBUTING.md](CONTRIBUTING.md), and please follow the
[Code of conduct](CODE_OF_CONDUCT.md).

## Licence

MIT. See [LICENSE](LICENSE).

## Support

- **A question or a bug:** open an
  [issue](https://github.com/jamalnasir/garage-management-system/issues).
  Do not include real customer data.
- **A security problem:** do not open an issue. Follow
  [SECURITY.md](SECURITY.md).
- **An accessibility problem:** see
  [ACCESSIBILITY.md](ACCESSIBILITY.md#reporting-a-problem).

The project is run by volunteers. There is no paid support and no guaranteed
reply time.
