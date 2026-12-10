<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class CategoryImageTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_can_use_an_external_category_image_and_it_is_rendered(): void
    {
        $admin = User::factory()->admin()->create();
        $url = 'https://images.example.com/gifts.webp';

        $this->actingAs($admin)->post(route('admin.categories.store'), [
            'slug'=>'gifts','sort_order'=>1,'is_active'=>1,'name_ar'=>'الهدايا','name_en'=>'Gifts','image_url'=>$url,
        ])->assertRedirect(route('admin.categories.index'));

        $category = Category::where('slug', 'gifts')->firstOrFail();
        $this->assertSame($url, $category->display_image_url);
        $this->get(route('admin.categories.index'))->assertOk()->assertSee($url, false);
    }

    public function test_uploaded_category_image_replaces_external_url(): void
    {
        Storage::fake('public');
        $admin = User::factory()->admin()->create();
        $category = Category::factory()->create(['image_url'=>'https://images.example.com/old.webp']);
        $category->translations()->create(['locale'=>'ar','name'=>'تصنيف']);
        $image = $this->fakeImage('category.png');

        $this->actingAs($admin)->put(route('admin.categories.update', $category), [
            'slug'=>$category->slug,'sort_order'=>1,'is_active'=>1,'name_ar'=>'تصنيف','image'=>$image,
        ])->assertRedirect(route('admin.categories.index'));

        $category->refresh();
        $this->assertNull($category->image_url);
        Storage::disk('public')->assertExists($category->image_path);
    }

    public function test_file_and_url_cannot_be_submitted_together(): void
    {
        $admin = User::factory()->admin()->create();
        $this->actingAs($admin)->post(route('admin.categories.store'), [
            'slug'=>'invalid-image','sort_order'=>1,'name_ar'=>'تصنيف','image_url'=>'https://example.com/a.webp','image'=>$this->fakeImage('a.png'),
        ])->assertSessionHasErrors(['image','image_url']);
    }

    private function fakeImage(string $name): UploadedFile
    {
        return UploadedFile::fake()->createWithContent($name, base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNk+A8AAQUBAScY42YAAAAASUVORK5CYII='));
    }
}
