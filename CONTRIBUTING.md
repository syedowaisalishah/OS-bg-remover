# Contributing to OS AI Background Remover

Bug reports, documentation fixes, and focused code changes are welcome. Use [GitHub issues](https://github.com/syedowaisalishah/OS-bg-remover/issues) for reproducible bugs or feature proposals. Send security issues through the [private reporting process](SECURITY.md).

## Get oriented

| Area | Where to work |
| --- | --- |
| WordPress screens, Media Library, WooCommerce jobs | [`wordpress-plugin/os-ai-background-remover/`](wordpress-plugin/os-ai-background-remover/) |
| API routes, inference, and image processing | [`ai-backend/`](ai-backend/) |
| Docker, reverse proxies, deploy and recovery scripts | [`deployment/`](deployment/) and [`scripts/`](scripts/) |
| User and operator guides | [`docs/`](docs/) |

Start with the [Docker-based local setup](docs/LOCAL_DEVELOPMENT.md) for changes that cross WordPress and the backend. For backend-only work, use Python 3.11.

```bash
cd ai-backend
python3.11 -m venv .venv
source .venv/bin/activate
python -m pip install -r requirements-dev.txt
python -m pytest -q -m 'not integration'
```

The fast backend suite uses test doubles for inference. The [backend README](ai-backend/README.md#tests) describes the separate real-model tests. Run WordPress integration tests only on a disposable site, following the [testing guide](docs/TESTING_GUIDE.md).

## Run the project checks

From the repo root, with PHP, Node.js, `zip`, and `unzip` installed:

```bash
find wordpress-plugin/os-ai-background-remover -type f -name '*.php' -print0 | xargs -0 -n 1 php -l
find wordpress-plugin/os-ai-background-remover/assets/js -type f -name '*.js' -print0 | xargs -0 -n 1 node --check
bash scripts/package-plugin.sh
```

Verify the feature in WordPress with a sample image for UI or workflow changes. If a change affects gallery writes, queues, or restoration, exercise the corresponding path on a disposable WooCommerce site.

## Open a pull request

1. Work on a branch in your fork and keep the change focused.
2. Describe what changed, who it affects, and how you verified it. Add screenshots for visible changes and sample inputs only when you can share them publicly.
3. Review any AI-assisted code or documentation as you would your own. Verify its behavior and name the tests you actually ran.

Keep API keys, private URLs, customer images, production logs, and local `.env` files out of issues and pull requests. See the [code of conduct](CODE_OF_CONDUCT.md) for community expectations.
