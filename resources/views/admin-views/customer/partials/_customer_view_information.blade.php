@if($customer)
    @pushOnce('css_or_js')
        <link rel="stylesheet" href="{{ asset('public/assets/admin/css/view-pages/customer-view.css') }}?v={{ @filemtime(public_path('assets/admin/css/view-pages/customer-view.css')) }}">
    @endPushOnce
    @php
        $full_name = trim($customer['f_name'] . ' ' . $customer['l_name']);
        $show_pro = $customer->pro_status && \App\CentralLogics\Helpers::get_business_settings('pro_member_status') == 1;
        $contact_rows = [
            ['icon' => 'tio-call-talking-quiet', 'label' => translate('Phone'), 'scheme' => 'tel:', 'value' => $customer['phone']],
            ['icon' => 'tio-email-outlined', 'label' => translate('Email'), 'scheme' => 'mailto:', 'value' => $customer['email']],
        ];
        $address_types = [
            'home' => ['tio-home-outlined', translate('home')],
            'office' => ['tio-briefcase-outlined', translate('office')],
            'others' => ['tio-poi-outlined', translate('Other')],
            'other' => ['tio-poi-outlined', translate('Other')],
        ];
    @endphp
    <div class="mdb-card cvw-card">
        <div class="mdb-card__head">
            <div class="mdb-card__heading">
                <span class="mdb-card__heading-icon mdb-tone--teal"><i class="tio-user-outlined"></i></span>
                <h2 class="mdb-card__title">{{ translate('Customer information') }}</h2>
            </div>
        </div>

        <div class="cvw-body">
            <div class="cvw-aside">
                <div class="cvw-profile">
                    @include('partials._user-avatar', [
                        'imageUrl'     => $customer->image_full_url,
                        'proStatus'    => $customer->pro_status ?? false,
                        'size'         => 64,
                        'badgeSize'    => 18,
                        'wrapperClass' => 'cvw-avatar',
                        'imgClass'     => 'cvw-avatar__img',
                        'alt'          => $full_name,
                    ])
                    <div class="cvw-profile__text">
                        <h3 class="cvw-name {{ $customer['f_name'] ? '' : 'cvw-name--muted' }}">
                            {{ $customer['f_name'] ? $full_name : translate('messages.Incomplete Profile') }}
                        </h3>
                        <div class="cvw-chips">
                            <span class="cvw-chip {{ $customer->status ? 'cvw-chip--ok' : 'cvw-chip--danger' }}">
                                {{ $customer->status ? translate('Active') : translate('Inactive') }}
                            </span>
                            @if ($show_pro)
                                <span class="cvw-chip cvw-chip--violet"><i class="tio-crown-outlined"></i>{{ translate('Pro customer') }}</span>
                            @endif
                        </div>
                        <div class="cvw-joined">
                            <i class="tio-calendar-month"></i>
                            <span>{{ translate('Joining date') }}:</span>
                            <strong>{{ \App\CentralLogics\Helpers::date_format($customer->created_at) }}</strong>
                        </div>
                    </div>
                </div>

                <div class="cvw-contact">
                    @foreach ($contact_rows as $row)
                        <{{ $row['value'] ? 'a' : 'div' }} class="cvw-contact__row" @if ($row['value']) href="{{ $row['scheme'] . $row['value'] }}" @endif>
                            <span class="cvw-contact__icon"><i class="{{ $row['icon'] }}"></i></span>
                            <span class="cvw-contact__body">
                                <span class="cvw-contact__label">{{ $row['label'] }}</span>
                                <span class="cvw-contact__value" title="{{ $row['value'] }}">{{ $row['value'] ?: translate('messages.N/A') }}</span>
                            </span>
                        </{{ $row['value'] ? 'a' : 'div' }}>
                    @endforeach
                </div>
            </div>
        <div class="cvw-section">
            <div class="cvw-section__head">
                <h4 class="cvw-section__title">{{ translate('addresses') }}</h4>
                <span class="cvw-chip">{{ $customer->addresses->count() }}</span>
                @if ($customer->addresses->count() > 4)
                    <button type="button" class="btn btn-link btn-sm p-0 ml-auto cvw-address-toggle"
                            data-show-label="{{ translate('View all') }}"
                            data-hide-label="{{ translate('Show less') }}">
                        {{ translate('View all') }}
                    </button>
                @endif
            </div>
            @if ($customer->addresses->isEmpty())
                <p class="cvw-blank">{{ translate('No data found') }}</p>
            @else
                <ul class="cvw-addresses">
                    @foreach ($customer->addresses as $address)
                        @php
                            $address_type = $address_types[strtolower((string) $address->address_type)] ?? ['tio-poi-outlined', $address->address_type];
                            $has_location = $address->latitude && $address->longitude;
                            $address_contact = implode(' · ', array_filter([$address->contact_person_name, $address->contact_person_number]));
                        @endphp
                        <li class="{{ $loop->iteration > 4 ? 'cvw-address-extra d-none' : '' }}">
                            <{{ $has_location ? 'a' : 'div' }} class="cvw-address"
                                @if ($has_location)
                                    href="https://www.google.com/maps/search/?api=1&query={{ $address->latitude }},{{ $address->longitude }}"
                                    target="_blank" rel="noopener" title="{{ translate('Location on map') }}"
                                @endif>
                                <span class="cvw-address__icon"><i class="{{ $address_type[0] }}"></i></span>
                                <span class="cvw-address__body">
                                    <span class="cvw-address__type">{{ $address_type[1] }}</span>
                                    <span class="cvw-address__text">{{ $address->address ?: translate('messages.N/A') }}</span>
                                    @if ($address_contact)
                                        <span class="cvw-address__meta">{{ $address_contact }}</span>
                                    @endif
                                </span>
                                @if ($has_location)
                                    <i class="tio-open-in-new cvw-address__go"></i>
                                @endif
                            </{{ $has_location ? 'a' : 'div' }}>
                        </li>
                    @endforeach
                </ul>
            @endif
        </div>

        </div>
    </div>
    @pushOnce('script_2')
        <script>
            "use strict";
            $(document).on('click', '.cvw-address-toggle', function () {
                const $btn = $(this);
                const $extra = $btn.closest('.cvw-section').find('.cvw-address-extra');
                const open = $extra.first().hasClass('d-none');
                $extra.toggleClass('d-none', !open);
                $btn.text($btn.data(open ? 'hide-label' : 'show-label'));
            });
        </script>
    @endPushOnce
@endif
