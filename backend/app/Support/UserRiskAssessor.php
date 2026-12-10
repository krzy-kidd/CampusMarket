<?php

namespace App\Support;

use App\Models\Report;
use App\Models\Review;
use App\Models\Transaction;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;

/**
 * Builds a trust indicator for marketplace accounts from signals the
 * marketplace already records. It never exposes who filed a report.
 */
final class UserRiskAssessor
{
    public const LEVEL_CLEAR = 'clear';

    public const LEVEL_CAUTION = 'caution';

    public const LEVEL_HIGH = 'high';

    private const CAUTION_THRESHOLD = 4;

    private const HIGH_THRESHOLD = 10;

    /**
     * @param  iterable<User>  $users
     * @return array<int, array{level: string, score: int, reasons: list<array{key: string, label: string, count: int}>, summary: string}>
     */
    public static function assessMany(iterable $users): array
    {
        $users = collect($users)->keyBy(fn (User $user): int => (int) $user->id);
        $ids = $users->keys()->map(fn (int|string $id): int => (int) $id)->values()->all();
        if ($ids === []) {
            return [];
        }

        $unresolvedReports = self::groupedCount(
            Report::query()
                ->whereIn('reported_user_id', $ids)
                ->whereIn('report_status', ['pending', 'in_review']),
            'reported_user_id',
        );
        $resolvedReports = self::groupedCount(
            Report::query()
                ->whereIn('reported_user_id', $ids)
                ->where('report_status', 'resolved'),
            'reported_user_id',
        );
        $disputedTransactions = self::transactionCounts($ids, 'disputed');
        $cancelledTransactions = self::transactionCounts($ids, 'cancelled');

        $reviewStats = Review::query()
            ->whereIn('reviewed_user_id', $ids)
            ->where('moderation_status', 'visible')
            ->selectRaw('reviewed_user_id, COUNT(*) AS aggregate, AVG(rating) AS average, SUM(CASE WHEN rating <= 2 THEN 1 ELSE 0 END) AS low_count')
            ->groupBy('reviewed_user_id')
            ->get()
            ->keyBy('reviewed_user_id');

        $results = [];
        foreach ($users as $id => $user) {
            $score = 0;
            /** @var list<array{key: string, label: string, count: int}> $reasons */
            $reasons = [];
            $add = static function (string $key, string $label, int $count, int $points, int $cap) use (&$score, &$reasons): void {
                if ($count <= 0) {
                    return;
                }

                $score += min($count * $points, $cap);
                $reasons[] = ['key' => $key, 'label' => $label, 'count' => $count];
            };

            $add('unresolved_reports', 'Reports awaiting moderation', $unresolvedReports[$id] ?? 0, 2, 6);
            $add('resolved_reports', 'Reports upheld by moderation', $resolvedReports[$id] ?? 0, 3, 9);
            $add('disputed_transactions', 'Disputed transactions', $disputedTransactions[$id] ?? 0, 2, 6);
            $add('cancelled_transactions', 'Cancelled transactions', $cancelledTransactions[$id] ?? 0, 1, 3);

            $stats = $reviewStats->get($id);
            $reviewCount = (int) ($stats->aggregate ?? 0);
            $add('low_reviews', 'Low-rated reviews', (int) ($stats->low_count ?? 0), 1, 3);
            if ($reviewCount >= 3 && (float) ($stats->average ?? 5) < 3.0) {
                $score += 3;
                $reasons[] = ['key' => 'low_rating_average', 'label' => 'Low average rating', 'count' => $reviewCount];
            }

            if ($user->account_status === 'suspended') {
                $score += 8;
                $reasons[] = ['key' => 'account_suspended', 'label' => 'Account suspended', 'count' => 1];
            } elseif ($user->account_status === 'restricted') {
                $score += 4;
                $reasons[] = ['key' => 'account_restricted', 'label' => 'Account restricted', 'count' => 1];
            }

            $level = match (true) {
                $score >= self::HIGH_THRESHOLD => self::LEVEL_HIGH,
                $score >= self::CAUTION_THRESHOLD => self::LEVEL_CAUTION,
                default => self::LEVEL_CLEAR,
            };

            $results[(int) $id] = [
                'level' => $level,
                'score' => $score,
                'reasons' => $reasons,
                'summary' => match ($level) {
                    self::LEVEL_HIGH => 'Several trust signals are recorded for this account. Be extra careful and keep payment and meetup inside the transaction.',
                    self::LEVEL_CAUTION => 'Some trust signals are recorded for this account. Check the details before paying or meeting.',
                    default => 'No trust warnings are recorded for this account.',
                },
            ];
        }

        return $results;
    }

    /**
     * @return array{level: string, score: int, reasons: list<array{key: string, label: string, count: int}>, summary: string}
     */
    public static function assess(User $user): array
    {
        return self::assessMany([$user])[(int) $user->id];
    }

    /**
     * Public-safe subset: no score, no reporter identities.
     *
     * @return array{level: string, reasons: list<array{key: string, label: string, count: int}>, summary: string}
     */
    public static function publicSummary(User $user): array
    {
        return self::publicPayload(self::assess($user));
    }

    /**
     * @param  array{level: string, score: int, reasons: list<array{key: string, label: string, count: int}>, summary: string}  $risk
     * @return array{level: string, reasons: list<array{key: string, label: string, count: int}>, summary: string}
     */
    public static function publicPayload(array $risk): array
    {
        return [
            'level' => $risk['level'],
            'reasons' => $risk['reasons'],
            'summary' => $risk['summary'],
        ];
    }

    /**
     * @return array<int, int>
     */
    private static function groupedCount(Builder $query, string $column): array
    {
        return $query
            ->selectRaw($column.' AS risk_user_id, COUNT(*) AS aggregate')
            ->groupBy($column)
            ->pluck('aggregate', 'risk_user_id')
            ->map(fn (mixed $count): int => (int) $count)
            ->all();
    }

    /**
     * @param  list<int>  $ids
     * @return array<int, int>
     */
    private static function transactionCounts(array $ids, string $status): array
    {
        $counts = [];
        foreach (['buyer_id', 'seller_id'] as $column) {
            $rows = Transaction::query()
                ->whereIn($column, $ids)
                ->where('transaction_status', $status)
                ->selectRaw($column.' AS risk_user_id, COUNT(*) AS aggregate')
                ->groupBy($column)
                ->pluck('aggregate', 'risk_user_id');

            foreach ($rows as $userId => $count) {
                $counts[(int) $userId] = ($counts[(int) $userId] ?? 0) + (int) $count;
            }
        }

        return $counts;
    }
}
