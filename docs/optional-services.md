# Optional services

Email, card payments, text messages, the assistant and the vehicle list.
Back to the [README](../README.md).

Everything below is off or harmless until you set it up. Keys go in `.env`;
nothing sensitive is entered in the application itself.

## Email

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

## Online payments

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

## Text messages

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

## Assistant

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

## Vehicle list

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

