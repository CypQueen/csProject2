<?php

namespace Tests\Feature;

use App\Models\User;
use App\Models\BusinessType;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AuthenticationTest extends TestCase
{
    use RefreshDatabase;

    public function test_home_and_arabic_default_work(): void
    {
        $this->get('/')->assertOk()->assertSee('lang="ar"', false)->assertSee('dir="rtl"', false);
    }

    public function test_homepage_hero_is_localized_and_uses_the_interactive_marketplace_scene(): void
    {
        $this->get('/')
            ->assertOk()
            ->assertSee('من بيوت المبدعين إلى بيتك')
            ->assertSee('data-hero-scene', false)
            ->assertSee('dir="rtl"', false)
            ->assertDontSee('<video', false);

        $this->withSession(['locale' => 'en'])->get('/')
            ->assertOk()
            ->assertSee('From makers’ homes to yours')
            ->assertSee('lang="en"', false)
            ->assertSee('dir="ltr"', false);
    }

    public function test_customer_can_register_login_and_logout(): void
    {
        $this->post('/register', ['name' => 'Customer', 'email' => 'c@example.com', 'password' => 'Password123!', 'password_confirmation' => 'Password123!', 'account_type' => 'customer'])->assertRedirect(route('customer.dashboard'));
        $this->assertAuthenticated();
        $this->post('/logout')->assertRedirect('/');
        $this->assertGuest();
        $this->post('/login', ['email' => 'c@example.com', 'password' => 'Password123!'])->assertRedirect(route('customer.dashboard'));
    }

    public function test_seller_registration_creates_translated_store(): void
    {
        $this->post('/register', ['name' => 'Seller', 'email' => 's@example.com', 'password' => 'Password123!', 'password_confirmation' => 'Password123!', 'account_type' => 'seller', 'store_name_ar' => 'متجر', 'store_name_en' => 'Store', 'business_type' => 'Crafts'])->assertRedirect(route('seller.dashboard'));
        $seller = User::whereEmail('s@example.com')->firstOrFail();
        $this->assertSame('seller', $seller->role->value);
        $this->assertSame('متجر', $seller->sellerProfile->translated('name', 'ar'));
    }

    public function test_seller_selects_an_admin_business_type_or_submits_one_for_review(): void
    {
        $type = BusinessType::create(['slug' => 'crafts', 'is_active' => true, 'sort_order' => 1]);
        $type->translations()->createMany([['locale' => 'ar', 'name' => 'حرف'], ['locale' => 'en', 'name' => 'Crafts']]);

        $this->post('/register', ['name'=>'Selected Seller','email'=>'selected@example.com','password'=>'Password123!','password_confirmation'=>'Password123!','account_type'=>'seller','store_name_ar'=>'متجر مختار','business_type_id'=>$type->id])->assertRedirect(route('seller.dashboard'));
        $selected = User::whereEmail('selected@example.com')->firstOrFail()->sellerProfile;
        $this->assertSame($type->id, $selected->business_type_id);
        $this->assertNull($selected->business_type_request_status);

        $this->post('/logout');
        $this->post('/register', ['name'=>'Suggested Seller','email'=>'suggested@example.com','password'=>'Password123!','password_confirmation'=>'Password123!','account_type'=>'seller','store_name_ar'=>'متجر مقترح','requested_business_type'=>'فن الزجاج'])->assertRedirect(route('seller.dashboard'));
        $suggested = User::whereEmail('suggested@example.com')->firstOrFail()->sellerProfile;
        $this->assertSame('pending', $suggested->business_type_request_status);

        $admin = User::factory()->admin()->create();
        $this->actingAs($admin)->get(route('admin.business-types.index'))->assertOk();
        $this->actingAs($admin)->patch(route('admin.business-types.review', $suggested), ['decision'=>'approved'])->assertRedirect();
        $this->assertSame('approved', $suggested->fresh()->business_type_request_status);
        $this->assertNotNull($suggested->fresh()->business_type_id);
    }

    public function test_public_registration_cannot_create_admin(): void
    {
        $this->post('/register', ['name' => 'Bad', 'email' => 'bad@example.com', 'password' => 'Password123!', 'password_confirmation' => 'Password123!', 'account_type' => 'admin'])->assertSessionHasErrors('account_type');
        $this->assertDatabaseMissing('users', ['email' => 'bad@example.com']);
    }

    public function test_invalid_login_and_inactive_account_are_rejected(): void
    {
        $this->post('/login', ['email' => 'none@example.com', 'password' => 'wrong'])->assertSessionHasErrors('email');
        $u = User::factory()->inactive()->create(['email' => 'off@example.com']);
        $this->post('/login', ['email' => $u->email, 'password' => 'password'])->assertSessionHasErrors('email');
        $this->assertGuest();
    }

    public function test_validation_warnings_follow_the_active_language(): void
    {
        $this->post('/register', [])->assertSessionHasErrors([
            'email' => 'حقل البريد الإلكتروني مطلوب.',
        ]);

        $this->withSession(['locale' => 'en'])->post('/register', [])->assertSessionHasErrors([
            'email' => 'The email address field is required.',
        ]);
    }

    public function test_error_alert_uses_translated_accessible_design(): void
    {
        $response = $this->from('/login')->post('/login', ['email' => 'missing@example.com', 'password' => 'wrong']);
        $response->assertRedirect('/login');
        $this->get('/login')->assertOk()->assertSee('تعذّر إكمال العملية')->assertSee('role="alert"', false)->assertSee('data-alert-close', false);
    }
}
