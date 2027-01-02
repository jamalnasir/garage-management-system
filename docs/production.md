# Running it for a garage

How to install the production setup, and how backups work. Read
[SECURITY.md](../SECURITY.md) as well before a garage relies on it. Back to
the [README](../README.md).

## Installing
The setup in the README is for development. For a garage to use the system, build the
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

