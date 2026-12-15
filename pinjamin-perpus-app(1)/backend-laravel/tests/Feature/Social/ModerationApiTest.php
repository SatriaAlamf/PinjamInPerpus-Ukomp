<?php

namespace Tests\Feature\Social;

use App\Models\Admin;
use App\Models\Book;
use App\Models\BookComment;
use App\Models\Category;
use App\Models\ContentReport;
use App\Models\ModerationAction;
use App\Models\ModerationAppeal;
use App\Models\Role;
use App\Models\User;
use App\Models\UserRestriction;
use App\Services\Social\ReportService;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class ModerationApiTest extends TestCase
{
    use RefreshDatabase;
    use SocialTestHelpers;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware(ThrottleRequests::class);
        $this->seed(RolePermissionSeeder::class);
    }

    private function makeModerator(): User
    {
        $user = User::create([
            'name' => 'Moderator Uji',
            'email' => 'mod-'.random_int(1000, 9999).'@perpus.test',
            'password' => Hash::make('Password123'),
            'role' => 'petugas',
            'role_id' => Role::where('slug', 'moderator')->value('id'),
            'status' => 'active',
            'email_verified_at' => now(),
        ]);

        Admin::create(['user_id' => $user->id]);

        return $user;
    }

    private function makeComment(User $author): BookComment
    {
        $category = Category::firstOrCreate(['name' => 'Moderasi Uji']);

        $book = Book::create([
            'title' => 'Buku Moderasi '.random_int(1, 99999),
            'author' => 'Penulis',
            'publisher' => 'Penerbit',
            'publish_year' => 2024,
            'category_id' => $category->id,
            'isbn' => 'MD-'.random_int(100000, 999999),
            'stock' => 1,
        ]);

        return BookComment::create([
            'book_id' => $book->id,
            'user_id' => $author->id,
            'parent_id' => null,
            'body' => 'Komentar yang perlu dimoderasi.',
            'is_spoiler' => false,
            'status' => BookComment::STATUS_VISIBLE,
        ]);
    }

    private function makeReport(User $reporter, BookComment $comment): ContentReport
    {
        app(ReportService::class)->create($reporter, [
            'reportable_type' => 'comment',
            'reportable_id' => $comment->id,
            'reason_code' => 'harassment',
            'reason_text' => 'Kasar',
        ]);

        return ContentReport::query()->latest('id')->firstOrFail();
    }

    public function test_moderator_can_read_overview_and_queue(): void
    {
        $moderator = $this->makeModerator();

        $this->withHeaders($this->apiHeaders($moderator))
            ->getJson('/api/community/overview')
            ->assertOk()
            ->assertJsonPath('data.reports.new', 0);

        $author = $this->makeMemberUser();
        $comment = $this->makeComment($author);
        $this->makeReport($this->makeMemberUser(), $comment);

        $this->withHeaders($this->apiHeaders($moderator))
            ->getJson('/api/community/reports')
            ->assertOk()
            ->assertJsonPath('data.items.0.reportable_type', 'comment')
            ->assertJsonPath('data.meta.total', 1);
    }

    public function test_member_without_permission_is_forbidden(): void
    {
        $member = $this->makeMemberUser();

        $this->withHeaders($this->apiHeaders($member))
            ->getJson('/api/community/overview')
            ->assertStatus(403);
    }

    public function test_hide_content_action_hides_comment_and_closes_case(): void
    {
        $moderator = $this->makeModerator();
        $author = $this->makeMemberUser();
        $comment = $this->makeComment($author);
        $report = $this->makeReport($this->makeMemberUser(), $comment);

        $this->withHeaders($this->apiHeaders($moderator))
            ->postJson("/api/community/reports/{$report->id}/resolve", [
                'action' => 'hide_content',
                'reason_code' => 'harassment',
                'reason_text' => 'Melanggar aturan komunitas',
            ])
            ->assertOk()
            ->assertJsonPath('data.report_status', 'resolved');

        $this->assertSame(BookComment::STATUS_HIDDEN, $comment->refresh()->status);
        $this->assertDatabaseHas('moderation_actions', [
            'target_type' => 'comment',
            'target_id' => $comment->id,
            'action' => 'hide_content',
            'moderator_id' => $moderator->id,
        ]);
        $this->assertDatabaseHas('moderation_cases', ['id' => $report->case_id, 'status' => 'resolved']);
    }

    public function test_no_violation_rejects_report_without_enforcement(): void
    {
        $moderator = $this->makeModerator();
        $comment = $this->makeComment($this->makeMemberUser());
        $report = $this->makeReport($this->makeMemberUser(), $comment);

        $this->withHeaders($this->apiHeaders($moderator))
            ->postJson("/api/community/reports/{$report->id}/resolve", [
                'action' => 'no_violation',
                'reason_code' => 'spam',
                'reason_text' => 'Bukan pelanggaran',
            ])
            ->assertOk()
            ->assertJsonPath('data.report_status', 'rejected');

        $this->assertSame(BookComment::STATUS_VISIBLE, $comment->refresh()->status);
        $this->assertSame(0, UserRestriction::count());
    }

    public function test_restrict_feature_blocks_commenting_until_appeal_accepted(): void
    {
        $moderator = $this->makeModerator();
        $author = $this->makeMemberUser();
        $comment = $this->makeComment($author);
        $report = $this->makeReport($this->makeMemberUser(), $comment);

        $response = $this->withHeaders($this->apiHeaders($moderator))
            ->postJson("/api/community/reports/{$report->id}/resolve", [
                'action' => 'restrict_feature',
                'reason_code' => 'harassment',
                'reason_text' => 'Pembatasan menulis komentar',
                'duration_days' => 7,
            ])
            ->assertOk();

        $restrictionId = $response->json('data.restriction_id');
        $this->assertNotNull($restrictionId);
        $this->assertDatabaseHas('user_restrictions', [
            'id' => $restrictionId,
            'user_id' => $author->id,
            'type' => 'comment',
            'is_active' => true,
        ]);

        $book = Book::query()->firstOrFail();
        $this->withHeaders($this->apiHeaders($author))
            ->postJson("/api/mobile/catalog/books/{$book->id}/comments", ['body' => 'Halo'])
            ->assertStatus(403);

        // Banding: pengguna mengirim, moderator menerima.
        $this->withHeaders($this->apiHeaders($author))
            ->postJson('/api/mobile/social/appeals', [
                'moderation_action_id' => $response->json('data.action_id'),
                'message' => 'Mohon tinjau ulang, ini keliru.',
            ])
            ->assertCreated();

        $appeal = ModerationAppeal::query()->firstOrFail();

        $this->withHeaders($this->apiHeaders($moderator))
            ->getJson('/api/community/appeals')
            ->assertOk()
            ->assertJsonPath('data.items.0.appeal_id', $appeal->id);

        $this->withHeaders($this->apiHeaders($moderator))
            ->postJson("/api/community/appeals/{$appeal->id}/decide", [
                'status' => 'accepted',
                'decision_note' => 'Restriksi dicabut',
            ])
            ->assertOk()
            ->assertJsonPath('data.status', 'accepted');

        $this->assertFalse((bool) UserRestriction::query()->findOrFail($restrictionId)->is_active);

        $this->withHeaders($this->apiHeaders($author))
            ->postJson("/api/mobile/catalog/books/{$book->id}/comments", ['body' => 'Halo lagi'])
            ->assertCreated();
    }

    public function test_resolve_requires_reason_text(): void
    {
        $moderator = $this->makeModerator();
        $comment = $this->makeComment($this->makeMemberUser());
        $report = $this->makeReport($this->makeMemberUser(), $comment);

        $this->withHeaders($this->apiHeaders($moderator))
            ->postJson("/api/community/reports/{$report->id}/resolve", [
                'action' => 'hide_content',
                'reason_code' => 'spam',
            ])
            ->assertStatus(422);

        $this->assertSame(0, ModerationAction::count());
    }
}
