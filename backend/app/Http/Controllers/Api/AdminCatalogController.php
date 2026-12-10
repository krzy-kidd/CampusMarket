<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\AcademicYear;
use App\Models\Category;
use App\Models\Subcategory;
use App\Support\AdminAuditLogger;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class AdminCatalogController extends Controller
{
    public function academicYears(): JsonResponse
    {
        return response()->json([
            'academic_years' => AcademicYear::query()->orderByDesc('start_date')->get(),
        ]);
    }

    public function storeAcademicYear(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'academic_year' => ['required', 'string', 'max:20', 'unique:academic_years,academic_year'],
            'start_date' => ['required', 'date'],
            'end_date' => ['required', 'date', 'after_or_equal:start_date'],
            'is_current' => ['sometimes', 'boolean'],
        ]);
        if ($this->hasOverlappingAcademicYear($validated['start_date'], $validated['end_date'])) {
            return response()->json([
                'message' => 'The academic-year dates overlap an existing academic year.',
                'errors' => ['start_date' => ['Academic-year date ranges cannot overlap.']],
            ], 422);
        }

        $academicYear = DB::transaction(function () use ($validated): AcademicYear {
            if ($validated['is_current'] ?? false) {
                AcademicYear::query()->where('is_current', true)->update(['is_current' => false]);
            }

            return AcademicYear::query()->create($validated);
        });

        AdminAuditLogger::record($request, 'academic_year_created', 'academic_year', $academicYear->id);
        AcademicYear::forgetCurrentCache();

        return response()->json(['academic_year' => $academicYear], 201);
    }

    public function updateAcademicYear(Request $request, AcademicYear $academicYear): JsonResponse
    {
        $validated = $request->validate([
            'academic_year' => ['sometimes', 'required', 'string', 'max:20', Rule::unique('academic_years', 'academic_year')->ignore($academicYear->id)],
            'start_date' => ['sometimes', 'required', 'date'],
            'end_date' => ['sometimes', 'required', 'date', 'after_or_equal:start_date'],
            'is_current' => ['sometimes', 'boolean'],
        ]);
        $startDate = $validated['start_date'] ?? $academicYear->start_date->toDateString();
        $endDate = $validated['end_date'] ?? $academicYear->end_date->toDateString();
        if (strtotime((string) $endDate) < strtotime((string) $startDate)) {
            return response()->json([
                'message' => 'The end date must be on or after the start date.',
                'errors' => ['end_date' => ['The end date must be on or after the start date.']],
            ], 422);
        }
        if ($this->hasOverlappingAcademicYear($startDate, $endDate, $academicYear->id)) {
            return response()->json([
                'message' => 'The academic-year dates overlap an existing academic year.',
                'errors' => ['start_date' => ['Academic-year date ranges cannot overlap.']],
            ], 422);
        }

        DB::transaction(function () use ($academicYear, $validated): void {
            if ($validated['is_current'] ?? false) {
                AcademicYear::query()->where('is_current', true)->whereKeyNot($academicYear->id)->update(['is_current' => false]);
            }

            $academicYear->update($validated);
        });

        AdminAuditLogger::record($request, 'academic_year_updated', 'academic_year', $academicYear->id);
        AcademicYear::forgetCurrentCache();

        return response()->json(['academic_year' => $academicYear->fresh()]);
    }

    public function destroyAcademicYear(Request $request, AcademicYear $academicYear): JsonResponse
    {
        abort_if($academicYear->verifications()->exists(), 409, 'An academic year with verification records cannot be deleted.');

        $academicYear->delete();
        AdminAuditLogger::record($request, 'academic_year_deleted', 'academic_year', $academicYear->id);

        return response()->json(['message' => 'Academic year deleted.']);
    }

    public function categories(): JsonResponse
    {
        return response()->json([
            'categories' => Category::query()->withCount(['subcategories', 'listings'])->orderBy('category_name')->get(),
        ]);
    }

    public function subcategories(): JsonResponse
    {
        return response()->json([
            'subcategories' => Subcategory::query()->with('category:id,category_name')->withCount('listings')->orderBy('subcategory_name')->get(),
        ]);
    }

    public function storeCategory(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'category_name' => ['required', 'string', 'max:150', Rule::unique('categories', 'category_name')],
            'description' => ['nullable', 'string', 'max:5000'],
        ]);
        $category = Category::query()->create($validated);
        $this->forgetCategoryCaches();
        AdminAuditLogger::record($request, 'category_created', 'category', $category->id);

        return response()->json(['category' => $category->loadCount(['subcategories', 'listings'])], 201);
    }

    public function updateCategory(Request $request, Category $category): JsonResponse
    {
        $validated = $request->validate([
            'category_name' => ['sometimes', 'required', 'string', 'max:150', Rule::unique('categories', 'category_name')->ignore($category->id)],
            'description' => ['sometimes', 'nullable', 'string', 'max:5000'],
        ]);
        $category->update($validated);
        $this->forgetCategoryCaches();
        AdminAuditLogger::record($request, 'category_updated', 'category', $category->id);

        return response()->json(['category' => $category->fresh()?->loadCount(['subcategories', 'listings'])]);
    }

    public function destroyCategory(Request $request, Category $category): JsonResponse
    {
        abort_if($category->subcategories()->exists() || $category->listings()->exists(), 409, 'A category with subcategories or listings cannot be deleted.');

        $category->delete();
        $this->forgetCategoryCaches();
        AdminAuditLogger::record($request, 'category_deleted', 'category', $category->id);

        return response()->json(['message' => 'Category deleted.']);
    }

    public function storeSubcategory(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'category_id' => ['required', 'integer', 'exists:categories,id'],
            'subcategory_name' => ['required', 'string', 'max:150', Rule::unique('subcategories', 'subcategory_name')->where('category_id', $request->input('category_id'))],
            'description' => ['nullable', 'string', 'max:5000'],
        ]);
        $subcategory = Subcategory::query()->create($validated);
        $this->forgetCategoryCaches();
        AdminAuditLogger::record($request, 'subcategory_created', 'subcategory', $subcategory->id);

        return response()->json(['subcategory' => $subcategory->loadCount('listings')], 201);
    }

    public function updateSubcategory(Request $request, Subcategory $subcategory): JsonResponse
    {
        $validated = $request->validate([
            'category_id' => ['sometimes', 'required', 'integer', 'exists:categories,id'],
            'subcategory_name' => ['sometimes', 'required', 'string', 'max:150', Rule::unique('subcategories', 'subcategory_name')->where('category_id', $request->input('category_id', $subcategory->category_id))->ignore($subcategory->id)],
            'description' => ['sometimes', 'nullable', 'string', 'max:5000'],
        ]);

        // The name rule above only runs when a name is sent; a category-only
        // move can still collide with an existing name in the target category.
        $effectiveCategoryId = $validated['category_id'] ?? $subcategory->category_id;
        $effectiveName = $validated['subcategory_name'] ?? $subcategory->subcategory_name;
        $nameTaken = Subcategory::query()
            ->where('category_id', $effectiveCategoryId)
            ->where('subcategory_name', $effectiveName)
            ->whereKeyNot($subcategory->id)
            ->exists();
        if ($nameTaken) {
            return response()->json([
                'message' => 'That subcategory name already exists in the selected category.',
                'errors' => ['subcategory_name' => ['That subcategory name already exists in the selected category.']],
            ], 422);
        }

        $subcategory->update($validated);
        $this->forgetCategoryCaches();
        AdminAuditLogger::record($request, 'subcategory_updated', 'subcategory', $subcategory->id);

        return response()->json(['subcategory' => $subcategory->fresh()?->loadCount('listings')]);
    }

    public function destroySubcategory(Request $request, Subcategory $subcategory): JsonResponse
    {
        abort_if($subcategory->listings()->exists(), 409, 'A subcategory with listings cannot be deleted.');
        $subcategory->delete();
        $this->forgetCategoryCaches();
        AdminAuditLogger::record($request, 'subcategory_deleted', 'subcategory', $subcategory->id);

        return response()->json(['message' => 'Subcategory deleted.']);
    }

    private function forgetCategoryCaches(): void
    {
        Cache::forget(ListingController::CATEGORIES_CACHE_KEY);
        Cache::forget(ListingController::POPULAR_CATEGORIES_CACHE_KEY);
    }

    private function hasOverlappingAcademicYear(string $startDate, string $endDate, ?int $exceptId = null): bool
    {
        return AcademicYear::query()
            ->whereDate('start_date', '<=', $endDate)
            ->whereDate('end_date', '>=', $startDate)
            ->when($exceptId, fn (Builder $query) => $query->whereKeyNot($exceptId))
            ->exists();
    }
}
