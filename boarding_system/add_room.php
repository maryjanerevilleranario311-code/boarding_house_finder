<?php
include 'db.php';

$userId = (int)($_SESSION['user']['id'] ?? 0);
$role   = (string)($_SESSION['user']['role'] ?? '');

if ($userId <= 0) {
    header('Location: login.php');
    exit;
}
if ($role !== 'owner') {
    header('Location: renter_dashboard.php');
    exit;
}

$errorMessage = '';

if (isset($_POST['add'])) {
    $title   = trim((string)($_POST['title']       ?? ''));
    $desc    = trim((string)($_POST['description'] ?? ''));
    $price   = trim((string)($_POST['price']       ?? ''));
    $address = trim((string)($_POST['address']     ?? ''));
    $lat     = trim((string)($_POST['lat']         ?? ''));
    $lng     = trim((string)($_POST['lng']         ?? ''));

    if ($title === '' || $desc === '' || $price === '' || $address === '') {
        $errorMessage = 'Please fill in all fields including the address.';
    } elseif (!is_numeric($price) || (float)$price < 0) {
        $errorMessage = 'Please enter a valid price.';
    } else {
        $uploadDir = __DIR__ . DIRECTORY_SEPARATOR . 'upload' . DIRECTORY_SEPARATOR;
        if (!is_dir($uploadDir)) {
            @mkdir($uploadDir, 0755, true);
        }

        $savedFiles = [];
        $files = $_FILES['images'] ?? null;

        if ($files && is_array($files['name'] ?? null)) {
            foreach ($files['name'] as $i => $originalName) {
                $err = $files['error'][$i] ?? UPLOAD_ERR_NO_FILE;
                if ($err === UPLOAD_ERR_NO_FILE) continue;
                if ($err !== UPLOAD_ERR_OK) {
                    $errorMessage = 'One or more images failed to upload.';
                    break;
                }

                $tmpPath = (string)($files['tmp_name'][$i] ?? '');
                if ($tmpPath === '' || !is_uploaded_file($tmpPath)) {
                    $errorMessage = 'Invalid upload detected.';
                    break;
                }

                $ext = strtolower(pathinfo((string)$originalName, PATHINFO_EXTENSION));
                if (!in_array($ext, ['jpg', 'jpeg', 'png', 'webp', 'gif'], true)) {
                    $errorMessage = 'Images must be JPG, PNG, WEBP, or GIF.';
                    break;
                }

                $safeBase = preg_replace('/[^a-zA-Z0-9_-]+/', '-', pathinfo((string)$originalName, PATHINFO_FILENAME));
                $safeBase = trim((string)$safeBase, '-') ?: 'room-image';
                $newName  = $safeBase . '-' . bin2hex(random_bytes(6)) . '.' . $ext;

                if (!move_uploaded_file($tmpPath, $uploadDir . $newName)) {
                    $errorMessage = 'Failed to save one or more images.';
                    break;
                }

                $savedFiles[] = $newName;
            }
        }

        if ($errorMessage === '' && count($savedFiles) === 0) {
            $errorMessage = 'Please upload at least one image.';
        }

        if ($errorMessage === '') {
            $stmt = $conn->prepare(
                "INSERT INTO rooms (owner_id, title, description, price, image, address, latitude, longitude)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?)"
            );
            if ($stmt) {
                $imagesValue = implode(',', $savedFiles);
                $latVal = is_numeric($lat) ? (float)$lat : null;
                $lngVal = is_numeric($lng) ? (float)$lng : null;
                $stmt->bind_param('isssssdd', $userId, $title, $desc, $price, $imagesValue, $address, $latVal, $lngVal);
                if ($stmt->execute()) {
                    $stmt->close();
                    header('Location: owner_dashboard.php');
                    exit;
                }
                $stmt->close();
            }
            $errorMessage = 'Database error: could not add room.';
        }
    }
}
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Add Room</title>

    <!-- Leaflet CSS (free, open-source) -->
    <link rel="stylesheet" href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css" />

    <style>
        :root {
            --bg: #0b1220;
            --card: rgba(255,255,255,.06);
            --card-border: rgba(255,255,255,.12);
            --text: #e7ecff;
            --muted: rgba(231,236,255,.72);
            --focus: rgba(110,168,254,.45);
        }
        * { box-sizing: border-box; }
        body {
            margin: 0;
            font-family: system-ui, -apple-system, Segoe UI, Roboto, Arial, sans-serif;
            color: var(--text);
            background:
                radial-gradient(1000px 600px at 20% 10%, rgba(110,168,254,.22), transparent 60%),
                radial-gradient(900px 520px at 90% 20%, rgba(55,214,122,.12), transparent 55%),
                var(--bg);
            min-height: 100vh;
            display: grid;
            place-items: center;
            padding: 24px 14px;
        }
        .card {
            width: min(720px, 100%);
            background: var(--card);
            border: 1px solid var(--card-border);
            border-radius: 16px;
            padding: 22px 18px;
            backdrop-filter: blur(10px);
            box-shadow: 0 18px 60px rgba(0,0,0,.45);
        }
        .top {
            display: flex;
            align-items: center;
            justify-content: space-between;
            margin-bottom: 14px;
        }
        h2 { margin: 0; font-size: 22px; }
        .back {
            display: inline-flex;
            align-items: center;
            padding: 9px 12px;
            border-radius: 12px;
            border: 1px solid var(--card-border);
            background: rgba(255,255,255,.06);
            text-decoration: none;
            color: var(--text);
            font-size: 14px;
        }
        .back:hover { background: rgba(255,255,255,.10); border-color: rgba(110,168,254,.45); }
        .grid { display: grid; grid-template-columns: 1fr 1fr; gap: 12px; }
        .grid .full { grid-column: 1 / -1; }
        @media (max-width: 640px) { .grid { grid-template-columns: 1fr; } }
        label { display: block; font-size: 13px; color: var(--muted); margin: 2px 0 6px; }
        input[type="text"],
        input[type="number"],
        textarea {
            width: 100%;
            border-radius: 12px;
            border: 1px solid rgba(255,255,255,.14);
            background: rgba(255,255,255,.06);
            color: var(--text);
            padding: 11px 12px;
            outline: none;
        }
        textarea { min-height: 120px; resize: vertical; line-height: 1.4; }
        input:focus, textarea:focus {
            border-color: rgba(110,168,254,.6);
            box-shadow: 0 0 0 4px var(--focus);
        }
        input[type="file"] {
            width: 100%;
            padding: 10px 12px;
            border-radius: 12px;
            border: 1px dashed rgba(255,255,255,.22);
            background: rgba(255,255,255,.05);
            color: var(--muted);
        }
        .hint { margin-top: 6px; font-size: 12px; color: var(--muted); }

        /* Address + map section */
        .address-wrap { position: relative; }
        .addr-status {
            position: absolute;
            right: 12px;
            top: 50%;
            transform: translateY(-50%);
            font-size: 12px;
            color: var(--muted);
            pointer-events: none;
        }
        #map-wrap {
            margin-top: 10px;
            border-radius: 14px;
            overflow: hidden;
            border: 1px solid rgba(255,255,255,.14);
            height: 260px;
            display: none; /* hidden until first geocode */
            position: relative;
        }
        #map-wrap.visible { display: block; }
        #map { width: 100%; height: 100%; }
        #map-note {
            position: absolute;
            bottom: 0; left: 0; right: 0;
            background: rgba(11,18,32,.72);
            backdrop-filter: blur(6px);
            padding: 6px 10px;
            font-size: 11px;
            color: var(--muted);
            z-index: 500;
        }
        #map-not-found {
            margin-top: 8px;
            padding: 8px 12px;
            border-radius: 10px;
            border: 1px solid rgba(255,107,107,.28);
            background: rgba(255,107,107,.10);
            font-size: 12px;
            color: rgba(231,236,255,.9);
            display: none;
        }

        .actions { display: flex; justify-content: flex-end; margin-top: 14px; }
        button[type="submit"] {
            border: 0;
            border-radius: 12px;
            padding: 11px 18px;
            background: linear-gradient(135deg, rgba(110,168,254,.95), rgba(110,168,254,.65));
            color: #081022;
            font-weight: 700;
            cursor: pointer;
            transition: transform 120ms ease, filter 120ms ease;
        }
        button[type="submit"]:hover { transform: translateY(-1px); filter: brightness(1.03); }
        .msg {
            border-radius: 12px;
            padding: 10px 12px;
            margin: 0 0 12px;
            border: 1px solid transparent;
            font-size: 13px;
        }
        .msg.error {
            background: rgba(255,107,107,.12);
            border-color: rgba(255,107,107,.28);
            color: rgba(231,236,255,.95);
        }

        /* Override Leaflet popup to fit dark theme */
        .leaflet-popup-content-wrapper {
            background: #12192e;
            color: #e7ecff;
            border: 1px solid rgba(255,255,255,.14);
            box-shadow: 0 6px 24px rgba(0,0,0,.5);
        }
        .leaflet-popup-tip { background: #12192e; }
        .leaflet-control-attribution { font-size: 10px !important; }
    </style>
</head>
<body>
<div class="card">
    <div class="top">
        <h2>Add Room</h2>
        <a class="back" href="owner_dashboard.php">← Back</a>
    </div>

    <?php if ($errorMessage !== ''): ?>
        <div class="msg error"><?php echo htmlspecialchars($errorMessage, ENT_QUOTES, 'UTF-8'); ?></div>
    <?php endif; ?>

    <form method="POST" enctype="multipart/form-data">
        <!-- Hidden fields to carry resolved coordinates -->
        <input type="hidden" name="lat" id="hiddenLat">
        <input type="hidden" name="lng" id="hiddenLng">

        <div class="grid">
            <div>
                <label for="title">Room Title</label>
                <input id="title" type="text" name="title"
                    placeholder="e.g., Cozy Single Room"
                    value="<?php echo htmlspecialchars((string)($_POST['title'] ?? ''), ENT_QUOTES, 'UTF-8'); ?>"
                    required>
            </div>
            <div>
                <label for="price">Price</label>
                <input id="price" type="number" name="price"
                    placeholder="e.g., 2500" min="0" step="0.01"
                    value="<?php echo htmlspecialchars((string)($_POST['price'] ?? ''), ENT_QUOTES, 'UTF-8'); ?>"
                    required>
            </div>
            <div class="full">
                <label for="description">Description</label>
                <textarea id="description" name="description"
                    placeholder="Describe the room..." required><?php echo htmlspecialchars((string)($_POST['description'] ?? ''), ENT_QUOTES, 'UTF-8'); ?></textarea>
            </div>

            <!-- Address + live map -->
            <div class="full">
                <label for="address">Address</label>
                <div class="address-wrap">
                    <input id="address" type="text" name="address"
                        placeholder="e.g., 123 Main St, Tandag City, Surigao del Sur"
                        value="<?php echo htmlspecialchars((string)($_POST['address'] ?? ''), ENT_QUOTES, 'UTF-8'); ?>"
                        autocomplete="off" required>
                    <span class="addr-status" id="addrStatus"></span>
                </div>
                <div class="hint">Type your full address — the map will update automatically.</div>
                <div id="map-not-found">Address not found. Try adding more detail (city, province).</div>
                <div id="map-wrap">
                    <div id="map"></div>
                    <div id="map-note">📍 Drag the marker to fine-tune the location.</div>
                </div>
            </div>

            <!-- Images -->
            <div class="full">
                <label for="images">Room Images</label>
                <input id="images" type="file" name="images[]" accept="image/*" multiple required>
                <div class="hint">You can select multiple images (JPG, PNG, WEBP, GIF).</div>
            </div>
        </div>

        <div class="actions">
            <button type="submit" name="add">Add Room</button>
        </div>
    </form>
</div>

<!-- Leaflet JS (free, open-source) -->
<script src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js"></script>
<script>
(function () {
    const addressInput = document.getElementById('address');
    const addrStatus   = document.getElementById('addrStatus');
    const mapWrap      = document.getElementById('map-wrap');
    const notFound     = document.getElementById('map-not-found');
    const hiddenLat    = document.getElementById('hiddenLat');
    const hiddenLng    = document.getElementById('hiddenLng');

    let map    = null;
    let marker = null;
    let timer  = null;

    /* ── Init Leaflet map (called once) ── */
    function initMap(lat, lng) {
        mapWrap.classList.add('visible');

        if (!map) {
            map = L.map('map', { zoomControl: true }).setView([lat, lng], 16);

            L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
                attribution: '© <a href="https://www.openstreetmap.org/copyright" target="_blank">OpenStreetMap</a> contributors',
                maxZoom: 19
            }).addTo(map);
        }

        if (marker) {
            marker.setLatLng([lat, lng]);
            map.setView([lat, lng], 16);
        } else {
            marker = L.marker([lat, lng], { draggable: true }).addTo(map);
            marker.on('dragend', function () {
                const pos = marker.getLatLng();
                hiddenLat.value = pos.lat.toFixed(7);
                hiddenLng.value = pos.lng.toFixed(7);
            });
        }

        hiddenLat.value = lat.toFixed(7);
        hiddenLng.value = lng.toFixed(7);

        /* Leaflet needs a size hint after becoming visible */
        setTimeout(() => map.invalidateSize(), 50);
    }

    /* ── Nominatim geocode (OpenStreetMap, free, no key needed) ── */
    async function geocode(query) {
        addrStatus.textContent = 'Searching…';
        notFound.style.display = 'none';

        const url = 'https://nominatim.openstreetmap.org/search?format=json&limit=1&q='
                  + encodeURIComponent(query);

        try {
            const res  = await fetch(url, {
                headers: { 'Accept-Language': 'en', 'User-Agent': 'BoardingRoomSystem/1.0' }
            });
            const data = await res.json();

            if (data && data.length > 0) {
                const lat = parseFloat(data[0].lat);
                const lng = parseFloat(data[0].lon);
                addrStatus.textContent = '✓ Found';
                initMap(lat, lng);
            } else {
                addrStatus.textContent = '';
                notFound.style.display = 'block';
            }
        } catch (_) {
            addrStatus.textContent = 'Network error';
        }
    }

    /* ── Debounce: wait 700 ms after user stops typing ── */
    addressInput.addEventListener('input', function () {
        clearTimeout(timer);
        const val = this.value.trim();

        if (val.length < 5) {
            addrStatus.textContent = '';
            notFound.style.display = 'none';
            return;
        }

        addrStatus.textContent = '…';
        timer = setTimeout(() => geocode(val), 700);
    });

    /* ── If address was pre-filled (e.g. after a failed submit), geocode it ── */
    const preloaded = addressInput.value.trim();
    if (preloaded.length >= 5) geocode(preloaded);
})();
</script>
</body>
</html>