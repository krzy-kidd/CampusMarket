<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\AcademicYear;
use App\Models\Admin;
use App\Models\Category;
use App\Models\Listing;
use App\Models\Report;
use App\Models\User;
use App\Models\Verification;
use App\Models\VerificationAttempt;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class AdminDashboardController extends Controller
{
    public function overview(Request $request): JsonResponse
    {
        $role = $request->user()->admin->role;
        $summaryQuery = DB::query()
            ->selectSub(
                AcademicYear::query()->where('is_current', true)->select('academic_year')->limit(1),
                'current_academic_year',
            )
            ->selectSub(
                Verification::query()->where('submission_status', 'pending')->selectRaw('COUNT(*)'),
                'pending_verifications',
            );
        $summaryQuery
            ->selectSub(
                Report::query()->whereNull('transaction_id')->whereIn('report_status', ['pending', 'in_review'])->selectRaw('COUNT(*)'),
                'pending_reports',
            )
            ->selectSub(
                Report::query()->whereNotNull('transaction_id')->whereIn('report_status', ['pending', 'in_review'])->selectRaw('COUNT(*)'),
                'pending_disputes',
            )
            ->selectSub(
                Listing::query()->where('listing_status', 'available')->selectRaw('COUNT(*)'),
                'active_listings',
            );

        if ($role === 'super_admin') {
            $summaryQuery
                ->selectSub(User::query()->whereDoesntHave('admin')->selectRaw('COUNT(*)'), 'total_students')
                ->selectSub(
                    User::query()->whereDoesntHave('admin')->where('account_status', 'active')->selectRaw('COUNT(*)'),
                    'active_students',
                )
                ->selectSub(Category::query()->selectRaw('COUNT(*)'), 'categories')
                ->selectSub(
                    Admin::query()->where('account_status', 'active')->selectRaw('COUNT(*)'),
                    'active_admins',
                );
        } else {
            $reviewedAttempts = VerificationAttempt::query()
                ->where('reviewed_by', $request->user()->id)
                ->whereNotNull('reviewed_at');
            $summaryQuery
                ->selectSub((clone $reviewedAttempts)->selectRaw('COUNT(*)'), 'reviews_by_admin')
                ->selectSub(
                    (clone $reviewedAttempts)->where('submission_status', 'approved')->selectRaw('COUNT(*)'),
                    'approvals_by_admin',
                )
                ->selectSub(
                    (clone $reviewedAttempts)->where('submission_status', 'rejected')->selectRaw('COUNT(*)'),
                    'rejections_by_admin',
                );
        }

        $summary = $summaryQuery->first();
        $data = [
            'role' => $role,
            'current_academic_year' => $summary->current_academic_year,
            'pending_verifications' => (int) $summary->pending_verifications,
            'pending_reports' => (int) $summary->pending_reports,
            'pending_disputes' => (int) $summary->pending_disputes,
            'active_listings' => (int) $summary->active_listings,
            'monthly_analytics' => $this->monthlyAnalytics(),
        ];

        if ($role === 'super_admin') {
            $data += [
                'total_students' => (int) $summary->total_students,
                'active_students' => (int) $summary->active_students,
                'categories' => (int) $summary->categories,
                'active_admins' => (int) $summary->active_admins,
            ];
        } else {
            $data += [
                'reviews_by_admin' => (int) $summary->reviews_by_admin,
                'approvals_by_admin' => (int) $summary->approvals_by_admin,
                'rejections_by_admin' => (int) $summary->rejections_by_admin,
            ];
        }

        return response()->json($data);
    }

    private function monthlyAnalytics(): array
    {
        $monthExpression = "DATE_FORMAT(created_at, '%Y-%m')";
        $start = now()->startOfMonth()->subMonths(5);
        $end = now()->startOfMonth()->addMonth();
        $studentCounts = DB::table('users')
            ->selectRaw("$monthExpression as month, COUNT(*) as total")
            ->whereNotExists(fn ($query) => $query->selectRaw('1')
                ->from('admins')
                ->whereColumn('admins.user_id', 'users.id'))
            ->where('created_at', '>=', $start)
            ->where('created_at', '<', $end)
            ->groupBy('month')
            ->pluck('total', 'month');
        $listingCounts = DB::table('listings')
            ->selectRaw("$monthExpression as month, COUNT(*) as total")
            ->where('created_at', '>=', $start)
            ->where('created_at', '<', $end)
            ->groupBy('month')
            ->pluck('total', 'month');

        return collect(range(0, 5))
            ->map(function (int $offset) use ($start, $studentCounts, $listingCounts): array {
                $month = $start->copy()->addMonths($offset);
                $key = $month->format('Y-m');

                return [
                    'month' => $month->format('M Y'),
                    'students' => (int) ($studentCounts[$key] ?? 0),
                    'listings' => (int) ($listingCounts[$key] ?? 0),
                ];
            })
            ->all();
    }
}
