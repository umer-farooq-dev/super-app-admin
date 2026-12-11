@if ($openaiEnabled)
    <button type="button" class="btn bg-white text-primary opacity-1 generate_btn_wrapper p-0 {{ $class }}"
        data-route="{{ $route }}" data-lang="{{ $lang ?? 'en' }}" data-type="{{ $type ?? 'default' }}"
        @isset($target) data-target="{{ $target }}" @endisset @isset($length) data-length="{{ $length }}" @endisset
        data-error="{{ $error }}">
        <div class="btn-svg-wrapper">
            <img width="18" height="18" src="{{ asset('public/assets/admin/img/svg/blink-right-small.svg') }}" alt="">
        </div>
        <span class="ai-text-animation d-none" role="status">{{ translate('Just a second') }}</span>
        <span class="btn-text">{{ translate('Generate') }}</span>
    </button>
@endif
