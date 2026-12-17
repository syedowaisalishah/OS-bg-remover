# API key management

One environment key, `BG_API_KEY`, still authenticates the WordPress plugin. Additional shops should get their own key so one shop can be revoked without changing the others.

Set `API_KEYS_FILE` to a path outside the document root, mode `600`.

```bash
python -m app.keys_cli create-key --label "First shop"
python -m app.keys_cli list-keys
python -m app.keys_cli disable-key --id KEY_ID
python -m app.keys_cli enable-key --id KEY_ID
python -m app.keys_cli rotate-key --id KEY_ID
python -m app.keys_cli revoke-key --id KEY_ID
python -m app.keys_cli show-usage --id KEY_ID
```

The file stores the SHA-256 hash, a short id, a label, status, timestamps, a per-key limit, and a request count. `list-keys` does not print the secret or the hash. A disabled, revoked, or unknown key receives HTTP 401. The default limit is 30 requests per minute per key. The response is HTTP 429 with `Retry-After`.

The shop URL is not an authenticator. Each WordPress site keeps its own queue, media, and gallery records. The backend returns image bytes and does not open the WordPress database.
