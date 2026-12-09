<?php

/*
Copyright EXOR Group ltd 2025
APEX Laravel Auditing
Description: The one place that decides where audit and history rows live.
*/

namespace Apex\Audit\Support;

use RuntimeException;

final class AuditConnection
{
    /**
     * Whether tenancy applies: `apex.audit.tenancy.enabled` true/false, or `auto` (the default),
     * which means "stancl/tenancy is installed".
     */
    public static function tenancyEnabled(): bool
    {
        $enabled = config('apex.audit.tenancy.enabled', 'auto');

        if ($enabled === 'auto' || $enabled === null) {
            return class_exists(\Stancl\Tenancy\Tenancy::class);
        }

        return filter_var($enabled, FILTER_VALIDATE_BOOL);
    }

    /**
     * The connection for audit and history rows: a name, null for the default connection, or
     * false when nothing should be written (tenancy on, no tenant, fallback `skip`).
     *
     * - Without tenancy: `apex.audit.audit.connection`, else the default connection.
     * - Inside a tenant: the default connection, which the tenancy package points at the tenant.
     * - Outside a tenant: `tenancy.fallback_behavior` — `central` (`tenancy.central_connection`,
     *   else the default connection), `skip`, or `error`.
     */
    public static function resolve(): string|false|null
    {
        $configured = config('apex.audit.audit.connection') ?: null;

        if (!self::tenancyEnabled()) {
            return $configured;
        }

        if (function_exists('tenant') && tenant()) {
            return null;
        }

        return match (config('apex.audit.tenancy.fallback_behavior', 'central')) {
            'central' => config('apex.audit.tenancy.central_connection') ?: null,
            'skip' => false,
            'error' => throw new RuntimeException('APEX Audit: no tenant context and tenancy.fallback_behavior is error'),
            default => $configured,
        };
    }

    /** The connection for reading (a skipped write still reads the default connection). */
    public static function forReading(): ?string
    {
        return self::resolve() ?: null;
    }
}
