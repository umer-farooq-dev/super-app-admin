<div class="mdb-zone-select">
    <select name="zone_id" class="form-control js-select2-custom set-filter" data-url="{{ url()->full() }}" data-filter="zone_id" aria-label="{{ translate('Zone') }}">
        <option value="all">{{ translate('All zones') }}</option>
        @foreach(\App\CentralLogics\Helpers::zones_dropdown() as $zone)
            <option value="{{ $zone['id'] }}" {{ $params['zone_id'] == $zone['id'] ? 'selected' : '' }}>{{ $zone['name'] }}</option>
        @endforeach
    </select>
</div>
