<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Listing;
use App\Models\Subcategory;
use App\Models\User;
use Tests\TestCase;

class CampusDiscoveryTest extends TestCase
{
    public function test_students_can_save_and_remove_listing_favorites(): void
    {
        $seller = User::factory()->verified()->create();
        $student = User::factory()->verified()->create();
        $otherStudent = User::factory()->verified()->create();
        $listing = $this->createListing($seller);

        $this->actingAs($student)->postJson('/api/auth/favorites/'.$listing->id)
            ->assertOk()
            ->assertJsonPath('favorite', true);
        $this->actingAs($student)->getJson('/api/auth/favorites')
            ->assertOk()
            ->assertJsonPath('favorite_listing_ids.0', $listing->id)
            ->assertJsonPath('favorites.0.title', $listing->title);

        $this->actingAs($otherStudent)->deleteJson('/api/auth/favorites/'.$listing->id)
            ->assertOk();
        $this->assertDatabaseHas('listing_favorites', [
            'user_id' => $student->id,
            'listing_id' => $listing->id,
        ]);

        $this->actingAs($student)->deleteJson('/api/auth/favorites/'.$listing->id)
            ->assertOk()
            ->assertJsonPath('favorite', false);
        $this->assertDatabaseMissing('listing_favorites', [
            'user_id' => $student->id,
            'listing_id' => $listing->id,
        ]);
    }

    public function test_students_can_save_apply_and_delete_their_searches(): void
    {
        $student = User::factory()->verified()->create();
        $category = Category::query()->create(['category_name' => 'Saved search textbooks']);
        $subcategory = Subcategory::query()->create([
            'category_id' => $category->id,
            'subcategory_name' => 'Saved search science',
        ]);

        $savedSearch = $this->actingAs($student)->postJson('/api/auth/saved-searches', [
            'name' => 'Science books under 500',
            'search_term' => 'physics',
            'category_id' => $category->id,
            'subcategory_id' => $subcategory->id,
            'min_price' => 100,
            'max_price' => 500,
            'condition_rating' => 2,
            'sort' => 'price_asc',
        ])->assertCreated()
            ->assertJsonPath('saved_search.filters.search', 'physics')
            ->assertJsonPath('saved_search.filters.category_id', $category->id)
            ->assertJsonPath('saved_search.filters.subcategory_id', $subcategory->id)
            ->json('saved_search');

        $this->postJson('/api/auth/saved-searches', [
            'name' => 'Science books under 500',
            'category_id' => $category->id,
        ])->assertConflict();

        $otherStudent = User::factory()->verified()->create();
        $this->actingAs($otherStudent)->deleteJson('/api/auth/saved-searches/'.$savedSearch['id'])
            ->assertNotFound();

        $this->actingAs($student)->getJson('/api/auth/saved-searches')
            ->assertOk()
            ->assertJsonPath('saved_searches.0.id', $savedSearch['id'])
            ->assertJsonPath('saved_searches.0.filters.sort', 'price_asc');
        $this->deleteJson('/api/auth/saved-searches/'.$savedSearch['id'])
            ->assertOk()
            ->assertJsonPath('deleted', true);
        $this->assertDatabaseMissing('saved_searches', ['id' => $savedSearch['id']]);
    }

    public function test_marketplace_surfaces_popular_categories_and_active_campus_spots(): void
    {
        $seller = User::factory()->verified()->create();
        $listing = $this->createListing($seller);

        $this->getJson('/api/categories')
            ->assertOk()
            ->assertJsonPath('popular_categories.0.id', $listing->category_id)
            ->assertJsonPath('popular_categories.0.listing_count', 1);
        $this->getJson('/api/campus-locations')
            ->assertOk()
            ->assertJsonStructure(['campus_locations' => [['id', 'name', 'zone']]]);
    }

    private function createListing(User $seller): Listing
    {
        $category = Category::query()->create(['category_name' => 'Discovery textbooks']);
        $subcategory = Subcategory::query()->create([
            'category_id' => $category->id,
            'subcategory_name' => 'Discovery used books',
        ]);

        return Listing::query()->create([
            'seller_id' => $seller->id,
            'category_id' => $category->id,
            'subcategory_id' => $subcategory->id,
            'title' => 'Campus discovery textbook',
            'description' => 'A test listing for campus discovery.',
            'price' => '250.00',
            'condition_rating' => 2,
            'listing_status' => 'available',
        ]);
    }
}
