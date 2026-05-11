<?php
include 'db.php';

$userId = (int)($_SESSION['user']['id'] ?? 0);
$role   = (string)($_SESSION['user']['role'] ?? '');

if ($userId <= 0) {
    header('Location: login.php');
    exit;
}
if ($role !== 'renter') {
    header('Location: owner_dashboard.php');
    exit;
}
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Renter Dashboard</title>
    <style>
        :root {
            --bg: #0b1020;
            --card: rgba(255,255,255,.06);
            --border: rgba(255,255,255,.12);
            --text: rgba(255,255,255,.92);
            --muted: rgba(255,255,255,.68);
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
        .container { max-width: 1100px; margin: 0 auto; padding: 28px 18px 60px; }
        .topbar {
            display: flex; gap: 12px; align-items: center; justify-content: space-between;
            padding: 14px 16px; border: 1px solid var(--border);
            background: rgba(255,255,255,.04); border-radius: 14px;
            backdrop-filter: blur(10px);
        }
        h2 { margin: 0; font-size: 20px; }
        .nav { display: flex; gap: 10px; align-items: center; flex-wrap: wrap; }
        .btn {
            text-decoration: none; color: var(--text);
            padding: 10px 12px; border-radius: 12px;
            border: 1px solid var(--border); background: rgba(255,255,255,.06);
            transition: transform .08s, background .15s, border-color .15s;
            white-space: nowrap;
        }
        .btn:hover { background: rgba(255,255,255,.10); border-color: rgba(110,168,254,.45); }
        .btn:active { transform: translateY(1px); }
        .grid { margin-top: 18px; display: grid; grid-template-columns: repeat(12, 1fr); gap: 14px; }
        .room-card {
            grid-column: span 12;
            border: 1px solid var(--border); background: var(--card);
            border-radius: 16px; overflow: hidden;
            display: grid; grid-template-columns: 180px 1fr;
            gap: 14px; padding: 14px;
            text-decoration: none; color: inherit;
            transition: border-color .15s, background .15s;
        }
        .room-card:hover { background: rgba(255,255,255,.08); border-color: rgba(110,168,254,.35); }
        @media (max-width: 640px) { .room-card { grid-template-columns: 1fr; } }
        .room-card img {
            width: 100%; height: 140px; object-fit: cover;
            border-radius: 12px; border: 1px solid rgba(255,255,255,.10);
            background: rgba(0,0,0,.2);
        }
        .room-card h3 { margin: 2px 0 6px; font-size: 18px; }
        .room-card p { margin: 0 0 10px; color: var(--muted); }
        .price {
            display: inline-flex; align-items: center; gap: 8px;
            font-weight: 700; padding: 8px 10px; border-radius: 999px;
            border: 1px solid rgba(110,168,254,.35);
            background: linear-gradient(90deg, rgba(110,168,254,.18), rgba(155,140,255,.14));
        }
        .empty { margin-top: 18px; color: var(--muted); }
    </style>
</head>
<body>
<div class="container">
    <div class="topbar">
        <h2>Available Rooms</h2>
        <div class="nav">
            <a class="btn" href="reservations_renter.php">My Reservations</a>
            <a class="btn" href="logout.php">Logout</a>
        </div>
    </div>

    <div class="grid">
<?php
$result = $conn->query("SELECT * FROM rooms ORDER BY id DESC");

if ($result && $result->num_rows > 0):
    while ($row = $result->fetch_assoc()):
        $rawImages = (string)($row['image'] ?? '');
        $images    = array_values(array_filter(array_map('trim', explode(',', $rawImages)), static fn($v) => $v !== ''));
        $mainImage = htmlspecialchars($images[0] ?? '', ENT_QUOTES, 'UTF-8');
        $title     = htmlspecialchars((string)($row['title'] ?? ''), ENT_QUOTES, 'UTF-8');
        $desc      = htmlspecialchars((string)($row['description'] ?? ''), ENT_QUOTES, 'UTF-8');
        $price     = htmlspecialchars((string)($row['price'] ?? ''), ENT_QUOTES, 'UTF-8');
        $roomId    = (int)($row['id'] ?? 0);

        $thumbsHtml = '';
        if (count($images) > 1) {
            $thumbImgs = [];
            foreach (array_slice($images, 0, 4) as $img) {
                $imgEsc = htmlspecialchars($img, ENT_QUOTES, 'UTF-8');
                $thumbImgs[] = "<img src='upload/{$imgEsc}' alt='{$title}' loading='lazy' style='width:44px;height:34px;object-fit:cover;border-radius:10px;border:1px solid rgba(255,255,255,.10)'>";
            }
            $thumbsHtml = "<div style='display:flex;gap:8px;flex-wrap:wrap;margin-top:10px'>" . implode('', $thumbImgs) . "</div>";
        }

        echo "
        <a class='room-card' href='renter_room_details.php?id={$roomId}'>
            <img src='upload/{$mainImage}' alt='{$title}' loading='lazy'>
            <div>
                <h3>{$title}</h3>
                <p>{$desc}</p>
                <div class='price'>Price: {$price}</div>
                {$thumbsHtml}
            </div>
        </a>";
    endwhile;
else:
    echo "<div class='empty'>No rooms available at the moment.</div>";
endif;
?>
    </div>
</div>
</body>
</html>
