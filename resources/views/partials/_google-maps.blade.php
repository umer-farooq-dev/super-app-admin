<script>
    window.googleMapsConfig = @json($googleMapsConfig);
    @isset($callback)
        GMaps.ready(function () {
            window[@json($callback)]();
        });
    @endisset
</script>
<script src="{{ $googleMapsUrl }}&loading=async&callback=gmapsLoaded" defer></script>
