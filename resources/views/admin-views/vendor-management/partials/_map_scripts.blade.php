{{-- The same zone-polygon map the store forms use (map-functionality.js). That script also
     wires a module picker the vendor form does not have; its URLs are declared empty so it
     loads without one. --}}
@php($default_location = \App\CentralLogics\Helpers::get_business_settings('default_location') ?? '')
<script>
    const getAllModules = null;
    const getModuleType = null;
    const checkModuleTypeUrl = null;
    const estimatedPickupText = '';
    const approxDeliveryText = '';

    window.mapConfig = {
        defaultLocation: {!! json_encode($default_location) !!},
        oldLat: parseFloat("{{ old('latitude', $vendor->latitude ?? '') }}"),
        oldLng: parseFloat("{{ old('longitude', $vendor->longitude ?? '') }}"),
        oldZoneId: "{{ old('zone_id', $vendor->zone_id ?? '') }}",
        oldAddress: @json(old('address', $vendor->address ?? '')),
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
    // An existing vendor's zone is drawn as soon as the page opens.
    $(function () {
        if ($('#choice_zones').val()) {
            $('#choice_zones').trigger('change');
        }
    });
</script>
