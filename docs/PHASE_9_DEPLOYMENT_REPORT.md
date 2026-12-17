# Phase 9 deployment report

Date: 17 December 2026. No production server was available in this project, so nothing was installed on a VPS and no live catalog was processed.

## What was completed locally

- Release checksums in `releases/v1.0.0/SHA256SUMS.txt` are the gate for `deployment/verify-environment.sh`.
- The Phase 8 plugin ZIP and backend archive stay in place as the rollback baseline.
- Per-website API keys can be stored as SHA-256 hashes in `API_KEYS_FILE`. The existing `BG_API_KEY` still works.
- `python -m app.keys_cli` creates, lists, disables, enables, rotates, and revokes keys. There is no public key-management URL.
- Each key is limited to 30 requests per minute unless the key has its own limit. One inference still runs at a time.
- Gunicorn is configured for one worker, two threads, and a 180 second timeout. The entry point is `wsgi:application`.
- Deployment, rollback, dependency, model, health, smoke, and config backup scripts are in `deployment/`. They refuse to write unless `OSBG_DEPLOY_CONFIRM=apply`.
- systemd, Apache, Nginx, cron, and logrotate templates use placeholders.

## What was not done

| Item | Status |
|---|---|
| VPS inspected | Requires Server Access |
| Application user `osbg-ai` created | Requires Server Access |
| Backend installed on a server | Requires Server Access |
| Model initialized on a server | Requires Server Access |
| systemd or Passenger started | Requires Server Access |
| API subdomain and DNS | Requires Server Access. No subdomain was supplied |
| HTTPS certificate | Requires Server Access |
| Firewall change | Requires Server Access |
| WordPress on ranahandicraft.com connected | Not done. That URL is the shop, not the AI service |
| Staging acceptance test on a second website | Requires Server Access |
| Live catalog processing | Requires Administrator Approval |
| Production CPU and memory benchmark | Not Tested. Local figures are in `docs/PERFORMANCE_REPORT.md` |

## Gate used before any server work

The local evidence from 16–17 December 2026 is the disposable-site reliability suite (67 passed), one real BiRefNet image (46.59 seconds, original checksum unchanged, white corner), the plugin ZIP installed as 1.0.0, and 38 then 3 additional key tests. Theme galleries, PHP versions other than 8.1.2, and a production host were not tested. Those gaps block a claim of production acceptance. They do not block preparing scripts.

## How a website connects later

1. Deploy the backend and give it HTTPS on a hostname that is not the shop.
2. Create a key for that shop.
3. In the plugin, set Backend URL to `https://that-hostname` and paste the new key.
4. Test the connection, process one sample, then a five-product pilot.
5. Leave automation off until that pilot is approved.

Do not put `https://ranahandicraft.com` in Backend URL. Do not start a full-catalog campaign from this phase.
