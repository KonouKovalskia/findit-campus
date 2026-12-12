$(document).ready(function () {
    const cfg = window.FINDIT_PICKER;
    const startLat = parseFloat($('#lat').val());
    const startLng = parseFloat($('#lng').val());
    const hasPoint = !isNaN(startLat) && !isNaN(startLng);
    const start = hasPoint ? [startLat, startLng] : cfg.center;

    const map = L.map('pick-map', { scrollWheelZoom: false }).setView(start, hasPoint ? 18 : 16);
    L.tileLayer(FINDIT_TILES.url, FINDIT_TILES.options).addTo(map);
    L.circle(cfg.center, { radius: cfg.radius, color: '#C1272D', weight: 1, dashArray: '4 6', fill: false, interactive: false }).addTo(map);

    const pin = L.marker(start, {
        draggable: true,
        icon: L.divIcon({ className: 'pin-marker', html: '<i class="bi bi-geo-alt-fill"></i>', iconSize: [38, 38], iconAnchor: [19, 36] }),
    });

    function setPoint(latlng) {
        pin.setLatLng(latlng);
        if (!map.hasLayer(pin)) pin.addTo(map);
        $('#lat').val(latlng.lat.toFixed(7));
        $('#lng').val(latlng.lng.toFixed(7));
        $('#coord-text').text(latlng.lat.toFixed(5) + ', ' + latlng.lng.toFixed(5));
    }

    if (hasPoint) {
        setPoint(L.latLng(startLat, startLng));
    }

    map.on('click', function (e) { setPoint(e.latlng); });
    pin.on('dragend', function () { setPoint(pin.getLatLng()); });
});
