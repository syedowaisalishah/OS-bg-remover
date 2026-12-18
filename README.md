# OS Background Remover

A WordPress plugin for removing photo backgrounds with a self-hosted rembg API. Process one photo or a batch of up to 20, or run background jobs for WooCommerce product galleries.

## Local WordPress setup

Run these commands from the repository root with Docker Compose v2 and OpenSSL. Generate the credentials once, before starting the stack for the first time.

```bash
(
  set -e
  umask 077
  set -o noclobber
  mkdir -p .staging
  printf 'OSBG_LOCAL_API_KEY=%s\nOSBG_LOCAL_DB_PASSWORD=%s\n' \
    "$(openssl rand -hex 32)" "$(openssl rand -hex 24)" > .env
  openssl rand -hex 20 > .staging/wp-admin-password
)

docker compose up -d --build --wait
docker compose run --rm -T cli core install \
  --url=http://127.0.0.1:8080 --title="OS Background Remover Local" \
  --admin_user=osbg-admin --admin_email=osbg-admin@example.test \
  --skip-email --quiet
docker compose run --rm -T cli eval \
  'wp_set_password(trim(stream_get_contents(STDIN)), get_user_by("login", "osbg-admin")->ID);' \
  < .staging/wp-admin-password
docker compose run --rm -T cli plugin activate os-ai-background-remover
```

Sign in at [WordPress Admin](http://127.0.0.1:8080/wp-admin/) as `osbg-admin` with the password in `.staging/wp-admin-password`. Open **OS Background Remover → Remove backgrounds** and choose one or more photos. Select **Transparent** for a PNG or WebP cutout. Keep the tab open for a photo batch, then download each result or use **Save All to Media Library**.

Compose supplies the local API key to WordPress and the backend and warms rembg U²-Net Lite at startup. On an existing site, choose **Fastest — U²-Net Lite** in Settings to switch from a saved model selection. For opaque product photos, choose **Fast + Clean — Product Photos** to use full U²-Net with a tighter mask that reduces faint background spill. It can trim fine or translucent details. Set OSBG_LOCAL_MODEL=u2net-product in the root local environment file and recreate the backend to warm this preset at startup. WooCommerce gallery campaigns can use a different model.

For product galleries, install a WooCommerce release that supports the local WordPress version. With the included WordPress 6.9 image, the tested WooCommerce version is 10.8.1. The local cron service runs queued campaigns even when the browser tab closes.

```bash
docker compose run --rm -T cli plugin install woocommerce --version=10.8.1 --activate
```

The plugin source is mounted directly from the checkout. PHP and JavaScript edits are available on refresh. Run `docker compose restart backend` after editing files in `ai-backend/app`. Rebuild with `docker compose up -d --build --wait` after changing Python dependencies. Use `docker compose down` to stop the stack. The database, uploads, and downloaded models persist in Docker volumes.

Build the installable WordPress ZIP with `bash scripts/package-plugin.sh`. See the [Contabo deployment guide](deployment/contabo/README.md) for the HTTPS backend and WooCommerce cron setup, or the [backend README](ai-backend/README.md) for API details.
