@extends('layouts.app')
@section('title', $category->exists ? __('messages.edit') : __('messages.create'))
@section('content')
<section class="container page-head">
    <div class="dashboard-grid">
        <x-dashboard-nav area="admin"/>
        <form class="category-form" enctype="multipart/form-data" method="POST" action="{{ $category->exists ? route('admin.categories.update',$category) : route('admin.categories.store') }}" data-category-image-form>
            @csrf
            @if($category->exists) @method('PUT') @endif

            <header class="category-form-header">
                <div>
                    <span class="dashboard-eyebrow"><x-icon name="grid" size="4"/>{{ __('messages.categories') }}</span>
                    <h1>{{ $category->exists ? __('category_ui.edit_title') : __('category_ui.create_title') }}</h1>
                    <p>{{ __('category_ui.form_description') }}</p>
                </div>
                <a class="btn-secondary" href="{{ route('admin.categories.index') }}"><x-icon name="arrow" size="4"/>{{ __('messages.back') }}</a>
            </header>

            <div class="category-form-layout">
                <div class="category-form-fields">
                    <section class="category-form-card">
                        <div class="category-card-heading"><span><x-icon name="info"/></span><div><h2>{{ __('category_ui.basic_information') }}</h2><p>{{ __('category_ui.basic_information_hint') }}</p></div></div>
                        <div class="form-grid sm:grid-cols-2">
                            <label><span class="label">{{ __('messages.arabic_name') }}</span><input class="field" name="name_ar" value="{{ old('name_ar',$category->translation('ar')?->name) }}" required></label>
                            <label><span class="label">{{ __('messages.english_name') }}</span><input class="field" name="name_en" value="{{ old('name_en',$category->translation('en')?->name) }}"></label>
                            <label><span class="label">{{ __('messages.slug') }}</span><input class="field" name="slug" value="{{ old('slug',$category->slug) }}" required dir="ltr"></label>
                            <label><span class="label">{{ __('messages.sort_order') }}</span><input class="field" type="number" min="0" name="sort_order" value="{{ old('sort_order',$category->sort_order??0) }}"></label>
                            <label class="sm:col-span-2"><span class="label">{{ __('messages.arabic_description') }}</span><textarea class="field" rows="4" name="description_ar">{{ old('description_ar',$category->translation('ar')?->description) }}</textarea></label>
                            <label class="sm:col-span-2"><span class="label">{{ __('messages.english_description') }}</span><textarea class="field" rows="4" name="description_en">{{ old('description_en',$category->translation('en')?->description) }}</textarea></label>
                        </div>
                    </section>

                    <section class="category-form-card category-image-card">
                        <div class="category-card-heading"><span><x-icon name="image"/></span><div><h2>{{ __('category_ui.category_image') }}</h2><p>{{ __('category_ui.category_image_hint') }}</p></div></div>
                        <div class="category-image-sources">
                            <label class="category-upload-zone" for="category_image_file">
                                <span class="category-upload-icon"><x-icon name="upload" size="7"/></span>
                                <strong>{{ __('category_ui.upload_title') }}</strong>
                                <small>{{ __('category_ui.upload_hint') }}</small>
                                <span class="category-upload-button">{{ __('category_ui.choose_file') }}</span>
                                <input id="category_image_file" type="file" name="image" accept="image/jpeg,image/png,image/webp" data-image-input data-preview-target="category-image-preview" data-exclusive-input="category_image_url">
                            </label>
                            <div class="category-source-divider"><span>{{ __('messages.or') }}</span></div>
                            <label class="category-url-field">
                                <span class="category-url-icon"><x-icon name="link"/></span>
                                <span class="label">{{ __('category_ui.image_url') }}</span>
                                <input id="category_image_url" class="field" type="url" name="image_url" value="{{ old('image_url',$category->image_url) }}" placeholder="https://example.com/category.webp" dir="ltr" data-image-url data-preview-target="category-image-preview" data-exclusive-input="category_image_file">
                                <small>{{ __('category_ui.url_hint') }}</small>
                            </label>
                        </div>
                        @if($category->display_image_url)
                            <label class="category-remove-image"><input type="checkbox" name="remove_image" value="1"><span><x-icon name="trash" size="4"/>{{ __('category_ui.remove_image') }}</span></label>
                        @endif
                    </section>

                    <section class="category-form-card category-publish-card">
                        <div class="category-card-heading"><span><x-icon name="check"/></span><div><h2>{{ __('category_ui.visibility') }}</h2><p>{{ __('category_ui.visibility_hint') }}</p></div></div>
                        <label class="category-status-toggle"><input type="checkbox" name="is_active" value="1" @checked(old('is_active',$category->exists?$category->is_active:true))><span></span><div><strong>{{ __('messages.active') }}</strong><small>{{ __('category_ui.active_hint') }}</small></div></label>
                    </section>
                </div>

                <aside class="category-preview-card">
                    <div class="category-preview-heading"><span>{{ __('category_ui.live_preview') }}</span><small>{{ __('category_ui.preview_hint') }}</small></div>
                    <div id="category-image-preview" class="category-image-preview">
                        @if($category->display_image_url)<span class="image-preview-item"><img src="{{ $category->display_image_url }}" alt="{{ $category->translated('name') }}" data-fallback-image></span>@else<span class="category-preview-placeholder"><x-icon name="image" size="12"/><small>{{ __('category_ui.no_image') }}</small></span>@endif
                    </div>
                    <div class="category-preview-copy"><strong data-category-preview-name data-placeholder="{{ __('category_ui.category_name_placeholder') }}">{{ old('name_ar',$category->translation('ar')?->name) ?: __('category_ui.category_name_placeholder') }}</strong><small>{{ __('category_ui.marketplace_preview') }}</small></div>
                </aside>
            </div>

            <footer class="category-form-actions"><a class="btn-secondary" href="{{ route('admin.categories.index') }}">{{ __('ui.cancel') }}</a><button class="btn-primary"><x-icon name="check" size="4"/>{{ __('messages.save') }}</button></footer>
        </form>
    </div>
</section>
@endsection
