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

$roomId = isset($_GET['id']) ? (int)$_GET['id'] : 0;
if ($roomId <= 0) {
    header('Location: owner_dashboard.php');
    exit;
}

$errorMessage = '';

// Fetch room belonging to this owner
$stmt = $conn->prepare("SELECT id, title, description, price FROM rooms WHERE id = ? AND owner_id = ? LIMIT 1");
$stmt->bind_param('ii', $roomId, $userId);
$stmt->execute();
$room = $stmt->get_result()->fetch_assoc();
$stmt->close();

if (!$room) {
    header('Location: owner_dashboard.php');
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['save'])) {
    $title = trim((string)($_POST['title'] ?? ''));
    $desc  = trim((string)($_POST['description'] ?? ''));
    $price = trim((string)($_POST['price'] ?? ''));

    if ($title === '' || $desc === '' || $price === '') {
        $errorMessage = 'Please fill in all fields.';
    } elseif (!is_numeric($price) || (float)$price < 0) {
        $errorMessage = 'Please enter a valid price.';
    } else {
        $stmt = $conn->prepare("UPDATE rooms SET title = ?, description = ?, price = ? WHERE id = ? AND owner_id = ?");
        $stmt->bind_param('ssdii', $title, $desc, $price, $roomId, $userId);
        if ($stmt->execute()) {
            $stmt->close();
            header('Location: owner_dashboard.php');
            exit;
        }
        $stmt->close();
        $errorMessage = 'Database error: could not update room.';
    }
}

$titleVal = htmlspecialchars((string)($room['title'] ?? ''), ENT_QUOTES, 'UTF-8');
$descVal  = htmlspecialchars((string)($room['description'] ?? ''), ENT_QUOTES, 'UTF-8');
$priceVal = htmlspecialchars((string)($room['price'] ?? ''), ENT_QUOTES, 'UTF-8');
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Edit Room</title>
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
        a { color: inherit; }
        .card {
            width: min(720px, 100%);
            background: var(--card);
            border: 1px solid var(--card-border);
            border-radius: 16px;
            padding: 18px 18px 22px;
            backdrop-filter: blur(10px);
            box-shadow: 0 18px 60px rgba(0,0,0,.45);
        }
        .top {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 12px;
            margin-bottom: 12px;
        }
        h2 { margin: 0; font-size: 20px; }
        .back {
            display: inline-flex;
            align-items: center;
            gap: 8px;
            padding: 10px 12px;
            border-radius: 12px;
            border: 1px solid rgba(255,255,255,.14);
            background: rgba(255,255,255,.06);
            text-decoration: none;
            white-space: nowrap;
        }
        .back:hover { background: rgba(255,255,255,.10); border-color: rgba(110,168,254,.45); }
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
        textarea { min-height: 130px; resize: vertical; line-height: 1.4; }
        input:focus, textarea:focus {
            border-color: rgba(110,168,254,.6);
            box-shadow: 0 0 0 4px var(--focus);
        }
        .grid { display: grid; grid-template-columns: 1fr 1fr; gap: 12px; }
        .grid .full { grid-column: 1 / -1; }
        @media (max-width: 640px) { .grid { grid-template-columns: 1fr; } }
        .msg {
            border-radius: 12px;
            padding: 10px 12px;
            margin: 0 0 12px;
            background: rgba(255,107,107,.12);
            border: 1px solid rgba(255,107,107,.28);
            color: rgba(231,236,255,.95);
            font-size: 13px;
        }
        .actions { display: flex; justify-content: flex-end; gap: 10px; margin-top: 14px; flex-wrap: wrap; }
        .btn {
            border-radius: 12px;
            padding: 11px 14px;
            background: rgba(255,255,255,.06);
            border: 1px solid rgba(255,255,255,.14);
            color: var(--text);
            font-weight: 800;
            cursor: pointer;
            text-decoration: none;
            transition: transform 120ms ease, filter 120ms ease;
        }
        .btn:hover { transform: translateY(-1px); filter: brightness(1.03); }
        .btn-primary {
            border: 0;
            background: linear-gradient(135deg, rgba(110,168,254,.95), rgba(110,168,254,.65));
            color: #081022;
        }
    </style>
</head>
<body>
<div class="card">
    <div class="top">
        <a class="back" href="owner_dashboard.php">← Back</a>
        <h2>Edit Room</h2>
        <a class="back" href="logout.php">Logout</a>
    </div>

    <?php if ($errorMessage !== ''): ?>
        <div class="msg"><?php echo htmlspecialchars($errorMessage, ENT_QUOTES, 'UTF-8'); ?></div>
    <?php endif; ?>

    <form method="POST">
        <div class="grid">
            <div>
                <label for="title">Room Title</label>
                <input id="title" type="text" name="title" value="<?php echo $titleVal; ?>" required>
            </div>
            <div>
                <label for="price">Price</label>
                <input id="price" type="number" name="price" min="0" step="0.01" value="<?php echo $priceVal; ?>" required>
            </div>
            <div class="full">
                <label for="description">Description</label>
                <textarea id="description" name="description" required><?php echo $descVal; ?></textarea>
            </div>
        </div>
        <div class="actions">
            <a class="btn" href="owner_dashboard.php">Cancel</a>
            <button class="btn btn-primary" type="submit" name="save">Save Changes</button>
        </div>
    </form>
</div>
</body>
</html>
