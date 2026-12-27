@extends('layouts.admin.app')

@section('title', translate('SuperApp Features'))

@push('css_or_js')
    <link rel="stylesheet" href="{{ asset('public/assets/admin/css/third-party-setup.css') }}?v={{ @filemtime(public_path('assets/admin/css/third-party-setup.css')) }}">
@endpush

@section('content')
    @php use App\CentralLogics\Helpers; @endphp
    <div class="content container-fluid tps">
        <div class="page-header">
            <h1 class="page-header-title">
                <span class="page-header-icon">
                    <img src="{{ asset('public/assets/admin/img/outline/business.svg') }}" alt="">
                </span>
                <span>{{ translate('Business setup') }}</span>
            </h1>
            @include('admin-views.business-settings.partials.nav-menu')
        </div>

        @php($voiceFirstUx = (int) (Helpers::get_business_settings('superapp_voice_first_ux') ?? 1))
        @php($c2cClassifieds = (int) (Helpers::get_business_settings('superapp_c2c_classifieds') ?? 1))
        @php($liveSelling = (int) (Helpers::get_business_settings('superapp_live_selling') ?? 1))
        @php($escrowEnabled = (int) (Helpers::get_business_settings('superapp_escrow_enabled') ?? 1))
        @php($escrowHoldHours = (int) (Helpers::get_business_settings('superapp_escrow_hold_hours') ?? 48))
        @php($lowDataVideo = (int) (Helpers::get_business_settings('superapp_low_data_video') ?? 1))
        @php($voiceAddressMaxSec = (int) (Helpers::get_business_settings('superapp_voice_address_max_sec') ?? 15))
        @php($quickOfferEnabled = (int) (Helpers::get_business_settings('superapp_quick_offer_enabled') ?? 1))
        @php($intercityHubEnabled = (int) (Helpers::get_business_settings('superapp_intercity_hub_enabled') ?? 1))
        @php($introVideoEnabled = (int) (Helpers::get_business_settings('superapp_intro_video_enabled') ?? 1))
        @php($defaultVoiceLang = (string) (Helpers::get_business_settings('superapp_default_voice_lang') ?? 'fr'))
        @php($introVideoFile = (string) (Helpers::get_business_settings('superapp_intro_video_file') ?? ''))
        @php($introVideoExternalUrl = (string) (Helpers::get_business_settings('superapp_intro_video_external_url') ?? ''))
        @php($introVideoPreviewUrl = $introVideoExternalUrl !== '' ? $introVideoExternalUrl : ($introVideoFile !== '' ? asset('storage/app/public/superapp_intro/' . $introVideoFile) : ''))
        @php($introAudioFr = (string) (Helpers::get_business_settings('superapp_intro_audio_fr') ?? ''))
        @php($introAudioMoore = (string) (Helpers::get_business_settings('superapp_intro_audio_moore') ?? ''))
        @php($introAudioDioula = (string) (Helpers::get_business_settings('superapp_intro_audio_dioula') ?? ''))
        @php($introAudioEn = (string) (Helpers::get_business_settings('superapp_intro_audio_en') ?? ''))

        <form action="{{ route('admin.business-settings.update-superapp-features') }}" method="post" enctype="multipart/form-data">
            @csrf
            <div class="row g-3">
                <div class="col-12">
                    <div class="tps-card">
                        <div class="tps-card__head">
                            <span class="tps-card__brand"><i class="tio-tune"></i></span>
                            <div class="tps-card__titles">
                                <h2 class="tps-card__title">{{ translate('SuperApp Feature Flags (Zero Hardcoding)') }}</h2>
                                <p class="tps-card__subtitle">{{ translate('Dynamically enable or disable SuperApp capabilities across User, Store, Delivery apps and Web') }}</p>
                            </div>
                        </div>
                        <div class="tps-card__body">
                            <div class="row g-3">
                                <div class="col-md-4">
                                    <label class="toggle-switch toggle-switch-sm d-flex justify-content-between border rounded px-3 py-2" for="superapp_voice_first_ux">
                                        <span class="pr-2">{{ translate('Voice-First UX (Audio Tooltips & Search)') }}</span>
                                        <input type="checkbox" class="toggle-switch-input" id="superapp_voice_first_ux" name="superapp_voice_first_ux" value="1" {{ $voiceFirstUx ? 'checked' : '' }}>
                                        <span class="toggle-switch-label"><span class="toggle-switch-indicator"></span></span>
                                    </label>
                                </div>
                                <div class="col-md-4">
                                    <label class="toggle-switch toggle-switch-sm d-flex justify-content-between border rounded px-3 py-2" for="superapp_c2c_classifieds">
                                        <span class="pr-2">{{ translate('C2C Classifieds (Cars, Items & Housing)') }}</span>
                                        <input type="checkbox" class="toggle-switch-input" id="superapp_c2c_classifieds" name="superapp_c2c_classifieds" value="1" {{ $c2cClassifieds ? 'checked' : '' }}>
                                        <span class="toggle-switch-label"><span class="toggle-switch-indicator"></span></span>
                                    </label>
                                </div>
                                <div class="col-md-4">
                                    <label class="toggle-switch toggle-switch-sm d-flex justify-content-between border rounded px-3 py-2" for="superapp_live_selling">
                                        <span class="pr-2">{{ translate('Live Selling & Pinned Products') }}</span>
                                        <input type="checkbox" class="toggle-switch-input" id="superapp_live_selling" name="superapp_live_selling" value="1" {{ $liveSelling ? 'checked' : '' }}>
                                        <span class="toggle-switch-label"><span class="toggle-switch-indicator"></span></span>
                                    </label>
                                </div>
                                <div class="col-md-4">
                                    <label class="toggle-switch toggle-switch-sm d-flex justify-content-between border rounded px-3 py-2" for="superapp_escrow_enabled">
                                        <span class="pr-2">{{ translate('Escrow OTP Protection') }}</span>
                                        <input type="checkbox" class="toggle-switch-input" id="superapp_escrow_enabled" name="superapp_escrow_enabled" value="1" {{ $escrowEnabled ? 'checked' : '' }}>
                                        <span class="toggle-switch-label"><span class="toggle-switch-indicator"></span></span>
                                    </label>
                                </div>
                                <div class="col-md-4">
                                    <label class="toggle-switch toggle-switch-sm d-flex justify-content-between border rounded px-3 py-2" for="superapp_low_data_video">
                                        <span class="pr-2">{{ translate('Low-Data Video Streaming (HLS 360p/480p)') }}</span>
                                        <input type="checkbox" class="toggle-switch-input" id="superapp_low_data_video" name="superapp_low_data_video" value="1" {{ $lowDataVideo ? 'checked' : '' }}>
                                        <span class="toggle-switch-label"><span class="toggle-switch-indicator"></span></span>
                                    </label>
                                </div>
                                <div class="col-md-4">
                                    <label class="toggle-switch toggle-switch-sm d-flex justify-content-between border rounded px-3 py-2" for="superapp_quick_offer_enabled">
                                        <span class="pr-2">{{ translate('Chat Quick-Offer (-10% / -20%)') }}</span>
                                        <input type="checkbox" class="toggle-switch-input" id="superapp_quick_offer_enabled" name="superapp_quick_offer_enabled" value="1" {{ $quickOfferEnabled ? 'checked' : '' }}>
                                        <span class="toggle-switch-label"><span class="toggle-switch-indicator"></span></span>
                                    </label>
                                </div>
                                <div class="col-md-4">
                                    <label class="toggle-switch toggle-switch-sm d-flex justify-content-between border rounded px-3 py-2" for="superapp_intercity_hub_enabled">
                                        <span class="pr-2">{{ translate('Intercity Bus Hub (Ouaga - Bobo)') }}</span>
                                        <input type="checkbox" class="toggle-switch-input" id="superapp_intercity_hub_enabled" name="superapp_intercity_hub_enabled" value="1" {{ $intercityHubEnabled ? 'checked' : '' }}>
                                        <span class="toggle-switch-label"><span class="toggle-switch-indicator"></span></span>
                                    </label>
                                </div>
                                <div class="col-md-4">
                                    <label class="toggle-switch toggle-switch-sm d-flex justify-content-between border rounded px-3 py-2" for="superapp_intro_video_enabled">
                                        <span class="pr-2">{{ translate('App Introduction Video & Audio Screen') }}</span>
                                        <input type="checkbox" class="toggle-switch-input" id="superapp_intro_video_enabled" name="superapp_intro_video_enabled" value="1" {{ $introVideoEnabled ? 'checked' : '' }}>
                                        <span class="toggle-switch-label"><span class="toggle-switch-indicator"></span></span>
                                    </label>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="col-12">
                    <div class="tps-card">
                        <div class="tps-card__head">
                            <span class="tps-card__brand"><i class="tio-settings-outlined"></i></span>
                            <div class="tps-card__titles">
                                <h2 class="tps-card__title">{{ translate('Burkina Faso Regional & Voice Parameters') }}</h2>
                                <p class="tps-card__subtitle">{{ translate('Configure escrow hold window, voice address limit, and default voice pack language') }}</p>
                            </div>
                        </div>
                        <div class="tps-card__body">
                            <div class="row g-3">
                                <div class="col-md-4">
                                    <div class="form-group mb-0">
                                        <label class="input-label" for="superapp_escrow_hold_hours">{{ translate('Escrow Hold Duration (Hours)') }}</label>
                                        <input type="number" min="1" max="720" name="superapp_escrow_hold_hours" id="superapp_escrow_hold_hours" class="form-control" value="{{ $escrowHoldHours }}" required>
                                    </div>
                                </div>
                                <div class="col-md-4">
                                    <div class="form-group mb-0">
                                        <label class="input-label" for="superapp_voice_address_max_sec">{{ translate('Max Voice Address Duration (Seconds)') }}</label>
                                        <input type="number" min="5" max="60" name="superapp_voice_address_max_sec" id="superapp_voice_address_max_sec" class="form-control" value="{{ $voiceAddressMaxSec }}" required>
                                    </div>
                                </div>
                                <div class="col-md-4">
                                    <div class="form-group mb-0">
                                        <label class="input-label" for="superapp_default_voice_lang">{{ translate('Default Voice Pack Language') }}</label>
                                        <select name="superapp_default_voice_lang" id="superapp_default_voice_lang" class="form-control">
                                            <option value="fr" {{ $defaultVoiceLang === 'fr' ? 'selected' : '' }}>French (fr)</option>
                                            <option value="moore" {{ $defaultVoiceLang === 'moore' ? 'selected' : '' }}>Mooré (moore)</option>
                                            <option value="dioula" {{ $defaultVoiceLang === 'dioula' ? 'selected' : '' }}>Dioula (dioula)</option>
                                            <option value="en" {{ $defaultVoiceLang === 'en' ? 'selected' : '' }}>English (en)</option>
                                        </select>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="col-12">
                    <div class="tps-card">
                        <div class="tps-card__head">
                            <span class="tps-card__brand"><i class="tio-video-camera"></i></span>
                            <div class="tps-card__titles">
                                <h2 class="tps-card__title">{{ translate('App Introduction Video & Voiceover Media (Onboarding)') }}</h2>
                                <p class="tps-card__subtitle">{{ translate('Upload a custom 9:16 onboarding video and optional language voiceovers. When left empty, the app uses its built-in SuperApp introduction video.') }}</p>
                            </div>
                        </div>
                        <div class="tps-card__body">
                            <div class="row g-3">
                                <div class="col-md-6">
                                    <div class="form-group mb-2">
                                        <label class="input-label" for="superapp_intro_video_file">{{ translate('Upload 9:16 Introduction Video (MP4 / MOV / WEBM, max 50 MB)') }}</label>
                                        <input type="file" accept="video/mp4,video/quicktime,video/webm" name="superapp_intro_video_file" id="superapp_intro_video_file" class="form-control">
                                    </div>
                                    <div class="form-group mb-2">
                                        <label class="input-label" for="superapp_intro_video_external_url">{{ translate('Or Direct Video URL (Optional CDN / VPS MP4 URL)') }}</label>
                                        <input type="url" name="superapp_intro_video_external_url" id="superapp_intro_video_external_url" class="form-control" placeholder="https://..." value="{{ $introVideoExternalUrl }}">
                                    </div>
                                    @if($introVideoPreviewUrl !== '')
                                        <div class="border rounded p-2 mt-2">
                                            <div class="d-flex justify-content-between align-items-center mb-2">
                                                <small class="text-success font-weight-bold">{{ translate('Active Custom Intro Video') }}</small>
                                                <label class="mb-0 small text-danger">
                                                    <input type="checkbox" name="clear_superapp_intro_video" value="1">
                                                    {{ translate('Reset to built-in default video') }}
                                                </label>
                                            </div>
                                            <video src="{{ $introVideoPreviewUrl }}" controls style="max-height: 220px; border-radius: 8px; background: #000; width: 100%;"></video>
                                        </div>
                                    @endif
                                </div>
                                <div class="col-md-6">
                                    <div class="row g-3">
                                        @foreach(['fr' => ['French (fr)', $introAudioFr], 'moore' => ['Mooré (moore)', $introAudioMoore], 'dioula' => ['Dioula (dioula)', $introAudioDioula], 'en' => ['English (en)', $introAudioEn]] as $code => [$label, $currentAudio])
                                            <div class="col-md-6">
                                                <div class="form-group mb-0 border rounded p-2">
                                                    <label class="input-label mb-1" for="superapp_intro_audio_{{ $code }}_file">{{ translate('Voiceover') }} — {{ $label }}</label>
                                                    <input type="file" accept="audio/*" name="superapp_intro_audio_{{ $code }}_file" id="superapp_intro_audio_{{ $code }}_file" class="form-control form-control-sm">
                                                    @if($currentAudio !== '')
                                                        <audio src="{{ asset('storage/app/public/superapp_intro/' . $currentAudio) }}" controls class="w-100 mt-2" style="height: 32px;"></audio>
                                                        <label class="mb-0 mt-1 small text-danger d-block">
                                                            <input type="checkbox" name="clear_superapp_intro_audio_{{ $code }}" value="1">
                                                            {{ translate('Remove custom audio') }}
                                                        </label>
                                                    @endif
                                                </div>
                                            </div>
                                        @endforeach
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="col-12 d-flex justify-content-end gap-3">
                    <button type="reset" class="btn btn--reset">{{ translate('Reset') }}</button>
                    <button type="submit" class="btn btn--primary">{{ translate('Save Information') }}</button>
                </div>
            </div>
        </form>
    </div>
@endsection
