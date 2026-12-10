<?php

namespace Tests\Feature;

use App\Models\SellerProfile;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class StoreMediaTest extends TestCase
{
    use RefreshDatabase;

    public function test_seller_can_save_external_logo_and_cover_and_public_store_renders_them(): void
    {
        [$seller, $store] = $this->sellerStore();
        $logo = 'https://images.example.com/store-logo.webp';
        $cover = 'https://images.example.com/store-cover.webp';

        $this->actingAs($seller)->put(route('seller.store.update'), $this->payload([
            'logo_url' => $logo, 'cover_url' => $cover,
        ]))->assertRedirect();

        $store->refresh();
        $this->assertSame($logo, $store->display_logo_url);
        $this->assertSame($cover, $store->display_cover_url);
        $this->get(route('stores.show', $store))->assertOk()->assertSee($logo, false)->assertSee($cover, false);
    }

    public function test_uploaded_logo_replaces_external_logo(): void
    {
        Storage::fake('public');
        [$seller, $store] = $this->sellerStore(['logo_url' => 'https://images.example.com/old.webp']);

        $this->actingAs($seller)->put(route('seller.store.update'), $this->payload([
            'logo' => $this->fakeImage('logo.png'),
        ]))->assertRedirect();

        $store->refresh();
        $this->assertNull($store->logo_url);
        Storage::disk('public')->assertExists($store->logo_path);
    }

    public function test_store_media_file_and_url_are_mutually_exclusive(): void
    {
        [$seller] = $this->sellerStore();

        $this->actingAs($seller)->put(route('seller.store.update'), $this->payload([
            'cover' => $this->fakeImage('cover.png'),
            'cover_url' => 'https://images.example.com/cover.webp',
        ]))->assertSessionHasErrors(['cover', 'cover_url']);
    }

    private function sellerStore(array $attributes = []): array
    {
        $seller = User::factory()->seller()->create();
        $store = SellerProfile::create(array_merge(['user_id'=>$seller->id, 'slug'=>'store-'.$seller->id, 'business_type'=>'crafts', 'is_active'=>true, 'approval_status'=>'approved'], $attributes));
        $store->translations()->create(['locale'=>'ar', 'name'=>'متجر تجريبي', 'description'=>'وصف المتجر']);

        return [$seller, $store];
    }

    private function payload(array $extra = []): array
    {
        return array_merge(['slug'=>'updated-store', 'business_type'=>'crafts', 'city'=>'Riyadh', 'region'=>'Riyadh', 'name_ar'=>'متجر تجريبي', 'description_ar'=>'وصف المتجر'], $extra);
    }

    private function fakeImage(string $name): UploadedFile
    {
        return UploadedFile::fake()->createWithContent($name, base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNk+A8AAQUBAScY42YAAAAASUVORK5CYII='));
    }
}
