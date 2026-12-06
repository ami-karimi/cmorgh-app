<?php

namespace App\Http\Controllers\Pc;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

class AuthController extends Controller
{
    // لاگین
    public function login(Request $request)
    {
        $request->validate([
            'email' => 'required_without:username|nullable|string|email',
            // Legacy desktop clients send "username"; treat it as email.
            'username' => 'required_without:email|nullable|string',
            'password' => 'required|string',
        ]);

        $identifier = (string) ($request->input('email') ?: $request->input('username'));

        $user = User::where('email', $identifier)
            ->where('role', 'customer')
            ->where('is_active', 1)
            ->first();

        if (! $user || ! Hash::check($request->password, $user->password)) {
            throw ValidationException::withMessages([
                'email' => ['اطلاعات وارد شده صحیح نیست.'],
            ]);
        }

        $token = $user->createToken('vpn-app')->plainTextToken;

        return response()->json([
            'token' => $token,
            'user' => [
                'id' => $user->id,
                'name' => $user->name,
                'email' => $user->email,
                'phone' => $user->phone,
            ]
        ]);
    }

    // لاگ‌اوت
    public function logout(Request $request)
    {
        $request->user()->currentAccessToken()->delete();
        return response()->json(['message' => 'خروج موفق']);
    }

    // دریافت اطلاعات کاربر
    public function user(Request $request)
    {
        return response()->json($request->user());
    }

    // (اختیاری) ثبت‌نام
    public function register(Request $request)
    {
        $request->validate([
            'name' => 'required|string|max:255',
            'email' => 'required|string|email|max:255|unique:users',
            'password' => 'required|string|min:8',
        ]);

        $user = User::create([
            'name' => $request->name,
            'email' => $request->email,
            'password' => Hash::make($request->password),
            'role' => 'customer',
        ]);

        $token = $user->createToken('vpn-app')->plainTextToken;

        return response()->json([
            'token' => $token,
            'user' => $user,
        ], 201);
    }
}
