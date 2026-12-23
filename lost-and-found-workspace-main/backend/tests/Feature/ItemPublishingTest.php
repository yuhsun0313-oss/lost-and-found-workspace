<?php

namespace Tests\Feature;

use App\Models\Item;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class ItemPublishingTest extends TestCase
{
    use RefreshDatabase;

    private function sampleImageDataUri(): string
    {
        return 'data:image/jpeg;base64,' . base64_encode(str_repeat('A', 64));
    }

    public function test_authenticated_user_can_create_found_item_with_default_pending_status(): void
    {
        $user = User::factory()->create([
            'identity' => '一般成員',
            'email' => 'finder@school.edu.tw',
        ]);
        Sanctum::actingAs($user);

        $response = $this->postJson('/api/items', [
            'title' => '黑色無線耳機',
            'category' => '電子產品',
            'location' => '綜三館 502 教室',
            'publisher_email' => 'finder@school.edu.tw',
            'type' => 'found',
            'image' => $this->sampleImageDataUri(),
        ]);

        $response->assertStatus(201)
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.title', '黑色無線耳機')
            ->assertJsonPath('data.type', 'found')
            ->assertJsonPath('data.review_status', 'pending')
            ->assertJsonPath('data.vlm_fail_count', 0)
            ->assertJsonPath('data.user_id', $user->id);

        $this->assertDatabaseHas('items', [
            'title' => '黑色無線耳機',
            'type' => 'found',
            'review_status' => 'pending',
            'vlm_fail_count' => 0,
            'user_id' => $user->id,
        ]);
    }

    public function test_store_rejects_missing_image_or_invalid_email_with_422(): void
    {
        $noImageResp = $this->postJson('/api/items', [
            'title' => '藍色水壺',
            'category' => '生活用品',
            'location' => '圖書館 2 樓',
            'publisher_email' => 'owner@school.edu.tw',
            'type' => 'lost',
        ]);
        $noImageResp->assertStatus(422)
            ->assertJsonPath('success', false);

        $badEmailResp = $this->postJson('/api/items', [
            'title' => '藍色水壺',
            'category' => '生活用品',
            'location' => '圖書館 2 樓',
            'publisher_email' => 'not-an-email',
            'type' => 'lost',
            'image' => $this->sampleImageDataUri(),
        ]);
        $badEmailResp->assertStatus(422)
            ->assertJsonPath('success', false);
    }

    public function test_owner_can_update_active_item_and_non_owner_receives_403(): void
    {
        $owner = User::factory()->create(['identity' => '一般成員']);
        $otherUser = User::factory()->create(['identity' => '一般成員']);

        $item = Item::create([
            'user_id' => $owner->id,
            'title' => '灰色筆電包',
            'category' => '其他',
            'location' => '活動中心',
            'publisher_email' => $owner->email,
            'date' => '2026-12-20 10:00:00',
            'type' => 'lost',
            'image' => $this->sampleImageDataUri(),
            'review_status' => 'pending',
        ]);

        // 非擁有者不可編輯
        Sanctum::actingAs($otherUser);
        $this->putJson("/api/items/{$item->id}", [
            'location' => '操場',
        ])->assertStatus(403);

        // 原刊登者可更新
        Sanctum::actingAs($owner);
        $this->putJson("/api/items/{$item->id}", [
            'location' => '綜一館 101',
            'image' => $this->sampleImageDataUri(),
        ])->assertStatus(200)
          ->assertJsonPath('data.location', '綜一館 101');

        $this->assertDatabaseHas('items', [
            'id' => $item->id,
            'location' => '綜一館 101',
        ]);
    }

    public function test_owner_can_delete_active_item_and_cleans_up_attempts(): void
    {
        $owner = User::factory()->create(['identity' => '一般成員']);
        $claimant = User::factory()->create(['identity' => '一般成員']);

        $item = Item::create([
            'user_id' => $owner->id,
            'title' => '校園學生證',
            'category' => '文具',
            'location' => '學餐',
            'publisher_email' => $owner->email,
            'date' => '2026-12-20 12:00:00',
            'type' => 'found',
            'image' => $this->sampleImageDataUri(),
            'review_status' => 'pending',
        ]);

        DB::table('item_claim_attempts')->insert([
            'item_id' => $item->id,
            'user_id' => $claimant->id,
            'claimant_email' => $claimant->email,
            'attempt_count' => 1,
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        Sanctum::actingAs($owner);
        $this->deleteJson("/api/items/{$item->id}")
            ->assertStatus(200)
            ->assertJsonPath('success', true);

        $this->assertDatabaseMissing('items', ['id' => $item->id]);
        $this->assertDatabaseMissing('item_claim_attempts', ['item_id' => $item->id]);
    }
}
