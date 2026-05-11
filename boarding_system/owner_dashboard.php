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
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Owner Dashboard</title>
    <style>
        :root {
            --bg: #0b1020;
            --card: rgba(255,255,255,.06);
            --card-border: rgba(255,255,255,.12);
            --text: rgba(255,255,255,.92);
            --muted: rgba(255,255,255,.72);
            --shadow: 0 12px 30px rgba(0,0,0,.35);
            --radius: 14px;
        }
        * { box-sizing: border-box; }
        body {
            margin: 0;
            font-family: ui-sans-serif, system-ui, -apple-system, Segoe UI, Roboto, Arial, sans-serif;
            color: var(--text);
            background:
                radial-gradient(1200px 800px at 12% 10%, rgba(124,92,255,.35), transparent 55%),
                radial-gradient(1000px 700px at 90% 12%, rgba(33,199,168,.22), transparent 55%),
                var(--bg);
            min-height: 100vh;
        }
        a { color: inherit; text-decoration: none; }
        .container { max-width: 1000px; margin: 0 auto; padding: 28px 18px 42px; }
        .header {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 12px;
            padding: 18px;
            border: 1px solid var(--card-border);
            background: linear-gradient(180deg, rgba(255,255,255,.10), rgba(255,255,255,.05));
            border-radius: var(--radius);
            box-shadow: var(--shadow);
            backdrop-filter: blur(10px);
        }
        .header h2 { margin: 0; font-size: 20px; }
        .actions { display: flex; align-items: center; gap: 10px; flex-wrap: wrap; }
        .btn {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 8px;
            padding: 10px 12px;
            border-radius: 12px;
            border: 1px solid var(--card-border);
            background: rgba(255,255,255,.06);
            color: var(--text);
            font-weight: 600;
            font-size: 14px;
            transition: transform 120ms ease, background 120ms ease;
        }
        .btn:hover { transform: translateY(-1px); background: rgba(255,255,255,.10); }
        .btn-primary {
            border-color: rgba(124,92,255,.55);
            background: linear-gradient(135deg, rgba(124,92,255,.85), rgba(33,199,168,.55));
        }
        .btn-primary:hover { background: linear-gradient(135deg, rgba(124,92,255,.95), rgba(33,199,168,.65)); }
        .section-title {
            margin: 18px 6px 10px;
            font-size: 14px;
            color: var(--muted);
            font-weight: 700;
            letter-spacing: .08em;
            text-transform: uppercase;
        }
        .grid { display: grid; grid-template-columns: repeat(12, 1fr); gap: 14px; }
        .room {
            grid-column: span 12;
            border: 1px solid var(--card-border);
            background: var(--card);
            border-radius: var(--radius);
            box-shadow: var(--shadow);
            overflow: hidden;
            backdrop-filter: blur(10px);
        }
        @media (min-width: 700px) { .room { grid-column: span 6; } }
        .room-media { width: 100%; aspect-ratio: 16/10; background: rgba(255,255,255,.06); display: block; object-fit: cover; }
        .room-body { padding: 14px 14px 16px; }
        .room h4 { margin: 0 0 8px; font-size: 16px; font-weight: 800; }
        .meta { display: flex; align-items: baseline; justify-content: space-between; gap: 10px; color: var(--muted); font-size: 14px; }
        .price { color: var(--text); font-weight: 800; }
        .room-actions { display: flex; gap: 10px; margin-top: 12px; flex-wrap: wrap; }
        .room-actions a,
        .room-actions button {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            padding: 9px 11px;
            border-radius: 12px;
            border: 1px solid rgba(255,255,255,.16);
            background: rgba(255,255,255,.06);
            color: var(--text);
            font-weight: 800;
            font-size: 13px;
            cursor: pointer;
            text-decoration: none;
        }
        .room-actions a:hover,
        .room-actions button:hover { background: rgba(255,255,255,.10); border-color: rgba(255,255,255,.22); }
        .room-actions .danger { border-color: rgba(255,107,107,.45); background: rgba(255,107,107,.10); }
        .room-actions .danger:hover { background: rgba(255,107,107,.16); border-color: rgba(255,107,107,.60); }
        .empty {
            border: 1px dashed rgba(255,255,255,.22);
            background: rgba(255,255,255,.04);
            border-radius: var(--radius);
            padding: 16px;
            color: var(--muted);
        }
    </style>
</head>
<body>
<div class="container">
    <div class="header">
        <h2>Owner Dashboard</h2>
        <div class="actions">
            <a class="btn btn-primary" href="add_room.php">Add Room</a>
            <a class="btn" href="reservations_owner.php">Reservations</a>
            <a class="btn" href="logout.php">Logout</a>
        </div>
    </div>

    <div class="section-title">Your Rooms</div>

<?php
$stmt = $conn->prepare("SELECT * FROM rooms WHERE owner_id = ?");
$stmt->bind_param('i', $userId);
$stmt->execute();
$result = $stmt->get_result();

if ($result && $result->num_rows > 0):
    echo "<div class='grid'>";
    while ($row = $result->fetch_assoc()):
        $roomId     = (int)($row['id'] ?? 0);
        $title      = htmlspecialchars((string)($row['title'] ?? ''), ENT_QUOTES, 'UTF-8');
        $rawImages  = (string)($row['image'] ?? '');
        $images     = array_values(array_filter(array_map('trim', explode(',', $rawImages)), static fn($v) => $v !== ''));
        $mainImage  = htmlspecialchars($images[0] ?? '', ENT_QUOTES, 'UTF-8');
        $price      = htmlspecialchars((string)($row['price'] ?? ''), ENT_QUOTES, 'UTF-8');
        $detailsHref = "owner_room_details.php?id=$roomId";
        $editHref    = "edit_room.php?id=$roomId";

        $thumbsHtml = '';
        if (count($images) > 1) {
            $thumbImgs = [];
            foreach (array_slice($images, 0, 4) as $img) {
                $imgEsc = htmlspecialchars($img, ENT_QUOTES, 'UTF-8');
                $thumbImgs[] = "<img src='upload/{$imgEsc}' alt='{$title}' loading='lazy' style='width:44px;height:34px;object-fit:cover;border-radius:10px;border:1px solid rgba(255,255,255,.10);background:rgba(255,255,255,.06)'>";
            }
            $thumbsHtml = "<div style='display:flex;gap:8px;flex-wrap:wrap;margin-top:10px'>" . implode('', $thumbImgs) . "</div>";
        }

        echo "
        <div class='room'>
            <a href='{$detailsHref}' style='display:block'>
                <img class='room-media' src='upload/{$mainImage}' alt='{$title}' loading='lazy'>
            </a>
            <div class='room-body'>
                <a href='{$detailsHref}' style='display:block;text-decoration:none;color:inherit'>
                    <h4>{$title}</h4>
                </a>
                <div class='meta'>
                    <div>Price</div>
                    <div class='price'>{$price}</div>
                </div>
                {$thumbsHtml}
                <div class='room-actions'>
                    <a href='{$editHref}'>Edit</a>
                    <form method='POST' action='delete_room.php' style='margin:0' onsubmit='return confirm(\"Delete this room? This cannot be undone.\");'>
                        <input type='hidden' name='id' value='{$roomId}'>
                        <button type='submit' class='danger'>Delete</button>
                    </form>
                </div>
            </div>
        </div>";
    endwhile;
    echo "</div>";
else:
    echo "<div class='empty'>No rooms yet. Click <b>Add Room</b> to create your first listing.</div>";
endif;

$stmt->close();
?>
</div>
</body>
</html>
