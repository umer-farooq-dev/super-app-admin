@php($pageLinks = ['privacy' => translate('Privacy policy'), 'refund' => translate('Refund policy'), 'cancelation' => translate('Cancellation policy'), 'contact' => translate('Contact us')])
@php($socialLinks = ['facebook' => 'Facebook', 'instagram' => 'Instagram', 'twitter' => 'Twitter', 'linkedin' => 'LinkedIn', 'pinterest' => 'Pinterest'])
<div class="form-group">
    <label class="form-label">
        {{translate('Page Links')}}
    </label>
    <div class="email-link-choices">
        @foreach($pageLinks as $key => $label)
            <label class="tps-choice tps-choice--check">
                <input type="checkbox" class="{{ $key }}-check check-mail-element" data-id="{{ $key }}-check" name="{{ $key }}" value="1" {{ ($data[$key] ?? null) == 1 ? 'checked' : '' }}>
                <span class="tps-choice__box">
                    <span class="tps-choice__mark"></span>
                    <span class="tps-choice__title">{{ $label }}</span>
                </span>
            </label>
        @endforeach
    </div>
</div>
<div class="form-group">
    <label class="form-label">
        {{translate('Social media links')}}
    </label>
    <div class="email-link-choices">
        @foreach($socialLinks as $key => $label)
            <label class="tps-choice tps-choice--check">
                <input type="checkbox" class="{{ $key }}-check check-mail-element" data-id="{{ $key }}-check" name="{{ $key }}" value="1" {{ ($data[$key] ?? null) == 1 ? 'checked' : '' }}>
                <span class="tps-choice__box">
                    <span class="tps-choice__mark"></span>
                    <span class="tps-choice__title">{{ $label }}</span>
                </span>
            </label>
        @endforeach
    </div>
</div>
