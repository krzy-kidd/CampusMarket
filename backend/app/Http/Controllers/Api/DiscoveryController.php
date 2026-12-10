<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Listing;
use App\Models\Review;
use App\Models\Subcategory;
use App\Support\SqlFile;
use Illuminate\Database\QueryException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class DiscoveryController extends Controller
{
    private const MAX_SAVED_SEARCHES_PER_USER = 25;

    private const MAX_FAVORITES_PER_USER = 500;

    public function recommendations(Request $request): JsonResponse
    {
        $user = $request->user();
        $imageDisk = Storage::disk((string) config('campus.listing_image_disk', 'public'));
        $college = $user->college ?? '';
        $course = $user->course ?? '';
        $userId = (int) $user->id;
        $rows = SqlFile::select('discovery/list_recommendations', [
            'saved_search_reason_user_id' => $userId,
            'favorite_reason_user_id' => $userId,
            'reason_college' => $college,
            'reason_course' => $course,
            'exclude_user_id' => $userId,
            'exclude_favorite_user_id' => $userId,
            'viewer_blocker_id' => $userId,
            'seller_blocker_id' => $userId,
        ]);

        $ratingStats = Review::query()
            ->selectRaw('reviewed_user_id, AVG(rating) AS rating_average, COUNT(*) AS rating_count')
            ->whereIn('reviewed_user_id', array_map(fn (object $listing): int => (int) $listing->seller_id, $rows))
            ->where('moderation_status', 'visible')
            ->groupBy('reviewed_user_id')
            ->get()
            ->keyBy('reviewed_user_id');

        return response()->json([
            'based_on' => $user->course,
            'recommendations' => array_map(function (object $listing) use ($imageDisk, $ratingStats): array {
                $stats = $ratingStats->get((int) $listing->seller_id);

                return [
                    'id' => (int) $listing->id,
                    'title' => $listing->title,
                    'price' => $listing->price,
                    'listing_status' => 'available',
                    'quantity_available' => (int) $listing->quantity_available,
                    'condition_rating' => (int) $listing->condition_rating,
                    'recommendation_reason' => $listing->recommendation_reason,
                    'category' => [
                        'id' => (int) $listing->category_id,
                        'name' => $listing->category_name,
                    ],
                    'subcategory' => null,
                    'seller' => [
                        'id' => (int) $listing->seller_id,
                        'first_name' => $listing->seller_first_name,
                        'last_name' => $listing->seller_last_name,
                        'is_verified' => true,
                        'rating_average' => $stats?->rating_average === null ? null : round((float) $stats->rating_average, 2),
                        'rating_count' => (int) ($stats?->rating_count ?? 0),
                    ],
                    'images' => $listing->image_url ? [[
                        'url' => $imageDisk->url($listing->image_url),
                    ]] : [],
                ];
            }, $rows),
        ]);
    }

    public function favorites(Request $request): JsonResponse
    {
        $userId = (int) $request->user()->id;
        $blockBindings = [
            'viewer_blocker_id' => $userId,
            'seller_blocker_id' => $userId,
        ];
        $favoriteRows = SqlFile::select('discovery/list_favorites', ['user_id' => $userId, ...$blockBindings]);
        $favoriteIds = array_map(fn (object $favorite): int => (int) $favorite->id, $favoriteRows);
        $imageDisk = Storage::disk((string) config('campus.listing_image_disk', 'public'));
        $favorites = array_map(fn (object $favorite): array => [
            'id' => (int) $favorite->id,
            'title' => $favorite->title,
            'price' => $favorite->price,
            'listing_status' => $favorite->listing_status,
            'quantity_available' => (int) $favorite->quantity_available,
            'condition_rating' => (int) $favorite->condition_rating,
            'category_name' => $favorite->category_name,
            'seller' => [
                'id' => (int) $favorite->seller_id,
                'first_name' => $favorite->seller_first_name,
                'last_name' => $favorite->seller_last_name,
            ],
            'image_url' => $favorite->image_url ? $imageDisk->url($favorite->image_url) : null,
            'favorited_at' => $favorite->favorited_at,
        ], $favoriteRows);

        return response()->json([
            'favorites' => $favorites,
            'favorite_listing_ids' => $favoriteIds,
        ]);
    }

    public function addFavorite(Request $request, Listing $listing): JsonResponse
    {
        abort_if(! $request->user()->hasVerifiedEmail(), 403, 'Verify your WMSU email address before saving listings.');
        abort_if(
            (bool) SqlFile::select('users/is_blocked_by_viewer_or_target', [
                'viewer_blocker_id' => $request->user()->id,
                'target_user_id' => $listing->seller_id,
                'target_blocker_id' => $listing->seller_id,
                'viewer_blocked_id' => $request->user()->id,
            ])[0]->is_blocked, 404, 'This listing is unavailable.');
        abort_if((int) $listing->seller_id === (int) $request->user()->id, 403, 'You cannot save your own listing.');
        abort_unless($listing->listing_status === 'available', 409, 'Only available listings can be saved.');
        abort_unless($listing->seller?->isVerifiedForCurrentAcademicYear(), 409, 'Only listings from currently verified students can be saved.');
        $favoriteCount = (int) SqlFile::select('discovery/count_favorites', [
            'user_id' => $request->user()->id,
        ])[0]->favorite_count;
        abort_if($favoriteCount >= self::MAX_FAVORITES_PER_USER, 422, 'You have reached the maximum number of saved listings. Remove one before saving another.');

        SqlFile::execute('discovery/insert_favorite', [
            'user_id' => $request->user()->id,
            'listing_id' => $listing->id,
            'created_at' => now(),
        ]);

        return response()->json(['favorite' => true, 'listing_id' => (int) $listing->id]);
    }

    public function removeFavorite(Request $request, Listing $listing): JsonResponse
    {
        SqlFile::execute('discovery/delete_favorite', [
            'user_id' => $request->user()->id,
            'listing_id' => $listing->id,
        ]);

        return response()->json(['favorite' => false, 'listing_id' => (int) $listing->id]);
    }

    public function savedSearches(Request $request): JsonResponse
    {
        return response()->json([
            'saved_searches' => array_map(
                fn (object $savedSearch): array => $this->presentSavedSearch($savedSearch),
                SqlFile::select('discovery/list_saved_searches', ['user_id' => $request->user()->id]),
            ),
        ]);
    }

    public function storeSavedSearch(Request $request): JsonResponse
    {
        abort_if(! $request->user()->hasVerifiedEmail(), 403, 'Verify your WMSU email address before saving searches.');

        $request->merge([
            'name' => is_string($request->input('name')) ? trim($request->input('name')) : $request->input('name'),
            'search_term' => is_string($request->input('search_term')) ? trim($request->input('search_term')) : $request->input('search_term'),
        ]);
        $validated = $request->validate([
            'name' => ['required', 'string', 'min:1', 'max:100'],
            'search_term' => ['nullable', 'string', 'max:100'],
            'category_id' => ['nullable', 'integer', Rule::exists('categories', 'id')],
            'subcategory_id' => ['nullable', 'integer', Rule::exists('subcategories', 'id')],
            'min_price' => ['nullable', 'numeric', 'min:0', 'max:99999999.99'],
            'max_price' => ['nullable', 'numeric', 'min:0', 'max:99999999.99'],
            'condition_rating' => ['nullable', 'integer', 'between:1,4'],
            'sort' => ['nullable', Rule::in(['newest', 'price_asc', 'price_desc'])],
        ]);

        if (isset($validated['min_price'], $validated['max_price'])
            && (float) $validated['max_price'] < (float) $validated['min_price']) {
            throw ValidationException::withMessages([
                'max_price' => ['The maximum price must be at least the minimum price.'],
            ]);
        }

        if (isset($validated['subcategory_id'])) {
            $subcategory = Subcategory::query()->findOrFail($validated['subcategory_id']);
            if (isset($validated['category_id']) && (int) $subcategory->category_id !== (int) $validated['category_id']) {
                throw ValidationException::withMessages([
                    'subcategory_id' => ['Choose a subcategory within the selected category.'],
                ]);
            }
            $validated['category_id'] ??= $subcategory->category_id;
        }

        $userId = (int) $request->user()->id;
        $now = now();

        try {
            $savedSearch = DB::transaction(function () use ($userId, $validated, $now): object {
                $savedSearchCount = (int) SqlFile::select('discovery/count_saved_searches', [
                    'user_id' => $userId,
                ])[0]->saved_search_count;
                abort_if($savedSearchCount >= self::MAX_SAVED_SEARCHES_PER_USER, 422, 'You have reached the maximum number of saved searches. Delete one before saving another.');

                abort_if(
                    SqlFile::select('discovery/find_saved_search_name', [
                        'user_id' => $userId,
                        'name' => $validated['name'],
                    ]) !== [],
                    409,
                    'You already have a saved search with that name.',
                );

                SqlFile::execute('discovery/insert_saved_search', [
                    'user_id' => $userId,
                    'name' => $validated['name'],
                    'search_term' => ($validated['search_term'] ?? '') !== '' ? $validated['search_term'] : null,
                    'category_id' => $validated['category_id'] ?? null,
                    'subcategory_id' => $validated['subcategory_id'] ?? null,
                    'min_price' => $validated['min_price'] ?? null,
                    'max_price' => $validated['max_price'] ?? null,
                    'condition_rating' => $validated['condition_rating'] ?? null,
                    'sort' => $validated['sort'] ?? 'newest',
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
                $savedSearchId = (int) SqlFile::select('discovery/last_inserted_saved_search')[0]->id;

                return SqlFile::select('discovery/find_saved_search_by_id', [
                    'user_id' => $userId,
                    'saved_search_id' => $savedSearchId,
                ])[0];
            });
        } catch (QueryException $exception) {
            if ((int) ($exception->errorInfo[1] ?? 0) === 1062) {
                return response()->json(['message' => 'You already have a saved search with that name.'], 409);
            }

            throw $exception;
        }

        return response()->json(['saved_search' => $this->presentSavedSearch($savedSearch)], 201);
    }

    public function deleteSavedSearch(Request $request, int $savedSearch): JsonResponse
    {
        $deleted = SqlFile::execute('discovery/delete_saved_search', [
            'saved_search_id' => $savedSearch,
            'user_id' => $request->user()->id,
        ]);
        abort_unless($deleted === 1, 404, 'Saved search not found.');

        return response()->json(['deleted' => true]);
    }

    private function presentSavedSearch(object $savedSearch): array
    {
        return [
            'id' => (int) $savedSearch->id,
            'name' => $savedSearch->name,
            'filters' => array_filter([
                'search' => $savedSearch->search_term,
                'category_id' => $savedSearch->category_id,
                'subcategory_id' => $savedSearch->subcategory_id,
                'min_price' => $savedSearch->min_price,
                'max_price' => $savedSearch->max_price,
                'condition_rating' => $savedSearch->condition_rating,
                'sort' => $savedSearch->sort === 'newest' ? null : $savedSearch->sort,
            ], fn (mixed $value): bool => $value !== null && $value !== ''),
            'created_at' => $savedSearch->created_at,
        ];
    }
}
