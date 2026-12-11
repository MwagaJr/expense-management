# Production deployment

One Linux host with Docker and Compose, 2 CPUs and 4 GB of memory, and a domain name.

## Install

```bash
scripts/setup.sh --prod
```

Edit `.env` (`example.com` stands for your domain):

```ini
DEMO_PASSWORD=
BASE_CURRENCY=USD
OPENAI_API_KEY=
APP_URL=https://expenses.example.com
SANCTUM_STATEFUL_DOMAINS=expenses.example.com
SESSION_SECURE_COOKIE=true
TRUSTED_PROXIES=*
```

- `DEMO_PASSWORD` must be empty, or an empty database is filled with demo accounts.
- `BASE_CURRENCY` cannot be changed later without converting your data.
- `TRUSTED_PROXIES=*` is safe only while nginx stays bound to localhost, which is the default.

Then:

```bash
docker compose up -d --build --wait
docker compose exec app php artisan app:create-admin
```

Sign in, then set up departments, people and their managers, limits and exchange rates. Employees need a manager before they can submit.

## HTTPS

The app listens on `127.0.0.1:8090`. Put a TLS proxy in front. With Caddy, the whole configuration is:

```
expenses.example.com {
    reverse_proxy 127.0.0.1:8090
}
```

Do not publish port 8090 directly: receipts and passwords would travel unencrypted.

## Back up

Back up three things together:

```bash
docker compose exec -T postgres pg_dump -U expenses -Fc expenses > expenses.dump
docker run --rm -v expenses_receipts:/data:ro -v "$PWD":/out alpine tar czf /out/receipts.tgz -C /data .
cp .env expenses.env        # secrets: store it encrypted
```

Restore onto a fresh install, with the same `.env`:

```bash
docker compose up -d --wait postgres
docker compose exec -T postgres pg_restore -U expenses -d expenses --clean --if-exists < expenses.dump
docker run --rm -v expenses_receipts:/data -v "$PWD":/in alpine sh -c 'tar xzf /in/receipts.tgz -C /data && chown -R 33:33 /data'
docker compose up -d --wait
```

Rehearse a restore before you need one.

## Update

Back up, pull the new code, then run `docker compose up -d --build --wait`. Migrations run on start. Expect a few seconds of downtime.

## Operate

| To | Run |
|---|---|
| Check health | `docker compose ps`, or `curl localhost:8090/up` |
| Read logs | `docker compose logs -f app worker` |
| See failed jobs | `docker compose exec app php artisan queue:failed` |
| Read receipts faster | `docker compose up -d --scale worker=3` |

Postgres and Redis settings are in `docker/postgres/postgresql.conf` and `docker/redis/redis.conf`.

## Checklist

- [ ] `DEMO_PASSWORD` is empty
- [ ] HTTPS works and `SESSION_SECURE_COOKIE=true`
- [ ] The firewall allows only 80, 443 and SSH
- [ ] Backups run daily and a restore has been tested
- [ ] If using OpenAI, staff know that receipt text is sent to it
