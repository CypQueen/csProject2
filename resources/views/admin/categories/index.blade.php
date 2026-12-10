@extends('layouts.app')
@section('title',__('messages.categories'))
@section('content')
<section class="container page-head"><div class="dashboard-grid"><x-dashboard-nav area="admin"/><div class="min-w-0">
    <div class="flex flex-wrap items-end justify-between gap-4"><div><span class="dashboard-eyebrow"><x-icon name="grid" size="4"/>{{ __('navigation.category_management') }}</span><h1 class="section-title mt-2">{{ __('messages.categories') }}</h1></div><a class="btn-primary" href="{{ route('admin.categories.create') }}"><x-icon name="plus" size="4"/>{{ __('messages.create') }}</a></div>
    <div class="table-wrap mt-6"><table class="data-table category-admin-table"><thead><tr><th>{{ __('messages.image') }}</th><th>{{ __('messages.name') }}</th><th>{{ __('messages.slug') }}</th><th>{{ __('messages.products_count') }}</th><th>{{ __('messages.sort_order') }}</th><th>{{ __('messages.status') }}</th><th>{{ __('messages.actions') }}</th></tr></thead><tbody>
    @forelse($categories as $category)<tr>
        <td><span class="category-table-image">@if($category->display_image_url)<img src="{{ $category->display_image_url }}" alt="{{ $category->translated('name') }}" loading="lazy" data-fallback-image>@else<x-icon name="image" size="7"/>@endif</span></td>
        <td><strong>{{ $category->translated('name') }}</strong><small class="category-table-secondary">{{ $category->translation(app()->getLocale()==='ar'?'en':'ar')?->name }}</small></td>
        <td><code>{{ $category->slug }}</code></td><td>{{ $category->products_count }}</td><td>{{ $category->sort_order }}</td>
        <td><span class="{{ $category->is_active?'badge-success':'badge' }}">{{ $category->is_active?__('messages.active'):__('messages.inactive') }}</span></td>
        <td><div class="flex gap-2"><x-action-icon :href="route('admin.categories.edit',$category)" icon="edit" :label="__('messages.edit')"/><form method="POST" action="{{ route('admin.categories.destroy',$category) }}" onsubmit="return confirm('{{ __('features.confirm_delete') }}')">@csrf @method('DELETE')<x-action-icon icon="trash" variant="danger" :label="__('messages.delete')" type="submit"/></form></div></td>
    </tr>@empty<tr><td colspan="7"><x-dashboard-empty/></td></tr>@endforelse
    </tbody></table></div><div class="mt-6">{{ $categories->links() }}</div>
</div></div></section>
@endsection
