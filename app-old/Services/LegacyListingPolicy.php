<?php
namespace App\Services;

/** Legacy catalog writers cannot replace customer-specific publication authorization. */
final class LegacyListingPolicy
{
    public const MESSAGE = 'Admin publication and reactivation are disabled. Publication requires the customer’s current-booking OTP and final ownership verification. No admin approval is required. A secure reactivation workflow is not available yet.';

    public static function blocks(string $action): bool
    {
        return in_array($action, ['approve', 'reopen', 'reactivate', 'republish'], true);
    }

    public static function assertCatalogUpdate(?array $previous, array $next): void
    {
        // The legacy database status columns use a case-insensitive, space-padding collation.
        $state = static fn($value): string => strtolower(rtrim((string)$value));
        $active = static fn(array $row): bool => in_array($state($row['status'] ?? ''), ['live', 'approved', 'active'], true)
            && in_array($state($row['deal'] ?? 'available'), ['available', 'active'], true);
        if ($active($next) && (!$previous || !$active($previous))) {
            throw new \InvalidArgumentException(self::MESSAGE);
        }
    }
}
