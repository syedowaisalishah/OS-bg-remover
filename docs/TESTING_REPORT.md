# Testing report

Executed on the disposable site and the local backend. Tests that did not run stay in that state.

## Python

17 December 2026: `pytest -q --ignore=tests/test_real_model.py` — 38 passed, 0 failed. `pip check` reported no broken requirements. `pip-audit` was not installed, so dependency CVEs were not scanned.

`tests/test_real_model.py` was not part of that run. A separate WordPress request on the same day used the real BiRefNet session: 46.59 seconds, white corner, original checksum unchanged. That was one synthetic ellipse, not a product-category panel.

## WordPress reliability suite

16 December 2026, `tests/reliability-integration.php` on the disposable site: 67 passed, 0 failed, 0 skipped, plus one measured 5,000-job insert. The suite covered featured-image checksums for 22 products, original checksums, restoration modes, lock expiry, dead-letter retry, circuit breaker, cleanup, storage halt, heartbeat, crash checkpoints, and migration.

Phase 8 did not re-run that full suite after the version-number change. The change does not alter those code paths. The suite result remains the 16 December run.

## Phase 8 additions

- Production startup now raises if `BG_API_KEY` is empty or the placeholder. Covered by `test_production_rejects_placeholder_key`.
- API keys are compared as SHA-256 digests. Existing authentication tests passed.
- Queue insert timings for 100, 1,000, 5,000, and 10,000 jobs passed and the rows were deleted.
- 100 and 1,000 draft products were created with WooCommerce and deleted.
- 5,000 and 10,000 synthetic product rows were inserted, counted, and deleted.

## Not executed

- Theme and page-builder galleries.
- PHP versions other than 8.1.2, and WordPress versions other than the package installed on the disposable site.
- WooCommerce versions other than 11.3.2, and HPOS on versus off.
- A 30-step walkthrough as a single script. The reliability suite and the one real image cover parts of it. CSV import, pause/resume of a live campaign, and deactivate/reactivate were not repeated as that script in Phase 8.
- Licensed photographs for clothing, shoes, jewellery, cosmetics, electronics, food, or furniture.
- Live overwrite of `wp-content/uploads` from a backup archive.
- Production cron, TLS, and a VPS install.
