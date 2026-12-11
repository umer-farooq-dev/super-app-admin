<form action="{{ route('admin.business-settings.reactFaqUpdate',[$faq['id']]) }}" method="post"
    class="tps tps-drawer" enctype="multipart/form-data">
    @csrf
    <div class="custom-offcanvas-header tps-drawer__head">
        <span class="tps-card__brand"><i class="tio-help-outlined"></i></span>
        <div class="tps-card__titles">
            <h3 class="tps-card__title">{{ translate('Edit FAQ') }}</h3>
        </div>
        <button type="button" class="tps-drawer__close offcanvas-close" aria-label="{{ translate('messages.Close') }}"><i class="tio-clear"></i></button>
    </div>

    <div class="tps-drawer__body">
        <div class="tps-drawer__section tps-drawer__panel">
            @if ($language)
                <ul class="nav nav-tabs mb-3 border-0">
                    <li class="nav-item">
                        <a class="nav-link lang_link active" href="#"
                            id="default-link1">{{ translate('Default') }}</a>
                    </li>
                    @foreach ($language as $lang)
                        <li class="nav-item">
                            <a class="nav-link lang_link" href="#"
                                id="{{ $lang }}-link1">{{ \App\CentralLogics\Helpers::get_language_name($lang) . '(' . strtoupper($lang) . ')' }}</a>
                        </li>
                    @endforeach
                </ul>

                <div class="lang_form" id="default-form1">
                    <div class="tps-field form-group mb-3">
                        <label class="tps-field__label" for="Reviewer_name">{{ translate('Question') }}
                            ({{ translate('Default') }})
                            <span class="tps-req">*</span>
                        </label>
                        <input id="Reviewer_name" maxlength="150" type="text" name="question[]"
                            class="form-control" value="{{ $faq?->getRawOriginal('question') }}"
                            placeholder="{{ translate('Enter question') }}" required>
                        <span class="text-body-light text-counting text-right d-block mt-1">0/150</span>
                    </div>
                    <div class="tps-field form-group mb-0">
                        <label class="tps-field__label" for="Reviewer_review">{{ translate('messages.Answer') }}
                            ({{ translate('Default') }})
                            <span class="tps-req">*</span>
                        </label>
                        <textarea id="Reviewer_review" maxlength="500" name="answer[]" class="form-control"
                            placeholder="{{ translate('Enter answer') }}" required>{{ $faq?->getRawOriginal('answer') }}</textarea>
                        <span class="text-body-light text-counting text-right d-block mt-1">0/500</span>
                    </div>
                </div>

                <input type="hidden" name="lang[]" value="default">

                @foreach ($language as $key => $lang)
                    <?php
                    $translate = [];
                    foreach ($faq['translations'] as $t) {
                        if ($t->locale == $lang && $t->key == 'question') {
                            $translate[$lang]['question'] = $t->value;
                        }
                        if ($t->locale == $lang && $t->key == 'answer') {
                            $translate[$lang]['answer'] = $t->value;
                        }
                    }
                    ?>
                    <div class="d-none lang_form" id="{{ $lang }}-form1">
                        <div class="tps-field form-group mb-3">
                            <label class="tps-field__label" for="question_{{ $lang }}">{{ translate('Question') }}
                                ({{ strtoupper($lang) }})
                            </label>
                            <input type="text" name="question[]" id="question_{{ $lang }}"
                                value="{{ $translate[$lang]['question'] ?? '' }}" class="form-control"
                                placeholder="{{ translate('Question') }}" maxlength="150">
                            <span class="text-body-light text-counting text-right d-block mt-1">0/150</span>
                        </div>
                        <div class="tps-field form-group mb-0">
                            <label class="tps-field__label" for="answer_{{ $lang }}">{{ translate('Answer') }}
                                ({{ strtoupper($lang) }})
                            </label>
                            <textarea name="answer[]" id="answer_{{ $lang }}" class="form-control"
                                placeholder="{{ translate('messages.Answer') }}" maxlength="500">{{ $translate[$lang]['answer'] ?? '' }}</textarea>
                            <span class="text-body-light text-counting text-right d-block mt-1">0/500</span>
                        </div>
                    </div>
                    <input type="hidden" name="lang[]" value="{{ $lang }}">
                @endforeach
            @else
                <div class="tps-field form-group mb-3">
                    <label class="tps-field__label" for="Reviewer_name">{{ translate('Question') }}
                        <span class="tps-req">*</span>
                    </label>
                    <input id="Reviewer_name" maxlength="150" type="text" name="question[]"
                        class="form-control" value="{{ $faq?->getRawOriginal('question') }}"
                        placeholder="{{ translate('Enter question') }}" required>
                    <span class="text-body-light text-counting text-right d-block mt-1">0/150</span>
                </div>
                <div class="tps-field form-group mb-0">
                    <label class="tps-field__label" for="Reviewer_review">{{ translate('messages.Answer') }}
                        <span class="tps-req">*</span>
                    </label>
                    <textarea id="Reviewer_review" maxlength="500" name="answer[]" class="form-control"
                        placeholder="{{ translate('Enter answer') }}" required>{{ $faq?->getRawOriginal('answer') }}</textarea>
                    <span class="text-body-light text-counting text-right d-block mt-1">0/500</span>
                </div>
                <input type="hidden" name="lang[]" value="default">
            @endif
        </div>
    </div>

    <div class="custom-offcanvas-footer tps-drawer__foot">
        <button type="button" class="btn btn--secondary offcanvas-close"><i class="tio-clear-circle-outlined"></i> {{ translate('Cancel') }}</button>
        <button type="submit" class="btn btn--primary"><i class="tio-save"></i> {{ translate('Update') }}</button>
    </div>
</form>
