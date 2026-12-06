<?php
namespace App\Utility;
use App\Models\MobileToken;


class  Tokens {


    public function __construct()
    {

    }

    public function CreateToken($user_id){
        $token = bin2hex(random_bytes(24));
        $m = new MobileToken();
        $m->user_id = $user_id;
        $m->token = $token;
        $m->expire_time = time() + 3600;
        $m->save();
        return $m;
    }


    public function checkToken($token){
        $find = MobileToken::where('token',$token)->first();
        if($find){
         if($find->expire_time <= time()){
             return false;
         }

         return $find;
        }

        return false;
    }

    public function removeToken($token){
        $find = MobileToken::where('token',$token)->delete();

        return $find;
    }


}
