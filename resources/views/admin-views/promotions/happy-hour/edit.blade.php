@extends('layouts.admin.app')

@section('title',translate('Update happy hour'))

@push('css_or_js')
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <link href="{{ asset('public/assets/admin/css/third-party-setup.css') }}?v={{ @filemtime(public_path('assets/admin/css/third-party-setup.css')) }}" rel="stylesheet">
    @include('admin-views.promotions.happy-hour.partials._schedule_styles')
@endpush

@section('content')
    <div class="content container-fluid tps">
        <div class="page-header">
            <h1 class="page-header-title">
                <span class="page-header-icon"><i class="tio-time"></i></span>
                <span>{{translate('Update happy hour')}}</span>
            </h1>
        </div>

        <form action="{{route('admin.happy-hour.update',$happyHour->id)}}" method="post" enctype="multipart/form-data" id="happy-hour-form">
            @csrf
            <div class="row g-3">
                @include('admin-views.promotions.happy-hour.partials._form_body', ['happyHour' => $happyHour])

                <div class="col-12 tps-actions--sticky">
                    <div class="tps-card">
                        <div class="tps-card__foot">
                            <a href="{{route('admin.happy-hour.list')}}" class="btn btn--reset min-w-120px"><i class="tio-arrow-backward"></i> {{ translate('Back') }}</a>
                            <button type="reset" class="btn btn--reset min-w-120px"><i class="tio-refresh"></i> {{ translate('Reset') }}</button>
                            <button type="submit" class="btn btn--primary min-w-120px"><i class="tio-save"></i> {{ translate('Update') }}</button>
                        </div>
                    </div>
                </div>
            </div>
        </form>
    </div>

    @include('admin-views.promotions.happy-hour.partials._schedule_modals')
@endsection

@push('script_2')
    @php($customState = collect($happyHour->custom_days ?? [])->map(fn ($day, $i) => ['date' => $day, 'time' => substr($happyHour->custom_times[$i] ?? '', 0, 5)])->values()->all())
    <script>
        const initialState = {
            duration_type: '{{ $happyHour->duration_type }}',
            weekly_days: {!! json_encode($happyHour->weekly_days ?? []) !!},
            is_permanent: {{ $happyHour->is_permanent ? 'true' : 'false' }},
            start_date: '{{ $happyHour->start_date ? $happyHour->start_date->format('Y-m-d') : '' }}',
            end_date: '{{ $happyHour->end_date ? $happyHour->end_date->format('Y-m-d') : '' }}',
            start_time: '{{ $happyHour->start_time ? substr($happyHour->start_time, 0, 5) : '' }}',
            custom_days: {!! json_encode($customState) !!},
        };
        const formUrl = '{{ route('admin.happy-hour.update', $happyHour->id) }}';
        const redirectUrl = '{{ route('admin.happy-hour.list') }}';
        const successMessage = '{{ translate('Updated successfully') }}';
    </script>
    @include('admin-views.promotions.happy-hour.partials._schedule_scripts')
    @include('admin-views.promotions.happy-hour.partials._overlap_alert')
    @include('admin-views.promotions.happy-hour.partials._form_scripts')
@endpush
