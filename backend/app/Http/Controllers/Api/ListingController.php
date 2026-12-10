<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\AcademicYear;
use App\Models\Listing;
use App\Models\Review;
use App\Models\Subcategory;
use App\Models\User;
use App\Models\Verification;
use App\Support\SqlFile;
use App\Support\UserRiskAssessor;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\File;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Throwable;

class ListingController extends Controller
{
    public const CATEGORIES_CACHE_KEY = 'campus.categories_catalog';

    public const POPULAR_CATEGORIES_CACHE_KEY = 'campus.popular_categories';

    public const CAMPUS_LOCATIONS_CACHE_KEY = 'campus.campus_locations';

    private const MAX_IMAGES = 12;

    private const MARKETPLACE_PAGE_SIZE = 12;

    private const SOLD_LISTING_VISIBILITY_MINUTES = 10;

    public function categories(): JsonResponse
    {
        if (app()->runningUnitTests()) {
            return response()->json([
                'categories' => SqlFile::select('categories/list_categories'),
                'subcategories' => SqlFile::select('categories/list_subcategories'),
                'popular_categories' => SqlFile::select('discovery/list_popular_categories'),
            ]);
        }

        $catalog = Cache::get(self::CATEGORIES_CACHE_KEY);
        if (! self::isValidCatalogCache($catalog)) {
            $catalog = [
                'categories' => self::selectArrays('categories/list_categories'),
                'subcategories' => self::selectArrays('categories/list_subcategories'),
            ];
            Cache::put(self::CATEGORIES_CACHE_KEY, $catalog, 300);
        }

        $popular = Cache::get(self::POPULAR_CATEGORIES_CACHE_KEY);
        if (! self::isArrayList($popular)) {
            $popular = self::selectArrays('discovery/list_popular_categories');
            Cache::put(self::POPULAR_CATEGORIES_CACHE_KEY, $popular, 60);
        }

        return response()->json([
            ...$catalog,
            'popular_categories' => $popular,
        ]);
    }

    public function campusLocations(): JsonResponse
    {
        if (app()->runningUnitTests()) {
            return response()->json([
                'campus_locations' => SqlFile::select('transactions/list_active_campus_locations'),
            ]);
        }

        $locations = Cache::get(self::CAMPUS_LOCATIONS_CACHE_KEY);
        if (! self::isArrayList($locations)) {
            $locations = self::selectArrays('transactions/list_active_campus_locations');
            Cache::put(self::CAMPUS_LOCATIONS_CACHE_KEY, $locations, 300);
        }

        return response()->json([
            'campus_locations' => $locations,
        ]);
    }

    /** @return list<array<string, mixed>> */
    private static function selectArrays(string $queryName): array
    {
        return array_map(
            static fn (object $row): array => (array) $row,
            SqlFile::select($queryName),
        );
    }

    private static function isValidCatalogCache(mixed $value): bool
    {
        return is_array($value)
            && self::isArrayList($value['categories'] ?? null)
            && self::isArrayList($value['subcategories'] ?? null);
    }

    private static function isArrayList(mixed $value): bool
    {
        if (! is_array($value)) {
            return false;
        }

        foreach ($value as $item) {
            if (! is_array($item)) {
                return false;
            }
        }

        return true;
    }

    public function index(Request $request): JsonResponse
    {
        $filters = $request->validate([
            'search' => ['nullable', 'string', 'max:100'],
            'category_id' => ['nullable', 'integer', Rule::exists('categories', 'id')],
            'subcategory_id' => ['nullable', 'integer', Rule::exists('subcategories', 'id')],
            'min_price' => ['nullable', 'numeric', 'min:0', 'max:99999999.99'],
            'max_price' => ['nullable', 'numeric', 'min:0', 'max:99999999.99'],
            'condition_rating' => ['nullable', 'integer', 'between:1,4'],
            'sort' => ['nullable', Rule::in(['newest', 'price_asc', 'price_desc'])],
            'page' => ['nullable', 'integer', 'min:1', 'max:10000'],
        ]);

        if (
            isset($filters['min_price'], $filters['max_price'])
            && (float) $filters['max_price'] < (float) $filters['min_price']
        ) {
            throw ValidationException::withMessages([
                'max_price' => ['The maximum price must be at least the minimum price.'],
            ]);
        }

        $currentYearId = AcademicYear::currentId();
        $soldVisibleSince = now()->subMinutes(self::SOLD_LISTING_VISIBILITY_MINUTES);
        $query = Listing::query()
            ->whereHas('seller', fn ($sellerQuery) => $sellerQuery
                ->where('account_status', 'active')
                ->whereNotNull('email_verified_at')
                ->when(
                    $currentYearId !== null,
                    fn ($q) => $q->whereHas('verifications', fn ($verificationQuery) => $verificationQuery
                        ->where('submission_status', 'approved')
                        ->where('academic_year_id', $currentYearId)),
                    fn ($q) => $q->whereRaw('1 = 0'),
                ))
            ->where(function ($query) use ($soldVisibleSince): void {
                $query->where('listing_status', 'available')
                    ->orWhere(function ($query) use ($soldVisibleSince): void {
                        $query->where('listing_status', 'sold')
                            ->whereHas('transactions', fn ($query) => $query
                                ->where('transaction_status', 'completed')
                                ->where('completed_at', '>=', $soldVisibleSince));
                    });
            })
            ->withMax([
                'transactions as sold_at' => fn ($query) => $query
                    ->where('transaction_status', 'completed'),
            ], 'completed_at')
            ->with([
                'category:id,category_name',
                'subcategory:id,category_id,subcategory_name',
                'seller:id,first_name,last_name,account_status,email_verified_at,profile_photo_path',
                'images' => fn ($query) => $query->orderBy('position')->limit(1),
            ]);

        if ($request->user() !== null) {
            $blockedUserIds = $this->blockedUserIds((int) $request->user()->id);
            if ($blockedUserIds !== []) {
                $query->whereNotIn('seller_id', $blockedUserIds);
            }
        }

        if (isset($filters['search']) && trim($filters['search']) !== '') {
            $search = '%'.addcslashes(trim($filters['search']), '%_\\').'%';
            $query->where(function ($query) use ($search): void {
                $query->where('title', 'like', $search)
                    ->orWhere('description', 'like', $search);
            });
        }

        if (isset($filters['category_id'])) {
            if (isset($filters['subcategory_id'])) {
                $subcategory = Subcategory::query()->findOrFail($filters['subcategory_id']);
                if ((int) $subcategory->category_id !== (int) $filters['category_id']) {
                    throw ValidationException::withMessages([
                        'subcategory_id' => ['Choose a subcategory within the selected category.'],
                    ]);
                }
                $query->where('subcategory_id', $filters['subcategory_id']);
            } else {
                $query->where('category_id', $filters['category_id']);
            }
        } elseif (isset($filters['subcategory_id'])) {
            $query->where('subcategory_id', $filters['subcategory_id']);
        }

        if (isset($filters['min_price'])) {
            $query->where('price', '>=', $filters['min_price']);
        }
        if (isset($filters['max_price'])) {
            $query->where('price', '<=', $filters['max_price']);
        }
        if (isset($filters['condition_rating'])) {
            $query->where('condition_rating', $filters['condition_rating']);
        }

        match ($filters['sort'] ?? 'newest') {
            'price_asc' => $query->orderBy('price')->orderByDesc('created_at')->orderByDesc('id'),
            'price_desc' => $query->orderByDesc('price')->orderByDesc('created_at')->orderByDesc('id'),
            default => $query->orderByDesc('created_at')->orderByDesc('id'),
        };

        $paginator = $query->paginate(self::MARKETPLACE_PAGE_SIZE);
        $collection = $paginator->getCollection();
        $verifiedSellerIds = $collection->pluck('seller_id')->map(fn ($id): int => (int) $id)->unique()->all();

        return response()->json([
            'listings' => $this->presentListings($collection, $currentYearId, $verifiedSellerIds),
            'pagination' => [
                'current_page' => $paginator->currentPage(),
                'last_page' => $paginator->lastPage(),
                'per_page' => $paginator->perPage(),
                'total' => $paginator->total(),
                'from' => $paginator->firstItem(),
                'to' => $paginator->lastItem(),
            ],
        ]);
    }

    public function show(Request $request, Listing $listing): JsonResponse
    {
        abort_unless(in_array($listing->listing_status, ['available', 'sold'], true), 404);

        if ($request->user() !== null) {
            abort_if($this->isBlockedRelationship((int) $request->user()->id, (int) $listing->seller_id), 404);
        }

        $soldAt = null;
        if ($listing->listing_status === 'sold') {
            $soldVisibleSince = now()->subMinutes(self::SOLD_LISTING_VISIBILITY_MINUTES);
            $soldAt = $listing->transactions()
                ->where('transaction_status', 'completed')
                ->where('completed_at', '>=', $soldVisibleSince)
                ->max('completed_at');
            abort_if($soldAt === null, 404);
            $listing->setAttribute('sold_at', $soldAt);
        }

        $currentYearId = AcademicYear::currentId();
        $listing->load([
            'category:id,category_name',
            'subcategory:id,category_id,subcategory_name',
            'seller:id,first_name,last_name,account_status,email_verified_at,profile_photo_path',
            'images' => fn ($query) => $query->orderBy('position'),
        ]);

        abort_unless(
            $listing->seller !== null
                && $listing->seller->account_status === 'active'
                && $listing->seller->email_verified_at !== null
                && $currentYearId !== null
                && Verification::query()
                    ->where('user_id', $listing->seller_id)
                    ->where('academic_year_id', $currentYearId)
                    ->where('submission_status', 'approved')
                    ->exists(),
            404,
        );

        return response()->json([
            'listing' => $this->presentListings(collect([$listing]), $currentYearId, [(int) $listing->seller_id])->first(),
        ]);
    }

    public function mine(Request $request): JsonResponse
    {
        $listings = $request->user()->listings()
            ->withMax([
                'transactions as sold_at' => fn ($query) => $query
                    ->where('transaction_status', 'completed'),
            ], 'completed_at')
            ->with([
                'category:id,category_name',
                'subcategory:id,category_id,subcategory_name',
                'seller:id,first_name,last_name,account_status,email_verified_at,profile_photo_path',
                'images' => fn ($query) => $query->orderBy('position')->limit(1),
            ])
            ->orderByDesc('created_at')
            ->take(500)
            ->get();
        $listingsById = $listings->keyBy(fn (Listing $listing): int => (int) $listing->id);

        return response()->json([
            'listings' => $this->presentListings($listings)->map(function (array $listing) use ($listingsById): array {
                $model = $listingsById->get((int) $listing['id']);
                $listing['admin_moderation_reason'] = $model?->admin_moderation_reason;
                $listing['admin_moderated_at'] = $model?->admin_moderated_at?->toIso8601String();
                $listing['admin_report_review_hidden_at'] = $model?->admin_report_review_hidden_at?->toIso8601String();
                $listing['admin_content_deletion_started_at'] = $model?->admin_content_deletion_started_at?->toIso8601String();
                $listing['admin_content_deleted_at'] = $model?->admin_content_deleted_at?->toIso8601String();

                return $listing;
            }),
        ]);
    }

    public function mineShow(Request $request, Listing $listing): JsonResponse
    {
        abort_unless($listing->seller_id === $request->user()->id, 403);
        $listing->setAttribute('sold_at', $listing->transactions()
            ->where('transaction_status', 'completed')
            ->max('completed_at'));
        $listing->load([
            'category:id,category_name',
            'subcategory:id,category_id,subcategory_name',
            'seller:id,first_name,last_name,account_status,email_verified_at,profile_photo_path',
            'images' => fn ($query) => $query->orderBy('position'),
        ]);

        return response()->json([
            'listing' => [
                ...$this->presentListings(collect([$listing]))->first(),
                'admin_moderation_reason' => $listing->admin_moderation_reason,
                'admin_moderated_at' => $listing->admin_moderated_at?->toIso8601String(),
                'admin_report_review_hidden_at' => $listing->admin_report_review_hidden_at?->toIso8601String(),
                'admin_content_deletion_started_at' => $listing->admin_content_deletion_started_at?->toIso8601String(),
                'admin_content_deleted_at' => $listing->admin_content_deleted_at?->toIso8601String(),
            ],
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $this->ensureVerifiedSeller($request);
        $validated = $request->validate([
            'category_id' => ['required', 'integer', 'exists:categories,id'],
            'subcategory_id' => ['required', 'integer', Rule::exists('subcategories', 'id')->where('category_id', $request->input('category_id'))],
            'title' => ['required', 'string', 'max:120'],
            'description' => ['required', 'string', 'max:800'],
            'price' => ['required', 'numeric', 'decimal:0,2', 'min:0.01', 'max:99999999.99'],
            'quantity_available' => ['sometimes', 'required', 'integer', 'between:1,9999'],
            'condition_rating' => ['required', 'integer', 'between:1,4'],
            'images' => ['required', 'array', 'min:1', 'max:'.self::MAX_IMAGES],
            'images.*' => ['required', 'image', File::types(['jpg', 'jpeg', 'png', 'webp'])->max(5120), 'extensions:jpg,jpeg,png,webp'],
        ]);
        $storedPaths = [];

        try {
            $listing = DB::transaction(function () use ($request, $validated, &$storedPaths): Listing {
                $seller = $this->lockVerifiedSeller($request);
                $listing = $seller->listings()->create([
                    'category_id' => $validated['category_id'],
                    'subcategory_id' => $validated['subcategory_id'] ?? null,
                    'title' => trim($validated['title']),
                    'description' => trim($validated['description']),
                    'price' => $validated['price'],
                    'quantity_available' => $validated['quantity_available'] ?? 1,
                    'condition_rating' => $validated['condition_rating'],
                    'listing_status' => 'available',
                ]);
                $this->storeImages($listing, $validated['images'], $storedPaths);

                return $listing;
            });
        } catch (Throwable $exception) {
            Storage::disk($this->imageDisk())->delete($storedPaths);
            throw $exception;
        }

        $listing->load([
            'category:id,category_name',
            'subcategory:id,category_id,subcategory_name',
            'seller:id,first_name,last_name,account_status,email_verified_at,profile_photo_path',
            'images' => fn ($query) => $query->orderBy('position'),
        ]);
        Cache::forget(self::POPULAR_CATEGORIES_CACHE_KEY);

        return response()->json([
            'message' => 'Your listing has been published.',
            'listing' => $this->presentListings(collect([$listing]))->first(),
        ], 201);
    }

    public function update(Request $request, Listing $listing): JsonResponse
    {
        abort_unless($listing->seller_id === $request->user()->id, 403);
        $this->ensureVerifiedSeller($request);

        $validated = $request->validate([
            'category_id' => ['sometimes', 'required', 'integer', 'exists:categories,id'],
            'subcategory_id' => ['sometimes', 'required', 'integer', Rule::exists('subcategories', 'id')],
            'title' => ['sometimes', 'required', 'string', 'max:120'],
            'description' => ['sometimes', 'required', 'string', 'max:800'],
            'price' => ['sometimes', 'required', 'numeric', 'decimal:0,2', 'min:0.01', 'max:99999999.99'],
            'quantity_available' => ['sometimes', 'required', 'integer', 'between:1,9999'],
            'condition_rating' => ['sometimes', 'required', 'integer', 'between:1,4'],
            'images' => ['sometimes', 'array', 'max:'.self::MAX_IMAGES],
            'images.*' => ['required', 'image', File::types(['jpg', 'jpeg', 'png', 'webp'])->max(5120), 'extensions:jpg,jpeg,png,webp'],
            'remove_image_ids' => ['sometimes', 'array'],
            'remove_image_ids.*' => [
                'integer',
                'distinct',
                Rule::exists('listing_images', 'id')->where('listing_id', $listing->id),
            ],
        ]);

        $removeIds = $validated['remove_image_ids'] ?? [];
        $newImages = $validated['images'] ?? [];
        $listingId = (int) $listing->id;

        $storedPaths = [];
        $removedPaths = [];

        try {
            DB::transaction(function () use ($request, $listingId, $validated, $removeIds, $newImages, &$storedPaths, &$removedPaths): void {
                $this->lockVerifiedSeller($request);
                $listing = Listing::query()->whereKey($listingId)->lockForUpdate()->firstOrFail();
                $this->ensureOwnerCanEdit($request, $listing);

                $targetCategoryId = (int) ($validated['category_id'] ?? $listing->category_id);
                $targetSubcategoryId = $validated['subcategory_id'] ?? $listing->subcategory_id;
                if ($targetSubcategoryId !== null && ! Subcategory::query()
                    ->whereKey($targetSubcategoryId)
                    ->where('category_id', $targetCategoryId)
                    ->exists()) {
                    throw ValidationException::withMessages([
                        'subcategory_id' => ['Choose a subcategory within the selected category.'],
                    ]);
                }

                $imagesToRemove = $removeIds === []
                    ? collect()
                    : $listing->images()->whereIn('id', $removeIds)->get();
                abort_unless(
                    $imagesToRemove->count() === count($removeIds),
                    409,
                    'One or more selected photos have changed. Refresh the listing and try again.',
                );
                $remainingCount = $listing->images()->count() - $imagesToRemove->count() + count($newImages);
                if ($remainingCount < 1 || $remainingCount > self::MAX_IMAGES) {
                    throw ValidationException::withMessages([
                        'images' => ['A listing must have between 1 and '.self::MAX_IMAGES.' photos.'],
                    ]);
                }

                $listing->update(collect($validated)->only([
                    'category_id',
                    'subcategory_id',
                    'title',
                    'description',
                    'price',
                    'quantity_available',
                    'condition_rating',
                ])->map(function ($value, $key) {
                    return in_array($key, ['title', 'description'], true) ? trim($value) : $value;
                })->all());

                if ($imagesToRemove->isNotEmpty()) {
                    $removedPaths = $imagesToRemove->pluck('image_url')->all();
                    $listing->images()->whereIn('id', $removeIds)->delete();
                    $listing->images()->orderBy('position')->get()
                        ->values()
                        ->each(fn ($image, $position) => $image->update(['position' => $position]));
                }

                $this->storeImages($listing, $newImages, $storedPaths, $listing->images()->count());
            });
        } catch (Throwable $exception) {
            Storage::disk($this->imageDisk())->delete($storedPaths);
            throw $exception;
        }

        $listing = Listing::query()->findOrFail($listingId);

        foreach ($removedPaths as $path) {
            if (! Storage::disk($this->imageDisk())->delete($path)) {
                report(new RuntimeException('Failed to remove a replaced marketplace image.'));
            }
        }

        $listing->load([
            'category:id,category_name',
            'subcategory:id,category_id,subcategory_name',
            'seller:id,first_name,last_name,account_status,email_verified_at,profile_photo_path',
            'images' => fn ($query) => $query->orderBy('position'),
        ]);
        Cache::forget(self::POPULAR_CATEGORIES_CACHE_KEY);

        return response()->json([
            'message' => 'Your listing has been updated.',
            'listing' => $this->presentListings(collect([$listing]))->first(),
        ]);
    }

    public function archive(Request $request, Listing $listing): JsonResponse
    {
        abort_unless($listing->seller_id === $request->user()->id, 403);
        DB::transaction(function () use ($request, $listing): void {
            $listing = Listing::query()->whereKey($listing->id)->lockForUpdate()->firstOrFail();
            $this->ensureOwnerCanEdit($request, $listing);
            abort_if($listing->admin_report_review_hidden_at !== null, 409, 'This listing is hidden during report moderation.');
            $listing->update(['listing_status' => 'archived']);
        });
        Cache::forget(self::POPULAR_CATEGORIES_CACHE_KEY);

        return response()->json([
            'message' => 'Your listing has been archived.',
            'listing_status' => 'archived',
        ]);
    }

    public function relist(Request $request, Listing $listing): JsonResponse
    {
        abort_unless($listing->seller_id === $request->user()->id, 403);
        DB::transaction(function () use ($request, $listing): void {
            $this->lockVerifiedSeller($request);
            $listing = Listing::query()->whereKey($listing->id)->lockForUpdate()->firstOrFail();
            abort_unless($listing->seller_id === $request->user()->id, 403);
            abort_unless($listing->listing_status === 'archived', 409, 'Only archived listings can be relisted.');
            abort_if($listing->admin_report_review_hidden_at !== null, 409, 'This listing is hidden during report moderation.');
            abort_if($listing->admin_content_deletion_started_at !== null || $listing->admin_content_deleted_at !== null, 409, 'Photos removed by moderation cannot be relisted.');
            abort_if($listing->admin_moderated_at !== null, 409, 'This listing was archived by moderation. Contact an administrator for review before relisting.');
            $this->ensureVerifiedSeller($request);

            $listing->update(['listing_status' => 'available']);
        });
        Cache::forget(self::POPULAR_CATEGORIES_CACHE_KEY);

        return response()->json([
            'message' => 'Your listing is available in the marketplace again.',
            'listing_status' => 'available',
        ]);
    }

    private function ensureVerifiedSeller(Request $request): void
    {
        abort_unless(
            $request->user()->isVerifiedForCurrentAcademicYear(),
            403,
            'An active account with an approved COR for the current academic year is required to publish listings.',
        );
    }

    private function lockVerifiedSeller(Request $request): User
    {
        $seller = User::query()->whereKey($request->user()->id)->lockForUpdate()->firstOrFail();
        abort_unless(
            $seller->isVerifiedForCurrentAcademicYear(),
            403,
            'An active account with an approved COR for the current academic year is required to publish listings.',
        );

        return $seller;
    }

    private function ensureOwnerCanEdit(Request $request, Listing $listing): void
    {
        abort_unless($listing->seller_id === $request->user()->id, 403);
        abort_unless($listing->listing_status === 'available', 409, 'Only available listings without an active transaction can be edited or archived.');
        abort_if(
            $listing->transactions()->whereIn('transaction_status', ['pending_agreement', 'meetup_arranged', 'disputed'])->exists(),
            409,
            'This listing has an active transaction and cannot be changed.',
        );
    }

    /**
     * @param  array<int, UploadedFile>  $files
     * @param  array<int, string>  $storedPaths
     */
    private function storeImages(Listing $listing, array $files, array &$storedPaths, int $position = 0): void
    {
        $imageRows = [];
        foreach ($files as $file) {
            $imageInfo = @getimagesize($file->getPathname());
            if ($imageInfo === false || $imageInfo[0] < 1 || $imageInfo[1] < 1
                || $imageInfo[0] > 8192 || $imageInfo[1] > 8192
                || ($imageInfo[0] * $imageInfo[1]) > 16000000) {
                throw ValidationException::withMessages([
                    'images' => ['Each photo must be a valid image no larger than 8192 pixels per side or 16 megapixels.'],
                ]);
            }

            $source = match ($imageInfo['mime'] ?? null) {
                'image/jpeg' => @imagecreatefromjpeg($file->getPathname()),
                'image/png' => @imagecreatefrompng($file->getPathname()),
                'image/webp' => function_exists('imagecreatefromwebp')
                    ? @imagecreatefromwebp($file->getPathname())
                    : false,
                default => false,
            };
            if ($source === false) {
                throw ValidationException::withMessages([
                    'images' => ['Each photo must be a supported JPEG, PNG, or WebP image.'],
                ]);
            }

            // Re-encode as JPEG: strips metadata and normalizes every upload to one format.
            $width = imagesx($source);
            $height = imagesy($source);
            $jpeg = imagecreatetruecolor($width, $height);
            imagefill($jpeg, 0, 0, imagecolorallocate($jpeg, 255, 255, 255));
            imagecopy($jpeg, $source, 0, 0, 0, 0, $width, $height);
            imagedestroy($source);
            ob_start();
            $encoded = imagejpeg($jpeg, null, 85);
            $contents = ob_get_clean();
            imagedestroy($jpeg);
            if (! $encoded || ! is_string($contents) || $contents === '') {
                throw ValidationException::withMessages([
                    'images' => ['Each photo could not be processed. Try a different image.'],
                ]);
            }

            $directory = 'listings/'.$listing->seller_id.'/'.$listing->id;
            $path = $directory.'/'.Str::uuid().'.jpg';
            if (! Storage::disk($this->imageDisk())->put($path, $contents, ['visibility' => 'public'])) {
                throw new RuntimeException('Failed to store a marketplace listing image.');
            }

            $storedPaths[] = $path;
            $imageRows[] = [
                'image_url' => $path,
                'position' => $position++,
            ];
        }

        if ($imageRows !== []) {
            $listing->images()->createMany($imageRows);
        }
    }

    /**
     * @param  Collection<int, Listing>  $listings
     * @param  list<int>|null  $preVerifiedSellerIds
     * @return Collection<int, array<string, mixed>>
     */
    private function presentListings(
        Collection $listings,
        ?int $currentYearId = null,
        ?array $preVerifiedSellerIds = null,
    ): Collection {
        $currentYearId ??= AcademicYear::currentId();
        $sellerIds = $listings->pluck('seller_id')->unique()->all();
        $sellerRisks = UserRiskAssessor::assessMany(
            $listings->pluck('seller')
                ->filter()
                ->unique(fn (User $seller): int => (int) $seller->id),
        );
        $imageDisk = Storage::disk($this->imageDisk());
        $sellerRatings = $sellerIds
            ? Review::query()
                ->selectRaw('reviewed_user_id, AVG(rating) AS rating_average, COUNT(*) AS rating_count')
                ->whereIn('reviewed_user_id', $sellerIds)
                ->where('moderation_status', 'visible')
                ->groupBy('reviewed_user_id')
                ->get()
                ->keyBy('reviewed_user_id')
            : collect();
        $verifiedSellerIds = $preVerifiedSellerIds ?? ($currentYearId && $sellerIds
            ? Verification::query()
                ->where('academic_year_id', $currentYearId)
                ->where('submission_status', 'approved')
                ->whereIn('user_id', $sellerIds)
                ->pluck('user_id')
                ->map(fn ($id) => (int) $id)
                ->all()
            : []);

        return $listings->map(function (Listing $listing) use ($sellerRatings, $verifiedSellerIds, $sellerRisks, $imageDisk): array {
            $rating = $sellerRatings->get($listing->seller_id);
            $risk = $sellerRisks[(int) $listing->seller_id] ?? null;

            return [
                'id' => $listing->id,
                'title' => $listing->title,
                'description' => $listing->description,
                'price' => $listing->price,
                'quantity_available' => (int) $listing->quantity_available,
                'condition_rating' => $listing->condition_rating,
                'listing_status' => $listing->listing_status,
                'created_at' => $listing->created_at,
                'sold_until' => $listing->listing_status === 'sold' && $listing->sold_at
                    ? Carbon::parse($listing->sold_at)
                        ->addMinutes(self::SOLD_LISTING_VISIBILITY_MINUTES)
                        ->toIso8601String()
                    : null,
                'category' => [
                    'id' => $listing->category->id,
                    'name' => $listing->category->category_name,
                ],
                'subcategory' => $listing->subcategory ? [
                    'id' => $listing->subcategory->id,
                    'name' => $listing->subcategory->subcategory_name,
                ] : null,
                'seller' => [
                    'id' => $listing->seller->id,
                    'first_name' => $listing->seller->first_name,
                    'last_name' => $listing->seller->last_name,
                    'profile_photo_url' => $listing->seller->profilePhotoUrl(),
                    'is_verified' => $listing->seller->account_status === 'active'
                        && $listing->seller->email_verified_at !== null
                        && in_array((int) $listing->seller_id, $verifiedSellerIds, true),
                    'rating_average' => $rating ? round((float) $rating->rating_average, 2) : null,
                    'rating_count' => $rating ? (int) $rating->rating_count : 0,
                    'risk' => $risk !== null ? UserRiskAssessor::publicPayload($risk) : null,
                ],
                'images' => $listing->images->map(fn ($image): array => [
                    'id' => $image->id,
                    'url' => $imageDisk->url($image->image_url),
                    'position' => $image->position,
                ])->values(),
            ];
        });
    }

    private function blockedUserIds(int $userId): array
    {
        return array_map(
            fn (object $row): int => (int) $row->user_id,
            SqlFile::select('users/list_blocked_user_ids', [
                'viewer_id' => $userId,
                'viewer_id_for_blocker' => $userId,
                'viewer_id_for_blocked' => $userId,
            ]),
        );
    }

    private function isBlockedRelationship(int $viewerId, int $targetId): bool
    {
        return (bool) SqlFile::select('users/is_blocked_by_viewer_or_target', [
            'viewer_blocker_id' => $viewerId,
            'target_user_id' => $targetId,
            'target_blocker_id' => $targetId,
            'viewer_blocked_id' => $viewerId,
        ])[0]->is_blocked;
    }

    private function imageDisk(): string
    {
        return (string) config('campus.listing_image_disk', 'public');
    }
}
