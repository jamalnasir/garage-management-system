# Development

Commands, containers and where things live in the code. To send a change,
see [CONTRIBUTING.md](../CONTRIBUTING.md). Back to the [README](../README.md).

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

## Setup notes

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

