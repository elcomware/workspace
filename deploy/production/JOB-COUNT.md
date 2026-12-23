# L09 · Failed job count

The read-only command `php artisan workspace:failed-jobs-count` reports exactly one aggregate count from the configured database-backed failed-job table. If the count cannot be obtained, the command exits unsuccessfully with a generic unavailable message, never a misleading zero. It does not retrieve job payloads, exception bodies, personal information or private links, and does not retry or clear jobs.

Run this with the normal application runtime identity in the isolated staging stack first; production monitoring is a distinct operator configuration after hosting approval. A nonzero count needs review by an authorised operator, and a failed probe is an availability signal. Do not automatically replay external actions. Log rotation, privacy-aware error logging, first-run and restoration rehearsals remain separate launch gates.
