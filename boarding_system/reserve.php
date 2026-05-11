<?php
include 'db.php';

$userId = (int)($_SESSION['user']['id'] ?? 0);
$role   = (string)($_SESSION['user']['role'] ?? '');

if ($userId <= 0) {
    header('Location: login.php');
    exit;
}
if ($role === 'owner') {
    header('Location: owner_dashboard.php');
    exit;
}
if ($role !== 'renter') {
    header('Location: login.php');
    exit;
}

$roomId = isset($_GET['room']) ? (int)$_GET['room'] : 0;
if ($roomId <= 0) {
    header('Location: renter_dashboard.php');
    exit;
}

$stmt = $conn->prepare("SELECT id, title, price, description, image FROM rooms WHERE id = ? LIMIT 1");
$stmt->bind_param('i', $roomId);
$stmt->execute();
$room = $stmt->get_result()->fetch_assoc();
$stmt->close();

if (!$room) {
    header('Location: renter_dashboard.php');
    exit;
}

$title     = htmlspecialchars((string)($room['title'] ?? ''), ENT_QUOTES, 'UTF-8');
$price     = htmlspecialchars((string)($room['price'] ?? ''), ENT_QUOTES, 'UTF-8');
$desc      = htmlspecialchars((string)($room['description'] ?? ''), ENT_QUOTES, 'UTF-8');
$images    = array_values(array_filter(array_map('trim', explode(',', (string)($room['image'] ?? ''))), static fn($v) => $v !== ''));
$mainImage = htmlspecialchars($images[0] ?? '', ENT_QUOTES, 'UTF-8');

$error     = '';
$success   = '';
$startDate = (string)($_POST['start_date'] ?? '');
$endDate   = (string)($_POST['end_date']   ?? '');
$note      = (string)($_POST['note']       ?? '');

function isValidDate(string $date): bool {
    if ($date === '') return false;
    $dt = DateTime::createFromFormat('Y-m-d', $date);
    return $dt instanceof DateTime && $dt->format('Y-m-d') === $date;
}

if (isset($_POST['reserve'])) {
    $startDate = trim($startDate);
    $endDate   = trim($endDate);
    $note      = trim($note);

    if (!isValidDate($startDate) || !isValidDate($endDate)) {
        $error = 'Please provide a valid start and end date.';
    } elseif ($endDate < $startDate) {
        $error = 'End date must be the same as or after start date.';
    } elseif (mb_strlen($note) > 500) {
        $error = 'Note is too long (max 500 characters).';
    } else {
        // Handle down payment file upload
        $downpaymentFile = null;
        $dpFile = $_FILES['downpayment'] ?? null;

        if (!$dpFile || ($dpFile['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
            $error = 'Please upload your down payment proof.';
        } elseif (($dpFile['error'] ?? UPLOAD_ERR_OK) !== UPLOAD_ERR_OK) {
            $error = 'Down payment file failed to upload.';
        } else {
            $tmpPath     = (string)($dpFile['tmp_name'] ?? '');
            $origName    = (string)($dpFile['name']     ?? '');
            $ext         = strtolower(pathinfo($origName, PATHINFO_EXTENSION));
            $allowedExts = ['jpg', 'jpeg', 'png', 'webp', 'gif', 'pdf'];

            if (!is_uploaded_file($tmpPath)) {
                $error = 'Invalid file upload.';
            } elseif (!in_array($ext, $allowedExts, true)) {
                $error = 'Down payment proof must be JPG, PNG, WEBP, GIF, or PDF.';
            } elseif ($dpFile['size'] > 5 * 1024 * 1024) {
                $error = 'File is too large. Maximum size is 5 MB.';
            } else {
                $payDir = __DIR__ . DIRECTORY_SEPARATOR . 'payments' . DIRECTORY_SEPARATOR;
                if (!is_dir($payDir)) {
                    @mkdir($payDir, 0755, true);
                }

                $safeBase = preg_replace('/[^a-zA-Z0-9_-]+/', '-', pathinfo($origName, PATHINFO_FILENAME));
                $safeBase = trim((string)$safeBase, '-') ?: 'payment';
                $newName  = $safeBase . '-' . bin2hex(random_bytes(6)) . '.' . $ext;

                if (!move_uploaded_file($tmpPath, $payDir . $newName)) {
                    $error = 'Failed to save down payment file.';
                } else {
                    $downpaymentFile = $newName;
                }
            }
        }

        if ($error === '' && $downpaymentFile !== null) {
            $status    = 'pending';
            $createdAt = (new DateTime('now'))->format('Y-m-d H:i:s');

            $stmt = $conn->prepare(
                "INSERT INTO reservations (room_id, renter_id, start_date, end_date, note, status, created_at, downpayment_file)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?)"
            );
            if ($stmt) {
                $stmt->bind_param('iisssss s', $roomId, $userId, $startDate, $endDate, $note, $status, $createdAt, $downpaymentFile);
                if ($stmt->execute()) {
                    $stmt->close();
                    $success   = 'Reservation submitted with down payment proof! Please wait for owner confirmation.';
                    $startDate = '';
                    $endDate   = '';
                    $note      = '';
                } else {
                    $stmt->close();
                    // Clean up saved file if DB insert failed
                    @unlink($payDir . $downpaymentFile);
                    $error = 'Database error: could not save reservation.';
                }
            } else {
                @unlink($payDir . $downpaymentFile);
                $error = 'Database error: could not prepare reservation.';
            }
        }
    }
}
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Reserve – <?php echo $title; ?></title>
    <style>
        :root {
            --bg: #0b1020;
            --card: rgba(255,255,255,.06);
            --border: rgba(255,255,255,.12);
            --text: rgba(255,255,255,.92);
            --muted: rgba(255,255,255,.70);
            --accent: #6ea8fe;
        }
        * { box-sizing: border-box; }
        body {
            margin: 0;
            font-family: system-ui, -apple-system, Segoe UI, Roboto, Arial, sans-serif;
            background:
                radial-gradient(1200px 600px at 10% 0%, rgba(110,168,254,.22), transparent 55%),
                radial-gradient(900px 500px at 90% 10%, rgba(155,140,255,.18), transparent 55%),
                var(--bg);
            color: var(--text);
            line-height: 1.5;
        }
        .container { max-width: 1000px; margin: 0 auto; padding: 28px 18px 60px; }
        .topbar {
            display: flex; gap: 12px; align-items: center; justify-content: space-between;
            padding: 14px 16px; border: 1px solid var(--border);
            background: rgba(255,255,255,.04); border-radius: 14px;
            backdrop-filter: blur(10px);
        }
        .left { display: flex; gap: 10px; align-items: center; min-width: 0; }
        .btn {
            display: inline-flex; align-items: center;
            padding: 10px 12px; border-radius: 12px;
            border: 1px solid var(--border); background: rgba(255,255,255,.06);
            text-decoration: none; color: inherit; white-space: nowrap;
        }
        .btn:hover { background: rgba(255,255,255,.10); border-color: rgba(110,168,254,.45); }
        h1 { margin: 0; font-size: 18px; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
        .grid { margin-top: 16px; display: grid; grid-template-columns: 1.15fr .85fr; gap: 14px; }
        @media (max-width: 900px) { .grid { grid-template-columns: 1fr; } }
        .card { border: 1px solid var(--border); background: var(--card); border-radius: 16px; overflow: hidden; }
        .media { padding: 14px; }
        .media img {
            width: 100%; height: 360px; object-fit: cover;
            border-radius: 14px; border: 1px solid rgba(255,255,255,.10);
            background: rgba(0,0,0,.2);
        }
        @media (max-width: 900px) { .media img { height: 240px; } }
        .body { padding: 14px; }
        .price {
            display: inline-flex; align-items: center; gap: 8px;
            font-weight: 800; padding: 8px 10px; border-radius: 999px;
            border: 1px solid rgba(110,168,254,.35);
            background: linear-gradient(90deg, rgba(110,168,254,.18), rgba(155,140,255,.14));
            margin-bottom: 10px;
        }
        .label { font-size: 12px; color: var(--muted); margin: 10px 0 6px; letter-spacing: .08em; text-transform: uppercase; font-weight: 800; }
        .desc  { color: rgba(255,255,255,.86); white-space: pre-wrap; font-size: 14px; }

        /* Form card */
        .form { padding: 18px; display: flex; flex-direction: column; gap: 14px; }
        .form-title {
            font-size: 16px; font-weight: 900;
            padding-bottom: 12px;
            border-bottom: 1px solid rgba(255,255,255,.08);
            margin: 0;
        }
        .field { display: flex; flex-direction: column; gap: 6px; }
        label { font-size: 13px; color: var(--muted); }
        input[type="date"],
        textarea {
            width: 100%; padding: 11px 12px; border-radius: 12px;
            border: 1px solid rgba(255,255,255,.14); background: rgba(255,255,255,.06);
            color: var(--text); outline: none;
        }
        textarea { min-height: 90px; resize: vertical; line-height: 1.4; }
        input[type="date"]:focus, textarea:focus {
            border-color: rgba(110,168,254,.6); box-shadow: 0 0 0 4px rgba(110,168,254,.18);
        }

        /* Down payment upload zone */
        .upload-zone {
            border: 2px dashed rgba(110,168,254,.35);
            border-radius: 14px;
            background: rgba(110,168,254,.05);
            padding: 20px 14px;
            text-align: center;
            cursor: pointer;
            transition: border-color .2s, background .2s;
            position: relative;
        }
        .upload-zone:hover,
        .upload-zone.dragover {
            border-color: rgba(110,168,254,.7);
            background: rgba(110,168,254,.10);
        }
        .upload-zone input[type="file"] {
            position: absolute; inset: 0; opacity: 0; cursor: pointer; width: 100%; height: 100%;
        }
        .upload-icon { font-size: 32px; margin-bottom: 8px; }
        .upload-zone .zone-title { font-weight: 700; font-size: 14px; margin-bottom: 4px; }
        .upload-zone .zone-sub   { font-size: 12px; color: var(--muted); }
        .upload-zone .zone-types { font-size: 11px; color: rgba(255,255,255,.45); margin-top: 6px; }

        /* Preview strip */
        #dp-preview {
            display: none;
            align-items: center;
            gap: 12px;
            padding: 10px 12px;
            border-radius: 12px;
            border: 1px solid rgba(55,214,122,.28);
            background: rgba(55,214,122,.07);
            font-size: 13px;
        }
        #dp-preview.show { display: flex; }
        #dp-preview img { width: 52px; height: 52px; object-fit: cover; border-radius: 8px; border: 1px solid rgba(255,255,255,.14); flex-shrink: 0; }
        #dp-preview .pdf-icon { font-size: 36px; flex-shrink: 0; }
        #dp-preview .file-info { flex: 1; min-width: 0; }
        #dp-preview .file-name { font-weight: 700; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
        #dp-preview .file-size { font-size: 12px; color: var(--muted); }
        #dp-clear {
            background: none; border: none; color: var(--muted);
            cursor: pointer; font-size: 18px; padding: 2px 6px; border-radius: 6px;
        }
        #dp-clear:hover { color: var(--text); background: rgba(255,255,255,.08); }

        .submit-btn {
            width: 100%; padding: 12px; border-radius: 12px; border: 0;
            cursor: pointer; font-weight: 800; font-size: 15px;
            background: linear-gradient(135deg, rgba(110,168,254,.95), rgba(155,140,255,.70));
            color: #071026;
            transition: filter 120ms, transform 120ms;
        }
        .submit-btn:hover { filter: brightness(1.04); transform: translateY(-1px); }
        .submit-btn:active { transform: translateY(0); }

        .hint { font-size: 12px; color: var(--muted); }
        .divider { height: 1px; background: rgba(255,255,255,.08); border: 0; }

        .msg { margin: 0; padding: 10px 12px; border-radius: 12px; border: 1px solid transparent; font-size: 13px; }
        .msg.error   { border-color: rgba(255,107,107,.35); background: rgba(255,107,107,.12); }
        .msg.success { border-color: rgba(55,214,122,.28);  background: rgba(55,214,122,.12); font-weight: 700; }
    </style>
</head>
<body>
<div class="container">
    <div class="topbar">
        <div class="left">
            <a class="btn" href="renter_room_details.php?id=<?php echo $roomId; ?>">← Back</a>
            <h1 title="<?php echo $title; ?>">Reserve: <?php echo $title; ?></h1>
        </div>
        <a class="btn" href="logout.php">Logout</a>
    </div>

    <div class="grid">
        <!-- Left: room info -->
        <div class="card">
            <div class="media">
                <img src="upload/<?php echo $mainImage; ?>" alt="<?php echo $title; ?>" loading="eager">
            </div>
            <div class="body">
                <div class="price">Price: <?php echo $price; ?></div>
                <div class="label">Description</div>
                <div class="desc"><?php echo $desc; ?></div>
            </div>
        </div>

        <!-- Right: reservation form -->
        <div class="card">
            <form method="post" enctype="multipart/form-data">
                <div class="form">
                    <h3 class="form-title">Reservation Details</h3>

                    <?php if ($error !== ''): ?>
                        <div class="msg error"><?php echo htmlspecialchars($error, ENT_QUOTES, 'UTF-8'); ?></div>
                    <?php endif; ?>
                    <?php if ($success !== ''): ?>
                        <div class="msg success"><?php echo htmlspecialchars($success, ENT_QUOTES, 'UTF-8'); ?></div>
                    <?php endif; ?>

                    <div class="field">
                        <label for="start_date">Start date</label>
                        <input id="start_date" type="date" name="start_date"
                            value="<?php echo htmlspecialchars($startDate, ENT_QUOTES, 'UTF-8'); ?>" required>
                    </div>

                    <div class="field">
                        <label for="end_date">End date</label>
                        <input id="end_date" type="date" name="end_date"
                            value="<?php echo htmlspecialchars($endDate, ENT_QUOTES, 'UTF-8'); ?>" required>
                    </div>

                    <div class="field">
                        <label for="note">Note (optional)</label>
                        <textarea id="note" name="note"
                            placeholder="Any message for the owner..."><?php echo htmlspecialchars($note, ENT_QUOTES, 'UTF-8'); ?></textarea>
                        <span class="hint">Max 500 characters.</span>
                    </div>

                    <hr class="divider">

                    <!-- Down payment upload -->
                    <div class="field">
                        <label>Down Payment Proof <span style="color:rgba(255,107,107,.85)">*</span></label>

                        <div class="upload-zone" id="dpZone">
                            <input type="file" name="downpayment" id="dpInput"
                                accept=".jpg,.jpeg,.png,.webp,.gif,.pdf" required>
                            <div class="upload-icon">💳</div>
                            <div class="zone-title">Click or drag your payment receipt here</div>
                            <div class="zone-sub">Screenshot, photo, or scanned PDF of your payment</div>
                            <div class="zone-types">JPG · PNG · WEBP · GIF · PDF &nbsp;|&nbsp; Max 5 MB</div>
                        </div>

                        <!-- Preview after file is chosen -->
                        <div id="dp-preview">
                            <span class="pdf-icon" id="dp-pdf-icon" style="display:none">📄</span>
                            <img id="dp-img-preview" src="" alt="preview" style="display:none">
                            <div class="file-info">
                                <div class="file-name" id="dp-file-name"></div>
                                <div class="file-size" id="dp-file-size"></div>
                            </div>
                            <button type="button" id="dp-clear" title="Remove file">✕</button>
                        </div>

                        <span class="hint">Upload proof that you have paid the down payment (e.g. GCash screenshot, bank transfer receipt).</span>
                    </div>

                    <button class="submit-btn" type="submit" name="reserve">Submit Reservation</button>
                </div>
            </form>
        </div>
    </div>
</div>

<script>
(function () {
    const input   = document.getElementById('dpInput');
    const zone    = document.getElementById('dpZone');
    const preview = document.getElementById('dp-preview');
    const imgPrev = document.getElementById('dp-img-preview');
    const pdfIcon = document.getElementById('dp-pdf-icon');
    const fname   = document.getElementById('dp-file-name');
    const fsize   = document.getElementById('dp-file-size');
    const clear   = document.getElementById('dp-clear');

    function formatBytes(b) {
        if (b < 1024)       return b + ' B';
        if (b < 1024*1024)  return (b/1024).toFixed(1) + ' KB';
        return (b/(1024*1024)).toFixed(1) + ' MB';
    }

    function showPreview(file) {
        fname.textContent = file.name;
        fsize.textContent = formatBytes(file.size);
        preview.classList.add('show');
        zone.style.display = 'none';

        if (file.type === 'application/pdf') {
            imgPrev.style.display = 'none';
            pdfIcon.style.display = 'block';
        } else {
            pdfIcon.style.display = 'none';
            imgPrev.style.display = 'block';
            const reader = new FileReader();
            reader.onload = e => { imgPrev.src = e.target.result; };
            reader.readAsDataURL(file);
        }
    }

    function resetZone() {
        input.value          = '';
        preview.classList.remove('show');
        imgPrev.style.display = 'none';
        pdfIcon.style.display = 'none';
        imgPrev.src           = '';
        zone.style.display    = '';
    }

    input.addEventListener('change', function () {
        if (this.files && this.files[0]) showPreview(this.files[0]);
    });

    clear.addEventListener('click', resetZone);

    // Drag-and-drop
    zone.addEventListener('dragover',  e => { e.preventDefault(); zone.classList.add('dragover'); });
    zone.addEventListener('dragleave', () => zone.classList.remove('dragover'));
    zone.addEventListener('drop', function (e) {
        e.preventDefault();
        zone.classList.remove('dragover');
        const file = e.dataTransfer.files[0];
        if (!file) return;

        // Inject file into the input via DataTransfer
        const dt = new DataTransfer();
        dt.items.add(file);
        input.files = dt.files;
        showPreview(file);
    });
})();
</script>
</body>
</html>