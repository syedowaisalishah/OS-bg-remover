# Troubleshooting

| What you see | What it means |
|---|---|
| Test Connection says the response exceeds the safe size limit | Backend URL is a website, not the AI service. The shop address returns a large HTML page. Use the API hostname, or `http://127.0.0.1:5000` on this computer when local HTTP is enabled. |
| Test Connection says the host must be public HTTPS | The URL has a path, a port other than 443, or HTTP. Loopback works only as `http://127.0.0.1:5000` with `OSBG_ALLOW_LOCAL_HTTP`. |
| 401 from the backend | The key is missing, still `replace_with_secure_key`, or different from `BG_API_KEY`. |
| Circuit stays open after a bad key | Authentication failures do not half-open by themselves. Fix the key and reset the circuit on System Health. |
| Queue does not move | Action Scheduler is not being run. A healthy heartbeat is under three minutes. Missing heartbeat is not healthy. |
| Gallery image unchanged | The image is featured, a variation image, excluded, or the job failed. Check the product’s gallery screen and the job error. |
| Restore skipped a row | The original checksum changed, the attachment is missing and no verified backup exists, or the image is protected. |
| White product looks cut away | The segmentation model can treat white or transparent products as background. Compare the sample before enabling automation. |
| `Duplicate key name 'priority_ready'` on reactivation | dbDelta reports an existing index again. The job row is kept. It is noisy, not a data deletion. |

Inference does not run while a visitor opens a product page. If images change during a page view, another plugin or a manual edit is responsible.
