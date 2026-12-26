/**
 * Initialises the detail-view maps of EXT:address (Partials/Detail/Map.html).
 * All options come from data attributes; leaflet.js must be loaded before this file.
 */
(function () {
    'use strict';

    var DEFAULT_TILES = 'https://tile.openstreetmap.org/{z}/{x}/{y}.png';
    var DEFAULT_ATTRIBUTION = '© <a href="https://www.openstreetmap.org/copyright">OpenStreetMap</a> contributors';

    function init() {
        if (typeof L === 'undefined') {
            return;
        }
        var elements = document.querySelectorAll('[data-address-detail-map]');
        Array.prototype.forEach.call(elements, function (el) {
            if (el.dataset.addressDetailMapReady) {
                return;
            }
            el.dataset.addressDetailMapReady = '1';

            var lat = parseFloat(el.dataset.lat);
            var lng = parseFloat(el.dataset.lng);
            if (isNaN(lat) || isNaN(lng)) {
                return;
            }
            var zoom = parseInt(el.dataset.zoom, 10) || 14;

            var map = L.map(el, {scrollWheelZoom: false}).setView([lat, lng], zoom);
            var tileOptions = {attribution: el.dataset.attribution || DEFAULT_ATTRIBUTION};
            if (el.dataset.referrerPolicy) {
                tileOptions.referrerPolicy = el.dataset.referrerPolicy;
            }
            L.tileLayer(el.dataset.tiles || DEFAULT_TILES, tileOptions).addTo(map);

            var markerOptions = {};
            if (el.dataset.markerIcon) {
                markerOptions.icon = L.icon({
                    iconUrl: el.dataset.markerIcon,
                    shadowUrl: el.dataset.markerShadow,
                    iconSize: [25, 41],
                    iconAnchor: [12, 41]
                });
            }
            var marker = L.marker([lat, lng], markerOptions).addTo(map);
            if (el.dataset.title) {
                // textContent keeps the record title from being parsed as HTML
                var popup = document.createElement('span');
                popup.textContent = el.dataset.title;
                marker.bindPopup(popup);
            }
        });
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', init);
    } else {
        init();
    }
})();
