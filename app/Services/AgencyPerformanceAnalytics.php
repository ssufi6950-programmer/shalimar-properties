<?php
declare(strict_types=1);

namespace App\Services;

use RuntimeException;

/** Exact integer-cent aggregation for the public agency performance report. */
final class AgencyPerformanceAnalytics
{
    public static function cents(string $amount): int
    {
        if (!preg_match('/\A(0|[1-9][0-9]{0,15})(?:\.([0-9]{1,2}))?\z/D', $amount, $match)) {
            throw new RuntimeException('ERP sales amount is outside the supported range.');
        }
        $whole = (int) $match[1];
        if ($whole > intdiv(PHP_INT_MAX, 100)) {
            throw new RuntimeException('ERP sales amount is outside the supported range.');
        }
        return $whole * 100 + (int) str_pad($match[2] ?? '', 2, '0');
    }

    public static function add(int $left, int $right): int
    {
        if ($right < 0 || $left > PHP_INT_MAX - $right) {
            throw new RuntimeException('Aggregated sales amount is outside the supported range.');
        }
        return $left + $right;
    }

    /** Merge source-specific ERP aggregates into central portal agencies. */
    public static function aggregate(array $agencyOptions, array $mappings, array $sourceReports, array $failedSources, string $from, string $to, bool $dailyRequested): array
    {
        $rows = [];
        foreach ($agencyOptions as $id => $agency) {
            $rows[(int) $id] = [
                'id' => (int) $id,
                'name' => (string) $agency['name'],
                'logo' => (string) ($agency['logo'] ?? ''),
                'profile_url' => (string) ($agency['profile_url'] ?? ''),
                'sales' => 0,
                'sales_count_available' => true,
                'sales_worth_cents' => 0,
                'rentals' => 0,
            ];
        }

        $groups = [];
        foreach ($mappings as $mapping) {
            $groups[(string) $mapping['code']][] = $mapping;
        }
        $successful = array_keys($sourceReports);
        sort($successful, SORT_STRING);
        $failedSources = array_values(array_unique(array_map('strval', $failedSources)));
        sort($failedSources, SORT_STRING);

        foreach ($sourceReports as $sourceCode => $report) {
            foreach ($groups[$sourceCode] ?? [] as $mapping) {
                $portalId = (int) $mapping['portal_agency_id'];
                $erpId = (string) $mapping['erp_agency_id'];
                if (!isset($rows[$portalId]) || !isset($report['summaries'][$erpId])) {
                    throw new RuntimeException('An ERP response omitted a confirmed agency mapping.');
                }
                $summary = $report['summaries'][$erpId];
                if (!is_int($summary['sales_transactions'] ?? null)) {
                    $rows[$portalId]['sales_count_available'] = false;
                } else {
                    $rows[$portalId]['sales'] += $summary['sales_transactions'];
                }
                $rows[$portalId]['sales_worth_cents'] = self::add(
                    $rows[$portalId]['sales_worth_cents'],
                    self::cents((string) $summary['sales_worth'])
                );
                $rows[$portalId]['rentals'] += (int) $summary['rentals'];
            }
        }

        $dailyAvailable = $dailyRequested && !$failedSources && count($sourceReports) === count($groups);
        $daily = [];
        $refreshTimes = [];
        foreach ($sourceReports as $sourceCode => $report) {
            if (is_string($report['fetched_at'] ?? null)) {
                $refreshTimes[] = $report['fetched_at'];
            }
            if (!is_array($report['daily_sales'] ?? null)) {
                $dailyAvailable = false;
                continue;
            }
            foreach ($report['daily_sales'] as $day) {
                $date = (string) ($day['date'] ?? '');
                if (!preg_match('/\A[0-9]{4}-[0-9]{2}-[0-9]{2}\z/D', $date) || $date < $from || $date > $to) {
                    throw new RuntimeException('ERP returned an invalid daily sales date.');
                }
                $daily[$date] ??= ['date' => $date, 'sales' => 0, 'sales_worth_cents' => 0];
                $daily[$date]['sales'] += (int) ($day['sales_transactions'] ?? 0);
                $daily[$date]['sales_worth_cents'] = self::add(
                    $daily[$date]['sales_worth_cents'],
                    self::cents((string) ($day['sales_worth'] ?? ''))
                );
            }
        }
        if ($dailyAvailable) {
            $cursor = new \DateTimeImmutable($from, new \DateTimeZone('Asia/Karachi'));
            $end = new \DateTimeImmutable($to, new \DateTimeZone('Asia/Karachi'));
            while ($cursor <= $end) {
                $date = $cursor->format('Y-m-d');
                $daily[$date] ??= ['date' => $date, 'sales' => 0, 'sales_worth_cents' => 0];
                $cursor = $cursor->modify('+1 day');
            }
        }
        ksort($daily, SORT_STRING);
        sort($refreshTimes, SORT_STRING);
        $values = array_values($rows);
        foreach ($values as &$value) {
            if (!$value['sales_count_available']) {
                $value['sales'] = null;
            }
        }
        unset($value);
        usort($values, static fn (array $a, array $b): int =>
            ($b['sales_worth_cents'] <=> $a['sales_worth_cents']) ?: strnatcasecmp($a['name'], $b['name']) ?: ($a['id'] <=> $b['id'])
        );

        return [
            'rows' => $values,
            'successful_sources' => $successful,
            'failed_sources' => $failedSources,
            'complete' => count($successful) > 0 && !$failedSources,
            'sales_count_available' => count($successful) > 0 && !$failedSources && !array_filter($values, static fn (array $row): bool => !$row['sales_count_available']),
            'daily_available' => $dailyAvailable,
            'daily' => $dailyAvailable ? array_values($daily) : [],
            'last_refresh' => $refreshTimes[0] ?? null,
            'date_from' => $from,
            'date_to' => $to,
        ];
    }

    public static function totals(array $dataset): array
    {
        $sales = 0;
        $worth = 0;
        $rentals = 0;
        $salesAvailable = (bool) ($dataset['sales_count_available'] ?? false);
        foreach ($dataset['rows'] as $row) {
            if ($row['sales'] === null) {
                $salesAvailable = false;
            } else {
                $sales += (int) $row['sales'];
            }
            $worth = self::add($worth, (int) $row['sales_worth_cents']);
            $rentals += (int) $row['rentals'];
        }
        return ['sales' => $salesAvailable ? $sales : null, 'sales_worth_cents' => $worth, 'rentals' => $rentals];
    }

    public static function change(?int $current, ?int $previous): ?float
    {
        if ($current === null || $previous === null || $previous <= 0) {
            return null;
        }
        return (($current - $previous) / $previous) * 100;
    }
}
