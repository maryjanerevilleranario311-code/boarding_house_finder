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

$stmt = $conn->prepare("SELECT * FROM rooms WHERE id = ? AND owner_id = ? LIMIT 1");
$stmt->bind_param('ii', $roomId, $userId);
$stmt->execute();
$room = $stmt->get_result()->fetch_assoc();
$stmt->close();

if (!$room) {
    header('Location: owner_dashboard.php');
    exit;
}

$title  = htmlspecialchars((string)($room['title'] ?? ''), ENT_QUOTES, 'UTF-8');
$desc   = htmlspecialchars((string)($room['description'] ?? ''), ENT_QUOTES, 'UTF-8');
$price  = htmlspecialchars((string)($room['price'] ?? ''), ENT_QUOTES, 'UTF-8');
$images = array_values(array_filter(array_map('trim', explode(',', (string)($room['image'] ?? ''))), static fn($v) => $v !== ''));
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?php echo $title; ?></title>
    <style>
        :root {
            --bg: #0b1020;
            --card: rgba(255,255,255,.06);
            --border: rgba(255,255,255,.12);
            --text: rgba(255,255,255,.92);
            --muted: rgba(255,255,255,.70);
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
        a { color: inherit; }
        .container { max-width: 1100px; margin: 0 auto; padding: 28px 18px 60px; }
        .topbar {
            display: flex;
            gap: 12px;
            align-items: center;
            justify-content: space-between;
            padding: 14px 16px;
            border: 1px solid var(--border);
            background: rgba(255,255,255,.04);
            border-radius: 14px;
            backdrop-filter: blur(10px);
        }
        .left { display: flex; gap: 10px; align-items: center; min-width: 0; }
        .right { display: flex; gap: 10px; align-items: center; flex-wrap: wrap; }
        .btn {
            display: inline-flex;
            align-items: center;
            gap: 8px;
            padding: 10px 12px;
            border-radius: 12px;
            border: 1px solid var(--border);
            background: rgba(255,255,255,.06);
            text-decoration: none;
            white-space: nowrap;
            cursor: pointer;
            font: inherit;
            color: var(--text);
        }
        .btn:hover { background: rgba(255,255,255,.10); border-color: rgba(110,168,254,.45); }
        .btn.danger { border-color: rgba(255,107,107,.45); background: rgba(255,107,107,.10); }
        .btn.danger:hover { background: rgba(255,107,107,.16); border-color: rgba(255,107,107,.60); }
        h1 { margin: 0; font-size: 18px; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
        .card { margin-top: 16px; border: 1px solid var(--border); background: var(--card); border-radius: 16px; overflow: hidden; }
        .content { display: grid; grid-template-columns: 1.2fr .8fr; gap: 14px; padding: 14px; }
        @media (max-width: 900px) { .content { grid-template-columns: 1fr; } }
        .hero {
            width: 100%; height: 420px; object-fit: cover;
            border-radius: 14px; border: 1px solid rgba(255,255,255,.10);
            background: rgba(0,0,0,.2); cursor: zoom-in;
        }
        @media (max-width: 900px) { .hero { height: 320px; } }
        .thumbs { margin-top: 10px; display: flex; gap: 10px; flex-wrap: wrap; }
        .thumbs button {
            border: 1px solid rgba(255,255,255,.12);
            background: rgba(255,255,255,.05);
            padding: 0; border-radius: 12px; cursor: pointer;
        }
        .thumbs button[aria-current="true"] {
            border-color: rgba(110,168,254,.65);
            box-shadow: 0 0 0 4px rgba(110,168,254,.18);
        }
        .thumbs img { width: 86px; height: 64px; display: block; object-fit: cover; border-radius: 12px; }
        .side { padding: 4px 2px; }
        .price {
            display: inline-flex; align-items: center; gap: 8px;
            font-weight: 800; padding: 8px 10px; border-radius: 999px;
            border: 1px solid rgba(110,168,254,.35);
            background: linear-gradient(90deg, rgba(110,168,254,.18), rgba(155,140,255,.14));
            margin-bottom: 10px;
        }
        .label { font-size: 12px; color: var(--muted); margin: 10px 0 6px; letter-spacing: .08em; text-transform: uppercase; font-weight: 800; }
        .desc { color: rgba(255,255,255,.86); white-space: pre-wrap; }
        .modal {
            position: fixed; inset: 0; background: rgba(0,0,0,.72);
            display: none; align-items: center; justify-content: center; padding: 18px;
        }
        .modal[open] { display: flex; }
        .modal img { max-width: min(1100px,96vw); max-height: 88vh; border-radius: 16px; border: 1px solid rgba(255,255,255,.14); }
        .modal .hint { position: fixed; bottom: 18px; left: 50%; transform: translateX(-50%); color: rgba(255,255,255,.75); font-size: 13px; }
    </style>
</head>
<body>
<div class="container">
    <div class="topbar">
        <div class="left">
            <a class="btn" href="owner_dashboard.php">← Back</a>
            <h1 title="<?php echo $title; ?>"><?php echo $title; ?></h1>
        </div>
        <div class="right">
            <a class="btn" href="edit_room.php?id=<?php echo $roomId; ?>">Edit</a>
            <form method="post" action="delete_room.php" style="margin:0" onsubmit="return confirm('Delete this room? This cannot be undone.');">
                <input type="hidden" name="id" value="<?php echo $roomId; ?>">
                <button type="submit" class="btn danger">Delete</button>
            </form>
            <a class="btn" href="logout.php">Logout</a>
        </div>
    </div>

    <div class="card">
        <div class="content">
            <div>
                <?php $firstEsc = htmlspecialchars($images[0] ?? '', ENT_QUOTES, 'UTF-8'); ?>
                <img id="heroImg" class="hero" src="upload/<?php echo $firstEsc; ?>" alt="<?php echo $title; ?>" loading="eager">

                <?php if (count($images) > 1): ?>
                    <div class="thumbs">
                        <?php foreach ($images as $idx => $img): ?>
                            <?php $imgEsc = htmlspecialchars($img, ENT_QUOTES, 'UTF-8'); ?>
                            <button type="button" class="thumbBtn" aria-current="<?php echo $idx === 0 ? 'true' : 'false'; ?>" data-src="upload/<?php echo $imgEsc; ?>">
                                <img src="upload/<?php echo $imgEsc; ?>" alt="Photo <?php echo $idx + 1; ?>" loading="lazy">
                            </button>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </div>

            <div class="side">
                <div class="price">Price: <?php echo $price; ?></div>
                <div class="label">Description</div>
                <div class="desc"><?php echo $desc; ?></div>
            </div>
        </div>
    </div>
</div>

<dialog class="modal" id="imgModal">
    <img id="modalImg" src="" alt="">
    <div class="hint">Click anywhere or press Esc to close</div>
</dialog>

<script>
(function () {
    const hero = document.getElementById('heroImg');
    const modal = document.getElementById('imgModal');
    const modalImg = document.getElementById('modalImg');

    function setHero(src) {
        hero.src = src;
        document.querySelectorAll('.thumbBtn').forEach(btn =>
            btn.setAttribute('aria-current', btn.dataset.src === src ? 'true' : 'false'));
    }

    document.querySelectorAll('.thumbBtn').forEach(btn =>
        btn.addEventListener('click', () => setHero(btn.dataset.src)));

    hero.addEventListener('click', () => {
        modalImg.src = hero.src;
        modal.setAttribute('open', '');
    });

    modal.addEventListener('click', () => {
        modal.removeAttribute('open');
        modalImg.src = '';
    });

    document.addEventListener('keydown', e => {
        if (e.key === 'Escape' && modal.hasAttribute('open')) {
            modal.removeAttribute('open');
            modalImg.src = '';
        }
    });
})();
</script>
</body>
</html>
