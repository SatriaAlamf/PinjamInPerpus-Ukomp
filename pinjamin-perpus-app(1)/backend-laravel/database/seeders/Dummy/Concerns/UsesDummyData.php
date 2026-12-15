<?php

namespace Database\Seeders\Dummy\Concerns;

use App\Models\Book;
use App\Models\Member;
use App\Models\User;
use Database\Seeders\Dummy\DummyPersonas;
use Illuminate\Support\Collection;

/**
 * Helper bersama untuk seluruh seeder domain dummy.
 */
trait UsesDummyData
{
    /** @var Collection<int,User>|null */
    private static ?Collection $memberCache = null;

    /** @var Collection<string,Collection<int,Book>>|null */
    private static ?Collection $bookCache = null;

    /** @return Collection<int,User> */
    protected function dummyMembers(): Collection
    {
        if (self::$memberCache === null) {
            self::$memberCache = User::query()
                ->with(['member', 'socialProfile'])
                ->where('role', 'member')
                ->where('status', 'active')
                ->where('email', 'like', '%@'.DummyPersonas::EMAIL_DOMAIN)
                ->orderBy('id')
                ->get()
                ->filter(fn (User $user) => $user->member !== null)
                ->values();
        }

        return self::$memberCache;
    }

    /** @return Collection<int,User> */
    protected function dummyGuests(): Collection
    {
        return User::query()
            ->where('role', 'guest')
            ->where('email', 'like', '%@'.DummyPersonas::EMAIL_DOMAIN)
            ->orderBy('id')
            ->get();
    }

    /** @return array<string,Collection<int,Book>> */
    protected function booksByCategory(): array
    {
        if (self::$bookCache === null) {
            self::$bookCache = Book::query()
                ->with('category')
                ->orderBy('id')
                ->get()
                ->groupBy(fn (Book $book) => $book->category?->name ?? 'Lainnya');
        }

        /** @var array<string,Collection<int,Book>> $grouped */
        $grouped = self::$bookCache->all();

        return $grouped;
    }

    protected function personaOf(User $user): string
    {
        return DummyPersonas::personaFor((string) $user->email);
    }

    /** @return array<string,mixed> */
    protected function personaConfig(User $user): array
    {
        return DummyPersonas::PERSONAS[$this->personaOf($user)];
    }

    /**
     * Buku yang sesuai minat persona + sedikit buku di luar minat.
     *
     * @return Collection<int,Book>
     */
    protected function preferredBooks(User $user, int $count): Collection
    {
        $grouped = $this->booksByCategory();
        $categories = $this->personaConfig($user)['categories'];
        $preferred = collect(array_intersect_key($grouped, array_flip($categories)))->flatten(1);
        $others = collect($grouped)->flatten(1)->diff($preferred);

        $picked = collect();

        if ($preferred->isNotEmpty()) {
            $picked = $picked->merge($preferred->shuffle()->take(max(1, (int) ceil($count * 0.7))));
        }

        if ($others->isNotEmpty()) {
            $picked = $picked->merge($others->shuffle()->take($count - $picked->count()));
        }

        return $picked->unique('id')->take($count)->values();
    }

    /** @param array<int,mixed> $items */
    protected function pick(array $items): mixed
    {
        return $items[mt_rand(0, count($items) - 1)];
    }

    protected function chance(int $percent): bool
    {
        return mt_rand(1, 100) <= $percent;
    }

    protected function randomDate(?string $after = null, int $maxDays = 150): \Carbon\Carbon
    {
        $start = $after !== null ? \Carbon\Carbon::parse($after) : now()->subDays($maxDays);
        $end = now()->subMinutes(mt_rand(5, 60 * 24));

        if ($start->greaterThan($end)) {
            return $end;
        }

        return $start->copy()->addSeconds(mt_rand(3600, max(3700, $start->diffInSeconds($end))));
    }
}
