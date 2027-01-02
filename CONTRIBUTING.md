# Contributing

Thank you for wanting to help. This project is for garages everywhere, and it
gets better when people who run workshops and people who write software both
take part. You do not need to write code to contribute.

By taking part you agree to follow the [Code of Conduct](CODE_OF_CONDUCT.md).

## Contents

- [Ways to help](#ways-to-help)
- [Reporting a bug](#reporting-a-bug)
- [Suggesting a feature](#suggesting-a-feature)
- [Setting up](#setting-up)
- [Making a change](#making-a-change)
- [What a good change looks like](#what-a-good-change-looks-like)
- [Opening a pull request](#opening-a-pull-request)
- [Licence](#licence)

## Ways to help

- **Tell us how your garage works.** If the system does not fit the way you
  check in vehicles, price work or handle tax in your country, open an issue
  and describe it. This is as useful as code.
- **Report a bug.**
- **Improve the documentation.** If a step in the README confused you, it
  will confuse the next person.
- **Fix an accessibility problem.** See
  [ACCESSIBILITY.md](ACCESSIBILITY.md) for the known gaps.
- **Write code.** Fix a bug or build something from an open issue.

Security problems are different. Do not open an issue for them. Follow
[SECURITY.md](SECURITY.md).

## Reporting a bug

Search the [issues](https://github.com/jamalnasir/garage-management-system/issues)
first in case it is already known. If not, open a new one and include:

- What you did, step by step.
- What you expected to happen.
- What happened instead, with the exact wording of any error.
- Which role you were signed in as: owner, service advisor, technician, or
  parts and stock.
- Your browser and device, if the problem is on screen.
- The relevant lines from `docker compose logs app`, if there was an error
  page.

**Never include real customer data.** Remove names, phone numbers, email
addresses, registrations and VINs from screenshots and logs, or reproduce the
problem with the sample data. Never paste the contents of `.env`.

## Suggesting a feature

Open an issue before writing code, so nobody builds something that will not
be merged. Describe the problem in workshop terms, not only the solution.
"Customers ask for a printed copy of the inspection" tells us more than "add
a PDF button".

Keep in mind what the project is:

- **One garage.** It is not built for chains or for hosting many garages in
  one installation.
- **Any country.** Currency, tax, time zone and document wording are
  settings. A feature that only works with one country's rules needs to be
  a setting too, or it does not belong in the core.
- **Simple to run.** One `docker compose up`. A feature that needs a new
  paid service must be optional and off by default.

## Setting up

You need Docker with Compose. The
[Getting started](README.md#getting-started) section of the README has the
full steps. In short:

```sh
git clone https://github.com/<your-username>/garage-management-system.git
cd garage-management-system
docker compose up -d
docker compose exec app php artisan db:seed
docker compose exec app php artisan garage:import-vehicles
```

Open <http://localhost:8080> and sign in with one of the sample accounts
listed in the README.

Email goes to a mail catcher on port 1025 of your machine, so nothing is
sent to real addresses during development. Stripe, Twilio and the assistant
stay off unless you add keys, and you do not need them for most work.

## Making a change

1. Fork the repository and create a branch from `main`. Name it after the
   change, for example `fix-invoice-rounding` or `add-inspection-pdf`.
2. Make the change, with tests.
3. Run the tests and the code style fixer:

   ```sh
   docker compose exec app php artisan test
   docker compose exec app vendor/bin/pint
   ```

4. Commit and open a pull request.

The tests use an in-memory SQLite database, so they do not touch your
development data.

## What a good change looks like

### Code

- **Follow what is there.** The code is plain Laravel: one controller per
  screen or action, form requests for validation, enums for fixed lists,
  shared logic in `app/Support`. The
  [project layout](docs/development.md#project-layout) shows where things live.
- **Style is whatever Pint produces.** Run it before you commit and do not
  argue with it. `.editorconfig` covers the rest: four spaces, LF line
  endings.
- **No new dependency without a reason.** The front end is Blade, Tailwind
  and small scripts in `resources/js`, with no JavaScript framework. Please
  keep it that way. Say in the pull request why a new package is needed.
- **Pages must work without JavaScript where they do now.** Scripts improve
  a page; the form underneath still submits.

### Tests

- Every bug fix comes with a test that fails without the fix.
- Every new feature comes with feature tests in `tests/Feature`, in the file
  for that area or a new one.
- Test what each role may and may not do. A page the technician must not
  see needs a test that says so.

### Money, tax and countries

- Never hard-code a currency, a tax name, a tax rate, a date format or a
  phone format. Read them from settings.
- Use the money helpers in `app/Support` for amounts and totals. Do not do
  arithmetic on prices with floats in a controller or a view.
- Invoices, credit notes and payments are records. A change must not alter
  the numbers on a document that has already been issued.

### Database

- Add a new migration. Never edit one that is already on `main`, because
  running installations have applied it.
- Migrations run on every start of the production container, so they must be
  safe to run on a database full of real data.
- Update the factories and the seeder when you add a table or a required
  column.

### Privacy and security

- Check permission on every new route. Staff routes need the right role, and
  customer pages must only show that customer's records.
- Changes to payments, invoices, prices, customers, staff and settings must
  be written to the audit log, as the existing ones are.
- Keys and passwords belong in `.env`, and a new variable is added to
  `.env.example` and `.env.production.example` with an empty or safe value.
- Do not send customer names, phone numbers or email addresses to an outside
  service unless that is the purpose of the feature, as with email and text
  messages. If a change sends anything new outside the server, say so in the
  documentation.

### Accessibility

Workshop screens are used on phones, with dirty hands, in bad light, and by
people who use a keyboard or a screen reader. Before you open a pull request
that changes a screen, go through the checklist in
[ACCESSIBILITY.md](ACCESSIBILITY.md#checklist-for-contributors).

### Wording

- Write screen text in plain words that a front desk would use. "Ready for
  pickup", not "Status: COMPLETED".
- Error messages say what went wrong and what to do next.
- Write documentation the same way. Many readers do not have English as a
  first language.

## Opening a pull request

- Keep it to one subject. Two unrelated fixes are two pull requests.
- In the description, say what changed and why, and link the issue.
- Add a screenshot for anything that changes a screen, using sample data.
- Update the README when you add a feature, a command, a setting or an
  `.env` variable.
- Write commit messages as a short summary line in the imperative, such as
  "Round invoice tax per line", then a blank line and any detail.

A maintainer will review it. Expect questions and requests for changes; this
is normal and is not a rejection. Maintainers are volunteers, so a reply can
take a week or more. If you hear nothing after two weeks, leave a comment on
the pull request.

## Licence

The project is released under the [MIT licence](LICENSE). By contributing
you agree that your work is released under the same licence, and you confirm
that you have the right to submit it.
