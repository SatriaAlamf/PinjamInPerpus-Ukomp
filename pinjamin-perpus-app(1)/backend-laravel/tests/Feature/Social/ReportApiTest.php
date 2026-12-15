<?php

namespace Tests\Feature\Social;

use App\Models\Book;
use App\Models\BookComment;
use App\Models\Category;
use App\Models\ContentReport;
use App\Models\User;
use App\Models\UserRestriction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Tests\TestCase;

class ReportApiTest extends TestCase
{
    use RefreshDatabase;
    use SocialTestHelpers;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware(ThrottleRequests::class);
    }

    private function makeBook(): Book
    {
        $category = Category::firstOrCreate(['name' => 'Laporan Konten']);

        return Book::create([
            'title' => 'Buku Laporan '.random_int(1, 99999),
            'author' => 'Penulis',
            'publisher' => 'Penerbit',
            'publish_year' => 2024,
            'category_id' => $category->id,
            'isbn' => 'RP-'.random_int(100000, 999999),
            'stock' => 1,
        ]);
    }

    private function makeComment(User $author): BookComment
    {
        return BookComment::create([
            'book_id' => $this->makeBook()->id,
            'user_id' => $author->id,
            'parent_id' => null,
            'body' => 'Isi komentar yang dilaporkan.',
            'is_spoiler' => false,
            'status' => BookComment::STATUS_VISIBLE,
        ]);
    }

    public function test_reasons_endpoint_returns_code_list(): void
    {
        $user = $this->makeUser('guest');

        $response = $this->withHeaders($this->apiHeaders($user))
            ->getJson('/api/mobile/social/reports/reasons');

        $response->assertOk()
            ->assertJsonPath('data.reasons.0.code', 'harassment');

        $this->assertGreaterThanOrEqual(8, count($response->json('data.reasons')));
    }

    public function test_member_can_report_comment(): void
    {
        $reporter = $this->makeMemberUser();
        $author = $this->makeMemberUser();
        $comment = $this->makeComment($author);

        $response = $this->withHeaders($this->apiHeaders($reporter))
            ->postJson('/api/mobile/social/reports', [
                'reportable_type' => 'comment',
                'reportable_id' => $comment->id,
                'reason_code' => 'harassment',
                'reason_text' => 'Komentar kasar',
            ]);

        $response->assertCreated()
            ->assertJsonPath('data.duplicate', false)
            ->assertJsonPath('data.status', 'pending');

        $this->assertDatabaseHas('content_reports', [
            'reporter_id' => $reporter->id,
            'reportable_type' => 'comment',
            'reportable_id' => $comment->id,
            'status' => 'pending',
            'priority' => 'high',
        ]);
    }

    public function test_guest_cannot_report(): void
    {
        $guest = $this->makeUser('guest');
        $author = $this->makeMemberUser();
        $comment = $this->makeComment($author);

        $this->withHeaders($this->apiHeaders($guest))
            ->postJson('/api/mobile/social/reports', [
                'reportable_type' => 'comment',
                'reportable_id' => $comment->id,
                'reason_code' => 'spam',
            ])
            ->assertStatus(403);

        $this->assertSame(0, ContentReport::count());
    }

    public function test_cannot_report_own_content(): void
    {
        $author = $this->makeMemberUser();
        $comment = $this->makeComment($author);

        $this->withHeaders($this->apiHeaders($author))
            ->postJson('/api/mobile/social/reports', [
                'reportable_type' => 'comment',
                'reportable_id' => $comment->id,
                'reason_code' => 'spam',
            ])
            ->assertStatus(422);
    }

    public function test_duplicate_report_returns_existing(): void
    {
        $reporter = $this->makeMemberUser();
        $author = $this->makeMemberUser();
        $comment = $this->makeComment($author);

        $payload = [
            'reportable_type' => 'comment',
            'reportable_id' => $comment->id,
            'reason_code' => 'spam',
        ];

        $first = $this->withHeaders($this->apiHeaders($reporter))
            ->postJson('/api/mobile/social/reports', $payload)
            ->assertCreated();

        $this->withHeaders($this->apiHeaders($reporter))
            ->postJson('/api/mobile/social/reports', $payload)
            ->assertOk()
            ->assertJsonPath('data.duplicate', true)
            ->assertJsonPath('data.report_id', $first->json('data.report_id'));

        $this->assertSame(1, ContentReport::count());
    }

    public function test_reports_for_same_target_share_one_case(): void
    {
        $author = $this->makeMemberUser();
        $comment = $this->makeComment($author);

        foreach ([$this->makeMemberUser(), $this->makeMemberUser()] as $reporter) {
            $this->withHeaders($this->apiHeaders($reporter))
                ->postJson('/api/mobile/social/reports', [
                    'reportable_type' => 'comment',
                    'reportable_id' => $comment->id,
                    'reason_code' => 'harassment',
                ])
                ->assertCreated();
        }

        $this->assertSame(1, \App\Models\ModerationCase::count());
        $this->assertSame(2, \App\Models\ModerationCase::first()->reports_count);
    }

    public function test_other_reason_requires_text(): void
    {
        $reporter = $this->makeMemberUser();
        $author = $this->makeMemberUser();
        $comment = $this->makeComment($author);

        $this->withHeaders($this->apiHeaders($reporter))
            ->postJson('/api/mobile/social/reports', [
                'reportable_type' => 'comment',
                'reportable_id' => $comment->id,
                'reason_code' => 'other',
            ])
            ->assertStatus(422);
    }

    public function test_restrictions_endpoint_lists_active_restriction(): void
    {
        $user = $this->makeMemberUser();

        UserRestriction::create([
            'user_id' => $user->id,
            'type' => 'comment',
            'reason_code' => 'harassment',
            'reason_text' => 'Uji',
            'starts_at' => now()->subDay(),
            'ends_at' => now()->addDays(3),
            'is_active' => true,
        ]);

        $this->withHeaders($this->apiHeaders($user))
            ->getJson('/api/mobile/social/restrictions/me')
            ->assertOk()
            ->assertJsonPath('data.restrictions.0.type', 'comment')
            ->assertJsonPath('data.restrictions.0.is_active', true);
    }

    public function test_restricted_member_cannot_comment(): void
    {
        $user = $this->makeMemberUser();
        $book = $this->makeBook();

        UserRestriction::create([
            'user_id' => $user->id,
            'type' => 'comment',
            'reason_code' => 'harassment',
            'reason_text' => 'Uji',
            'starts_at' => now()->subDay(),
            'ends_at' => now()->addDays(3),
            'is_active' => true,
        ]);

        $this->withHeaders($this->apiHeaders($user))
            ->postJson("/api/mobile/catalog/books/{$book->id}/comments", ['body' => 'Halo'])
            ->assertStatus(403);

        $this->assertSame(0, BookComment::count());
    }

    public function test_member_can_submit_appeal_for_own_action(): void
    {
        $author = $this->makeMemberUser();
        $comment = $this->makeComment($author);
        $moderator = $this->makeUser('admin');

        $action = \App\Models\ModerationAction::create([
            'moderator_id' => $moderator->id,
            'action' => 'warning',
            'target_type' => 'comment',
            'target_id' => $comment->id,
            'target_owner_id' => $author->id,
            'reason_code' => 'harassment',
            'reason_text' => 'Peringatan',
            'created_at' => now(),
        ]);

        $this->withHeaders($this->apiHeaders($author))
            ->postJson('/api/mobile/social/appeals', [
                'moderation_action_id' => $action->id,
                'message' => 'Saya tidak melanggar, mohon ditinjau ulang.',
            ])
            ->assertCreated()
            ->assertJsonPath('data.status', 'pending');

        $this->withHeaders($this->apiHeaders($author))
            ->getJson('/api/mobile/social/appeals')
            ->assertOk()
            ->assertJsonPath('data.appeals.0.moderation_action_id', $action->id);
    }

    public function test_cannot_appeal_other_users_action(): void
    {
        $author = $this->makeMemberUser();
        $other = $this->makeMemberUser();
        $comment = $this->makeComment($author);
        $moderator = $this->makeUser('admin');

        $action = \App\Models\ModerationAction::create([
            'moderator_id' => $moderator->id,
            'action' => 'warning',
            'target_type' => 'comment',
            'target_id' => $comment->id,
            'target_owner_id' => $author->id,
            'reason_code' => 'harassment',
            'reason_text' => 'Peringatan',
            'created_at' => now(),
        ]);

        $this->withHeaders($this->apiHeaders($other))
            ->postJson('/api/mobile/social/appeals', [
                'moderation_action_id' => $action->id,
                'message' => 'Coba banding orang lain ya.',
            ])
            ->assertStatus(403);
    }
}
