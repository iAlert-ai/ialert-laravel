# Changelog

All notable changes to this package are listed here. It follows [Semantic Versioning](https://semver.org).

## 1.0.0

First release.

- `ialert` notification channel for Laravel notifications, with queued retries that never send twice.
- `IAlert` facade: send, schedule, cancel and look up notifications; read, update and delete devices; login approvals (Auth Push); live activities.
- Signed webhooks as Laravel events, with replay protection and duplicate detection.
- Signed user ids for verified devices, and `IAlert::webConfig()` for the web SDK.
- `IAlert::fake()` for tests and `php artisan ialert:check` for the setup.
- Laravel 11, 12 and 13; PHP 8.2 or newer.
