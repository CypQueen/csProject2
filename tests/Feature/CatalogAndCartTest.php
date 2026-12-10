<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Product;
use App\Models\SellerProfile;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class CatalogAndCartTest extends TestCase
{
    use RefreshDatabase;

    public function test_seller_creates_translated_product_with_validated_image(): void
    {
        Storage::fake('public');
        $seller = $this->seller();
        $category = $this->category();
        $response = $this->actingAs($seller)->post(route('seller.products.store'), ['category_id' => $category->id, 'slug' => 'woven-basket', 'price' => '75.50', 'quantity' => 9, 'is_available' => 1, 'name_ar' => 'سلة منسوجة', 'name_en' => 'Woven basket', 'description_ar' => 'وصف', 'images' => [UploadedFile::fake()->createWithContent('basket.png', base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNk+A8AAQUBAScY42YAAAAASUVORK5CYII='))]]);
        $response->assertRedirect(route('seller.products.index'));
        $product = Product::whereSlug('woven-basket')->firstOrFail();
        $this->assertSame($seller->id, $product->seller_id);
        $this->assertSame('Woven basket', $product->translated('name', 'en'));
        Storage::disk('public')->assertExists($product->images->first()->path);
    }

    public function test_product_validation_rejects_invalid_price_and_image(): void
    {
        Storage::fake('public');
        $seller = $this->seller();
        $this->actingAs($seller)->post(route('seller.products.store'), ['category_id' => $this->category()->id, 'slug' => 'bad', 'price' => '-1', 'quantity' => 1, 'name_ar' => 'منتج', 'images' => [UploadedFile::fake()->create('script.svg', 20, 'image/svg+xml')]])->assertSessionHasErrors(['price', 'images.0']);
        $this->assertDatabaseMissing('products', ['slug' => 'bad']);
    }

    public function test_product_slug_is_generated_server_side_and_hidden_from_form(): void
    {
        $seller = $this->seller();
        $category = $this->category();

        $this->actingAs($seller)->get(route('seller.products.create'))
            ->assertOk()
            ->assertDontSee('name="slug"', false);

        $this->actingAs($seller)->post(route('seller.products.store'), [
            'category_id' => $category->id,
            'slug' => 'client-controlled-slug',
            'price' => '25.00',
            'quantity' => 2,
            'is_available' => 1,
            'name_ar' => 'هدية يدوية',
            'name_en' => 'Handmade Gift',
        ])->assertRedirect(route('seller.products.index'));

        $this->assertDatabaseHas('products', ['slug' => 'handmade-gift']);
        $this->assertDatabaseMissing('products', ['slug' => 'client-controlled-slug']);
    }

    public function test_seller_can_add_primary_and_multiple_additional_product_images(): void
    {
        Storage::fake('public');
        $seller = $this->seller();
        $category = $this->category();

        $this->actingAs($seller)->post(route('seller.products.store'), [
            'category_id' => $category->id,
            'slug' => 'multi-image-product',
            'price' => '90.00',
            'quantity' => 5,
            'is_available' => 1,
            'name_ar' => 'منتج متعدد الصور',
            'name_en' => 'Multi Image Product',
            'primary_image' => UploadedFile::fake()->createWithContent('primary.png', base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNk+A8AAQUBAScY42YAAAAASUVORK5CYII=')),
            'additional_images' => [
                UploadedFile::fake()->createWithContent('detail.png', base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNk+A8AAQUBAScY42YAAAAASUVORK5CYII=')),
                UploadedFile::fake()->createWithContent('other.png', base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNk+A8AAQUBAScY42YAAAAASUVORK5CYII=')),
            ],
        ])->assertRedirect(route('seller.products.index'));

        $product = Product::whereSlug('multi-image-product')->firstOrFail();
        $this->assertCount(3, $product->images);
        $this->assertSame(1, $product->images()->where('is_primary', true)->count());
        $this->assertStringEndsWith('.png', $product->primaryImage->path);
        $product->images->each(fn ($image) => Storage::disk('public')->assertExists($image->path));
    }

    public function test_seller_can_use_primary_and_additional_image_urls(): void
    {
        $seller = $this->seller();
        $category = $this->category();

        $this->actingAs($seller)->post(route('seller.products.store'), [
            'category_id' => $category->id,
            'slug' => 'linked-images-product',
            'price' => '45.00',
            'quantity' => 3,
            'is_available' => 1,
            'name_ar' => 'منتج بصور مرتبطة',
            'name_en' => 'Linked Images Product',
            'primary_image_url' => 'https://images.example.com/primary.jpg',
            'additional_image_urls' => [
                'https://images.example.com/detail-1.png',
                'https://images.example.com/detail-2.webp',
            ],
        ])->assertRedirect(route('seller.products.index'));

        $product = Product::whereSlug('linked-images-product')->firstOrFail();
        $this->assertCount(3, $product->images);
        $this->assertSame('https://images.example.com/primary.jpg', $product->primaryImage->url);
        $this->assertTrue($product->primaryImage->isExternal());
        $this->assertSame(1, $product->images()->where('is_primary', true)->count());
    }

    public function test_customer_can_add_update_remove_and_clear_cart_with_stock_limits(): void
    {
        $customer = User::factory()->customer()->create();
        $product = $this->product(4);
        $this->actingAs($customer)->post(route('cart.store', $product), ['quantity' => 2])->assertSessionHasNoErrors();
        $item = $customer->cartItems()->firstOrFail();
        $this->put(route('cart.update', $item), ['quantity' => 5])->assertSessionHasErrors('quantity');
        $this->put(route('cart.update', $item), ['quantity' => 3])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('cart_items', ['id' => $item->id, 'quantity' => 3]);
        $this->delete(route('cart.destroy', $item));
        $this->assertDatabaseCount('cart_items', 0);
    }

    public function test_add_to_cart_returns_updated_count_for_json_requests(): void
    {
        $customer = User::factory()->customer()->create();
        $product = $this->product(4);

        $this->actingAs($customer)->postJson(route('cart.store', $product), ['quantity' => 2])
            ->assertOk()
            ->assertJson(['cart_count' => 2, 'message' => __('messages.added_to_cart')]);

        $this->postJson(route('cart.store', $product), ['quantity' => 1])
            ->assertOk()
            ->assertJson(['cart_count' => 3]);
    }

    public function test_admin_can_create_bilingual_category_and_prevent_unsafe_delete(): void
    {
        $admin = User::factory()->admin()->create();
        $this->actingAs($admin)->post(route('admin.categories.store'), ['slug' => 'gifts', 'sort_order' => 1, 'is_active' => 1, 'name_ar' => 'هدايا', 'name_en' => 'Gifts'])->assertRedirect(route('admin.categories.index'));
        $category = Category::whereSlug('gifts')->firstOrFail();
        $this->assertSame('Gifts', $category->translated('name', 'en'));
        $this->product(2, $category);
        $this->delete(route('admin.categories.destroy', $category))->assertSessionHasErrors('category');
    }

    private function seller(): User
    {
        $u = User::factory()->seller()->create();
        $p = SellerProfile::create(['user_id' => $u->id, 'slug' => 'store-'.$u->id, 'business_type' => 'craft', 'is_active' => true]);
        $p->translations()->create(['locale' => 'ar', 'name' => 'متجر']);

        return $u;
    }

    private function category(): Category
    {
        $c = Category::factory()->create(['is_active' => true]);
        $c->translations()->create(['locale' => 'ar', 'name' => 'تصنيف']);

        return $c;
    }

    private function product(int $stock, ?Category $category = null): Product
    {
        $seller = $this->seller();
        $p = Product::factory()->create(['seller_id' => $seller, 'category_id' => $category ?? $this->category(), 'quantity' => $stock]);
        $p->translations()->create(['locale' => 'ar', 'name' => 'منتج']);

        return $p;
    }
}
