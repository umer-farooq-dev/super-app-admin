@extends('layouts.vendor.app')

@section('title',translate('Advertisement details'))

@section('advertisement')
active
@endsection
@if (isset($request_page_type))
@section('advertisement_request')
@else
@section('advertisement_list')
@endif
active
@endsection

@push('css_or_js')
    <link rel="stylesheet" href="{{ asset('public/assets/admin/css/third-party-setup.css') }}?v={{ @filemtime(public_path('assets/admin/css/third-party-setup.css')) }}">
    <link rel="stylesheet" href="{{ asset('public/assets/admin/css/view-pages/advertisement-details.css') }}?v={{ @filemtime(public_path('assets/admin/css/view-pages/advertisement-details.css')) }}">
@endpush

@php($is_provider_context = in_array(\App\CentralLogics\Helpers::get_store_data()?->module?->module_type, ['rental', 'service'], true))
@php($ad_type_labels = [
    'store_promotion' => $is_provider_context ? translate('Provider promotion') : translate('messages.store_promotion'),
    'video_promotion' => translate('Video promotion'),
])
@php($status_labels = [
    'running' => translate('Running'),
    'approved' => translate('Approved'),
    'paused' => translate('messages.paused'),
    'denied' => translate('Denied'),
    'expired' => translate('Expired'),
    'pending' => translate('Pending'),
])
@php($status_key = match (true) {
    $advertisement->status === 'approved' && $advertisement->active == 1 => 'running',
    $advertisement->status === 'approved' && $advertisement->active == 2 => 'approved',
    $advertisement->status === 'paused' && $advertisement->active == 1 => 'paused',
    in_array($advertisement->status, ['denied', 'expired'], true) => $advertisement->status,
    $advertisement->active == 0 => 'expired',
    default => $advertisement->status,
})
@php($status_tones = [
    'running' => 'badge-soft-primary',
    'approved' => 'badge-soft-success',
    'paused' => 'badge-soft-warning',
    'denied' => 'badge-soft-danger',
    'expired' => 'badge-soft-secondary',
])
@php($status_badge = '<span class="badge rounded-pill px-2 ' . ($status_tones[$status_key] ?? 'badge-soft-info') . '">' . e($status_labels[$status_key] ?? $advertisement->status) . '</span>')
@php($lang_values = $advertisement->translations->groupBy('locale')->map(fn ($rows) => $rows->pluck('value', 'key')))
@php($total_days = $advertisement->start_date && $advertisement->end_date
    ? (int) \Carbon\Carbon::parse($advertisement->start_date)->startOfDay()->diffInDays(\Carbon\Carbon::parse($advertisement->end_date)->startOfDay()) + 1
    : null)
@php($nav_params = $request_page_type ? ['request_page_type' => $request_page_type] : [])
@php($note = $advertisement->status === 'denied' ? $advertisement->cancellation_note : ($advertisement->status === 'paused' ? $advertisement->pause_note : null))

@section('content')
<div class="content container-fluid tps advd">
    <div class="page-header">
        <div class="advd-head">
            <div class="advd-head__main">
                <h1 class="page-header-title">
                    <span class="page-header-icon"><img src="{{ asset('public/assets/admin/img/outline/advertisement.svg') }}" alt=""></span>
                    <span>{{ translate('Advertisement ID') }} #{{ $advertisement->id }}</span>
                </h1>
                <p class="advd-head__meta">
                    {!! $status_badge !!}
                    <span>&middot;</span>
                    <span>{{ translate('Advertisement placed') }}: <strong>{{ \App\CentralLogics\Helpers::time_date_format($advertisement->created_at) }}</strong></span>
                </p>
            </div>

            <div class="advd-head__actions">
                <div class="advd-nav">
                    <a class="advd-nav__btn {{ $previousId ? '' : 'is-disabled' }}"
                       href="{{ $previousId ? route('vendor.advertisement.show', array_merge([$previousId], $nav_params)) : 'javascript:' }}"
                       title="{{ translate('Previous advertisement') }}" aria-label="{{ translate('Previous advertisement') }}"
                       @unless($previousId) aria-disabled="true" tabindex="-1" @endunless>
                        <i class="tio-chevron-left"></i>
                    </a>
                    <a class="advd-nav__btn {{ $nextId ? '' : 'is-disabled' }}"
                       href="{{ $nextId ? route('vendor.advertisement.show', array_merge([$nextId], $nav_params)) : 'javascript:' }}"
                       title="{{ translate('Next advertisement') }}" aria-label="{{ translate('Next advertisement') }}"
                       @unless($nextId) aria-disabled="true" tabindex="-1" @endunless>
                        <i class="tio-chevron-right"></i>
                    </a>
                </div>

                <a href="#" class="btn btn--primary h--40px px-3 new-dynamic-submit-model"
                   id="data-edit-{{ $advertisement->id }}"
                   data-id="data-edit-{{ $advertisement->id }}"
                   data-title="{{ translate('Do you want to edit?') }}"
                   data-text="<p>{{ translate('Editing a running ad sends it back for admin approval before it resumes.') }}</p>"
                   data-image="{{ asset('public/assets/admin/img/modal/package-status-disable.png') }}"
                   data-type="resume"
                   data-btn_class="btn-primary"
                   data-success_btn_text="{{ translate('Yes, edit') }}">
                    <i class="tio-edit"></i>
                    <span>{{ translate('Edit advertisement') }}</span>
                </a>
            </div>
        </div>
    </div>

    <form id="data-edit-{{ $advertisement->id }}_form" class="d-none" method="get"
          action="{{ route('vendor.advertisement.edit', [$advertisement->id, 'request_page_type' => isset($request_page_type)]) }}">
    </form>

    @if ($note)
        <div class="tps-note {{ $advertisement->status === 'denied' ? 'tps-note--danger' : 'tps-note--warn' }} advd-note">
            <i class="{{ $advertisement->status === 'denied' ? 'tio-clear-circle-outlined' : 'tio-pause-circle' }}"></i>
            <div>
                <strong>{{ $advertisement->status === 'denied' ? translate('Cancellation note') : translate('Pause note') }}</strong>
                <p>{{ $note }}</p>
            </div>
        </div>
    @endif

    <div class="row g-3">
        <div class="col-xl-8">
            <div class="tps-card h-100">
                <div class="tps-card__head">
                    <span class="tps-card__brand"><i class="tio-document-text-outlined"></i></span>
                    <div class="tps-card__titles">
                        <h2 class="tps-card__title">{{ translate('Advertisement details') }}</h2>
                        <p class="tps-card__subtitle">{{ $ad_type_labels[$advertisement->add_type] ?? $advertisement->add_type }}</p>
                    </div>
                </div>
                <div class="tps-card__body">
                    @if ($language)
                        <div class="js-nav-scroller hs-nav-scroller-horizontal">
                            <ul class="nav nav-tabs mb-3 border-0">
                                <li class="nav-item">
                                    <a class="nav-link lang_link active" href="#" id="default-link">{{ translate('Default') }}</a>
                                </li>
                                @foreach ($language as $lang)
                                    <li class="nav-item">
                                        <a class="nav-link lang_link" href="#" id="{{ $lang }}-link">{{ $language_labels[$lang] }}</a>
                                    </li>
                                @endforeach
                            </ul>
                        </div>
                    @endif

                    <div class="lang_form" id="default-form">
                        <div class="advd-copy">
                            <p class="advd-copy__label">{{ translate('Title') }}</p>
                            <p class="advd-copy__text advd-copy__text--title">{{ $advertisement->getRawOriginal('title') }}</p>
                        </div>
                        <div class="advd-copy">
                            <p class="advd-copy__label">{{ translate('Description') }}</p>
                            <p class="advd-copy__text">{{ $advertisement->getRawOriginal('description') }}</p>
                        </div>
                    </div>

                    @foreach ($language ?? [] as $lang)
                        @php($title_value = $lang_values[$lang]['title'] ?? null)
                        @php($description_value = $lang_values[$lang]['description'] ?? null)
                        <div class="d-none lang_form" id="{{ $lang }}-form">
                            <div class="advd-copy">
                                <p class="advd-copy__label">{{ translate('Title') }}</p>
                                <p class="advd-copy__text advd-copy__text--title {{ $title_value ? '' : 'is-empty' }}">{{ $title_value ?: translate('Not set yet') }}</p>
                            </div>
                            <div class="advd-copy">
                                <p class="advd-copy__label">{{ translate('Description') }}</p>
                                <p class="advd-copy__text {{ $description_value ? '' : 'is-empty' }}">{{ $description_value ?: translate('Not set yet') }}</p>
                            </div>
                        </div>
                    @endforeach

                    <hr class="my-4">

                    @if ($advertisement->add_type === 'video_promotion')
                        <div class="advd-media advd-media--video">
                            <div>
                                <p class="advd-media__label">{{ translate('Video') }}</p>
                                <video src="{{ $advertisement->video_attachment_full_url }}" controls preload="metadata" class="advd-media__video"></video>
                            </div>
                        </div>
                    @else
                        <div class="advd-media">
                            <div>
                                <p class="advd-media__label">{{ translate('Profile image') }}</p>
                                <button type="button" class="advd-media__tile advd-media__tile--square" data-toggle="modal" data-target="#imagemodal_profile"
                                        aria-label="{{ translate('Profile image') }}">
                                    <img src="{{ $advertisement->profile_image_full_url }}" alt="">
                                    <span class="advd-media__zoom" aria-hidden="true"><i class="tio-zoom-in"></i></span>
                                </button>
                            </div>
                            <div>
                                <p class="advd-media__label">{{ translate('Cover image') }}</p>
                                <button type="button" class="advd-media__tile advd-media__tile--wide" data-toggle="modal" data-target="#imagemodal_cover"
                                        aria-label="{{ translate('Cover image') }}">
                                    <img src="{{ $advertisement->cover_image_full_url }}" alt="">
                                    <span class="advd-media__zoom" aria-hidden="true"><i class="tio-zoom-in"></i></span>
                                </button>
                            </div>
                        </div>
                    @endif
                </div>
            </div>
        </div>

        <div class="col-xl-4">
            <div class="tps-card h-100">
                <div class="tps-card__head">
                    <span class="tps-card__brand"><i class="tio-chart-bar-4"></i></span>
                    <div class="tps-card__titles">
                        <h2 class="tps-card__title">{{ translate('Advertisement status') }}</h2>
                    </div>
                </div>
                <div class="tps-card__body">
                    <dl class="advd-facts">
                        <div class="advd-facts__row">
                            <dt>{{ translate('Request verify status') }}</dt>
                            <dd>{!! $status_badge !!}</dd>
                        </div>
                        <div class="advd-facts__row">
                            <dt>{{ translate('Payment status') }}</dt>
                            <dd>
                                @if ($advertisement->is_paid == 1)
                                    <span class="advd-pay text-success">{{ translate('messages.paid') }}</span>
                                @else
                                    <span class="advd-pay text-danger">{{ translate('messages.unpaid') }}</span>
                                @endif
                            </dd>
                        </div>
                        <div class="advd-facts__row">
                            <dt>{{ translate('Advertisement type') }}</dt>
                            <dd>{{ $ad_type_labels[$advertisement->add_type] ?? $advertisement->add_type }}</dd>
                        </div>
                        <div class="advd-facts__row">
                            <dt>{{ translate('Duration') }}</dt>
                            <dd>
                                {{ \App\CentralLogics\Helpers::date_format($advertisement->start_date) }} - {{ \App\CentralLogics\Helpers::date_format($advertisement->end_date) }}
                                @if ($total_days)
                                    <small>{{ translate('Total days') }}: {{ $total_days }}</small>
                                @endif
                            </dd>
                        </div>
                        <div class="advd-facts__row">
                            <dt>{{ translate('Advertisement placed') }}</dt>
                            <dd>{{ \App\CentralLogics\Helpers::time_date_format($advertisement->created_at) }}</dd>
                        </div>
                    </dl>
                </div>
            </div>
        </div>
    </div>

    @if ($advertisement->add_type !== 'video_promotion')
        @foreach ([
            'imagemodal_profile' => [translate('Profile image'), $advertisement->profile_image_full_url],
            'imagemodal_cover' => [translate('Cover image'), $advertisement->cover_image_full_url],
        ] as $modal_id => [$modal_title, $modal_src])
            <div class="modal fade" id="{{ $modal_id }}" tabindex="-1" role="dialog" aria-labelledby="{{ $modal_id }}_title" aria-hidden="true">
                <div class="modal-dialog modal-dialog-centered">
                    <div class="modal-content">
                        <div class="modal-header modal-header--pro">
                            <span class="modal-header__icon" aria-hidden="true"><i class="tio-image"></i></span>
                            <h4 class="modal-title" id="{{ $modal_id }}_title">{{ $modal_title }}</h4>
                            <button type="button" class="close modal-header__close" data-dismiss="modal">
                                <span class="tio-clear" aria-hidden="true"></span><span class="sr-only">{{ translate('messages.Close') }}</span>
                            </button>
                        </div>
                        <div class="modal-body">
                            <img src="{{ $modal_src }}" class="w-100 rounded" alt="">
                        </div>
                    </div>
                </div>
            </div>
        @endforeach
    @endif
</div>
@endsection
