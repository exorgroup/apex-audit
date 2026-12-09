# APEX Audit - Laravel Enterprise Audit Trail Package

APEX Audit is an enterprise-grade audit trail package for Laravel applications that provides forensic-level integrity and comprehensive tracking of all system actions including CRUD operations, UI interactions, and custom events.

> **For coding agents:** read [`apex-audit-ai.md`](apex-audit-ai.md) first. It lists the API as it is in the source, the traps, and the names that do not exist.

## Features

- 🔒 **Forensic-Grade Audit Trails** - Digital signatures ensure tamper-proof audit records
- 📊 **Comprehensive Tracking** - CRUD operations, UI actions, custom events, and batch operations
- 🔄 **Rollback Capabilities** - Safely revert changes with permission-based controls
- 🌍 **Multi-Language Support** - Built-in support for 10+ languages including English, Spanish, French, German, etc.
- 🏢 **Multi-Tenancy Ready** - Full support for Stancl Tenancy package
- ⚡ **Performance Optimized** - Queue support, batch processing, and intelligent caching
- 🔧 **Highly Configurable** - Extensive configuration options for every use case
- 📱 **Laravel Integration** - Service provider auto-discovery and Artisan commands
- 🛡️ **Security Features** - Data anonymization, IP tracking, and tamper detection

## Requirements

- PHP 8.2+
- Laravel 11.0+ or 12.0+

## Installation

### 1. Install the Package

The package is not on Packagist. Add the repository to your `composer.json`, then require it:

```json
"repositories": [
    { "type": "vcs", "url": "https://github.com/exorgroup/apex-audit" }
]
```

```bash
composer require apex/audit
```

### 2. Publish Configuration

```bash
php artisan vendor:publish --tag=apex-audit-config
```

### 3. Publish and Run Migrations

The package automatically detects your application architecture:

```bash
# Auto-detects and publishes to correct location
php artisan vendor:publish --tag=apex-audit-migrations
php artisan migrate
```

Without publishing, the migrations also run with `php artisan migrate` while `APEX_AUDIT_LOAD_MIGRATIONS` is true (the default). A multi-tenant app sets it to `false`, so its central database gets no audit tables, and publishes them into its tenant migrations.

**Multi-tenancy auto-detection:**
- ✅ Detects existing `migrations/tenant/` folder
- ✅ Detects Stancl Tenancy package installation  
- ✅ Can be overridden with `APEX_AUDIT_TENANCY_ENABLED=true/false`
- ✅ Defaults to single-tenancy if detection is inconclusive

### 4. Generate Secret Key

```bash
php artisan apex:audit:key-generate
```

This will generate a cryptographically secure secret key and add it to your `.env` file automatically.

Alternatively, you can generate the key manually:
```bash
# Generate 512-bit key (recommended)
php -r "echo base64_encode(random_bytes(64));"

# Generate 256-bit key (minimum)
php -r "echo base64_encode(random_bytes(32));"
```

### 5. Publish Language Files (Optional)

```bash
php artisan vendor:publish --tag=apex-audit-lang
```

## Configuration

### Environment Variables

Add these to your `.env` file:

```env
# Core Audit Settings
APEX_AUDIT_ENABLED=true
APEX_AUDIT_UI_ACTIONS=true
APEX_AUDIT_TRACK_RETRIEVALS=false
APEX_AUDIT_THROW_ON_FAILURE=false   # true: a failed audit write fails the change too
APEX_AUDIT_LOAD_MIGRATIONS=true     # false in a multi-tenant app (publish to tenant migrations)

# Digital Signature Settings
APEX_AUDIT_SIGNATURE_ENABLED=true
APEX_AUDIT_SECRET_KEY=your-secret-key-here

# Multi-Tenancy Support (optional - auto-detected by default)
APEX_AUDIT_TENANCY_ENABLED=auto  # auto (default), true, or false
APEX_AUDIT_TENANCY_METHOD=auto

# Performance Settings
APEX_AUDIT_QUEUE_ENABLED=false
APEX_AUDIT_CACHE_SIGNATURES=true
APEX_AUDIT_COMPRESS_DATA=true
```

### Architecture Auto-Detection

APEX Audit automatically detects your application architecture using this priority order:

1. **Explicit Configuration** - If `APEX_AUDIT_TENANCY_ENABLED` is set to `true` or `false`
2. **Tenant Migrations Folder** - If `database/migrations/tenant/` exists
3. **Stancl Tenancy Package** - If Stancl Tenancy is installed
4. **Default Fallback** - Defaults to single-tenancy mode

**Detection Results:**
- **Multi-tenant detected**: Migrations publish to `database/migrations/tenant/`
- **Single-tenant detected**: Migrations publish to `database/migrations/`

**Override Detection:**
```env
# Force multi-tenancy
APEX_AUDIT_TENANCY_ENABLED=true

# Force single-tenancy  
APEX_AUDIT_TENANCY_ENABLED=false

# Use auto-detection (default)
APEX_AUDIT_TENANCY_ENABLED=auto
```

### Configuration File

The package publishes its configuration to `config/apex/audit.php`. Key configuration sections include:

- **Audit Settings** - Enable/disable tracking, signature settings, retention policies
- **History Settings** - User-facing history display and rollback permissions
- **Security Settings** - Data anonymization, IP tracking, and tamper detection
- **Multi-Language** - Language detection and formatting options
- **Multi-Tenancy** - Tenant-aware audit trails with auto-detection
- **Performance** - Queue processing, caching, and optimization settings

## Usage

### Basic Model Auditing

Add the `ApexAuditable` trait to any Eloquent model you want to audit:

```php
<?php

use Illuminate\Database\Eloquent\Model;
use Apex\Audit\Traits\ApexAuditable;

class Invoice extends Model
{
    use ApexAuditable;

    protected $fillable = ['number', 'total'];   // audited fields default to $fillable

    // Optional: all settings go in this one array
    protected array $apexAuditConfig = [
        'audit_events' => ['create', 'update', 'delete', 'restore'],
        'audit_exclude' => ['internal_note'],
        'rollbackable_actions' => ['update', 'delete'],   // [] = immutable, never rolled back
    ];
}
```

The same keys can be set without editing the model in `config/apex/audit.php` under `audit.model_overrides.{ModelClass}`.

### Manual Audit Logging

```php
use Apex\Audit\Services\AuditService;

class UserController extends Controller
{
    public function login(AuditService $auditService)
    {
        // Custom audit event
        $auditService->logCustomAction([
            'action_type' => 'user_login',
            'description' => 'User logged in successfully',
            'metadata' => [
                'user_id' => auth()->id(),
                'ip_address' => request()->ip(),
                'user_agent' => request()->userAgent(),
            ]
        ]);
    }
}
```

### History Display

```php
use Apex\Audit\Services\HistoryService;

class HistoryController extends Controller
{
    public function show($id, HistoryService $historyService)
    {
        $model = User::find($id);
        $history = $historyService->getModelHistory($model, 20);
        
        return view('history.show', compact('history'));
    }
}
```

### Rollback Operations

```php
use Apex\Audit\Services\RollbackService;

class RollbackController extends Controller
{
    public function rollback($historyId, RollbackService $rollbackService)
    {
        // Never throws: a refusal comes back as success = false with a user message
        $result = $rollbackService->rollback($historyId);

        return response()->json(['success' => $result['success'], 'message' => $result['user_message']]);
    }
}
```

Who may roll back is checked every time and fails closed. Define the configured gate (default `apex.history.rollback`); until it is defined, nobody can roll back:

```php
Gate::define('apex.history.rollback', fn ($user, \Apex\Audit\Models\ApexHistory $history) => $user->isAdmin());
```

A model with `'rollbackable_actions' => []` can never be rolled back, including entries written before it was made immutable.

### UI Actions

```php
apex_audit_ui_action('export', 'export-button');
```

Limit them to named actions in `config/apex/audit.php`: `'ui_actions' => ['export', 'fee_note_sent']` (`null` = any, `[]` = none).

## Advanced Features

### Digital Signatures

All audit records are automatically signed with a cryptographic signature to ensure integrity:

```php
use Apex\Audit\Services\AuditSignatureService;

// Verify one audit record
$isValid = $auditRecord->verifySignature();   // Apex\Audit\Models\ApexAudit
```

```bash
# Verify all signatures (schedule it nightly; exits with failure on tampering)
php artisan apex:audit-verify --all
```

### Multi-Language Support

The package supports multiple languages with automatic detection:

```php
// Manual language setting
app()->setLocale('es'); // Spanish

// Helper functions
echo apex_trans('actions.created'); // "creado" in Spanish
echo apex_format_date($date, 'es'); // Spanish date format
```

### Batch Operations

For bulk operations, use batch tracking to maintain performance:

```php
use Apex\Audit\Observers\ApexAuditObserver;

app(ApexAuditObserver::class)->logBatchOperation('bulk_update', $users, ['filters' => ['active' => true]]);
```

## Artisan Commands

### Key Generation

Generate a secure secret key for audit signatures:

```bash
# Generate and add key to .env automatically (recommended)
php artisan apex:audit:key-generate

# Generate custom length key (in bytes)
php artisan apex:audit:key-generate --length=32

# Display key without writing to .env
php artisan apex:audit:key-generate --show

# Force overwrite existing key in .env
php artisan apex:audit:key-generate --force
```

### Audit Verification

Verify the integrity of audit records:

```bash
# Verify all records
php artisan apex:audit-verify --all

# Verify records since a date, or from the last N days
php artisan apex:audit-verify --since=2025-01-01
php artisan apex:audit-verify --days=7

# Verify a 10% random sample
php artisan apex:audit-verify --sample=10
```

### Audit Cleanup

Clean up old history entries (`history.retention_days`). When `APEX_AUDIT_RETENTION` is set, old **audit records are deleted too**, with their history; pass `--history-only` to keep the audit trail:

```bash
# Clean up based on config settings (history.retention_days)
php artisan apex:audit-cleanup

# Clean up history older than 90 days
php artisan apex:audit-cleanup --days=90

# Preview cleanup (dry run)
php artisan apex:audit-cleanup --dry-run

# History only, never audit records
php artisan apex:audit-cleanup --history-only
```

## Multi-Tenancy Support

APEX Audit integrates seamlessly with Stancl Tenancy:

While a tenant is initialised, audit and history rows are written to the tenant's database (the current default connection). Outside a tenant, `APEX_AUDIT_TENANCY_FALLBACK` decides: `central` (the `DB_CONNECTION_MULTITENANCY` connection, else the default), `skip` (nothing is written) or `error`. Without stancl/tenancy installed, the package runs single-tenant on the default connection.

## Security Considerations

### Secret Key Management

Store your audit secret key securely:

```bash
# Recommended: Use the built-in command
php artisan apex:audit:key-generate

# Or generate manually
php -r "echo base64_encode(random_bytes(64));"

# Add to .env (if not using the command)
APEX_AUDIT_SECRET_KEY=your-generated-key-here
```

### Data Anonymization

Configure sensitive field anonymization:

```php
// In config/apex/audit.php
'security' => [
    'anonymization' => [
        'enabled' => true,
        'fields' => [
            'email' => 'partial', // abc***@***.com
            'phone' => 'partial',
            'ssn' => 'hash',
        ]
    ]
]
```

## Performance Optimization

### Queue Processing

Enable queue processing for high-traffic applications:

```env
APEX_AUDIT_QUEUE_ENABLED=true
APEX_AUDIT_QUEUE_CONNECTION=redis
APEX_AUDIT_QUEUE_NAME=audit
```

### Caching

Enable caching for better performance:

```env
APEX_AUDIT_CACHE_SIGNATURES=true
APEX_AUDIT_COMPRESS_DATA=true
```

## Testing

```bash
composer test
```

## Changelog

Please see [CHANGELOG](CHANGELOG.md) for more information on what has changed recently.

## Contributing

Please see [CONTRIBUTING](CONTRIBUTING.md) for details.

## Security Vulnerabilities

Please review [our security policy](../../security/policy) on how to report security vulnerabilities.

## Credits

- [EXOR Group](https://github.com/exorgroup)
- [All Contributors](../../contributors)

## License

The MIT License (MIT). Please see [License File](LICENSE.md) for more information.

## Support

For support, please contact [support@exorgroup.com](mailto:support@exorgroup.com).