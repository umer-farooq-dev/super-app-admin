@php
    $tps_tabs = [
        [
            'label' => translate('SMS Module'),
            'url' => route('admin.business-settings.third-party.sms-module'),
            'active' => Request::is('admin/business-settings/third-party/sms-module') || Request::is('admin/business-settings/third-party/sms-test'),
        ],
        [
            'label' => translate('Mail Config'),
            'url' => route('admin.business-settings.third-party.mail-config'),
            'active' => Request::is('admin/business-settings/third-party/mail-config') || Request::is('admin/business-settings/third-party/test-mail'),
        ],
        [
            'label' => translate('Map APIs'),
            'url' => route('admin.business-settings.third-party.config-setup'),
            'active' => Request::is('admin/business-settings/third-party/config-setup') || Request::is('admin/business-settings/third-party/config-test'),
        ],
        [
            'label' => translate('Social Logins'),
            'url' => route('admin.business-settings.third-party.social-login.view'),
            'active' => Request::is('admin/business-settings/third-party/social-login*'),
        ],
        [
            'label' => 'reCAPTCHA',
            'url' => route('admin.business-settings.third-party.recaptcha_index'),
            'active' => Request::is('admin/business-settings/third-party/recaptcha*'),
        ],
        [
            'label' => translate('Firebase OTP'),
            'url' => route('admin.business-settings.third-party.firebase_otp_index'),
            'active' => Request::is('admin/business-settings/third-party/firebase-otp*'),
        ],
        [
            'label' => translate('Storage Connection'),
            'url' => route('admin.business-settings.third-party.storage_connection_index'),
            'active' => Request::is('admin/business-settings/third-party/storage-connection*'),
        ],
        [
            'label' => translate('messages.integration'),
            'url' => route('admin.business-settings.third-party.integration'),
            'active' => Request::is('admin/business-settings/third-party/integration*'),
        ],
    ];
@endphp

<nav class="tps-nav" aria-label="{{ translate('Third party setup sections') }}">
    <div class="tps-nav__scroll">
        @foreach ($tps_tabs as $tps_tab)
            <a href="{{ $tps_tab['url'] }}"
               class="tps-nav__item {{ $tps_tab['active'] ? 'is-active' : '' }}"
               @if ($tps_tab['active']) aria-current="page" @endif>
                <span>{{ $tps_tab['label'] }}</span>
            </a>
        @endforeach
    </div>
</nav>
