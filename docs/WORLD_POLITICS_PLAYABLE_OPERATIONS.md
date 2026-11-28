# Playable alpha operations (WP134 preparation)

The private French browser entry point is `/play`, served through the same front controller and HTTPS/alpha gate as `/api/v1`. Route the three exact asset URLs to public/index.php; never expose the parent directory, source, data, SQL, or environment files as web content. The UI is a first integration, not public release qualification. It uses bearer tokens in memory only; refresh requires login. No browser clock or clerk authority. The private invitation remains required for account enrollment.

Use the exact reduced CI source archive and its SHA256SUMS and COMMIT_SHA; verify with verify-alpha.py in the matching checkout. Configure separate game and Research MariaDB credentials and secrets according to WORLD_POLITICS_ENV_STRIPE.md. Install only on an empty dedicated database using WP_ALPHA_INSTALL=YES and bin/install-alpha.php. Set WP_ALPHA_ENABLED=YES only after configuration. Configure the existing career universe worker with WP_CAREER_UNIVERSE_TICKS=YES (bin/tick-career-universes.php) at least once per hour; prevent overlapping invocations at the service layer. Use the server's UTC clock. No real player can invoke this worker via the browser.

Acceptance: verify health, invitation signup, login, public lobby, fictional and provisional admissions, read current day, cabinet permissions, policy proposal with current ETag, ranking, logout and disabled/HTTPS gates. Review worker errors and pending-day recovery; restore the logical backup into a separate database before accepting a migration. Keep old exact release archive and matching DB backup for rollback; never point old code at incompatible migrated data. Test two-node behavior, backups, secret rotation and resource limits on the target before public exposure. The repository's CI validates the isolated environment only. Stripe acceptance, scientific validation, international shared career worlds and complete browser acceptance remain open.


International mode uses the existing managed universe scheduler (`bin/tick-universes.php`, see the script's explicit environment gate) as well as the distinct French career scheduler. Configure both for the private alpha only after testing their independent lock and database configuration. The international page uses the same authentication and HTTPS boundary, and displays only committed data for a current slot holder. Duration-only rankings are separate from career rankings. The international mode is an executive diplomacy alpha, not the completed multinational career release.


Apply migration 047 before creating v4 fiscal worlds on an existing database. `WP_EXPERIMENTAL_BUDGET_COMMANDS=YES` enables submission of explicitly fictional foreign budget scenarios only. Default is disabled; disabling submissions does not cancel already scheduled 365-day commitments. Preserve the new table in backups. Do not advertise this as country-specific legal enactment or a ranked feature.


Migration 048 is required before updating existing managed deployments. Back up and restore the foreign-period score table together with the control periods and fiscal checkpoints; existing active foreign periods are intentionally not assigned a retroactive baseline. Foreign scores are experimental, isolated by country/model cohort, and must not be advertised as a unified competitive ranking. Browser acceptance must include both global and universe cohort views, missing data and frozen former-control periods.


The combined managed executive ranking is a provisional cross-country raw-points view; it is not calibrated and does not include the distinct career competition. Run the real browser test from the exact archive against an isolated empty MariaDB database and loopback only, with `WP_TEST_ISOLATED=YES`, valid alpha invitation and career evidence key: `python -m playwright install chromium`, start the PHP front controller on port 18733, then `python tests/wp133-browser.py`. The single World Politics workflow includes this acceptance and requires it before publishing the source handoff. The managed-universe audit now checks foreign scores and fiscal checkpoint digests; it does not certify economic accuracy.


Apply migration 049 before running the updated game. The `WP_EXPERIMENTAL_BUDGET_COMMANDS` flag controls new standing preference selections as well as explicit scenarios; existing preferences continue until replaced or certified succession. Include the new table in logical backup/restore. CI intentionally skipped for this source revision; do not qualify it for public deployment before testing.


The federated `/api/v1/global-competition` endpoint is available to authenticated players and accessible from both browser modes. It requires a minimum of 365 actual days in office, preserves verified opening career credit, and fails closed when stored score evidence is invalid. It does not merge world clocks or claim economic calibration. Keep the career evidence key and source cohort manifests on restore; the global ranking is recomputed rather than stored.


France V1 deployment defaults to the public French career pool. Do not set `WP_RELEASE_PROFILE=international-alpha` on the public service. That explicit setting exists to retain the prior internal integration and CI. Use the French career scheduler. New public worlds include daily diplomatic replies; existing worlds are not silently upgraded. Foreign admissions and legacy world gameplay routes are disabled in the French profile. The scope gate does not replace HTTPS, the private invitation, testing or operational acceptance.


New French public worlds pin the constitutional procedure and limited annual/corrective finance models; do not retrofit existing saves. The French career scheduler settles signed due stages. Backup signed career events and all institutional/domestic journals atomically. CI includes a real browser acceptance in the default France-only profile and retains internal international tests. No production claim from a source commit.
The new responsibility and Congress commands use the existing signed career journal and transactional settlement; no schema migration. Confidence dates and NPC ballots are fictional day-level conventions, and a vacant cabinet is not a full caretaker simulation. Existing saved events are not rewritten. Verify full exact-head CI, including the previously failing isolated HTTP test, before distribution.

New French public worlds use the continuity v2 pin; v1 saves retain their prior signed transition semantics. Outgoing offices are displayed as caretaker records only, with no new command authority. The three-day autonomous consultation window is a gameplay convention, not a statutory delay. Explicit presidential appointment ends the caretaker record. Parliamentary support declarations are nonbinding and mandate-scoped. Existing journals are not migrated.

The fiscal v3 edition adds separate social-budget flow and state revenue scenarios only for newly created public worlds, with a larger bounded immutable catalogue. Existing saves retain prior assumptions and score pins. PLF/PLFSS quantities are scenario deltas in consolidated minor units, not actual tax rates or historical receipts. Preserve both signed flows and domestic enactment journals in backups.

Coalition offers are limited to represented active deputy seats, one record per seat, expire after fourteen scenario days, and confer no extra mandate permissions. No party-group seat inference or automatic parliamentary vote is made.

The EU authorization edition applies only to new public worlds. The scheduler verifies the delivered outbox source, persists the fictional decision with the economic aggregate and refuses unilateral/intra-EU restrictions; no player approval flag is accepted. Financial reference reports are read-only, historical, and never added to consolidated budget totals. Programme review sidecar is a dated source-page review, not a candidate ballot or a release approval. Final CI runs the additional bounded qualification fixture before packaging.

The qualified-majority calculation uses the 27-member population table from Council Decision (EU, Euratom) 2026/2607, effective 1 January 2027, including the four-member blocking-minority rule. The weights remain pinned throughout the fictional campaign; this is not a forecast of later Council composition or population.
