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

$error   = '';
$success = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action        = (string)($_POST['action'] ?? '');
    $reservationId = (int)($_POST['reservation_id'] ?? 0);

    if ($reservationId <= 0) {
        $error = 'Invalid reservation.';
    } elseif ($action !== 'approve' && $action !== 'decline') {
        $error = 'Invalid action.';
    } else {
        $newStatus = $action === 'approve' ? 'approved' : 'declined';

        $stmt = $conn->prepare("
            UPDATE reservations r
            INNER JOIN rooms rm ON rm.id = r.room_id
            SET r.status = ?
            WHERE r.id = ? AND rm.owner_id = ? AND r.status = 'pending'
        ");

        if (!$stmt) {
            $error = 'Database error: could not prepare update.';
        } else {
            $stmt->bind_param('sii', $newStatus, $reservationId, $userId);
            $ok       = $stmt->execute();
            $affected = (int)$stmt->affected_rows;
            $stmt->close();

            if ($ok && $affected > 0) {
                $success = $action === 'approve' ? 'Reservation approved.' : 'Reservation declined.';
            } elseif ($affected === 0) {
                $error = 'Reservation not found, not pending, or not owned by you.';
            } else {
                $error = 'Could not update reservation.';
            }
        }
    }
}

// Pending count
$pendingCount = 0;
$stmt = $conn->prepare("
    SELECT COUNT(*) AS c FROM reservations r
    INNER JOIN rooms rm ON rm.id = r.room_id
    WHERE rm.owner_id = ? AND r.status = 'pending'
");
if ($stmt) {
    $stmt->bind_param('i', $userId);
    $stmt->execute();
    $pendingCount = (int)($stmt->get_result()->fetch_assoc()['c'] ?? 0);
    $stmt->close();
}

// All reservations for this owner
$reservations = [];
$stmt = $conn->prepare("
    SELECT r.id, r.start_date, r.end_date, r.note, r.status, r.created_at,
           rm.title AS room_title, u.name AS renter_name
    FROM reservations r
    INNER JOIN rooms rm ON rm.id = r.room_id
    INNER JOIN users u ON u.id = r.renter_id
    WHERE rm.owner_id = ?
    ORDER BY r.created_at DESC
");
if ($stmt) {
    $stmt->bind_param('i', $userId);
    $stmt->execute();
    $res = $stmt->get_result();
    while ($row = $res->fetch_assoc()) $reservations[] = $row;
    $stmt->close();
}
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Owner – Reservations</title>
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
                radial-gradient(1200px 600px at 12% 10%, rgba(124,92,255,.35), transparent 55%),
                radial-gradient(1000px 700px at 90% 12%, rgba(33,199,168,.22), transparent 55%),
                var(--bg);
            color: var(--text);
            line-height: 1.5;
        }
        .container { max-width: 1100px; margin: 0 auto; padding: 28px 18px 60px; }
        .topbar {
            display: flex; gap: 12px; align-items: center; justify-content: space-between;
            padding: 14px 16px; border: 1px solid var(--border);
            background: rgba(255,255,255,.04); border-radius: 14px;
            backdrop-filter: blur(10px); margin-bottom: 18px;
        }
        .left { display: flex; gap: 10px; align-items: center; }
        h2 { margin: 0; font-size: 20px; }
        .nav { display: flex; gap: 10px; align-items: center; flex-wrap: wrap; }
        .btn {
            text-decoration: none; color: var(--text);
            padding: 10px 12px; border-radius: 12px;
            border: 1px solid var(--border); background: rgba(255,255,255,.06);
            font: inherit; cursor: pointer; white-space: nowrap;
            transition: background .15s, border-color .15s, transform .08s;
        }
        .btn:hover { background: rgba(255,255,255,.10); border-color: rgba(124,92,255,.55); }
        .btn:active { transform: translateY(1px); }
        .panel { border: 1px solid var(--border); background: var(--card); border-radius: 16px; overflow: hidden; }
        .panel-head {
            padding: 14px; border-bottom: 1px solid rgba(255,255,255,.08);
            display: flex; align-items: center; justify-content: space-between;
        }
        .list { padding: 14px; display: grid; gap: 12px; }
        .item { border: 1px solid rgba(255,255,255,.12); background: rgba(255,255,255,.04); border-radius: 14px; padding: 12px; }
        .row { display: flex; gap: 14px; align-items: flex-start; justify-content: space-between; flex-wrap: wrap; }
        .title { font-weight: 900; margin: 0 0 6px; font-size: 16px; }
        .muted { color: var(--muted); }
        .small { font-size: 13px; }
        .note {
            margin-top: 8px; padding: 10px 12px; border-radius: 12px;
            border: 1px solid rgba(255,255,255,.12); background: rgba(255,255,255,.04);
            white-space: pre-wrap; color: rgba(255,255,255,.86);
        }
        .badge {
            display: inline-flex; align-items: center; gap: 6px;
            padding: 6px 10px; border-radius: 999px;
            border: 1px solid rgba(255,255,255,.14); background: rgba(255,255,255,.06);
            font-size: 13px; font-weight: 800;
        }
        .badge.pending  { border-color: rgba(110,168,254,.55); background: rgba(110,168,254,.12); }
        .badge.approved { border-color: rgba(55,214,122,.35);  background: rgba(55,214,122,.12); }
        .badge.declined { border-color: rgba(255,107,107,.35); background: rgba(255,107,107,.12); }
        .badge.cancelled{ border-color: rgba(255,255,255,.22); background: rgba(255,255,255,.04); color: var(--muted); }
        .actions { display: flex; gap: 10px; align-items: center; flex-wrap: wrap; justify-content: flex-end; }
        .actions form { margin: 0; }
        .action-btn {
            padding: 9px 11px; border-radius: 12px;
            border: 1px solid rgba(255,255,255,.16); background: rgba(255,255,255,.06);
            color: var(--text); font-weight: 900; cursor: pointer;
            transition: background .15s, border-color .15s, transform .08s;
        }
        .action-btn:hover { background: rgba(255,255,255,.10); }
        .action-btn:active { transform: translateY(1px); }
        .action-btn.approve { border-color: rgba(55,214,122,.45); background: rgba(55,214,122,.10); }
        .action-btn.decline { border-color: rgba(255,107,107,.45); background: rgba(255,107,107,.10); }
        .msg {
            padding: 10px 12px; border-radius: 12px; border: 1px solid transparent;
            margin: 0 0 12px; font-size: 13px; font-weight: 700;
        }
        .msg.error   { border-color: rgba(255,107,107,.35); background: rgba(255,107,107,.12); }
        .msg.success { border-color: rgba(55,214,122,.28);  background: rgba(55,214,122,.12); }
    </style>
</head>
<body>
<div class="container">
    <div class="topbar">
        <div class="left">
            <a class="btn" href="owner_dashboard.php">← Back</a>
            <h2>Reservations</h2>
        </div>
        <div class="nav">
            <a class="btn" href="logout.php">Logout</a>
        </div>
    </div>

    <div class="panel">
        <div class="panel-head">
            <span class="muted small">Pending: <?php echo $pendingCount; ?></span>
        </div>
        <div class="list">
            <?php if ($error !== ''): ?>
                <div class="msg error"><?php echo htmlspecialchars($error, ENT_QUOTES, 'UTF-8'); ?></div>
            <?php endif; ?>
            <?php if ($success !== ''): ?>
                <div class="msg success"><?php echo htmlspecialchars($success, ENT_QUOTES, 'UTF-8'); ?></div>
            <?php endif; ?>

            <?php if (count($reservations) === 0): ?>
                <div class="item muted">No reservations yet.</div>
            <?php else: ?>
                <?php foreach ($reservations as $r): ?>
                    <?php
                        $rid        = (int)($r['id'] ?? 0);
                        $roomTitle  = htmlspecialchars((string)($r['room_title'] ?? ''), ENT_QUOTES, 'UTF-8');
                        $renterName = htmlspecialchars((string)($r['renter_name'] ?? ''), ENT_QUOTES, 'UTF-8');
                        $startDate  = htmlspecialchars((string)($r['start_date'] ?? ''), ENT_QUOTES, 'UTF-8');
                        $endDate    = htmlspecialchars((string)($r['end_date'] ?? ''), ENT_QUOTES, 'UTF-8');
                        $note       = trim((string)($r['note'] ?? ''));
                        $status     = (string)($r['status'] ?? '');
                        $createdAt  = htmlspecialchars((string)($r['created_at'] ?? ''), ENT_QUOTES, 'UTF-8');
                        $statusEsc  = htmlspecialchars($status, ENT_QUOTES, 'UTF-8');
                    ?>
                    <div class="item">
                        <div class="row">
                            <div>
                                <div class="title"><?php echo $roomTitle; ?></div>
                                <div class="muted small">Renter: <?php echo $renterName; ?></div>
                                <div class="muted small">Dates: <?php echo $startDate; ?> – <?php echo $endDate; ?></div>
                                <div class="muted small">Submitted: <?php echo $createdAt; ?></div>
                            </div>
                            <div style="display:flex;flex-direction:column;align-items:flex-end;gap:10px;">
                                <div class="badge <?php echo $statusEsc; ?>"><?php echo $statusEsc; ?></div>
                                <?php if ($status === 'pending'): ?>
                                    <div class="actions">
                                        <form method="post">
                                            <input type="hidden" name="reservation_id" value="<?php echo $rid; ?>">
                                            <input type="hidden" name="action" value="approve">
                                            <button class="action-btn approve" type="submit" onclick="return confirm('Approve this reservation?');">Approve</button>
                                        </form>
                                        <form method="post">
                                            <input type="hidden" name="reservation_id" value="<?php echo $rid; ?>">
                                            <input type="hidden" name="action" value="decline">
                                            <button class="action-btn decline" type="submit" onclick="return confirm('Decline this reservation?');">Decline</button>
                                        </form>
                                    </div>
                                <?php endif; ?>
                            </div>
                        </div>
                        <?php if ($note !== ''): ?>
                            <div class="note"><?php echo htmlspecialchars($note, ENT_QUOTES, 'UTF-8'); ?></div>
                        <?php endif; ?>
                    </div>
                <?php endforeach; ?>
            <?php endif; ?>
        </div>
    </div>
</div>
</body>
</html>
