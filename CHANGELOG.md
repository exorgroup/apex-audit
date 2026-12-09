# Changelog

All notable changes to `apex/audit` will be documented in this file.

## [1.1.0] - 2026-12-09

### Removed
- The demo `cars` migration, `ApexAuditTestController` and the mock "previous value" generator used
  for cars. A host running the package's migrations no longer gets a `cars` table.

### Fixed
- Audit rows were silently not written outside the `apex.audit.config` middleware (console, jobs,
  any route without it): the per-request settings lookup threw and the error was swallowed.
- History ignored the model's `rollbackable_actions`: every update and delete was rollbackable.
  It is now honoured, so `rollbackable_actions => []` makes a model immutable.
- History entries now carry their `audit_id` and `user_id`, and are written in the same
  transaction and on the same connection as their audit row.
- Rollback permission was never enforced: `canBeRolledBack()` always allowed, and
  `validateRollback()` swallowed its own refusals. Both now fail closed (see below).
- `ApexAudit::verifySignature()` signed different fields from the writer and never matched; it now
  checks the stored row as `apex:audit-verify` does.
- `apex_audit_ui_action()` and the `apex.audit.config` middleware's `log_ui_action` passed the wrong
  keys and never recorded anything; the helpers and middleware now honour `throw_on_failure`.
- Rolling back a soft delete created a duplicate row instead of restoring the original
  (`method_exists(..., 'withTrashed')` is always false).
- Rollback ran in a transaction on the default connection only and without a lock: two calls could
  both apply, and a failure could leave the entry marked rolled back. It now runs in one transaction
  on the model's and the audit connection, with the history row locked.
- Default config wrote nothing in an app without stancl/tenancy: `tenancy.enabled = 'auto'` was read
  as "on" and rows went to a `central` connection that does not exist. One resolver
  (`Support\AuditConnection`) now decides the connection for writes, models and commands;
  `tenancy.central_connection` defaults to the default connection; `fallback_behavior = skip` skips.
- `HistoryService` called scopes and a relation that did not exist (`forModelInstance`, `recent`,
  `rolledBackBy`, `ApexHistory::cleanup`); they are added. `getWidgetConfig()` is removed.
- History entries now store `user_name`; `user` and `rolledBackBy` use `auth.providers.users.model`.
- `ApexHistory::userCanRollback()` and `ApexAuditable::canRollback()` now apply the same fail-closed
  rules as the server, so a UI never offers a rollback the server refuses.
- `apex:audit-verify --sample` used `RANDOM()` on MariaDB.
- `logCustomModelEvent()` wrote an `event_type` the column does not allow; it is now `custom`.
- Debug `Log::info` lines removed from rollback, including two that logged whole history rows.

### Added
- `audit.ui_actions`: record only the named UI actions (`null` = any, the old behaviour).
- `audit.throw_on_failure`: rethrow a failed audit write instead of only logging it.
- `audit.load_migrations`: lets a multi-tenant host keep the migrations out of `php artisan migrate`.
- `apex-audit-ai.md`, an agent reference checked against the source; a Pest test suite.

### Changed (breaking)
- Rollback now checks `history.rollback_permissions`: the configured gate (default
  `apex.history.rollback`) must be defined and allow the user; while it is undefined nobody can roll
  back. With no gate, `roles` (needs `hasAnyRole()`), else anyone signed in. Guests never.
- A rollback re-checks the model's current `rollbackable_actions`.
- The unused `rollback_permissions.permissions` key is removed from the config.

## [1.0.0]

### Added
- Initial release of APEX Audit package
- Forensic-grade audit trail functionality
- Digital signature support for tamper-proof records
- Multi-language support (10+ languages)
- Multi-tenancy support with Stancl Tenancy integration
- Rollback capabilities with permission controls
- Comprehensive CRUD operation tracking
- UI action tracking
- Batch operation support
- Queue processing for high-traffic applications
- Performance optimizations with caching and compression
- Data anonymization for sensitive fields
- IP address tracking with privacy controls
- Artisan commands for verification and cleanup
- Laravel service provider auto-discovery
- Extensive configuration options

### Features
- **Models**: ApexAudit, ApexHistory for data storage
- **Services**: AuditService, HistoryService, RollbackService, AuditSignatureService, ApexAuditLanguageService
- **Traits**: ApexAuditable for easy model integration
- **Middleware**: ApexAuditConfig for request-based configuration
- **Console Commands**: AuditVerifyCommand, AuditCleanupCommand
- **Jobs**: CreateAuditRecord for queue processing
- **Observers**: ApexAuditObserver for automatic model tracking
- **Exceptions**: RollbackException for rollback error handling

### Configuration
- Complete audit trail configuration
- Security settings with signature verification
- Performance tuning options
- Multi-language detection and formatting
- Multi-tenancy configuration
- Integration settings for external services
- Development and debugging options
- Widget configuration for UI integration

### Security
- Digital signatures using SHA-512 algorithm
- Audit table protection measures
- Automatic signature verification
- Data anonymization capabilities
- Secure IP address handling
- Tamper detection and alerting

### Performance
- Queue-based processing
- Intelligent caching mechanisms
- Data compression for large records
- Batch operation support
- Configurable retention policies
- Optimized database queries

## [1.0.0] - 2025-01-01

### Added
- Initial stable release