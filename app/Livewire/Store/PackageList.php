<?php

namespace App\Livewire\Store;

use App\Models\Group;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Livewire\Component;

class PackageList extends Component
{
    public $sellerId = null;

    public string $activeCategory = 'all';

    public function mount(): void
    {
        $categories = $this->availableCategories();
        $this->activeCategory = $categories->first()['key'] ?? 'all';
    }

    public function setCategory(string $category): void
    {
        $this->activeCategory = $category;
    }

    /** @return Collection<int, array{key:string,label:string,icon:string,count:int}> */
    public function availableCategories(): Collection
    {
        $plans = $this->plans();

        return collect(Storefront::categoryLabels())
            ->map(fn ($label, $key) => [
                'key' => $key,
                'label' => $label,
                'icon' => Storefront::categoryIcons()[$key] ?? 'shield',
                'count' => $plans->where('catalog_category', $key)->count(),
            ])
            ->filter(fn ($category) => $category['count'] > 0
                && Storefront::isCategoryEnabled($category['key']))
            ->values();
    }

    /** @return Collection<int, Group> */
    private function plans(): Collection
    {
        if (! Schema::hasTable('groups')) {
            return collect();
        }

        $query = Group::where('is_enabled', 1);

        if ($this->sellerId) {
            $hidden = DB::table('agent_hidden_groups')->where('agent_id', $this->sellerId)->pluck('group_id')->all();
            if ($hidden !== []) {
                $query->whereNotIn('id', $hidden);
            }
        }

        $seller = $this->sellerId ? User::find($this->sellerId) : null;

        return $query->orderBy('sort_order')->orderBy('id')->get()
            ->filter(fn (Group $group) => Storefront::isCategoryEnabled(Storefront::planCategory($group)))
            ->map(function (Group $group) use ($seller) {
                $group->final_sell_price = $group->getSellingPriceFor($seller);
                $group->catalog_category = Storefront::planCategory($group);
                $group->catalog_category_label = Storefront::categoryLabels()[$group->catalog_category] ?? 'سرویس';
                $group->catalog_category_icon = Storefront::categoryIcons()[$group->catalog_category] ?? 'shield';

                return $group;
            })
            ->values();
    }

    public function render()
    {
        $plans = $this->plans();
        $categories = $this->availableCategories();

        if ($this->activeCategory !== 'all' && ! $categories->contains('key', $this->activeCategory)) {
            $this->activeCategory = 'all';
        }

        $packages = $this->activeCategory === 'all'
            ? $plans
            : $plans->where('catalog_category', $this->activeCategory);

        return view('livewire.store.package-list', [
            'packages' => $packages->values(),
            'categories' => $categories,
        ]);
    }
}
