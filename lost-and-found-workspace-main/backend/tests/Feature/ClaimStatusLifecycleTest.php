<?php

namespace Tests\Feature;

use App\Http\Controllers\ItemController;
use App\Mail\ClaimFailedMail;
use App\Mail\ClaimSuccessMail;
use App\Models\Item;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class ClaimStatusLifecycleTest extends TestCase
{
    use RefreshDatabase;

    private function makeNonUniformImageDataUri(int $seed = 1): string
    {
        if (function_exists('imagecreatetruecolor')) {
            $img = imagecreatetruecolor(40, 40);
            $bg = imagecolorallocate($img, 240, 240, 240);
            $fg = imagecolorallocate($img, (30 * $seed) % 200, 80, (150 + 25 * $seed) % 255);
            imagefill($img, 0, 0, $bg);
            imagefilledrectangle($img, 8, 8, 32, 32, $fg);
            ob_start();
            imagejpeg($img, null, 85);
            $bytes = ob_get_clean();
            imagedestroy($img);
            return 'data:image/jpeg;base64,' . base64_encode($bytes);
        }

        return 'data:image/jpeg;base64,' . base64_encode(str_repeat(chr(65 + $seed), 120));
    }

    private function makeSolidBlackImageDataUri(): string
    {
        if (function_exists('imagecreatetruecolor')) {
            $img = imagecreatetruecolor(40, 40);
            $black = imagecolorallocate($img, 0, 0, 0);
            imagefill($img, 0, 0, $black);
            ob_start();
            imagejpeg($img, null, 85);
            $bytes = ob_get_clean();
            imagedestroy($img);
            return 'data:image/jpeg;base64,' . base64_encode($bytes);
        }

        return 'data:image/jpeg;base64,' . base64_encode(str_repeat("\x00", 120));
    }

    private function fakeOllamaVlmResponse(array $payload): void
    {
        Http::fake([
            '*/api/chat' => Http::response([
                'message' => [
                    'content' => json_encode($payload, JSON_UNESCAPED_UNICODE),
                ],
            ], 200),
        ]);
    }

    public function test_vlm_verification_success_marks_completed_with_90_day_deadline_and_sends_mail(): void
    {
        Mail::fake();
        $this->fakeOllamaVlmResponse([
            'image1_observation' => '藍色保溫水壺',
            'image2_observation' => '藍色不鏽鋼保溫水壺於桌面',
            'is_match' => true,
            'confidence' => 92,
            'reason' => '兩張照片皆為藍色保溫水壺，外觀一致。',
        ]);

        $claimant = User::factory()->create(['identity' => '一般成員']);
        $item = Item::create([
            'title' => '藍色保溫水壺',
            'category' => '生活用品',
            'location' => '綜三館',
            'publisher_email' => 'publisher@school.edu.tw',
            'date' => '2026-12-20 10:00:00',
            'type' => 'found',
            'image' => $this->makeNonUniformImageDataUri(1),
            'review_status' => 'pending',
        ]);

        Sanctum::actingAs($claimant);
        $response = $this->postJson("/api/items/{$item->id}/verify-claim", [
            'claimant_email' => 'claimant@school.edu.tw',
            'photo' => $this->makeNonUniformImageDataUri(2),
        ]);

        $response->assertStatus(200)
            ->assertJsonPath('verified', true)
            ->assertJsonPath('review_status', 'completed');

        $item->refresh();
        $this->assertSame('completed', $item->review_status);
        $this->assertNotNull($item->completed_at);
        $this->assertNotNull($item->completed_delete_deadline);
        $this->assertEqualsWithDelta(
            90,
            Carbon::parse($item->completed_at)->diffInDays($item->completed_delete_deadline),
            1
        );

        Mail::assertSent(ClaimSuccessMail::class, function (ClaimSuccessMail $mail) {
            return $mail->hasTo('publisher@school.edu.tw');
        });
    }

    public function test_invalid_black_or_hallucinated_observation_fails_and_increments_attempt(): void
    {
        Mail::fake();
        $this->fakeOllamaVlmResponse([
            'image1_observation' => '藍色保溫水壺',
            'image2_observation' => '畫面全黑，看不出任何明確物體',
            'is_match' => true,
            'confidence' => 95,
            'reason' => '測試幻覺覆寫',
        ]);

        $claimant = User::factory()->create(['identity' => '一般成員']);
        $item = Item::create([
            'title' => '藍色保溫水壺',
            'category' => '生活用品',
            'location' => '綜三館',
            'publisher_email' => 'publisher@school.edu.tw',
            'date' => '2026-12-20 10:00:00',
            'type' => 'found',
            'image' => $this->makeNonUniformImageDataUri(1),
            'review_status' => 'pending',
        ]);

        Sanctum::actingAs($claimant);
        $response = $this->postJson("/api/items/{$item->id}/verify-claim", [
            'claimant_email' => 'claimant@school.edu.tw',
            'photo' => $this->makeSolidBlackImageDataUri(),
        ]);

        $response->assertStatus(200)
            ->assertJsonPath('verified', false)
            ->assertJsonPath('vlm_fail_count', 1)
            ->assertJsonPath('review_status', 'pending');

        Mail::assertNothingSent();
    }

    public function test_three_failed_attempts_escalate_to_manual_review_without_mail_and_fourth_returns_409(): void
    {
        Mail::fake();
        $this->fakeOllamaVlmResponse([
            'image1_observation' => '黑色錢包',
            'image2_observation' => '白色滑鼠',
            'is_match' => false,
            'confidence' => 15,
            'reason' => '物品種類不符。',
        ]);

        $claimant = User::factory()->create(['identity' => '一般成員']);
        $item = Item::create([
            'title' => '黑色錢包',
            'category' => '其他',
            'location' => '體育館',
            'publisher_email' => 'publisher@school.edu.tw',
            'date' => '2026-12-20 10:00:00',
            'type' => 'found',
            'image' => $this->makeNonUniformImageDataUri(1),
            'review_status' => 'pending',
        ]);

        Sanctum::actingAs($claimant);

        for ($i = 1; $i <= 2; $i++) {
            $this->postJson("/api/items/{$item->id}/verify-claim", [
                'claimant_email' => $claimant->email,
                'photo' => $this->makeNonUniformImageDataUri(3),
            ])->assertStatus(200)
              ->assertJsonPath('verified', false)
              ->assertJsonPath('vlm_fail_count', $i)
              ->assertJsonPath('needs_manual_review', false);
        }

        // 第 3 次失敗轉入人工審核，且不寄送任何 Email
        $third = $this->postJson("/api/items/{$item->id}/verify-claim", [
            'claimant_email' => $claimant->email,
            'photo' => $this->makeNonUniformImageDataUri(3),
        ]);
        $third->assertStatus(200)
            ->assertJsonPath('verified', false)
            ->assertJsonPath('vlm_fail_count', 3)
            ->assertJsonPath('needs_manual_review', true)
            ->assertJsonPath('review_status', 'needs_manual_review');

        Mail::assertNothingSent();

        // 第 4 次遭 409 阻擋
        $this->postJson("/api/items/{$item->id}/verify-claim", [
            'claimant_email' => $claimant->email,
            'photo' => $this->makeNonUniformImageDataUri(3),
        ])->assertStatus(409)
          ->assertJsonPath('needs_manual_review', true);
    }

    public function test_admin_reject_resets_attempts_and_sends_rejection_mail_while_approve_closes_item(): void
    {
        Mail::fake();
        $admin = User::factory()->create(['identity' => '管理員']);
        $claimant = User::factory()->create(['identity' => '一般成員']);

        $item = Item::create([
            'title' => '銀色鑰匙串',
            'category' => '其他',
            'location' => '女宿前',
            'publisher_email' => 'owner@school.edu.tw',
            'claimant_email' => $claimant->email,
            'date' => '2026-12-20 10:00:00',
            'type' => 'lost',
            'image' => $this->makeNonUniformImageDataUri(1),
            'vlm_fail_count' => 3,
            'review_status' => 'needs_manual_review',
            'manual_review_deadline' => Carbon::now()->addDays(3),
        ]);

        DB::table('item_claim_attempts')->insert([
            'item_id' => $item->id,
            'user_id' => $claimant->id,
            'claimant_email' => $claimant->email,
            'attempt_count' => 3,
            'status' => 'needs_manual_review',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        Sanctum::actingAs($admin);
        $this->postJson("/api/admin/items/{$item->id}/reject", [
            'reason' => '照片太模糊，請重拍。',
        ])->assertStatus(200)
          ->assertJsonPath('success', true);

        $item->refresh();
        $this->assertSame('pending', $item->review_status);
        $this->assertSame(0, $item->vlm_fail_count);
        $this->assertDatabaseHas('item_claim_attempts', [
            'item_id' => $item->id,
            'user_id' => $claimant->id,
            'attempt_count' => 0,
            'status' => 'rejected',
        ]);

        Mail::assertSent(ClaimFailedMail::class, function (ClaimFailedMail $mail) use ($claimant) {
            return $mail->hasTo($claimant->email);
        });

        // 模擬再次轉人工後管理員審核通過（lost 情境通知雙方）
        $item->update([
            'review_status' => 'needs_manual_review',
            'claimant_email' => $claimant->email,
            'manual_review_deadline' => Carbon::now()->addDays(3),
        ]);

        $this->postJson("/api/admin/items/{$item->id}/approve")
            ->assertStatus(200)
            ->assertJsonPath('success', true);

        $item->refresh();
        $this->assertSame('completed', $item->review_status);
        $this->assertNotNull($item->completed_delete_deadline);

        Mail::assertSent(ClaimSuccessMail::class, fn(ClaimSuccessMail $m) => $m->hasTo('owner@school.edu.tw'));
        Mail::assertSent(ClaimSuccessMail::class, fn(ClaimSuccessMail $m) => $m->hasTo($claimant->email));
    }

    public function test_overdue_manual_review_and_expired_completed_items_are_cleaned_automatically(): void
    {
        Mail::fake();
        $overdueManual = Item::create([
            'title' => '逾期人工審核傘',
            'category' => '生活用品',
            'location' => '操場',
            'publisher_email' => 'p1@school.edu.tw',
            'claimant_email' => 'c1@school.edu.tw',
            'date' => '2026-12-01 10:00:00',
            'type' => 'found',
            'image' => $this->makeNonUniformImageDataUri(1),
            'vlm_fail_count' => 3,
            'review_status' => 'needs_manual_review',
            'manual_review_deadline' => Carbon::now()->subHour(),
        ]);

        $expiredCompleted = Item::create([
            'title' => '滿90天已結案舊物',
            'category' => '其他',
            'location' => '學餐',
            'publisher_email' => 'p2@school.edu.tw',
            'date' => '2026-09-01 10:00:00',
            'type' => 'found',
            'image' => $this->makeNonUniformImageDataUri(2),
            'review_status' => 'completed',
            'completed_at' => Carbon::now()->subDays(91),
            'completed_delete_deadline' => Carbon::now()->subDay(),
        ]);

        $this->getJson('/api/items')->assertStatus(200);

        $overdueManual->refresh();
        $this->assertSame('pending', $overdueManual->review_status);
        $this->assertSame(0, $overdueManual->vlm_fail_count);
        $this->assertNull($overdueManual->manual_review_deadline);

        $this->assertDatabaseMissing('items', ['id' => $expiredCompleted->id]);
        Mail::assertSent(ClaimFailedMail::class, fn(ClaimFailedMail $m) => $m->hasTo('c1@school.edu.tw'));
    }
}
