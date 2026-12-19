# Local development

Run a disposable WordPress site with MariaDB, the AI backend, and a cron runner. You’ll need Git, Docker with Compose v2, OpenSSL, and a Bash-compatible shell.

## Start the stack

```bash
git clone https://github.com/syedowaisalishah/OS-bg-remover.git
cd OS-bg-remover
```

Run this once for a new checkout. It creates private local credentials and refuses to overwrite existing files. If this checkout already has local credentials, skip this block.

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
```

Start the services. The first build installs the Python dependencies and downloads the default U²-Net Lite model.

```bash
docker compose up -d --build --wait
```

## Install WordPress and activate the plugin

Run these commands once for a new WordPress volume.

```bash
docker compose run --rm -T cli core install \
  --url=http://127.0.0.1:8080 --title="OS Background Remover Local" \
  --admin_user=osbg-admin --admin_email=osbg-admin@example.test \
  --skip-email --quiet
docker compose run --rm -T cli eval \
  'wp_set_password(trim(stream_get_contents(STDIN)), get_user_by("login", "osbg-admin")->ID);' \
  < .staging/wp-admin-password
docker compose run --rm -T cli plugin activate os-ai-background-remover
```

Sign in to [local WordPress Admin](http://127.0.0.1:8080/wp-admin/) as `osbg-admin` with the password in `.staging/wp-admin-password`. Compose gives WordPress the same API key as the backend. Go to **OS Background Remover → One photo** and try an image. Choose **Transparent** with PNG or WebP for a cutout. Keep the tab open while a manual batch processes, then download the results or save them to the Media Library.

## Work on WooCommerce galleries

Install WooCommerce if your change touches a store workflow. Version 10.8.1 was used with this local WordPress image.

```bash
docker compose run --rm -T cli plugin install woocommerce --version=10.8.1 --activate
```

The Compose cron service runs queued work after the browser tab closes. Use synthetic products and a disposable site for [integration tests](TESTING_GUIDE.md).

## Iterate and stop

- PHP and JavaScript changes are available on refresh because the plugin is mounted from the checkout.
- After changing backend source, run `docker compose restart backend`. After changing dependencies, run `docker compose up -d --build --wait`.
- To warm **Fast + Clean — Product Photos**, add `OSBG_LOCAL_MODEL=u2net-product` to the root `.env` and run `docker compose up -d --wait`. Choose the matching model in WordPress if you have a saved selection.
- To stop the stack, run `docker compose down`. The database, uploads, and model weights persist in Docker volumes.

See [Contributing](../CONTRIBUTING.md) for local checks and [the deployment guide](../deployment/contabo/README.md) for an HTTPS backend on a VPS.
