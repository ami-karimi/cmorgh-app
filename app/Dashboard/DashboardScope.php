<?php

namespace App\Dashboard;

use App\Models\User;
use Illuminate\Support\Collection;

/**
 * The authorization boundary of a dashboard.
 *
 * Admin sees everything. A reseller (agent or sub-agent) may only see their own
 * records plus the records of the users they created in their downline. Every
 * query in the dashboard services must receive this object and apply it, so a
 * reseller can never read another reseller's numbers - not even through a
 * crafted period/query parameter.
 */
final class DashboardScope
{
    /**
     * @param  array<int, int>  $userIds  the actor + every user in their downline
     */
    private function __construct(
        public readonly string $kind,
        public readonly ?int $actorId,
        private readonly array $userIds,
    ) {}

    public static function admin(): self
    {
        return new self('admin', null, []);
    }

    /**
     * Two-level downline, matching the hierarchy the rest of the panel uses
     * (agent -> direct children -> children of sub-agents). Built in a fixed
     * number of queries so it cannot become an N+1.
     */
    public static function forReseller(User $actor): self
    {
        $levelOne = User::where('creator', $actor->id)->pluck('id')->all();
        $levelTwo = $levelOne === []
            ? []
            : User::whereIn('creator', $levelOne)->pluck('id')->all();

        $downline = User::whereIn('id', array_values(array_unique(array_merge($levelOne, $levelTwo))))->get();

        return self::reseller($actor, $downline);
    }

    /** @param Collection<int, User> $downline */
    public static function reseller(User $actor, Collection $downline): self
    {
        $ids = $downline->pluck('id')->map(fn ($id) => (int) $id)->all();
        $ids[] = (int) $actor->id;

        return new self('reseller', (int) $actor->id, array_values(array_unique($ids)));
    }

    public function isAdmin(): bool
    {
        return $this->kind === 'admin';
    }

    public function actorId(): int
    {
        return (int) $this->actorId;
    }

    /** @return array<int, int> */
    public function userIds(): array
    {
        return $this->userIds;
    }

    public function cacheSegment(): string
    {
        return $this->kind === 'admin' ? 'admin' : 'reseller-' . $this->actorId;
    }
}
