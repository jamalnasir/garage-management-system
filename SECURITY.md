# Security

A garage that runs this system keeps its customers' names, phone numbers,
addresses, vehicles, invoices and payments in it. A security problem here
can hurt real people, so reports are taken seriously and handled first.

## Reporting a vulnerability

**Do not open a public issue, pull request or discussion.** That tells
everyone about the problem before garages can update.

Report it privately instead:

1. Go to the repository's
   [Security tab](https://github.com/jamalnasir/garage-management-system/security/advisories/new)
   and choose **Report a vulnerability**.
2. If that is not available to you, write to the email address on the
   [maintainer's GitHub profile](https://github.com/jamalnasir) with the
   subject "Security report".

Please include:

- What the problem is and what an attacker could do with it.
- The steps to reproduce it, on a fresh installation with the sample data
  if possible.
- The version or commit you tested.
- Which role or page is involved: staff sign-in, the customer portal, an
  estimate or invoice link, online booking, a webhook.
- A fix, if you have one in mind.

Test only on your own installation. Do not test against a garage's live
system, and do not include real customer data in a report.

## What happens next

| Step                                      | When                         |
|-------------------------------------------|------------------------------|
| We confirm we received the report         | Within 3 days                |
| We tell you whether we can reproduce it   | Within 7 days                |
| A fix is released for a serious problem   | Aim: within 30 days          |
| The problem is described in public        | After the fix is released    |

The project is run by volunteers, so these are aims and not guarantees. We
will keep you informed, and we will credit you in the advisory unless you
ask us not to.

Please give us time to release a fix before you publish anything. If 90 days
pass without one, you are free to publish.

There is no bug bounty.

## Supported versions

Fixes are made on the `main` branch only. There are no long-term support
branches. If you run the system, keep it up to date:

```sh
git pull
docker compose -f compose.production.yaml --env-file .env.production build
docker compose -f compose.production.yaml --env-file .env.production up -d
```

## What counts

Examples of what we want to hear about:

- Seeing or changing another customer's records through the portal or
  through an estimate, invoice or sign-in link.
- A member of staff doing something their role does not allow, such as a
  technician opening reports or settings.
- Getting past sign-in, two-step sign-in or the sign-in limits.
- Recording a payment that was not made, or forging a Stripe webhook call.
- Changing an issued invoice, or changing data without an audit log entry.
- SQL injection, cross-site scripting, cross-site request forgery, or
  reading files from the server, including uploads and backups.
- Customer details being sent to the assistant's provider or any other
  outside service when the README says they are not.
- Secrets appearing in logs, error pages, exports or backups where they
  should not.

Usually not a vulnerability in this project:

- A problem in Laravel, PHP, MySQL, nginx, Stripe or Twilio themselves.
  Report those to their own projects. Do tell us if we use them wrongly or
  ship an outdated version with a known problem.
- A problem that needs the owner's account, access to the server or access
  to `.env`. The owner is trusted with everything.
- The sample accounts and their password. They exist only in the demo seeder
  and must not be loaded on a real installation.
- An installation that ignores the steps below, for example one served
  without HTTPS or left with `APP_DEBUG=true`.
- Results from an automated scanner with no explanation of the risk.

If you are not sure, report it anyway.

## If you run this for a garage

The software can only be as safe as the server it runs on. The README's
[Running it for real](README.md#running-it-for-real) section has the full
steps. The ones that matter most:

- **Use the production setup**, not the development one. It turns debugging
  off. The development setup shows error details that must never be public.
- **Put HTTPS in front.** The web server itself listens without encryption.
  Sign-in links, portal pages and payment pages must only travel over HTTPS.
- **Do not run the seeder.** It creates accounts with a known password.
  Create the first owner with `php artisan garage:create-owner`.
- **Keep `.env.production` private** and out of version control. It holds
  the application key, the database password and the keys for Stripe,
  Twilio and the assistant.
- **Keep a copy of `APP_KEY` somewhere safe**, and treat it like a password.
- **Do not expose the database** or any port other than the web server to
  the internet.
- **Turn on two-step sign-in** for the owner at least, and give each person
  their own account with the lowest role that lets them do their job.
- **Remove accounts** of staff who leave, on the day they leave.
- **Protect the backups.** They contain everything. Copy them off the
  server to a place that is itself private and encrypted.
- **Set the Stripe webhook secret** if you take card payments, so that only
  Stripe can report a payment.
- **Read the audit log** now and then. It shows who changed payments,
  invoices, prices, staff and settings.
- **Update regularly**, including the host's operating system and Docker.

## Data that leaves the server

By design, some data is sent to outside services when the owner sets them
up: email through your SMTP provider, card payments through Stripe, text
messages through Twilio, the VIN lookup through NHTSA, and the assistant
through the AI provider the owner chooses. The README's
[Optional services](README.md#optional-services) section says exactly what
each one receives. Anything sent beyond that is a bug we want to know about.
