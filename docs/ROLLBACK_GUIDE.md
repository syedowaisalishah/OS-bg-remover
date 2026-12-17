# Rollback

Backend:

1. Stop new campaigns in WordPress. Leave existing job rows in place.
2. On the server, `OSBG_DEPLOY_CONFIRM=apply OSBG_DEPLOY_ROOT=/opt/osbg-ai bash deployment/rollback-backend.sh`
3. Restart `osbg-ai`.
4. Check `http://127.0.0.1:5000/api/v1/health`.
5. Test the plugin connection.
6. Resume a small batch only after that test passes.

The Phase 8 tree does not include per-website key files. Shops using only `BG_API_KEY` keep working. Shops using `API_KEYS_FILE` need the Phase 9 tree.

Plugin: upload the previous ZIP. Do not drop plugin tables. Schema versions stay at gallery jobs 5 and reliability 1, so the 1.0.0 package is not a database downgrade from the internal 1.4.1 build.

This rollback was not executed on a server.
