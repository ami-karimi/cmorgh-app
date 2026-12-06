<?php

namespace App\Http\Controllers;

use App\Models\Accounts;
use App\Models\UserAccounts;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use App\Models\User;
use App\Models\AgentStore;
use Illuminate\Support\Facades\Hash;
use App\Models\accountsBack;

class WelcomeController extends Controller
{
    public function index(Request $request)
    {
        $host = $request->getHost();
        $host = str_replace('www.', '', $host);

        // بررسی دامنه نماینده
        $agent = \Illuminate\Support\Facades\Schema::hasTable('users')
            ? User::where('custom_domain', $host)->where('domain_status', 'approved')->first()
            : null;

        // اگر کاربر لاگین کرده بود، نماینده بالادستی او را در نظر می‌گیریم
        if (Auth::check() && Auth::user()->parentAgent) {
            $agent = Auth::user()->parentAgent;
        }

        $sellerId = null;

        if ($agent) {
            $store = AgentStore::where('user_id', $agent->id)->first();
            if ($store && $store->is_active == 1) {
                $sellerId = $agent->id;
                $storeData = [
                    'brand_name' => $agent->brand_name ?? 'فروشگاه VPN',
                    'logo' => $agent->brand_logo ? asset('storage/' . $agent->brand_logo) : null,
                    'support_link' => $store->support_id ?? '#',
                    'description' => $store->title ?? 'خرید امن و تحویل آنی سرویس',
                ];
            } else {
                // نماینده فروشگاه فعال ندارد؛ فروشگاه اصلی سایت نمایش داده می‌شود.
                $agent = null;
                $storeData = [
                    'brand_name' => setting('SITE_TITLE', 'همراه سیمرغ ایران'),
                    'logo' => setting('SITE_LOGO'),
                    'support_link' => setting('TELEGRAM_SUPPORT', '#'),
                    'description' => setting('SITE_DESCRIPTION', 'پلتفرم جامع مدیریت و فروش سرویس اینترنت آزاد'),
                ];
            }
        } else {
            // تنظیمات اصلی سایت (سیمرغ)
            $storeData = [
                'brand_name' => setting('SITE_TITLE', 'همراه سیمرغ ایران'),
                'logo' => setting('SITE_LOGO'),
                'support_link' => setting('TELEGRAM_SUPPORT', '#'),
                'description' => setting('SITE_DESCRIPTION', 'پلتفرم جامع مدیریت و فروش سرویس اینترنت آزاد'),
            ];
        }

        // ارسال اطلاعات به فایل Blade
        return view('welcome', compact('storeData', 'sellerId'));
    }

    /*
    public function convert(){
        set_time_limit(0);
        ini_set('max_execution_time', 0);

        User::where('role','user')->delete();

        $subs = User::where('role','agent')->where('creator','>',0)->get();
        foreach ($subs as $sub){
            $sub->role = 'sub_agent';
            $sub->save();
        }

        $build_account = Accounts::where('role','user')->get();
        foreach ($build_account as $row) {
            $find = User::where('email', $row->username."@mail.com")->first();
            if (!$find) {
                $create_user = User::create([
                    'phone' => ($row->phone ? $row->phone : ''),
                    'creator' => $row->creator,
                    'role' => 'customer',
                    'name' => (!$row->name ? $row->username : $row->name),
                    'email' => $row->username . "@mail.com",
                    'password' => Hash::make($row->password),
                    'is_active' => 1,
                ]);

                UserAccounts::create([
                    'user_id' => $create_user->id,
                    'account_id' => $row->id,
                ]);
            }
        }




    }
    */

    // Legacy /convert mass-import endpoint was removed; use a reviewed
    // artisan import instead of a public GET route.


}
