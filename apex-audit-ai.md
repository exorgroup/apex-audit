# apex-audit — agent reference

An audit trail for Laravel: one signed row per action in `apex_audit`, plus a user-facing
`apex_history` entry for model creates, updates, deletes and restores, with optional rollback.
Read this before writing any code that audits a model, logs an action, shows history or rolls back.

The API here is checked against the source. When a plausible-looking name does **not** exist, it is
listed under [Does not exist](#does-not-exist). Do not invent method names. The README is older and
less exact; where they differ, this file is right.

## Setup facts

- Composer name `apex/audit`, namespace `Apex\Audit\`. Not on Packagist: install it from the GitHub
  repository (a `vcs` entry in the host's `repositories`).
- Config is merged under **`apex.audit`**; publishing puts it at `config/apex/audit.php`
  (`--tag=apex-audit-config`). Keys below are written in full, e.g. `apex.audit.audit.enabled`.
- Two tables: `apex_audit` (bigint id, `audit_uuid`, `event_type` enum, `action_type`, model type and
  id as strings, request details, JSON values, `signature`) and `apex_history` (`audit_id` → audit,
  `can_rollback`, `rollback_data`, `rolled_back_at`). No demo tables.
- **Migrations** run with `php artisan migrate` while `apex.audit.audit.load_migrations` is true
  (default). A multi-tenant host sets it to false and publishes them with
  `--tag=apex-audit-migrations`, which goes to `database/migrations/tenant` when it detects tenancy
  (`apex.audit.tenancy.enabled`, a `migrations/tenant` folder, or stancl/tenancy installed).
- A secret key is required whenever signatures are on (the default): `APEX_AUDIT_SECRET_KEY`, made with
  `php artisan apex:audit:key-generate`. Without it every write fails (see "Failures" below).
- Services are singletons: `AuditService`, `AuditSignatureService`, `HistoryService`,
  `RollbackService`, `ApexAuditLanguageService`.

## Auditing a model

```php
use Apex\Audit\Traits\ApexAuditable;

class FeeNote extends Model
{
    use ApexAuditable;

    // Optional. Everything goes in this one array property.
    protected array $apexAuditConfig = [
        'audit_events' => ['create', 'update', 'delete', 'restore'],   // the default
        'audit_include' => [],            // if set, only these fields; otherwise $fillable
        'audit_exclude' => ['internal_note'],
        'history_exclude' => [],          // audited but not shown in history
        'rollbackable_actions' => [],     // immutable: nothing can be rolled back
    ];
}
```

- The trait registers `ApexAuditObserver` when `apex.audit.audit.enabled` is true at boot.
- **Fields audited** are `audit_include` if set, otherwise the model's `$fillable`, minus
  `apex.audit.audit.global_excludes` (password, tokens, two-factor secrets, timestamps…) and
  `audit_exclude`. A column not in `$fillable` is not audited unless listed in `audit_include`.
- `apex.audit.audit.model_overrides.{ModelClass}` takes the same keys and wins over the property —
  use it to set a package model's rules without editing it.
- Events audited by default: `create`, `update` (only changed, trackable fields; no row if nothing
  changed), `delete` (soft delete too) and `restore`. `force_delete` is audited (without a history
  entry) only when listed in `audit_events`; `retrieve` only when listed there **and**
  `apex.audit.audit.track_retrievals` is on.
- Per-field rules: `audit_rules => ['total' => ['minimum_change' => 100]]`, `track_changes_only`, or
  a `validator` callable `(field, old, new, model): bool`.
- Hooks you may override on the model: `getCustomAuditData(): array` (added under
  `additional_data.custom_model_data`), `beforeAuditLog(array $auditData): array` (runs **before**
  signing), `afterAuditLog(array)`, `getAuditDescription(string $action, array $changes): string`,
  `getFieldLabel(string $field)`.
- **What is stored**: old and new values of the audited fields, the route name, URI, controller and
  parameters (`password`, `token`, `key`, `secret` parameters redacted), the IP address, user agent
  and a header fingerprint, the user id and the session id. Exclude any field whose value must not be
  kept in the trail.

## Logging other actions

```php
use Apex\Audit\Services\AuditService;

app(AuditService::class)->logCustomAction([
    'action_type' => 'fee_note_sent',          // ≤ 50 chars
    'model_type' => FeeNote::class,            // optional
    'model_id' => (string) $feeNote->getKey(), // optional
    'additional_data' => ['channel' => 'email'],
]);
```

- `event_type` defaults to `custom`; it must be one of `model_crud`, `ui_action`, `system_event`,
  `custom`, `batch_operation`, `rollback_action` (an enum column).
- A custom action writes **no history entry**.
- For a named model event that respects the model's `audit_events`:
  `app(ApexAuditObserver::class)->logCustomModelEvent($model, 'sent', [...])` (stored as `custom`).
- Several models at once: `app(ApexAuditObserver::class)->logBatchOperation('bulk_close', $models)`.

## UI actions

`AuditService::logUIAction(['action_type' => 'export', 'source_element' => '…'])`, or the helper
`apex_audit_ui_action(...)`, or the `apex.audit.config` middleware with `log_ui_action`.

- Off entirely with `apex.audit.audit.track_ui_actions = false` (`APEX_AUDIT_UI_ACTIONS`).
- **Named actions only**: `apex.audit.audit.ui_actions = ['fee_note_sent', 'export']`. Any other
  action_type is dropped. `null` (default) records any action; `[]` records none.

## History

`HistoryService::getModelHistory(Model $model, ?int $perPage = null, array $filters = [])` returns a
paginator of `ApexHistory` (newest first, with `user` and `rolledBackBy`). Also
`getModelTypeHistory(string $modelType, …)`, `getUserHistory(int $userId, …)`,
`getRecentActivity(int $days = 7, …)`, `getHistorySummary`, `getHistoryTimeline`, `exportHistory`.

Filters: `rollback_status` (`can_rollback`, `rolled_back`, `not_rollbackable`), `action_type`,
`model_type`, `user_id`, `date_from`, `date_to`, `search` (in the description).

On an entry: `userCanRollback()` (what a UI should use to show a rollback button: the same checks
as the server), `getFormattedData()`, `getFormattedChanges()`. `user_name` is the signed-in user's
`name` when the entry was written; `user` and `rolledBackBy` use `auth.providers.users.model`.

## Rollback

```php
$result = app(RollbackService::class)->rollback($historyId);
// ['success' => bool, 'error' => ?string, 'error_type' => ?string, 'user_message' => ?string, 'technical_details' => ?string]
```

- It **never throws**: check `$result['success']`.
- Only `update` (restores the old values) and `delete` (restores the soft-deleted row, or re-creates
  it from its fillable values) can be rolled back.
- **Immutable models**: `rollbackable_actions => []`. Their history is written with
  `can_rollback = false` and no rollback data, and `rollback()` also re-checks the model's rules at
  the time of the rollback, so making a model immutable later protects its older entries too.
- Refused unless all hold: not already rolled back; `can_rollback`; `apex.audit.history.allow_rollback`;
  the action is still in the model's `rollbackable_actions`; the user may roll back; rollback data
  exists; for an update, the record still exists.
- **Who may roll back** (`apex.audit.history.rollback_permissions`), failing closed:
  - `gate` (default `apex.history.rollback`): **define it** —
    `Gate::define('apex.history.rollback', fn ($user, ApexHistory $history) => …)`. While it is not
    defined, nobody can roll back.
  - `roles`: used only when `gate` is empty; the user model needs `hasAnyRole(array)`.
  - neither: anyone signed in. A guest never can.
- A rollback writes its own audit row (`event_type` `rollback_action`) and marks the history entry
  rolled back.

## Signatures

- Each audit row is signed at write time: `hash(sha512, json(fields + secret key))` over the stored
  values. Changing any stored field, or the key, invalidates it.
- Check one row: `$audit->verifySignature()` (on `ApexAudit`). Check many:
  `php artisan apex:audit-verify --all | --days=N | --since=YYYY-MM-DD | --sample=10 | --id= | --uuid=`.
  It exits with failure when any signature is invalid; schedule it nightly.
- Low level: `AuditSignatureService::verifySignature(array $rawRow, string $signature)` with the row's
  **raw** values (JSON as text, `created_at` as stored), never the cast model attributes.
- Rotating `APEX_AUDIT_SECRET_KEY` makes every older row fail verification.

## Failures

A failed audit write is logged (`APEX Audit: Failed to log …`) and, by default, swallowed — the change
is saved without its audit row. Set `apex.audit.audit.throw_on_failure = true`
(`APEX_AUDIT_THROW_ON_FAILURE`) to rethrow, so the change fails inside the caller's transaction.

## Multi-tenancy

One resolver, `Apex\Audit\Support\AuditConnection`, decides where rows go, for writes, the models and
the commands alike:

- Tenancy applies when `apex.audit.tenancy.enabled` is true, or `auto` (default) and stancl/tenancy is
  installed. Without it: `apex.audit.audit.connection`, else the default connection.
- Inside a tenant: the **current default connection**, i.e. the tenant's database.
- Outside a tenant, `tenancy.fallback_behavior`: `central` (`tenancy.central_connection`, else the
  default connection), `skip` (nothing is written), or `error` (throws).
- The audit row and its history entry are written in one transaction on that connection. A rollback
  runs in one transaction on the model's connection and the audit connection, with the history row
  locked.
- `apex:audit-verify` and `apex:audit-cleanup` use the same resolver, so run them per tenant
  (e.g. inside `tenants:run`).

## Retention

`php artisan apex:audit-cleanup [--days=N] [--dry-run] [--force] [--history-only]`:

- deletes **history** older than `apex.audit.history.retention_days` (default 365);
- **also deletes `apex_audit` rows** older than `apex.audit.audit.retention_days`
  (`APEX_AUDIT_RETENTION`) when that is set, unless `--history-only` is given. Deleting an audit row
  deletes its history entries too (foreign key `ON DELETE CASCADE`). Leave `APEX_AUDIT_RETENTION`
  unset, or always pass `--history-only`, when the audit trail must be kept.
- `ApexHistory::cleanup()` / `HistoryService::cleanup()` delete history only.

## Traps

1. `$fillable` decides what is audited by default: a model that uses `$guarded` instead audits
   nothing until it lists `audit_include`.
2. `beforeAuditLog()` runs before signing; changing the data there is signed, changing it later breaks
   the signature.
3. With `apex.audit.audit.queue.enabled` the audit row is written later by a job, so the history entry
   is written with `audit_id` null and the two are not in one transaction.
4. The `apex.audit.config` middleware is optional. It can switch auditing off for a request
   (`disable_audit`) by changing config for the rest of that request.
5. Signatures use a plain hash with the key in the payload, not an HMAC; keep the key secret and out
   of logs.

## Does not exist

| Wrong | Right |
|---|---|
| `protected $rollbackableActions`, `$auditEvents`, `$auditExclude` properties | keys of `protected array $apexAuditConfig` |
| `$auditService->setTenant($tenant)` | nothing; tenancy is detected per write |
| `$auditService->logBatchOperation([...])` | `ApexAuditObserver::logBatchOperation($action, $models)` |
| `$signatureService->verifySignature($auditRecord)` (one argument) | `$audit->verifySignature()` or the service with the raw row and the signature |
| `php artisan apex:audit:verify`, `apex:audit:cleanup` | `apex:audit-verify`, `apex:audit-cleanup` (`apex:audit:key-generate` does use colons) |
| `audit_trans()`, `audit_format_date()` | `apex_trans()`, `apex_format_date()` |
| `getModelHistory($model, ['per_page' => 20])` | `getModelHistory($model, 20, $filters)` |
| `rollback()` throwing on refusal | it returns `['success' => false, …]` |
| a `cars` table or `ApexAuditTestController` | removed (demo code) |
| `HistoryService::getWidgetConfig()` | removed (it called a schema that does not exist) |
| filters `['can_rollback' => true]` | `['rollback_status' => 'can_rollback']` |
