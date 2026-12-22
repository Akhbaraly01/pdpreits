# Deployment: GitHub + Aiven PostgreSQL + Hugging Face Spaces + cron-job.org

## 1. Push to GitHub
Remote: `https://github.com/Akhbaraly01/pdpreits.git` (branch `main`). This repo is the
`platform/` subtree of the monorepo, pushed at the root so Hugging Face can use the
Dockerfile directly. Never commit `.env`.

## 2. Database: dump locally, restore to Aiven
Local (credentials from `.env`, never printed):
```
pg_dump -Fc --no-acl --no-owner -h 127.0.0.1 -U <DB_USERNAME> <DB_DATABASE> > pdpreits.dump
```
Aiven (create a free PostgreSQL service and copy its Service URI):
```
pg_restore --no-acl --no-owner -d "<AIVEN_SERVICE_URI>" pdpreits.dump
```

## 3. Hugging Face Space
1. New Space -> SDK: Docker -> Blank (CPU Basic, free).
2. Push this repo's `main` branch to the Space git remote:
```
git remote add space https://huggingface.co/spaces/<username>/pdpreits
git push space main
```
3. Space Settings -> Variables and secrets:
   - `APP_KEY` (from your local `.env`)
   - `APP_ENV=production`
   - `APP_DEBUG=false`
   - `APP_URL=https://<username>-pdpreits.hf.space`
   - `DB_CONNECTION=pgsql`
   - `DB_URL` = Aiven Service URI
   - `SESSION_DRIVER=database`
   - `CACHE_STORE=database`
   - `QUEUE_CONNECTION=database`
   - `PORT=7860`
   - `RUN_MIGRATIONS=true`
4. The container listens on 7860 as UID 1000. `docker/entrypoint.sh` runs
   storage links, migrations (optional), then `config:cache`, `view:cache`,
   `event:cache`. `route:cache` is skipped because closure routes cannot be
   serialized.

## 4. Keep awake
cron-job.org: ping `https://<username>-pdpreits.hf.space/up` every 5 minutes.
