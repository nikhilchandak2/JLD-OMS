<?php include __DIR__ . '/partials/fleet-nav.php'; ?>
<!-- Page Header -->
<div class="page-header">
    <div class="d-flex justify-content-between align-items-start">
        <div>
            <h1 class="page-title">
                <i class="bi bi-geo-alt me-2"></i>Live tracking
            </h1>
            <p class="page-subtitle">Current vehicle locations from WheelsEye. Sync pulls the latest positions into OMS.</p>
        </div>
        <div>
            <a class="btn btn-outline-secondary me-2" href="/tracking/wheelseye-data" title="View latest WheelsEye pulled payloads">
                <i class="bi bi-table me-1"></i> View WheelsEye Data
            </a>
            <button class="btn btn-outline-primary me-2" id="syncBtn" onclick="syncFromWheelsEye()" title="Fetch current locations from WheelsEye API">
                <i class="bi bi-cloud-download me-1"></i> Sync from WheelsEye
            </button>
            <button class="btn btn-primary" onclick="doAutoRefreshCycle()">
                <i class="bi bi-arrow-clockwise me-1"></i> Refresh
            </button>
            <label class="ms-3">
                <input type="checkbox" id="autoRefresh" onchange="toggleAutoRefresh()" checked> Auto-refresh (15s)
            </label>
        </div>
    </div>
</div>

<div id="error-container" class="error-message"></div>

<div id="route-update-status" class="alert alert-secondary py-2 small mb-3" style="display: none;">
    <i class="bi bi-info-circle me-1"></i> <strong>Route update status:</strong> <span id="route-update-status-text">—</span>
</div>

<div class="card mb-3">
    <div class="card-body py-2">
        <div class="d-flex flex-wrap gap-2 align-items-center">
            <input
                type="text"
                id="trackingCoordInput"
                class="form-control form-control-sm"
                style="max-width: 320px;"
                placeholder="Search coordinates: 23.0225, 72.5714"
            >
            <button class="btn btn-sm btn-outline-primary" type="button" onclick="searchTrackingCoordinates()">
                <i class="bi bi-search me-1"></i>Go To Coordinates
            </button>
            <button class="btn btn-sm btn-outline-secondary" type="button" onclick="toggleTrackingMapFullscreen()">
                <i class="bi bi-arrows-fullscreen me-1"></i>Fullscreen
            </button>
            <button class="btn btn-sm btn-outline-secondary" type="button" onclick="rotateTrackingMap(-15)">
                <i class="bi bi-arrow-counterclockwise me-1"></i>Rotate Left
            </button>
            <button class="btn btn-sm btn-outline-secondary" type="button" onclick="rotateTrackingMap(15)">
                <i class="bi bi-arrow-clockwise me-1"></i>Rotate Right
            </button>
            <button class="btn btn-sm btn-outline-secondary" type="button" onclick="resetTrackingMapRotation()">
                Reset Rotation
            </button>
            <span class="small text-muted">Enter latitude, longitude to jump and pin location.</span>
        </div>
    </div>
</div>

<div class="row">
    <div class="col-md-9">
        <div class="card">
            <div class="card-body" style="height: 600px; padding: 0;">
                <div id="trackingMapContainer" style="width: 100%; height: 100%;">
                    <div id="map" style="width: 100%; height: 100%;"></div>
                </div>
            </div>
        </div>
    </div>
    <div class="col-md-3">
        <div class="card">
            <div class="card-header">
                <i class="bi bi-list-ul me-2"></i>Vehicles
            </div>
            <div class="card-body" style="max-height: 600px; overflow-y: auto;">
                <div id="vehiclesList">
                    <div class="text-center text-muted">Loading vehicles...</div>
                </div>
            </div>
        </div>
    </div>
</div>

<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/leaflet/1.9.4/leaflet.min.css" />
<script src="https://cdnjs.cloudflare.com/ajax/libs/leaflet/1.9.4/leaflet.min.js"></script>
<style>
    #trackingMapContainer:fullscreen {
        background: #fff;
        padding: 0.5rem;
        z-index: 9999;
    }
    #trackingMapContainer:fullscreen #map {
        height: calc(100vh - 1rem) !important;
    }
    #trackingMapContainer.map-pseudo-fullscreen {
        position: fixed !important;
        inset: 0;
        width: 100vw !important;
        height: 100vh !important;
        background: #fff;
        padding: 0.5rem;
        z-index: 9999;
    }
    #trackingMapContainer.map-pseudo-fullscreen #map {
        height: calc(100vh - 1rem) !important;
    }
</style>
<script>
function omsNowStamp() {
    const parts = new Intl.DateTimeFormat('en-CA', {
        timeZone: 'Asia/Kolkata', year: 'numeric', month: '2-digit', day: '2-digit',
        hour: '2-digit', minute: '2-digit', second: '2-digit', hourCycle: 'h23'
    }).formatToParts(new Date());
    const get = type => parts.find(part => part.type === type).value;
    return get('year') + '-' + get('month') + '-' + get('day') + ' ' + get('hour') + ':' + get('minute') + ':' + get('second');
}
const mapboxToken = <?= json_encode($mapbox_token ?? '') ?>;
let map;
let markers = {};
let pathLayers = {};
let pathStartMarkers = {};
let geofenceLayers = [];
let geofenceRenderSignature = '';
/** Per-vehicle path built in real time from each refresh (so path is always drawn as it grows) */
let sessionPathByVehicle = {};
/** Ignore stale map-matching results when a newer refresh has already run */
let pathUpdateGeneration = 0;
let autoRefreshInterval = null;
let trackingSearchMarker = null;
const PATH_COLORS = ['#e74c3c', '#3498db', '#2ecc71', '#f39c12', '#9b59b6', '#1abc9c', '#e67e22', '#34495e'];
// In mining areas map-matching can distort actual off-road movement; keep raw GPS path by default.
const ENABLE_MAP_MATCHING = false;

const DEFAULT_ZOOM = 19;
const MIN_ZOOM = 18;
let mapboxStreetLayer, mapboxSatelliteLayer;

function initMap() {
    map = L.map('map', { zoomControl: true, maxZoom: 22 }).setView([23.0225, 72.5714], DEFAULT_ZOOM);

    if (mapboxToken) {
        mapboxStreetLayer = L.tileLayer(
            'https://api.mapbox.com/styles/v1/mapbox/streets-v12/tiles/256/{z}/{x}/{y}?access_token=' + mapboxToken,
            { attribution: '© Mapbox', maxNativeZoom: 22, maxZoom: 22 }
        );
        mapboxSatelliteLayer = L.tileLayer(
            'https://api.mapbox.com/styles/v1/mapbox/satellite-v9/tiles/256/{z}/{x}/{y}?access_token=' + mapboxToken,
            { attribution: '© Mapbox', maxNativeZoom: 22, maxZoom: 22 }
        );
        const mapboxSatelliteLabelledLayer = L.tileLayer(
            'https://api.mapbox.com/styles/v1/mapbox/satellite-streets-v12/tiles/256/{z}/{x}/{y}?access_token=' + mapboxToken,
            { attribution: '© Mapbox', maxNativeZoom: 22, maxZoom: 22 }
        );
        mapboxSatelliteLabelledLayer.addTo(map);
        L.control.layers(
            {
                'Mapbox Satellite + Labels': mapboxSatelliteLabelledLayer,
                'Mapbox Satellite': mapboxSatelliteLayer,
                'Mapbox Street': mapboxStreetLayer
            },
            null,
            { position: 'topright' }
        ).addTo(map);
    } else {
        const osmStandard = L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
            attribution: '© OpenStreetMap contributors',
            maxNativeZoom: 19,
            maxZoom: 22
        });
        const osmHot = L.tileLayer('https://{s}.tile.openstreetmap.fr/hot/{z}/{x}/{y}.png', {
            attribution: '© OpenStreetMap contributors, HOT',
            maxNativeZoom: 19,
            maxZoom: 22
        });
        const cartoVoyager = L.tileLayer('https://{s}.basemaps.cartocdn.com/rastertiles/voyager/{z}/{x}/{y}{r}.png', {
            attribution: '© OpenStreetMap contributors, © CARTO',
            maxNativeZoom: 20,
            maxZoom: 22
        });
        const esriStreets = L.tileLayer('https://server.arcgisonline.com/ArcGIS/rest/services/World_Street_Map/MapServer/tile/{z}/{y}/{x}', {
            attribution: 'Tiles © Esri',
            maxNativeZoom: 19,
            maxZoom: 22
        });
        const esriSatellite = L.tileLayer('https://server.arcgisonline.com/ArcGIS/rest/services/World_Imagery/MapServer/tile/{z}/{y}/{x}', {
            attribution: 'Tiles © Esri',
            maxNativeZoom: 19,
            maxZoom: 22
        });
        const esriLabels = L.tileLayer('https://server.arcgisonline.com/ArcGIS/rest/services/Reference/World_Boundaries_and_Places/MapServer/tile/{z}/{y}/{x}', {
            attribution: 'Labels © Esri',
            maxNativeZoom: 19,
            maxZoom: 22
        });
        const esriTopo = L.tileLayer('https://server.arcgisonline.com/ArcGIS/rest/services/World_Topo_Map/MapServer/tile/{z}/{y}/{x}', {
            attribution: 'Tiles © Esri',
            maxNativeZoom: 19,
            maxZoom: 22
        });
        const esriHybrid = L.layerGroup([esriSatellite, esriLabels]);

        osmStandard.addTo(map);
        L.control.layers(
            {
                'OpenStreetMap': osmStandard,
                'OSM Humanitarian': osmHot,
                'Carto Voyager': cartoVoyager,
                'Esri Streets': esriStreets,
                'Esri Topographic': esriTopo,
                'Esri Satellite': esriSatellite,
                'Esri Hybrid (Satellite + Labels)': esriHybrid
            },
            {
                'Place Labels': esriLabels
            },
            { position: 'topright' }
        ).addTo(map);
    }
}

function loadTracking(options = {}) {
    const syncNow = options.syncNow ? 1 : 0;
    const pathHours = options.pathHours ?? 24;
    const pathLimit = options.pathLimit ?? 500;
    const cacheBust = Date.now();
    Promise.all([
        fetch('/api/tracking/live?sync_now=' + syncNow + '&path_hours=' + pathHours + '&path_limit=' + pathLimit + '&_=' + cacheBust, { credentials: 'same-origin' }).then(r => r.json()),
        fetch('/api/geofences?_=' + cacheBust, { credentials: 'same-origin' }).then(r => r.json())
    ]).then(([trackingRes, geofencesRes]) => {
        if (trackingRes.success) {
            const geofences = (geofencesRes.success && geofencesRes.data) ? geofencesRes.data : [];
            updateMap(trackingRes.data, geofences);
            updateVehiclesList(trackingRes.data);
            if (trackingRes.sync_result) {
                updateRouteUpdateStatus({
                    ...trackingRes.sync_result,
                    last_run: omsNowStamp()
                });
            }
        } else {
            showError(trackingRes.error || 'Failed to load tracking data');
        }
    }).catch(e => {
        showError('Error loading tracking: ' + e.message);
    });
    loadSyncStatus();
}

function loadSyncStatus() {
    fetch('/api/tracking/sync-status', { credentials: 'same-origin' })
        .then(r => r.json())
        .then(res => {
            if (res.success && res.data) updateRouteUpdateStatus(res.data);
        })
        .catch(() => {});
}

function updateRouteUpdateStatus(data) {
    const box = document.getElementById('route-update-status');
    const text = document.getElementById('route-update-status-text');
    if (!box || !text) return;
    const lastRun = data.last_run ? formatTimeAgo(data.last_run) : '';
    let msg;
    if (data.success) {
        msg = lastRun
            ? (data.synced > 0 ? lastRun + ' — ' + data.synced + ' vehicle(s) updated' : lastRun + ' — no new locations')
            : (data.synced > 0 ? data.synced + ' vehicle(s) updated' : 'No new locations');
    } else {
        msg = (lastRun ? lastRun + ' — ' : '') + (data.message || 'Sync failed');
    }
    text.textContent = msg;
    box.style.display = 'block';
    box.className = 'alert py-2 small mb-3 ' + (data.success ? 'alert-secondary' : 'alert-danger');
}

function formatTimeAgo(iso) {
    try {
        const d = new Date(iso);
        const sec = Math.floor((Date.now() - d.getTime()) / 1000);
        if (sec < 60) return 'Just now';
        if (sec < 3600) return Math.floor(sec / 60) + ' min ago';
        if (sec < 86400) return Math.floor(sec / 3600) + ' hr ago';
        return d.toLocaleString();
    } catch (e) { return iso || '—'; }
}

// Mapbox Map Matching: snap GPS breadcrumbs to roads in chunks (to preserve path precision).
function getMapMatchedPath(pathPoints, token) {
    if (!pathPoints || pathPoints.length < 2 || !token) return Promise.resolve(null);

    const points = pathPoints.map(p => Array.isArray(p) ? { lat: p[0], lng: p[1] } : p);
    const chunks = [];
    for (let i = 0; i < points.length; i += 90) {
        const chunk = points.slice(i, i + 100);
        if (chunk.length >= 2) {
            chunks.push(chunk);
        }
    }

    const requests = chunks.map(chunk => {
        const coords = chunk.map(p => p.lng + ',' + p.lat).join(';');
        const url = 'https://api.mapbox.com/matching/v5/mapbox/driving/' + encodeURIComponent(coords)
            + '.json?access_token=' + encodeURIComponent(token)
            + '&geometries=geojson&overview=full&steps=false';
        return fetch(url)
            .then(r => r.json())
            .then(data => {
                if (data.matchings && data.matchings[0] && data.matchings[0].geometry && data.matchings[0].geometry.coordinates) {
                    return data.matchings[0].geometry.coordinates.map(c => [c[1], c[0]]);
                }
                return null;
            })
            .catch(() => null);
    });

    return Promise.all(requests)
        .then(parts => {
            const merged = [];
            parts.forEach(part => {
                if (!part || part.length < 2) {
                    return;
                }
                if (merged.length > 0 && merged[merged.length - 1][0] === part[0][0] && merged[merged.length - 1][1] === part[0][1]) {
                    merged.push(...part.slice(1));
                } else {
                    merged.push(...part);
                }
            });
            if (merged.length >= 2) {
                return merged;
            }
            return null;
        });
}

function syncFromWheelsEye() {
    const btn = document.getElementById('syncBtn');
    const origHtml = btn.innerHTML;
    btn.disabled = true;
    btn.innerHTML = '<span class="spinner-border spinner-border-sm me-1"></span> Syncing...';
    fetch('/api/tracking/sync', {
        method: 'POST',
        credentials: 'same-origin',
        headers: { 'X-CSRF-Token': typeof csrfToken !== 'undefined' ? csrfToken : '' }
    })
        .then(r => r.json())
        .then(data => {
            updateRouteUpdateStatus({ ...data, last_run: omsNowStamp() });
            if (data.success) {
                showError(''); // clear any previous error
                const msg = data.synced > 0
                    ? 'Synced ' + data.synced + ' vehicle(s). Refreshing map.'
                    : (data.message || 'Sync completed. No new locations matched.');
                if (data.synced > 0) loadTracking({ syncNow: false, pathHours: 6, pathLimit: 500 });
                alert(msg + (data.errors && data.errors.length ? '\n\nNotes: ' + data.errors.join('; ') : ''));
            } else {
                showError(data.message || data.error || 'Sync failed');
            }
        })
        .catch(e => {
            showError('Sync failed: ' + e.message);
        })
        .finally(() => {
            btn.disabled = false;
            btn.innerHTML = origHtml;
        });
}

function parseCoordinates(input) {
    if (!input) return null;
    const parts = String(input).trim().split(/[,\s]+/).filter(Boolean);
    if (parts.length < 2) return null;
    const lat = Number(parts[0]);
    const lng = Number(parts[1]);
    if (!Number.isFinite(lat) || !Number.isFinite(lng) || lat < -90 || lat > 90 || lng < -180 || lng > 180) {
        return null;
    }
    return { lat, lng };
}

function searchTrackingCoordinates() {
    const input = document.getElementById('trackingCoordInput');
    const parsed = parseCoordinates(input.value);
    if (!parsed) {
        showError('Invalid coordinates. Use format: latitude, longitude');
        return;
    }

    if (trackingSearchMarker && map.hasLayer(trackingSearchMarker)) {
        map.removeLayer(trackingSearchMarker);
    }
    trackingSearchMarker = L.marker([parsed.lat, parsed.lng]).addTo(map);
    trackingSearchMarker.bindPopup(
        `<strong>Searched Coordinates</strong><br>Lat: ${parsed.lat.toFixed(8)}<br>Lng: ${parsed.lng.toFixed(8)}`
    ).openPopup();
    map.setView([parsed.lat, parsed.lng], Math.max(map.getZoom(), 16));
}

function toggleTrackingMapFullscreen() {
    const container = document.getElementById('trackingMapContainer');
    if (isTrackingMapFullscreen(container)) {
        if (!exitAnyFullscreen()) {
            container.classList.remove('map-pseudo-fullscreen');
        }
        setTimeout(() => map?.invalidateSize(), 120);
        return;
    }

    if (!requestElementFullscreen(container)) {
        container.classList.add('map-pseudo-fullscreen');
    }
    setTimeout(() => map?.invalidateSize(), 120);
}

function isTrackingMapFullscreen(container) {
    return document.fullscreenElement === container
        || document.webkitFullscreenElement === container
        || container.classList.contains('map-pseudo-fullscreen');
}

function requestElementFullscreen(element) {
    if (element.requestFullscreen) {
        element.requestFullscreen();
        return true;
    }
    if (element.webkitRequestFullscreen) {
        element.webkitRequestFullscreen();
        return true;
    }
    return false;
}

function exitAnyFullscreen() {
    if (document.fullscreenElement && document.exitFullscreen) {
        document.exitFullscreen();
        return true;
    }
    if (document.webkitFullscreenElement && document.webkitExitFullscreen) {
        document.webkitExitFullscreen();
        return true;
    }
    return false;
}

function trackingMapSupportsRotation() {
    return map && typeof map.setBearing === 'function' && typeof map.getBearing === 'function';
}

function rotateTrackingMap(deltaDegrees) {
    if (!trackingMapSupportsRotation()) {
        showError('Map rotation is not supported in this browser.');
        return;
    }
    const current = Number(map.getBearing()) || 0;
    const next = (current + deltaDegrees + 360) % 360;
    map.setBearing(next);
}

function resetTrackingMapRotation() {
    if (!trackingMapSupportsRotation()) {
        showError('Map rotation is not supported in this browser.');
        return;
    }
    map.setBearing(0);
}

async function updateMap(vehicles, geofences) {
    pathUpdateGeneration++;
    const thisUpdateGen = pathUpdateGeneration;
    geofences = geofences || [];
    renderGeofences(geofences);
    
    // Build path per vehicle: merge API path_points with session buffer and current position (so path draws in real time)
    vehicles.forEach(vehicle => {
        const pathPoints = vehicle.path_points || [];
        const latest = vehicle.latest_tracking;
        const current = (latest && latest.latitude != null && latest.longitude != null)
            ? [Number(latest.latitude), Number(latest.longitude)] : null;
        let points = sessionPathByVehicle[vehicle.id] || [];
        if (pathPoints.length >= 2) {
            const apiPoints = pathPoints.map(p => [Number(p.lat), Number(p.lng)]);
            points = apiPoints;
        }
        if (current) {
            const last = points[points.length - 1];
            if (!last || last[0] !== current[0] || last[1] !== current[1]) {
                points.push(current);
            }
        }
        if (points.length > 2000) points = points.slice(-1500);
        sessionPathByVehicle[vehicle.id] = points;
    });
    // Draw/update paths: raw line first (visible immediately), then snap to roads when Mapbox token is set
    const activePathVehicleIds = new Set();
    vehicles.forEach((vehicle, idx) => {
        const points = sessionPathByVehicle[vehicle.id] || [];
        if (points.length < 2) return;
        activePathVehicleIds.add(String(vehicle.id));
        const color = PATH_COLORS[idx % PATH_COLORS.length];
        if (!pathLayers[vehicle.id]) {
            const polyline = L.polyline(points, {
                color: color,
                weight: 5,
                opacity: 0.9,
            }).addTo(map);
            polyline.bindPopup('<strong>' + escapeHtml(vehicle.vehicle_number) + '</strong> – route (live)');
            pathLayers[vehicle.id] = polyline;
        } else {
            pathLayers[vehicle.id].setLatLngs(points);
        }
        const startLatLng = points[0];
        if (!pathStartMarkers[vehicle.id]) {
            const startIcon = L.divIcon({
                className: 'path-start-marker',
                html: '<div style="background:#22c55e; color:#fff; width:24px; height:24px; border-radius:50%; border:2px solid #fff; box-shadow:0 2px 6px rgba(0,0,0,0.4); display:flex; align-items:center; justify-content:center; font-size:10px; font-weight:bold;">S</div>',
                iconSize: [24, 24],
                iconAnchor: [12, 12]
            });
            const startMarker = L.marker(startLatLng, { icon: startIcon }).addTo(map);
            startMarker.bindPopup('<strong>' + escapeHtml(vehicle.vehicle_number) + '</strong> – Start');
            pathStartMarkers[vehicle.id] = startMarker;
        } else {
            pathStartMarkers[vehicle.id].setLatLng(startLatLng);
        }
        // Snap path to roads (Mapbox Map Matching) only when the result is good (don't replace with a bad/short match)
        if (mapboxToken && ENABLE_MAP_MATCHING) {
            const rawPointCount = points.length;
            getMapMatchedPath(points, mapboxToken).then(matched => {
                if (thisUpdateGen !== pathUpdateGeneration) return;
                if (!pathLayers[vehicle.id] || !map.hasLayer(pathLayers[vehicle.id])) return;
                if (!matched || matched.length < 2) return;
                const minPoints = Math.max(2, Math.floor(rawPointCount * 0.15));
                if (matched.length < minPoints) return;
                const rawStart = points[0], rawEnd = points[points.length - 1];
                const matchedStart = matched[0], matchedEnd = matched[matched.length - 1];
                const distStart = Math.abs(matchedStart[0] - rawStart[0]) + Math.abs(matchedStart[1] - rawStart[1]);
                const distEnd = Math.abs(matchedEnd[0] - rawEnd[0]) + Math.abs(matchedEnd[1] - rawEnd[1]);
                if (distStart > 0.05 || distEnd > 0.05) return;
                pathLayers[vehicle.id].setLatLngs(matched);
            });
        }
    });

    Object.keys(pathLayers).forEach(vehicleId => {
        if (!activePathVehicleIds.has(String(vehicleId))) {
            if (map.hasLayer(pathLayers[vehicleId])) map.removeLayer(pathLayers[vehicleId]);
            delete pathLayers[vehicleId];
        }
    });
    Object.keys(pathStartMarkers).forEach(vehicleId => {
        if (!activePathVehicleIds.has(String(vehicleId))) {
            if (map.hasLayer(pathStartMarkers[vehicleId])) map.removeLayer(pathStartMarkers[vehicleId]);
            delete pathStartMarkers[vehicleId];
        }
    });

    const activeMarkerVehicleIds = new Set();
    vehicles.forEach((vehicle, idx) => {
        if (vehicle.latest_tracking && vehicle.latest_tracking.latitude && vehicle.latest_tracking.longitude) {
            const lat = vehicle.latest_tracking.latitude;
            const lng = vehicle.latest_tracking.longitude;
            activeMarkerVehicleIds.add(String(vehicle.id));
            const color = PATH_COLORS[idx % PATH_COLORS.length];
            
            const icon = L.divIcon({
                className: 'vehicle-marker',
                html: `<div style="background: ${color}; width: 22px; height: 22px; border-radius: 50%; border: 2px solid white; box-shadow: 0 2px 6px rgba(0,0,0,0.4);"></div>`,
                iconSize: [22, 22]
            });
            
            const popup = `
                <strong>${escapeHtml(vehicle.vehicle_number)}</strong><br>
                Type: ${escapeHtml(vehicle.vehicle_type)}<br>
                Speed: ${vehicle.latest_tracking.speed ? vehicle.latest_tracking.speed + ' km/h' : 'N/A'}<br>
                Ignition: ${vehicle.latest_tracking.ignition_status === null ? 'N/A' : (vehicle.latest_tracking.ignition_status ? 'ON' : 'OFF')}<br>
                Status: ${escapeHtml(vehicle.status)}<br>
                Last Update: ${new Date(vehicle.latest_tracking.timestamp).toLocaleString()}
            `;
            if (!markers[vehicle.id]) {
                const marker = L.marker([lat, lng], { icon }).addTo(map);
                marker.bindPopup(popup);
                markers[vehicle.id] = marker;
            } else {
                markers[vehicle.id].setLatLng([lat, lng]);
                markers[vehicle.id].setIcon(icon);
                markers[vehicle.id].setPopupContent(popup);
            }
        }
    });

    Object.keys(markers).forEach(vehicleId => {
        if (!activeMarkerVehicleIds.has(String(vehicleId))) {
            if (map.hasLayer(markers[vehicleId])) map.removeLayer(markers[vehicleId]);
            delete markers[vehicleId];
        }
    });
}

function renderGeofences(geofences) {
    const signature = JSON.stringify((geofences || []).map(g => ({
        id: g.id,
        shape_type: g.shape_type || 'circle',
        latitude: g.latitude,
        longitude: g.longitude,
        radius_meters: g.radius_meters,
        polygon_points: g.polygon_points,
        geofence_type: g.geofence_type,
        material_type: g.material_type,
        name: g.name
    })));
    if (signature === geofenceRenderSignature) {
        return;
    }
    geofenceRenderSignature = signature;

    geofenceLayers.forEach(layer => { if (map.hasLayer(layer)) map.removeLayer(layer); });
    geofenceLayers = [];

    geofences.forEach(g => {
        const lat = Number(g.latitude);
        const lng = Number(g.longitude);
        const radius = Number(g.radius_meters) || 100;
        const shapeType = g.shape_type || 'circle';
        if (isNaN(lat) || isNaN(lng)) return;
        const isPit = g.geofence_type === 'pit';
        const color = isPit ? '#2563eb' : '#059669';
        let geofenceLayer = null;

        if (shapeType === 'polygon' && Array.isArray(g.polygon_points) && g.polygon_points.length >= 3) {
            const latLngs = g.polygon_points.map(p => [Number(p.lat), Number(p.lng)]);
            geofenceLayer = L.polygon(latLngs, {
                color: color,
                fillColor: color,
                fillOpacity: 0.12,
                weight: 2
            }).addTo(map);
            geofenceLayer.bindPopup('<strong>' + escapeHtml(g.name || 'Geofence') + '</strong><br>' +
                (g.geofence_type ? escapeHtml(g.geofence_type) : '') + (g.material_type ? ' – ' + escapeHtml(g.material_type) : '') + '<br>Boundary: ' + g.polygon_points.length + ' points');
        } else {
            geofenceLayer = L.circle([lat, lng], {
                radius: radius,
                color: color,
                fillColor: color,
                fillOpacity: 0.12,
                weight: 2,
            }).addTo(map);
            geofenceLayer.bindPopup('<strong>' + escapeHtml(g.name || 'Geofence') + '</strong><br>' +
                (g.geofence_type ? escapeHtml(g.geofence_type) : '') + (g.material_type ? ' – ' + escapeHtml(g.material_type) : '') + '<br>Radius: ' + radius + ' m');
        }

        geofenceLayers.push(geofenceLayer);
    });
}

function updateVehiclesList(vehicles) {
    const container = document.getElementById('vehiclesList');
    
    if (vehicles.length === 0) {
        container.innerHTML = '<div class="text-center text-muted">No vehicles found. Add vehicles in the Vehicles page.</div>';
        return;
    }
    
    const withLocation = vehicles.filter(v => v.latest_tracking && v.latest_tracking.latitude);
    if (withLocation.length === 0) {
        container.innerHTML = `
            <div class="alert alert-info small mb-3">
                <strong>No location data yet.</strong><br>
                Click <strong>Sync from WheelsEye</strong> above to fetch current GPS positions.<br>
                <small>Ensure the vehicle is <strong>Active</strong> and its <strong>Vehicle number</strong> in OMS matches WheelsEye (e.g. RJ07GD5241).</small>
            </div>
            ${vehicles.map(v => vehicleListItem(v)).join('')}
        `;
        return;
    }
    
    container.innerHTML = vehicles.map(v => vehicleListItem(v)).join('');
}

function vehicleListItem(v) {
    const hasLocation = v.latest_tracking && v.latest_tracking.latitude;
    return `
        <div class="mb-3 p-2 border rounded" style="cursor: pointer;" onclick="focusVehicle(${v.id})">
            <div class="d-flex justify-content-between align-items-start">
                <div>
                    <strong>${escapeHtml(v.vehicle_number)}</strong>
                    <span class="badge bg-${getStatusBadgeColor(v.status)} ms-2">${escapeHtml(v.status)}</span>
                </div>
            </div>
            <div class="text-muted small mt-1">
                ${hasLocation ?
                    `<i class="bi bi-geo-alt"></i> ${v.latest_tracking.speed ? v.latest_tracking.speed + ' km/h' : 'Stationary'}<br>
                     <small>Ignition: ${v.latest_tracking.ignition_status === null ? 'N/A' : (v.latest_tracking.ignition_status ? 'ON' : 'OFF')}</small><br>
                     <small>${new Date(v.latest_tracking.timestamp).toLocaleString()}</small>` :
                    '<span class="text-muted">No location data</span>'
                }
            </div>
        </div>
    `;
}

function focusVehicle(id) {
    if (markers[id]) {
        map.panTo(markers[id].getLatLng());
        markers[id].openPopup();
    }
}

function getStatusColor(status) {
    switch(status) {
        case 'active': return '#28a745';
        case 'maintenance': return '#ffc107';
        default: return '#6c757d';
    }
}

function getStatusBadgeColor(status) {
    switch(status) {
        case 'active': return 'success';
        case 'maintenance': return 'warning';
        default: return 'secondary';
    }
}

function doAutoRefreshCycle() {
    // Do not sync WheelsEye on every poll — that blocks PHP-FPM and causes 504s site-wide.
    loadTracking({ syncNow: false, pathHours: 6, pathLimit: 500 });
}

function toggleAutoRefresh(runImmediate = true) {
    const enabled = document.getElementById('autoRefresh').checked;
    
    if (enabled) {
        if (autoRefreshInterval) {
            clearInterval(autoRefreshInterval);
        }
        if (runImmediate) {
            doAutoRefreshCycle();
        }
        autoRefreshInterval = setInterval(doAutoRefreshCycle, 10000); // every 10s fetch live synced data
    } else {
        if (autoRefreshInterval) {
            clearInterval(autoRefreshInterval);
            autoRefreshInterval = null;
        }
    }
}

function escapeHtml(text) {
    const div = document.createElement('div');
    div.textContent = text;
    return div.innerHTML;
}

function showError(msg) {
    const container = document.getElementById('error-container');
    if (!container) return;
    if (!msg || String(msg).trim() === '') {
        container.style.display = 'none';
        container.textContent = '';
        return;
    }
    container.textContent = msg;
    container.style.display = 'block';
    setTimeout(() => { container.style.display = 'none'; container.textContent = ''; }, 5000);
}

// Initialize map and load data
document.addEventListener('DOMContentLoaded', () => {
    if (typeof L === 'undefined') {
        showError('Map assets failed to load. Please refresh the page.');
        return;
    }
    initMap();
    doAutoRefreshCycle();
    loadSyncStatus();
    toggleAutoRefresh(false);
    const coordInput = document.getElementById('trackingCoordInput');
    coordInput.addEventListener('keydown', (event) => {
        if (event.key === 'Enter') {
            event.preventDefault();
            searchTrackingCoordinates();
        }
    });
    const onFullscreenChanged = () => {
        if (map) {
            setTimeout(() => map.invalidateSize(), 120);
        }
        const container = document.getElementById('trackingMapContainer');
        const nativeFullscreenActive = document.fullscreenElement === container || document.webkitFullscreenElement === container;
        if (!nativeFullscreenActive) {
            container.classList.remove('map-pseudo-fullscreen');
        }
    };
    document.addEventListener('fullscreenchange', onFullscreenChanged);
    document.addEventListener('webkitfullscreenchange', onFullscreenChanged);
});
</script>
