"use strict";

/**
 * Where a map should go after someone picks a place from the search box.
 *
 * Every map in the panel used to answer that with `map.fitBounds(place.geometry.viewport)`.
 * A viewport is the box Google thinks the place occupies, so for a street address it is a few
 * metres across, but for a district, a city or a country it is kilometres across -- and fitting
 * it zooms the map OUT, often far enough that the pin can no longer be dropped on the right
 * spot. That is the behaviour this replaces.
 *
 * The rule here: the picked place becomes the centre, and the map only ever moves closer. A
 * viewport is honoured while it is still tight enough to be a point on the ground; anything
 * wider is ignored in favour of a fixed, useful zoom.
 */
(function (window) {
    var PLACE_ZOOM = 17;     // a street-level view, close enough to drop a pin accurately
    var MAX_ZOOM = 19;       // do not go closer than this, even for a pinpoint viewport
    var MAX_SPAN = 0.02;     // degrees (~2km): wider than this is a district, not an address

    /** The widest side of a viewport, in degrees. */
    function spanOf(viewport) {
        var ne = viewport.getNorthEast();
        var sw = viewport.getSouthWest();

        return Math.max(Math.abs(ne.lat() - sw.lat()), Math.abs(ne.lng() - sw.lng()));
    }

    /**
     * Centre `map` on one place and zoom in on it.
     *
     * @param {google.maps.Map} map
     * @param {object} place a Google place with `geometry.location`
     */
    function focusMapOnPlace(map, place) {
        if (!map || !place || !place.geometry || !place.geometry.location) {
            return;
        }

        var viewport = place.geometry.viewport;
        map.setCenter(place.geometry.location);

        if (!viewport || spanOf(viewport) > MAX_SPAN) {
            map.setZoom(PLACE_ZOOM);
            return;
        }

        map.fitBounds(viewport);

        // fitBounds settles asynchronously, so the clamp has to wait for the move to finish.
        google.maps.event.addListenerOnce(map, 'idle', function () {
            if (map.getZoom() > MAX_ZOOM) {
                map.setZoom(MAX_ZOOM);
            } else if (map.getZoom() < PLACE_ZOOM) {
                map.setZoom(PLACE_ZOOM);
            }
        });
    }

    /**
     * The same, for a search that returned a list. The first result is the one the person meant;
     * the rest are alternatives the map should not be stretched to cover.
     *
     * @param {google.maps.Map} map
     * @param {Array} places
     */
    function focusMapOnPlaces(map, places) {
        if (!places || !places.length) {
            return;
        }

        focusMapOnPlace(map, places[0]);
    }

    window.focusMapOnPlace = focusMapOnPlace;
    window.focusMapOnPlaces = focusMapOnPlaces;
})(window);
