<div class="col-12">
    <div class="tps-card">
        <div class="tps-card__head">
            <div class="tps-card__titles">
                <h2 class="tps-card__title">{{ translate('Attributes') }}</h2>
            </div>
            <div class="tps-card__aside">
                @include('admin-views.product.pharmacy-item.partials._ai-button', [
                    'class' => 'other_variation_setup_auto_fill',
                    'route' => route('admin.product.generate-other-variation-data'),
                    'error' => translate('messages.Please provide an item name and description so the AI can generate suitable variations.'),
                ])
            </div>
        </div>
        <div class="tps-card__body">
            <div class="__bg-F8F9FC-card p-xxl-20 p-3">
                <div class="row g-2">
                    <div class="col-12">
                        <div class="form-group mb-0 error-wrapper">
                            <label class="input-label" for="choice_attributes">{{ translate('Attribute') }}</label>
                            <select name="attribute_id[]" id="choice_attributes" class="form-control js-select2-custom" multiple="multiple"
                                data-placeholder="{{ translate('messages.Select Attribute') }}">
                                @foreach ($attributes as $attribute)
                                    <option value="{{ $attribute->id }}" {{ in_array($attribute->id, $selectedAttributeIds) ? 'selected' : '' }}>{{ $attribute->name }}</option>
                                @endforeach
                            </select>
                        </div>
                    </div>
                    <div class="col-md-12">
                        <div class="table-responsive">
                            <div class="customer_choice_options d-flex __gap-24px error-wrapper" id="customer_choice_options">
                                @include('admin-views.product.partials._choices', [
                                    'choice_no' => $selectedAttributeIds,
                                    'choice_options' => $choiceOptions,
                                ])
                            </div>
                        </div>
                    </div>
                    <div class="col-md-12">
                        <div class="variant_combination" id="variant_combination">
                            @include('admin-views.product.partials._edit-combinations', [
                                'combinations' => $variations,
                                'stock' => $variantStock ?? false,
                            ])
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>
<span id="message-enter-choice-values" class="d-none" data-text="{{ translate('messages.Enter choice values') }}"></span>
