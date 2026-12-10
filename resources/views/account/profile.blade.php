@extends('layouts.app') @section('title', __('messages.profile')) @section('content')<section class="container page-head">
    <div class="flex flex-wrap items-end justify-between gap-4">
        <h1 class="section-title">{{ __('messages.profile') }}</h1>
        @if (auth()->user()->role->value === 'customer')
            <a class="btn-secondary" href="{{ route('customer.addresses.index') }}">{{ __('features.addresses') }}</a>
        @endif
    </div>
    <div class="mt-8 grid gap-6 lg:grid-cols-2">
        <form class="card form-grid p-6" method="POST" action="{{ route('profile.update') }}">@csrf
            @method('PUT')<label><span class="label">{{ __('messages.name') }}</span><input class="field"
                    name="name" value="{{ auth()->user()->name }}" required></label><label><span
                    class="label">{{ __('messages.email') }}</span><input class="field" type="email" name="email"
                    value="{{ auth()->user()->email }}" required></label><label><span
                    class="label">{{ __('messages.phone') }}</span><input class="field" name="phone"
                    value="{{ auth()->user()->phone }}"></label><label><span
                    class="label">{{ __('messages.language') }}</span><select class="field" name="locale">
                    <option value="ar" @selected(auth()->user()->locale === 'ar')>{{ __('features.arabic') }}</option>
                    <option value="en" @selected(auth()->user()->locale === 'en')>{{ __('features.english') }}</option>
                </select></label><label><span class="label">{{ __('messages.theme') }}</span><select class="field"
                    name="theme">
                    <option value="system" @selected(auth()->user()->theme === 'system')>{{ __('messages.system') }}</option>
                    <option value="light" @selected(auth()->user()->theme === 'light')>{{ __('messages.light') }}</option>
                    <option value="dark" @selected(auth()->user()->theme === 'dark')>{{ __('messages.dark') }}</option>
                </select></label><button class="btn-primary">{{ __('messages.save') }}</button></form>
        <form class="card form-grid p-6" method="POST" action="{{ route('profile.password') }}">@csrf
            @method('PUT')<h2 class="text-xl font-black">{{ __('messages.password') }}</h2><label><span
                    class="label">{{ __('messages.current_password') }}</span><input class="field" type="password"
                    name="current_password" required></label><label><span
                    class="label">{{ __('messages.new_password') }}</span><input class="field" type="password"
                    name="password" required></label><label><span
                    class="label">{{ __('messages.password_confirmation') }}</span><input class="field"
                    type="password" name="password_confirmation" required></label><button
                class="btn-primary">{{ __('messages.save') }}</button></form>
    </div>
</section>@endsection
