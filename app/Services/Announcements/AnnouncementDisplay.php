<?php

namespace App\Services\Announcements;

use App\Models\Announcement;
use App\Models\User;
use Illuminate\Support\Collection;

/**
 * Resolves the announcements a request may render. The candidate list is
 * cached, while role/page/targeting and per-user read/dismiss state are
 * evaluated for the current visitor so personal targeting is never leaked
 * by a shared cache.
 */
final class AnnouncementDisplay
{
    private ?array $resolved = null;

    /** @var array<int, array<string, mixed>> */
    private array $states = [];

    public function __construct(
        private readonly AnnouncementAudience $audience,
        private readonly AnnouncementStateStore $store,
        private readonly AnnouncementPresenter $presenter,
    ) {
    }

    /** @return array{bar: array|null, popup: array|null, card: array|null} */
    public function forCurrentRequest(): array
    {
        if ($this->resolved !== null) {
            return $this->resolved;
        }

        $user = $this->user();
        $route = $this->routeName();
        $items = $this->candidates($user, $route);
        $this->states = $this->statesFor($user, $items);

        $bar = null;
        $popup = null;
        $card = null;

        foreach ($items as $announcement) {
            $channels = $announcement->channelList();
            $state = $this->state($announcement->id);

            if ($bar === null && in_array('top_bar', $channels, true) && ! $this->store->barSuppressed($announcement, $state)) {
                $bar = $this->presenter->bar($announcement);
            }

            if ($card === null && in_array('card', $channels, true)) {
                $card = $this->presenter->card($announcement);
            }

            if ($popup === null && in_array('popup', $channels, true) && ! $this->store->popupSuppressed($announcement, $state)) {
                $popup = $this->presenter->popup($announcement);
                $settings = array_merge((array) config('announcements.popup_defaults', []), (array) ($announcement->popup_settings ?? []));
                if (($settings['display_mode'] ?? 'repeat') === 'every_login') {
                    $this->store->markPopupShownThisSession($announcement);
                }
            }
        }

        return $this->resolved = ['bar' => $bar, 'popup' => $popup, 'card' => $card];
    }

    public function bar(): ?array
    {
        return $this->forCurrentRequest()['bar'];
    }

    public function popup(): ?array
    {
        return $this->forCurrentRequest()['popup'];
    }

    public function card(): ?array
    {
        return $this->forCurrentRequest()['card'];
    }

    /** @return Collection<int, Announcement> */
    public function candidates(?User $user, ?string $routeName = null): Collection
    {
        return AnnouncementCache::active()
            ->filter(fn (Announcement $announcement) => $this->audience->canSee($user, $announcement, $routeName))
            ->values();
    }

    /** @return Collection<int, Announcement> */
    public function cardItems(?User $user, ?string $routeName = null): Collection
    {
        return $this->candidates($user, $routeName)
            ->filter(fn (Announcement $announcement) => in_array('card', $announcement->channelList(), true))
            ->values();
    }
    /**
     * Everything the visitor may read in the announcement center. Page
     * placement is intentionally ignored: a bar shown only on the wallet page
     * still belongs to the permanent archive.
     *
     * @return Collection<int, Announcement>
     */
    public function centerItems(?User $user): Collection
    {
        if ($user === null) {
            return collect();
        }

        return AnnouncementCache::active()
            ->filter(fn (Announcement $announcement) => in_array('center', $announcement->channelList(), true)
                && $this->audience->matchesRole($user, $announcement)
                && $this->audience->matchesTargeting($user, $announcement))
            ->sortByDesc(fn (Announcement $announcement) => $announcement->published_at?->timestamp ?? $announcement->id)
            ->values();
    }

    public function unreadCount(?User $user): int
    {
        if ($user === null) {
            return 0;
        }

        $items = $this->centerItems($user);
        if ($items->isEmpty()) {
            return 0;
        }

        $read = $this->readIds($user, $items->pluck('id')->all());

        return $items->filter(fn (Announcement $announcement) => ! in_array($announcement->id, $read, true))->count();
    }

    /** @return array<int, array<string, mixed>> */
    public function bellItems(?User $user, int $limit = 3): array
    {
        if ($user === null) {
            return [];
        }

        $items = $this->centerItems($user)->take($limit);
        if ($items->isEmpty()) {
            return [];
        }

        $read = $this->readIds($user, $items->pluck('id')->all());

        return $items->map(fn (Announcement $announcement) => $this->presenter->card($announcement, in_array($announcement->id, $read, true)))->all();
    }

    /** @return array<int, int> */
    public function readIds(?User $user, array $announcementIds): array
    {
        if ($user === null || $announcementIds === []) {
            return [];
        }

        $states = $this->store->forUser($user, $announcementIds);

        return array_values(array_keys(array_filter($states, fn (array $state) => $state['read_at'] !== null)));
    }

    public function readCount(?User $user): int
    {
        if ($user === null) {
            return 0;
        }

        return $this->centerItems($user)->count() - $this->unreadCount($user);
    }

    /** @return array<int, array<string, mixed>> */
    private function statesFor(?User $user, Collection $items): array
    {
        $ids = $items->pluck('id')->all();

        if ($user === null) {
            return $this->store->guest();
        }

        return $this->store->forUser($user, $ids);
    }

    /** @return array<string, mixed> */
    private function state(int $id): array
    {
        return $this->states[$id] ?? [
            'bar_at' => null,
            'popup_at' => null,
            'popup_last' => null,
            'views' => 0,
            'read_at' => null,
            'clicked_at' => null,
        ];
    }

    private function user(): ?User
    {
        try {
            return auth()->user();
        } catch (\Throwable) {
            return null;
        }
    }

    private function routeName(): ?string
    {
        try {
            return request()->route()?->getName();
        } catch (\Throwable) {
            return null;
        }
    }
}
