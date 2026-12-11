"use strict";

(function (window) {
    var PLACE_ZOOM = 17;
    var MAX_ZOOM = 19;
    var MAX_SPAN = 0.02;
    var DEFAULT_MAP_ID = "DEMO_MAP_ID";

    var loaded = false;
    var queue = [];

    function config() {
        return window.googleMapsConfig || {};
    }

    function run(fn) {
        try {
            fn();
        } catch (error) {
            setTimeout(function () {
                throw error;
            });
        }
    }

    function ready(fn) {
        if (loaded) {
            run(fn);
            return;
        }
        queue.push(fn);
    }

    window.gmapsLoaded = function () {
        loaded = true;
        queue.splice(0).forEach(run);
    };

    function elementOf(target) {
        return typeof target === "string" ? document.getElementById(target) : target;
    }

    function createMap(target, options) {
        return new google.maps.Map(
            elementOf(target),
            Object.assign({ mapId: config().mapId || DEFAULT_MAP_ID }, options || {})
        );
    }

    function iconElement(icon) {
        var image = document.createElement("img");
        image.src = typeof icon === "string" ? icon : icon.url;
        image.alt = "";
        if (icon.width) {
            image.style.width = icon.width + "px";
        }
        if (icon.height) {
            image.style.height = icon.height + "px";
        }
        return image;
    }

    function toLatLng(position) {
        if (!position) {
            return null;
        }
        var lat = typeof position.lat === "function" ? position.lat() : position.lat;
        var lng = typeof position.lng === "function" ? position.lng() : position.lng;
        return new google.maps.LatLng(Number(lat), Number(lng));
    }

    function addMarker(map, options) {
        options = options || {};
        var markerOptions = {
            map: map || null,
            position: options.position,
            title: options.title || "",
            gmpDraggable: !!options.draggable,
        };
        if (options.zIndex !== undefined) {
            markerOptions.zIndex = options.zIndex;
        }
        if (options.content) {
            markerOptions.content = options.content;
        } else if (options.icon) {
            markerOptions.content = iconElement(options.icon);
        }
        if (options.onClick) {
            markerOptions.gmpClickable = true;
        }

        var marker = new google.maps.marker.AdvancedMarkerElement(markerOptions);

        if (options.onClick) {
            marker.addEventListener("gmp-click", function (event) {
                options.onClick(marker, event);
            });
        }
        if (options.onDragEnd) {
            marker.addListener("dragend", function () {
                options.onDragEnd(toLatLng(marker.position), marker);
            });
        }

        return marker;
    }

    function clearMarkers(markers) {
        (markers || []).forEach(function (marker) {
            marker.map = null;
        });
        return [];
    }

    function spanOf(viewport) {
        var ne = viewport.getNorthEast();
        var sw = viewport.getSouthWest();
        return Math.max(Math.abs(ne.lat() - sw.lat()), Math.abs(ne.lng() - sw.lng()));
    }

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

        google.maps.event.addListenerOnce(map, "idle", function () {
            if (map.getZoom() > MAX_ZOOM) {
                map.setZoom(MAX_ZOOM);
            } else if (map.getZoom() < PLACE_ZOOM) {
                map.setZoom(PLACE_ZOOM);
            }
        });
    }

    function focusMapOnPlaces(map, places) {
        if (!places || !places.length) {
            return;
        }

        focusMapOnPlace(map, places[0]);
    }

    function injectPlaceSearchStyles() {
        if (document.getElementById("gmaps-place-search-styles")) {
            return;
        }
        var style = document.createElement("style");
        style.id = "gmaps-place-search-styles";
        // The element inherits the input's id and classes so the existing #pac-input / #search-input
        // rules still position and size it; padding is dropped because the widget pads its own inner
        // input, and a light scheme keeps it from turning dark on a dark-mode OS inside a light panel.
        style.textContent =
            "gmp-place-autocomplete.gmaps-place-search{padding:0!important;color-scheme:light;background-color:#fff;box-sizing:border-box}";
        document.head.appendChild(style);
    }

    function legacyPlace(place) {
        return {
            name: place.displayName || "",
            formatted_address: place.formattedAddress || "",
            geometry: { location: place.location, viewport: place.viewport || null },
        };
    }

    var COPIED_ATTRIBUTES_SKIP = ["type", "value", "autocomplete", "style"];

    // SearchBox is closed to Maps projects created after 2025-03-01, and constructing it on such a
    // key raises Google's "This page can't load Google Maps correctly" dialog. PlaceAutocompleteElement
    // (Places API (New)) replaces it with no legacy fallback: a key without Places API (New) leaves the
    // map working and the search inert rather than putting that dialog in front of the admin.
    //
    // The element takes over the input's place in the page and its id, so markup, CSS and the scripts
    // that prefill or clear `#pac-input.value` keep working against it unchanged. Callers still receive
    // places in the SearchBox shape (name, formatted_address, geometry.location/viewport).
    function attachPlaceSearch(map, input, onPick, options) {
        options = options || {};
        input = elementOf(input);
        if (!map || !input) {
            return null;
        }

        if (input.gmapsDetach) {
            input = input.gmapsDetach();
        }

        var PlaceAutocompleteElement = google.maps.places && google.maps.places.PlaceAutocompleteElement;
        if (!PlaceAutocompleteElement) {
            console.warn("GMaps: PlaceAutocompleteElement is unavailable; location search is disabled.");
            return null;
        }

        injectPlaceSearchStyles();

        var search = new PlaceAutocompleteElement({});
        Array.prototype.forEach.call(input.attributes, function (attribute) {
            if (COPIED_ATTRIBUTES_SKIP.indexOf(attribute.name) === -1) {
                search.setAttribute(attribute.name, attribute.value);
            }
        });
        search.classList.add("gmaps-place-search");
        if (input.placeholder) {
            search.placeholder = input.placeholder;
        }
        if (input.value) {
            search.value = input.value;
        }
        input.removeAttribute("id");

        // Read before the input leaves the page below: a detached input has no form, and the
        // Enter guard further down would then never attach (POS, where the search is a map control).
        var form = input.form || input.closest("form");

        var controls = options.control !== undefined ? map.controls[options.control] : null;
        if (controls) {
            input.remove();
            controls.push(search);
        } else {
            input.replaceWith(search);
        }

        var syncBias = function () {
            var bounds = map.getBounds();
            if (bounds) {
                search.locationBias = bounds;
            }
        };
        syncBias();
        var idleListener = map.addListener("idle", syncBias);

        var onSelect = function (event) {
            var prediction = event.placePrediction;
            if (!prediction) {
                return;
            }
            var place = prediction.toPlace();
            place
                .fetchFields({ fields: ["displayName", "formattedAddress", "location", "viewport"] })
                .then(function () {
                    if (place.location) {
                        onPick([legacyPlace(place)]);
                    }
                })
                .catch(function (error) {
                    console.warn("GMaps: could not load the selected place.", error);
                });
        };
        var onError = function (event) {
            console.warn("GMaps: place search request was denied; check that Places API (New) is enabled for the map key.", event);
        };
        // Enter in the search with no suggestion picked makes Google's element call requestSubmit()
        // on the form around the map, which sent a half-filled store or vendor form. A submit while
        // the search has focus is that one; capture runs before the page's own submit handlers.
        var onSubmit = function (event) {
            if (document.activeElement === search) {
                event.preventDefault();
                event.stopImmediatePropagation();
            }
        };
        if (form) {
            form.addEventListener("submit", onSubmit, true);
        }
        search.addEventListener("gmp-select", onSelect);
        search.addEventListener("gmp-error", onError);

        // Re-attaching (a map rebuilt on the same page) hands back the original input in the element's
        // place, so it can be wrapped afresh.
        search.gmapsDetach = function () {
            idleListener.remove();
            search.removeEventListener("gmp-select", onSelect);
            search.removeEventListener("gmp-error", onError);
            if (form) {
                form.removeEventListener("submit", onSubmit, true);
            }
            search.gmapsDetach = null;
            input.id = search.id;
            input.value = search.value || "";
            if (controls) {
                var index = controls.getArray().indexOf(search);
                if (index !== -1) {
                    controls.removeAt(index);
                }
                search.removeAttribute("id");
            } else {
                search.replaceWith(input);
            }
            return input;
        };

        search.style.display = "";
        return search;
    }

    function legacyTravelMode(travelMode) {
        return google.maps.TravelMode[travelMode] || google.maps.TravelMode.DRIVING;
    }

    function legacyDistance(origin, destination, travelMode) {
        return new Promise(function (resolve) {
            if (!google.maps.DistanceMatrixService) {
                resolve(null);
                return;
            }
            new google.maps.DistanceMatrixService().getDistanceMatrix(
                {
                    origins: [origin],
                    destinations: [destination],
                    travelMode: legacyTravelMode(travelMode),
                    unitSystem: google.maps.UnitSystem.METRIC,
                },
                function (response, status) {
                    var element = status === "OK" && response && response.rows[0] && response.rows[0].elements[0];
                    resolve(element && element.status === "OK" && element.distance ? element.distance.value : null);
                }
            );
        });
    }

    function computeDistance(origin, destination, travelMode) {
        travelMode = travelMode || "DRIVING";
        return google.maps
            .importLibrary("routes")
            .then(function (lib) {
                return lib.RouteMatrix.computeRouteMatrix({
                    origins: [origin],
                    destinations: [destination],
                    travelMode: travelMode,
                    fields: ["distanceMeters"],
                });
            })
            .then(function (result) {
                var item = result.matrix.rows[0] && result.matrix.rows[0].items[0];
                return item && item.distanceMeters != null ? item.distanceMeters : null;
            })
            .catch(function () {
                return legacyDistance(origin, destination, travelMode);
            })
            .catch(function () {
                return null;
            });
    }

    function legacyRoute(map, origin, destination, travelMode, lineOptions) {
        return new Promise(function (resolve) {
            if (!google.maps.DirectionsService) {
                resolve(null);
                return;
            }
            new google.maps.DirectionsService().route(
                { origin: origin, destination: destination, travelMode: legacyTravelMode(travelMode) },
                function (response, status) {
                    if (status !== "OK") {
                        resolve(null);
                        return;
                    }
                    var renderer = new google.maps.DirectionsRenderer({
                        map: map,
                        suppressMarkers: true,
                        polylineOptions: lineOptions,
                    });
                    renderer.setDirections(response);
                    resolve(renderer);
                }
            );
        });
    }

    function drawRoute(map, origin, destination, options) {
        options = options || {};
        var travelMode = options.travelMode || "DRIVING";
        var lineOptions = Object.assign(
            { strokeColor: "#4285F4", strokeOpacity: 0.9, strokeWeight: 5 },
            options.line || {}
        );

        return google.maps
            .importLibrary("routes")
            .then(function (lib) {
                return lib.Route.computeRoutes({
                    origin: origin,
                    destination: destination,
                    travelMode: travelMode,
                    fields: ["path"],
                });
            })
            .then(function (result) {
                var route = result.routes && result.routes[0];
                if (!route || !route.path || !route.path.length) {
                    throw new Error("no route");
                }
                var path = route.path.map(toLatLng);
                var line = new google.maps.Polyline(Object.assign({ path: path, map: map }, lineOptions));
                if (options.fit !== false) {
                    var bounds = new google.maps.LatLngBounds();
                    path.forEach(function (point) {
                        bounds.extend(point);
                    });
                    map.fitBounds(bounds);
                }
                return line;
            })
            .catch(function () {
                return legacyRoute(map, origin, destination, travelMode, lineOptions);
            })
            .catch(function () {
                return null;
            });
    }

    function ensurePromiseAllSettled() {
        if (typeof Promise.allSettled === "function") {
            return;
        }
        Promise.allSettled = function (items) {
            return Promise.all(
                Array.from(items, function (item) {
                    return Promise.resolve(item).then(
                        function (value) {
                            return { status: "fulfilled", value: value };
                        },
                        function (reason) {
                            return { status: "rejected", reason: reason };
                        }
                    );
                })
            );
        };
    }

    function createHeatmap(points, options) {
        if (!window.deck || !points || !points.length) {
            return null;
        }
        ensurePromiseAllSettled();
        options = options || {};
        return new deck.GoogleMapsOverlay({
            interleaved: false,
            layers: [
                new deck.HeatmapLayer({
                    id: options.id || "heatmap",
                    data: points,
                    getPosition: function (point) {
                        return [Number(point.lng), Number(point.lat)];
                    },
                    radiusPixels: options.radius || 26,
                    opacity: options.opacity || 0.8,
                    colorRange: [
                        [102, 255, 0],
                        [147, 255, 0],
                        [193, 255, 0],
                        [238, 255, 0],
                        [244, 227, 0],
                        [249, 198, 0],
                        [255, 170, 0],
                        [255, 113, 0],
                        [255, 57, 0],
                        [255, 0, 0],
                    ],
                }),
            ],
        });
    }

    window.GMaps = {
        ready: ready,
        config: config,
        createMap: createMap,
        addMarker: addMarker,
        clearMarkers: clearMarkers,
        toLatLng: toLatLng,
        focusMapOnPlace: focusMapOnPlace,
        focusMapOnPlaces: focusMapOnPlaces,
        attachPlaceSearch: attachPlaceSearch,
        computeDistance: computeDistance,
        drawRoute: drawRoute,
        createHeatmap: createHeatmap,
    };
})(window);
