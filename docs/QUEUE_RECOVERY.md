# Queue recovery

## States

Jobs use the existing gallery job table. Status values include pending, processing, completed, failed, skipped, cancelled, conflict, and restored. A dead-letter job is a `failed` row whose `attempts` exceed `max_retries`. The status stays `failed`, so an administrator retry is required. Retry sets the job back to pending and clears the attempt count. Cancelled jobs are not restarted by the worker.

## Locks

Claiming a job sets a random `lock_token` and moves the row from pending to processing in one conditional update. A second claim that still expects pending does not match. Gallery saves for AI jobs call `Reliability::holds()`. The token in memory must match the processing row. An expired worker with a different token receives `gallery_conflict` and does not write the gallery.

## Checkpoints

The worker records `claimed`, then `attachment` after a processed file is mapped, then `completed`. On a disposable site only (`OSBG_DISPOSABLE_SITE` in `wp-config.php`), tests can throw at `before_ai`, `during_ai`, `after_ai`, `after_file`, `after_attachment`, `after_mapping`, `before_gallery`, `after_gallery`, `before_complete`, or `during_restore`. Production configs do not define that constant, so the checks return immediately. The plugin ZIP does not define it.

If the gallery already contains the processed attachment and the original reference is gone, stale recovery marks the job completed and does not create another attachment.

## Circuit breaker

Temporary backend failures counted in this build are `backend_unreachable`, `backend_timeout`, `backend_busy`, `model_unavailable`, and `backend_error`. Five consecutive failures open the circuit. Cooldown starts at 60 seconds and doubles up to 15 minutes. After cooldown, one probe is allowed. A success closes the circuit. `invalid_key` and `missing_key` open it with reason `credentials` until **Reset Circuit Breaker**. Restoration does not take an AI slot.

## Priority

Manual jobs use priority 20, automatic new-product work 30, gallery updates 40, and bulk or reconciliation 80. A pending job older than 15 minutes sorts as priority 25 so it is not kept behind newer bulk work, and it still runs after a manual job at 20.

## Storage

When the uploads volume reports use at or above the critical percent (90 by default), new AI image creation pauses. Existing galleries are left in place. If the host cannot report capacity, processing is not halted for that reason.

## Disposable results

The suite confirmed one successful claim, rejection of a second claim, rejection of an expired token, dead-letter count and retry, circuit open, a single half-open probe, close after success, credential lock, crash before gallery write, crash after gallery write, stale completion without a new attachment, crash before the AI request, and restoration resumed after an injected interruption.
