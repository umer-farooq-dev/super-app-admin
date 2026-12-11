{{-- The zone-polygon map of the store forms (map-functionality.js), on the vendor panel. Its zone
     routes are public; its module picker is not used here (the business type select is plain). --}}
<script>
    const getAllModules = null;
    const getModuleType = null;
    const checkModuleTypeUrl = null;
    const estimatedPickupText = '';
    const approxDeliveryText = '';

    window.mapConfig = {
        defaultLocation: @json($defaultLocation),
        oldLat: parseFloat("{{ $store?->latitude ?? '' }}"),
        oldLng: parseFloat("{{ $store?->longitude ?? '' }}"),
        oldZoneId: "{{ $store?->zone_id ?? '' }}",
        oldAddress: @json($store?->getRawOriginal('address') ?? ''),
        translations: {
            selectedLocation: "{{ translate('Selected location') }}",
            clickMap: "{{ translate('Click the map inside the red marked area to get Lat/Lng!!!') }}",
            selectZone: "{{ translate('Select zone from the dropdown') }}",
            geolocationError: "{{ translate('Error: your browser does not support geolocation.') }}",
            outOfZone: "{{ translate('messages.Out of coverage') }}",
        },
        urls: {
            zoneCoordinates: "{{ route('admin.zone.get-coordinates', ['id' => ':coordinatesZoneId']) }}",
            zoneGetZone: "{{ route('admin.zone.get-zone') }}",
        }
    };
</script>
<script src="{{ asset('public/assets/admin/js/view-pages/map-functionality.js') }}?v={{ @filemtime(public_path('assets/admin/js/view-pages/map-functionality.js')) }}"></script>
@include('partials._google-maps', ['callback' => 'initMap'])
<script>
    "use strict";
    $(function () {
        if ($('#choice_zones').val()) {
            $('#choice_zones').trigger('change');
        }
    });
</script>
