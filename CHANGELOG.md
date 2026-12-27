# Changelog

## 2026-12-27

Programmer: Milad Jafari Gavzan

- Fixed Reverb rejecting subscriptions when environment variables supplied a string decay interval. Use UUIDs for presence membership.
- Delay the send button until subscription succeeds. Clear stale presence on disconnect and recover retained messages on rejoin.
- Keep edits made while a send is pending. Reject invisible messages and names, handle server validation, and count Unicode code points consistently.
- Avoid overwriting concurrent history writes during reads and lock contention. Recheck inactivity before deleting guest accounts.
- Apply network limits independently, refresh session state after registration, and load trusted proxies during request handling.
- Isolate readiness from web sessions. Check the actual Reverb acknowledgement, broadcasts worker and subsecond failure ordering.
- Include Composer and npm lock files, deployment notes, and expanded PHP and Chromium coverage.

## 2026-10-19

Programmer: Milad Jafari Gavzan

- Normalized Reverb allowed origins to hostnames.
- Separated public browser Reverb endpoint from the internal Laravel broadcast endpoint.
- Fixed Docker queued broadcasts so workers target the `reverb` service instead of their own loopback interface.
- Added backend broadcast connection and request timeouts.
- Updated Reverb configuration for server path, request size, activity timeout, connection limits and application rate limiting.
- Disabled client-originated Reverb events because chat messages are server-authorized.
- Changed cached history to enforce expiration per message.
- Split registration and message throttling into identity or session limits plus a higher network abuse ceiling for NAT and CGNAT environments.
- Hardened Laravel 13 cache deserialization with `serializable_classes=false`.
- Improved display-name normalization for Arabic diacritics and tatweel and restricted accepted scripts to Latin and Arabic.
- Added authenticated detailed readiness output and reduced public `/ready` output to a boolean state.
- Replaced raw TCP Reverb readiness with a real WebSocket handshake using the configured app key and origin.
- Added worker and scheduler heartbeat monitoring.
- Updated Docker to MySQL 8.4 and added Reverb health dependency for the queue worker.
- Updated CI to exercise queued broadcasting, Reverb, worker, scheduler, readiness and browser tests together.
- Updated Laravel Echo, Vite, Playwright and Reverb version constraints.
- Added regression tests for per-message history TTL, Reverb origin format, backend separation, client-event disabling and cache deserialization policy.
- Raised the Laravel 13 minimum to `13.30` and Livewire 3 minimum to `3.8.10` to exclude known vulnerable older releases.
- Added broadcast queue failure tracking to readiness and changed worker heartbeat to reflect the real queue loop.
- Added a regression test for broadcast queue readiness and an E2E reconnect test.
- Added `HEALTH_CHECK_BROADCAST_QUEUE` to Docker and CI service checks.
- Updated GitHub Actions to current checkout and Node setup generations and added Dependabot for Composer, npm and Actions.
- Aligned session, cache and Redis prefixes and session serialization with the Laravel 13 application skeleton.

## 2026-10-04

Programmer: Milad Jafari Gavzan

- Added trusted host and trusted proxy configuration.
- Added temporary-presence heartbeat and stale-user protection.
- Added normalized display names and collision-safe migration.
- Removed avatar data from user records, presence payloads and message payloads.
- Added short-lived cached message history.
- Added server timestamps and bounded chat DOM retention.
- Moved broadcasts to the queue-ready `ShouldBroadcast` path.
- Added production CSP, noindex headers and no-store caching for chat pages.
- Added database, cache and optional Reverb readiness checks.
- Added independent Docker services for Reverb, queue worker and scheduler.
- Added Larastan, Playwright E2E tests and GitHub Actions CI.
- Added bot honeypot and registration timing guard.
- Updated privacy wording from anonymous identity to temporary identity.
