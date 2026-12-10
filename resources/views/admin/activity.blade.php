@extends('layouts.app')
@section('title', __('features.activity_log'))
@section('content')
<section class="container page-head">
    <div class="dashboard-grid">
        <x-dashboard-nav area="admin"/>
        <div>
            <div class="page-title-row"><div><h1>{{ __('features.activity_log') }}</h1><p>{{ __('dashboard.recent_activity') }}</p></div></div>
            <div class="table-wrap">
                <table class="data-table">
                    <thead><tr><th>{{ __('features.action') }}</th><th>{{ __('features.actor') }}</th><th>{{ __('messages.details') }}</th><th>{{ __('messages.created_at') }}</th></tr></thead>
                    <tbody>
                    @forelse($logs as $log)
                        <tr>
                            <td><span class="activity-action"><span class="dashboard-list-icon"><x-icon :name="$log->icon"/></span><strong>{{ $log->translated_action }}</strong></span></td>
                            <td>{{ $log->user?->name ?? __('activity.system') }}</td>
                            <td>{{ $log->translated_details }}</td>
                            <td><time datetime="{{ $log->created_at->toIso8601String() }}">{{ $log->created_at->translatedFormat('Y-m-d H:i') }}</time></td>
                        </tr>
                    @empty
                        <tr><td colspan="4">{{ __('messages.no_results') }}</td></tr>
                    @endforelse
                    </tbody>
                </table>
            </div>
            <div class="mt-6">{{ $logs->links() }}</div>
        </div>
    </div>
</section>
@endsection
