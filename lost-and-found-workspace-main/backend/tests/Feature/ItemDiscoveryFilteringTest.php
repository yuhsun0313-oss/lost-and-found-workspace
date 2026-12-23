<?php

namespace Tests\Feature;

use App\Models\Item;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ItemDiscoveryFilteringTest extends TestCase
{
    use RefreshDatabase;

    private function createItem(array $overrides = []): Item
    {
        return Item::create(array_merge([
            'title' => '測試物品',
            'category' => '其他',
            'location' => '圖書館',
            'publisher_email' => 'poster@school.edu.tw',
            'date' => '2026-12-20 10:00:00',
            'type' => 'found',
            'image' => 'data:image/jpeg;base64,' . base64_encode(str_repeat('X', 64)),
            'review_status' => 'pending',
        ], $overrides));
    }

    public function test_public_listing_excludes_completed_items(): void
    {
        $active = $this->createItem(['title' => '未結案水壺', 'review_status' => 'pending']);
        $manual = $this->createItem(['title' => '人工審核雨傘', 'review_status' => 'needs_manual_review']);
        $completed = $this->createItem(['title' => '已結案錢包', 'review_status' => 'completed']);

        $response = $this->getJson('/api/items');
        $response->assertStatus(200);

        $ids = collect($response->json())->pluck('id')->all();
        $this->assertContains($active->id, $ids);
        $this->assertContains($manual->id, $ids);
        $this->assertNotContains($completed->id, $ids);
    }

    public function test_filtering_by_keyword_and_type_returns_matching_items(): void
    {
        $target = $this->createItem([
            'title' => '紫色保溫水壺',
            'category' => '生活用品',
            'location' => '綜三館二樓',
            'type' => 'lost',
        ]);
        $this->createItem([
            'title' => '紫色保溫水壺',
            'category' => '生活用品',
            'location' => '圖書館',
            'type' => 'found',
        ]);
        $this->createItem([
            'title' => '黑色滑鼠',
            'category' => '電子產品',
            'location' => '電資大樓',
            'type' => 'lost',
        ]);

        $response = $this->getJson('/api/items?keyword=水壺&type=lost');
        $response->assertStatus(200)
            ->assertJsonCount(1);

        $this->assertSame($target->id, $response->json('0.id'));
    }

    public function test_filtering_by_status_needs_manual_review(): void
    {
        $this->createItem(['title' => '一般鑰匙', 'review_status' => 'pending']);
        $manual = $this->createItem(['title' => '待人工辨識手錶', 'review_status' => 'needs_manual_review']);

        $response = $this->getJson('/api/items?status=needs_manual_review');
        $response->assertStatus(200)
            ->assertJsonCount(1);

        $this->assertSame($manual->id, $response->json('0.id'));
    }

    public function test_filtering_with_no_matches_returns_empty_array(): void
    {
        $this->createItem(['title' => '白色耳機']);

        $response = $this->getJson('/api/items?keyword=不存在的物品名稱XYZ');
        $response->assertStatus(200)
            ->assertExactJson([]);
    }
}
