"use strict";

let zonePolygon = null;
let map = null;
let bounds = null;
let infoWindow = null;
let geocoder = null;
let myMarker = null;
let searchMarkers = [];

document.getElementById('outOfZone').style.setProperty("display", "none", "important");

// The last address the picker wrote into the form. Seeded with the stored address so the very
// first pick can still recognise untouched language tabs as stale copies of it.
let lastPickedAddress = null;

function setAddressFromLatLng(latlng) {
    if (!geocoder) return;
    geocoder.geocode({ location: latlng }, function (results, status) {
        if (status === 'OK' && results[0]) {
            const addr = results[0].formatted_address;
            const langAddresses = document.querySelectorAll('textarea[name="address[]"]');

            if (langAddresses.length) {
                const visibleAddress = document.querySelector('.lang_form:not(.d-none) textarea[name="address[]"]');
                // Whatever the visible tab held before this pick — the other tabs still showing it
                // are untouched copies, not hand-written translations.
                const staleValues = [
                    visibleAddress ? visibleAddress.value : null,
                    lastPickedAddress,
                    window.mapConfig ? window.mapConfig.oldAddress : null,
                ].filter(Boolean).map(value => value.trim());

                langAddresses.forEach(function (field) {
                    const value = field.value.trim();
                    // Keep a manually translated address; only overwrite the visible tab, empty
                    // tabs, and tabs that merely mirror the address being replaced. Otherwise the
                    // stale copy is saved back over the translation and the panel keeps showing
                    // the old address.
                    if (field === visibleAddress || value === '' || staleValues.includes(value)) {
                        field.value = addr;
                    }
                });
            } else {
                const addressEl = document.getElementById('address');
                if (addressEl) addressEl.value = addr;
            }

            lastPickedAddress = addr;

            const pacInput = document.getElementById('pac-input');
            if (pacInput) pacInput.value = addr;
        }
    });
}

/**
 * Clear the picked location: the pin, any search pins, the zone outline and the remembered
 * address. These four steps already appear inline in four places below; a Reset button needs them
 * as a unit -- and so does the admin store form's Reset, which today clears the outline and leaves
 * the pin sitting on the map.
 */
function clearMapSelection() {
    if (myMarker) {
        myMarker.map = null;
        myMarker = null;
    }

    searchMarkers = GMaps.clearMarkers(searchMarkers);

    if (zonePolygon) {
        zonePolygon.setMap(null);
        zonePolygon = null;
    }

    lastPickedAddress = null;
}

function initMap() {
    const { defaultLocation, oldLat, oldLng, oldAddress, translations } = window.mapConfig;
    const hasOldCoords = !isNaN(oldLat) && !isNaN(oldLng);

    let myLatlng = {
        lat: Number(hasOldCoords ? oldLat : (defaultLocation ? defaultLocation.lat : 23.757989)),
        lng: Number(hasOldCoords ? oldLng : (defaultLocation ? defaultLocation.lng : 90.360587))
    };

    map = GMaps.createMap("map", {
        zoom: 13,
        center: myLatlng,
    });
    geocoder = new google.maps.Geocoder();

    if (navigator.geolocation) {
        const locDiv = document.createElement("div");
        locDiv.style.cssText = "margin:0 10px 10px 0";
        const locBtn = document.createElement("button");
        locBtn.type = "button";
        locBtn.title = "My Location";
        locBtn.style.cssText = "background:#fff;border:none;border-radius:2px;box-shadow:rgba(0,0,0,.3) 0px 1px 4px -1px;cursor:pointer;width:40px;height:40px;display:flex;align-items:center;justify-content:center;padding:0";
        locBtn.innerHTML = '<svg xmlns="http://www.w3.org/2000/svg" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="#666" stroke-width="2"><circle cx="12" cy="12" r="3"/><path d="M12 2v2m0 16v2M2 12h2m16 0h2"/><circle cx="12" cy="12" r="8"/></svg>';
        locDiv.appendChild(locBtn);
        map.controls[google.maps.ControlPosition.RIGHT_BOTTOM].push(locDiv);

        locBtn.addEventListener("click", function () {
            locBtn.style.opacity = "0.5";
            locBtn.querySelector("svg").style.stroke = "#4285f4";
            navigator.geolocation.getCurrentPosition(
                function (position) {
                    locBtn.style.opacity = "1";
                    locBtn.querySelector("svg").style.stroke = "#666";
                    const pos = { lat: position.coords.latitude, lng: position.coords.longitude };
                    map.setCenter(pos);
                    map.setZoom(16);
                    if (myMarker) myMarker.map = null;
                    myMarker = GMaps.addMarker(map, { position: pos, title: "My Location" });
                    document.getElementById("latitude").value = pos.lat;
                    document.getElementById("longitude").value = pos.lng;
                    document.getElementById("outOfZone").style.setProperty("display", "none", "important");
                    setAddressFromLatLng(new google.maps.LatLng(pos.lat, pos.lng));
                    if (typeof checkZone === "function") checkZone(pos.lat, pos.lng);
                },
                function (err) {
                    locBtn.style.opacity = "1";
                    locBtn.querySelector("svg").style.stroke = "#666";
                    var msg = "Unable to get location.";
                    if (err.code === 1) msg = "Location access denied. Please allow location permission in your browser.";
                    else if (err.code === 2) msg = "Location unavailable. Please check your device location settings.";
                    else if (err.code === 3) msg = "Location request timed out. Please try again.";
                    if (typeof toastr !== "undefined") toastr.error(msg);
                    else alert(msg);
                },
                { enableHighAccuracy: true, timeout: 15000, maximumAge: 0 }
            );
        });
    }

    if (oldAddress) {
        const pac = document.getElementById('pac-input');
        if (pac) pac.value = oldAddress;
    }

    map.addListener("click", (mapsMouseEvent) => {
        infoWindow.close();
        if (myMarker) {
            myMarker.map = null;
        }
        searchMarkers = GMaps.clearMarkers(searchMarkers);
        myMarker = GMaps.addMarker(map, {
            position: mapsMouseEvent.latLng,
            title: translations.selectedLocation
        });
        const coordinates = JSON.stringify(mapsMouseEvent.latLng.toJSON(), null, 2);
        const obj = JSON.parse(coordinates);
        document.getElementById('latitude').value = obj['lat'];
        document.getElementById('longitude').value = obj['lng'];
        document.getElementById('outOfZone').style.setProperty("display", "none", "important");
        setAddressFromLatLng(mapsMouseEvent.latLng);
        checkZone(obj['lat'], obj['lng']);
    });

    zonePolygon = null;

    infoWindow = new google.maps.InfoWindow({
        content: translations.clickMap,
        position: myLatlng,
    });

    bounds = new google.maps.LatLngBounds();

    if (!hasOldCoords && navigator.geolocation) {
        navigator.geolocation.getCurrentPosition(
            (position) => {
                myLatlng = {
                    lat: position.coords.latitude,
                    lng: position.coords.longitude,
                };
                infoWindow.setPosition(myLatlng);
                infoWindow.setContent(translations.selectZone);
                map.setCenter(myLatlng);
            },
            () => {
                handleLocationError(true, infoWindow, map.getCenter());
            }
        );
    } else if (hasOldCoords) {
        infoWindow.setPosition(myLatlng);
        infoWindow.setContent(translations.selectZone);
        map.setCenter(myLatlng);
        myMarker = GMaps.addMarker(map, {
            position: myLatlng,
            title: translations.selectedLocation
        });
    } else {
        handleLocationError(false, infoWindow, map.getCenter());
    }

    GMaps.attachPlaceSearch(map, "pac-input", (places) => {
        if (myMarker) {
            myMarker.map = null;
            myMarker = null;
        }

        searchMarkers = GMaps.clearMarkers(searchMarkers);
        const first = places[0];
        if (first && first.geometry && first.geometry.location) {
            const loc = first.geometry.location;
            const lat = (typeof loc.lat === 'function') ? loc.lat() : loc.lat;
            const lng = (typeof loc.lng === 'function') ? loc.lng() : loc.lng;
            document.getElementById('latitude').value = lat;
            document.getElementById('longitude').value = lng;
            setAddressFromLatLng(loc);
            checkZone(lat, lng);
        }
        places.forEach((place) => {
            if (!place.geometry || !place.geometry.location) {
                return;
            }

            searchMarkers.push(
                GMaps.addMarker(map, {
                    title: place.name,
                    position: place.geometry.location,
                })
            );
        });

        GMaps.focusMapOnPlaces(map, places);
    }, { control: google.maps.ControlPosition.TOP_CENTER });
}

function handleLocationError(browserHasGeolocation, infoWindow, pos) {
    infoWindow.setPosition(pos);
    infoWindow.setContent(
        browserHasGeolocation ?
            window.mapConfig.translations.selectZone :
            window.mapConfig.translations.geolocationError
    );
    infoWindow.open(map);
}

$(document).on('ready', function () {
    if (window.mapConfig.oldZoneId) {
        $('#choice_zones').trigger('change');
    }
});

$(document).ready(function () {
    var selectedZone = $('#choice_zones').val();
    if (selectedZone) {
        $('#choice_zones').trigger('change');
    }
});

$('#choice_zones').on('change', function () {
    checkModuleType();
    document.getElementById('latlng').style.setProperty('display', 'flex', 'important');
    document.getElementById('outOfZone').style.setProperty('display', 'block', 'important');
    const isFromMap = $(this).data('from-map');
    $(this).data('from-map', false);

    const prevLat = document.getElementById('latitude').value;
    const prevLng = document.getElementById('longitude').value;

    // if (!isFromMap) {
    //     document.getElementById('latitude').value = '';
    //     document.getElementById('longitude').value = '';
    // }

    if (infoWindow) {
        infoWindow.close();
    }
    var id = $(this).val();
    if (!id) {
        if (zonePolygon) {
            zonePolygon.setMap(null);
            zonePolygon = null;
        }
        return;
    }
    $.get({
        url: window.mapConfig.urls.zoneCoordinates.replace(':coordinatesZoneId', id),
        dataType: 'json',
        success: function (data) {
            GMaps.ready(function () {
                if (zonePolygon) {
                    zonePolygon.setMap(null);
                }
                zonePolygon = new google.maps.Polygon({
                    paths: data.coordinates,
                    strokeColor: "#FF0000",
                    strokeOpacity: 0.8,
                    strokeWeight: 2,
                    fillColor: 'white',
                    fillOpacity: 0,
                });
                zonePolygon.setMap(map);

                bounds = new google.maps.LatLngBounds();
                zonePolygon.getPaths().forEach(function (path) {
                    path.forEach(function (latlng) {
                        bounds.extend(latlng);
                    });
                });
                infoWindow = new google.maps.InfoWindow({
                    content: window.mapConfig.translations.clickMap,
                    position: bounds.getCenter(),
                });
                // infoWindow.open(map);

                const { oldLat, oldLng, oldAddress } = window.mapConfig;
                const hasOldCoords = !isNaN(oldLat) && !isNaN(oldLng);

                let latToCheck = null;
                let lngToCheck = null;
                let pinned = null;

                if (hasOldCoords && !isFromMap && id == window.mapConfig.oldZoneId) {
                    latToCheck = oldLat;
                    lngToCheck = oldLng;
                } else if (prevLat && prevLng) {
                    latToCheck = prevLat;
                    lngToCheck = prevLng;
                }

                if (latToCheck && lngToCheck) {
                    const latLngToCheck = new google.maps.LatLng(Number(latToCheck), Number(lngToCheck));
                    if (google.maps.geometry.poly.containsLocation(latLngToCheck, zonePolygon)) {
                        document.getElementById('latitude').value = latToCheck;
                        document.getElementById('longitude').value = lngToCheck;
                        setAddressFromLatLng(latLngToCheck);
                        pinned = latLngToCheck;

                        document.getElementById('outOfZone').style.setProperty("display", "none", "important");
                    }
                }

                /*
                  Where the view is left once the zone is drawn.

                  A zone can cover a whole city, so framing it is only the right answer when there
                  is nothing more precise to look at -- picking a zone from the dropdown with no pin
                  yet. Once a point exists, the view belongs on the point: the zone was selected
                  BECAUSE of it. That is what used to zoom the map back out after every search --
                  the search moved in, zone detection fired, and fitting the zone threw it out again.
                */
                if (isFromMap) {
                    // The search or the map click already put the view where it belongs.
                } else if (pinned) {
                    GMaps.focusMapOnPlace(map, { geometry: { location: pinned } });
                } else {
                    map.fitBounds(bounds);
                    map.setCenter(data.center);
                }

                google.maps.event.addListener(zonePolygon, 'click', function (mapsMouseEvent) {
                    document.getElementById('outOfZone').style.setProperty("display", "none", "important");
                    infoWindow.close();
                    if (myMarker) {
                        myMarker.map = null;
                    }
                    searchMarkers = GMaps.clearMarkers(searchMarkers);
                    myMarker = GMaps.addMarker(map, {
                        position: mapsMouseEvent.latLng,
                        title: window.mapConfig.translations.selectedLocation
                    });
                    const coordinates = JSON.stringify(mapsMouseEvent.latLng.toJSON(), null, 2);
                    const obj = JSON.parse(coordinates);
                    document.getElementById('latitude').value = obj['lat'];
                    document.getElementById('longitude').value = obj['lng'];
                    setAddressFromLatLng(mapsMouseEvent.latLng);
                });
            });
        },
    });
});

document.addEventListener('keypress', function (e) {
    if (e.keyCode === 13 || e.which === 13) {
        e.preventDefault();
        return false;
    }
});

function checkZone(lat, lng) {
    checkModuleType();
    $.get({
        url: window.mapConfig.urls.zoneGetZone,
        data: { lat: lat, lng: lng },
        dataType: 'json',
        success: function (data) {
            GMaps.ready(function () {
                if (data.id) {
                    $('#choice_zones').data('from-map', true).val(data.id).trigger('change');
                    document.getElementById('latlng').style.setProperty('display', 'flex', 'important');
                    document.getElementById('outOfZone').style.setProperty('display', 'none', 'important');
                } else {
                    $('#choice_zones').val('').trigger('change');
                    $('#latitude').val('');
                    $('#longitude').val('');
                    document.getElementById('latlng').style.setProperty('display', 'none', 'important');
                    document.getElementById('outOfZone').style.setProperty('display', 'block', 'important');
                    if (infoWindow) {
                        infoWindow.close();
                    }
                    infoWindow = new google.maps.InfoWindow({
                        content: window.mapConfig.translations.outOfZone,
                        position: { lat: lat, lng: lng },
                    });
                    // infoWindow.open(map);
                }
            });
        },
    });
}


function initModuleSelect2() {
    // Three of the five forms that load this file have no module endpoint (the vendor panel's
    // store form, vendor registration, admin vendor management) and keep a plain select. Binding
    // select2 to one of those collapsed the native field to 1x1 and, once opened, fetched the
    // current page as its option source, so the picker is only taken over when there is a url.
    if (typeof getAllModules === 'undefined' || ! getAllModules) {
        return;
    }

    $('#module_id').select2({
        ajax: {
            url: getAllModules,
            data: function (params) {
                return {
                    q: params.term,
                    page: params.page,
                    zone_id: $('#choice_zones').val()
                };
            },
            processResults: function (data) {
                return { results: data };
            },
            __port: function (params, success, failure) {
                let $request = $.ajax(params);
                $request.then(success);
                $request.fail(failure);
                return $request;
            }
        }
    });
}

function loadModuleType(moduleId) {
    $.ajax({
        url: getModuleType,
        method: 'GET',
        data: { id: moduleId, zone_id: $('#choice_zones').val() },
        success: function (response) {
            if (response.module_type === 'rental') {
                $('#pickup-zone-container').show();
                $('.multiple-select2').prop('disabled', false);
                $('.module-select-time').html(
                    estimatedPickupText
                );
            } else if (response.module_type === 'service') {
                $('#pickup-zone-container').hide();
                $('.multiple-select2').prop('disabled', true);
                $('.module-select-time').html(
                    approxServiceText
                );
            } else {
                $('#pickup-zone-container').hide();
                $('.multiple-select2').prop('disabled', true);
                $('.module-select-time').html(
                    approxDeliveryText
                );
            }
        },
        error: function (xhr, status, error) {
            console.log("Error fetching module type:", error);
        }
    });
}

function checkModuleType() {
    if (typeof checkModuleTypeUrl !== 'undefined' && checkModuleTypeUrl) {
        $.ajax({
            url: checkModuleTypeUrl,
            method: 'GET',
            data: { id: $('#module_id').val(), zone_id: $('#choice_zones').val() },
            success: function (response) {

                if (response.module_zone == false) {
                    $('#module_id').val('').trigger('change');
                    $('#pickup-zone-container').hide();
                    $('.multiple-select2').prop('disabled', true);
                    $('.module-select-time').html(
                        approxDeliveryText
                    );
                }
            },
            error: function (xhr, status, error) {
                console.log("Error fetching module type:", error);
            }
        });
    }
}

$(document).ready(function () {

    initModuleSelect2();

    $('#module_id').on('change', function () {
        if (typeof getModuleType === 'undefined' || ! getModuleType) {
            return;
        }

        loadModuleType($(this).val());
    });

});


