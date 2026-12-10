<?php

namespace App\Http\Controllers;

use App\Enums\UserRole;
use App\Http\Requests\RegisterRequest;
use App\Models\SellerProfile;
use App\Models\BusinessType;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password as PasswordRule;

class AuthController extends Controller
{
    public function showLogin()
    {
        return view('auth.login');
    }

    public function showRegister()
    {
        return view('auth.register', ['businessTypes' => BusinessType::with('translations')->where('is_active', true)->orderBy('sort_order')->get()]);
    }

    public function register(RegisterRequest $request)
    {
        $data = $request->validated();
        $user = DB::transaction(function () use ($data) {
            $user = User::create(['name' => $data['name'], 'email' => $data['email'], 'phone' => $data['phone'] ?? null, 'password' => $data['password'], 'role' => $data['account_type'], 'status' => 'active', 'locale' => 'ar']);
            if ($user->role === UserRole::Seller) {
                $businessType = ! empty($data['business_type_id']) ? BusinessType::where('is_active', true)->findOrFail($data['business_type_id']) : null;
                $requested = $businessType ? null : $data['requested_business_type'];
                $profile = SellerProfile::create(['user_id' => $user->id, 'slug' => Str::slug(($data['store_name_en'] ?? null) ?: $data['store_name_ar']).'-'.Str::lower(Str::random(5)), 'business_type' => $businessType?->translated('name', 'ar') ?? $requested, 'business_type_id' => $businessType?->id, 'requested_business_type' => $requested, 'business_type_request_status' => $requested ? 'pending' : null, 'is_active' => true, 'approval_status' => 'pending']);
                $profile->translations()->create(['locale' => 'ar', 'name' => $data['store_name_ar']]);
                if (! empty($data['store_name_en'])) {
                    $profile->translations()->create(['locale' => 'en', 'name' => $data['store_name_en']]);
                }
            }

            return $user;
        });
        Auth::login($user);
        $request->session()->regenerate();

        return redirect()->route($user->role === UserRole::Seller ? 'seller.dashboard' : 'customer.dashboard');
    }

    public function login(Request $request)
    {
        $credentials = $request->validate(['email' => ['required', 'email'], 'password' => ['required', 'string']]);
        if (! Auth::attempt($credentials, $request->boolean('remember'))) {
            return back()->withErrors(['email' => __('auth.failed')])->onlyInput('email');
        }$request->session()->regenerate();
        if (! $request->user()->isActive()) {
            Auth::logout();
            $request->session()->invalidate();

            return back()->withErrors(['email' => __('messages.inactive_account')]);
        }

        return redirect()->intended(route(match ($request->user()->role) {
            UserRole::Admin => 'admin.dashboard',UserRole::Seller => 'seller.dashboard',default => 'customer.dashboard'
        }));
    }

    public function logout(Request $request)
    {
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('home');
    }

    public function forgot()
    {
        return view('auth.forgot-password');
    }

    public function sendReset(Request $request)
    {
        $request->validate(['email' => ['required', 'email']]);
        $status = Password::sendResetLink($request->only('email'));

        return $status === Password::ResetLinkSent ? back()->with('status', __($status)) : back()->withErrors(['email' => __($status)]);
    }

    public function reset(string $token, Request $request)
    {
        return view('auth.reset-password', ['token' => $token, 'email' => $request->email]);
    }

    public function updatePassword(Request $request)
    {
        $request->validate(['token' => 'required', 'email' => 'required|email', 'password' => ['required', 'confirmed', PasswordRule::min(8)]]);
        $status = Password::reset($request->only('email', 'password', 'password_confirmation', 'token'), fn (User $u, string $p) => $u->forceFill(['password' => $p])->save());

        return $status === Password::PasswordReset ? redirect()->route('login')->with('status', __($status)) : back()->withErrors(['email' => __($status)]);
    }
}
