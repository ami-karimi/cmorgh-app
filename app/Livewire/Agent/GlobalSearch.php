<?php

namespace App\Livewire\Agent;

use App\Models\Accounts;
use App\Models\User;
use App\Services\Renewal\AccountAccessService;
use Illuminate\Support\Facades\Auth;
use Livewire\Component;

class GlobalSearch extends Component
{
    public $search = '';

    public function render()
    {
        $customers = [];
        $accounts = [];

        $agent = Auth::user();

        // Only reseller accounts own this header search. Anything else (a customer
        // or a guest reaching a reseller layout) gets an empty result set.
        if ($agent && in_array($agent->role, ['agent', 'sub_agent'], true) && mb_strlen(trim($this->search)) >= 2) {
            $access = app(AccountAccessService::class);
            $networkIds = $access->resellerNetworkIds($agent);
            $term = '%' . trim($this->search) . '%';

            // ۱. مشتریان شبکه فروش همین نماینده (خود نماینده در این لیست نمی‌آید)
            $customers = User::query()
                ->whereIn('id', $networkIds)
                ->whereKeyNot($agent->id)
                ->where(function ($q) use ($term) {
                    $q->where('name', 'like', $term)
                        ->orWhere('phone', 'like', $term)
                        ->orWhere('email', 'like', $term);
                })
                ->take(5) // نمایش حداکثر ۵ نتیجه
                ->get();

            // ۲. اکانت‌های VPN متعلق به شبکه فروش (بر اساس فروشنده و مشتری متصل)
            $accounts = $access->applyVisibleToReseller(Accounts::query(), $agent)
                ->where('username', 'like', $term)
                ->take(5)
                ->get();
        }

        return view('livewire.agent.global-search', [
            'customers' => $customers,
            'accounts' => $accounts
        ]);
    }
}
