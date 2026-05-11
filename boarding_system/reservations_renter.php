<?php
include 'db.php';

$userId = (int)($_SESSION['user']['id'] ?? 0);
$role   = (string)($_SESSION['user']['role'] ?? '');

if ($userId <= 0) {
    header('Location: login.php');
    exit;
}
if ($role !== 'renter') {
    header('Location: ' . ($role === 'owner' ? 'owner_dashboard.php' : 'login.php'));
    exit;
}

$statusFilter = (string)($_GET['status'] ?? '');
if ($statusFilter !== 'pending') $statusFilter = '';

$error   = '';
$success = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action        = (string)($_POST['action'] ?? '');
    $reservationId = (int)($_POST['reservation_id'] ?? 0);

    if ($reservationId <= 0) {
        $error = 'Invalid reservation.';
    } elseif ($action !== 'cancel') {
        $error = 'Invalid action.';
    } else {
        $stmt = $conn->prepare("
            UPDATE reservations SET status = 'cancelled'
            WHERE id = ? AND renter_id = ? AND status IN ('pending','approved')
        ");
        if ($stmt) {
            $stmt->bind_param('ii', $reservationId, $userId);
            $ok       = $stmt->execute();
            $affected = (int)$stmt->affected_rows;
            $stmt->close();

            if ($ok && $affected > 0) {
                $success = 'Reservation cancelled.';
            } elseif ($affected === 0) {
                $error = 'Reservation not found or cannot be cancelled.';
            } else {
                $error = 'Could not cancel reservation.';
            }
        }
    }
}

$whereStatus = $statusFilter === 'pending' ? " AND r.status = 'pending' " : '';

$reservations = [];
$stmt = $conn->prepare("
    SELECT r.id, r.start_date, r.end_date, r.note, r.status, r.created_at,
           rm.title AS room_title, owner.name AS owner_name
    FROM reservations r
    INNER JOIN rooms rm ON rm.id = r.room_id
    INNER JOIN users owner ON owner.id = rm.owner_id
    WHERE r.renter_id = ? {$whereStatus}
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
    <title>My Reservations</title>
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
            backdrop-filter: blur(10px); margin-bottom: 18px;
        }
        .left { display: flex; gap: 10px; align-items: center; }
        h2 { margin: 0; font-size: 20px; }
        .nav { display: flex; gap: 10px; align-items: center; flex-wrap: wrap; }
        .btn {
            text-decoration: none; color: var(--text);
            padding: 10px 12px; border-radius: 12px;
            border: 1px solid var(--border); background: rgba(255,255,255,.06);
            cursor: pointer; white-space: nowrap;
            transition: transform .08s, background .15s, border-color .15s;
            font: inherit;
        }
        .btn:hover { background: rgba(255,255,255,.10); border-color: rgba(110,168,254,.45); }
        .btn:active { transform: translateY(1px); }
        .panel { border: 1px solid var(--border); background: var(--card); border-radius: 16px; overflow: hidden; }
        .panel-head {
            padding: 14px; border-bottom: 1px solid rgba(255,255,255,.08);
            display: flex; justify-content: space-between; align-items: center; gap: 10px;
        }
        .muted { color: var(--muted); }
        .small { font-size: 13px; }
        .list { padding: 14px; display: grid; gap: 12px; }
        .item { border: 1px solid rgba(255,255,255,.12); background: rgba(255,255,255,.04); border-radius: 14px; padding: 12px; }
        .row { display: flex; gap: 14px; justify-content: space-between; flex-wrap: wrap; align-items: flex-start; }
        .title { font-weight: 900; margin: 0 0 6px; font-size: 16px; }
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
        .badge.pending   { border-color: rgba(110,168,254,.55); background: rgba(110,168,254,.12); }
        .badge.approved  { border-color: rgba(55,214,122,.35);  background: rgba(55,214,122,.12); }
        .badge.declined  { border-color: rgba(255,107,107,.35); background: rgba(255,107,107,.12); }
        .badge.cancelled { border-color: rgba(255,255,255,.22); background: rgba(255,255,255,.04); color: var(--muted); }
        .actions { display: flex; gap: 10px; flex-wrap: wrap; justify-content: flex-end; align-items: center; }
        .actions form { margin: 0; }
        .cancel-btn {
            padding: 9px 11px; border-radius: 12px;
            border: 1px solid rgba(255,107,107,.45); background: rgba(255,107,107,.10);
            color: var(--text); font-weight: 900; cursor: pointer;
            transition: background .15s, border-color .15s;
        }
        .cancel-btn:hover { background: rgba(255,107,107,.16); border-color: rgba(255,107,107,.65); }
        .msg { padding: 10px 12px; border-radius: 12px; border: 1px solid transparent; margin: 0 0 12px; font-size: 13px; font-weight: 700; }
        .msg.error   { border-color: rgba(255,107,107,.35); background: rgba(255,107,107,.12); }
        .msg.success { border-color: rgba(55,214,122,.28);  background: rgba(55,214,122,.12); }
        a.link { color: inherit; font-size: 13px; }
        a.link:hover { text-decoration: underline; }
    </style>
</head>
<body>
<div class="container">
    <div class="topbar">
        <div class="left">
            <a class="btn" href="renter_dashboard.php">← Back</a>
            <h2>My Reservations</h2>
        </div>
        <div class="nav">
            <a class="btn" href="reservations_renter.php?status=pending">Pending only</a>
            <a class="btn" href="logout.php">Logout</a>
        </div>
    </div>

    <div class="panel">
        <div class="panel-head">
            <span class="muted small">
                <?php echo $statusFilter === 'pending' ? 'Showing pending reservations.' : 'Showing all reservations.'; ?>
            </span>
            <?php if ($statusFilter !== ''): ?>
                <a class="link" href="reservations_renter.php">Clear filter</a>
            <?php endif; ?>
        </div>

        <div class="list">
            <?php if ($error !== ''): ?>
                <div class="msg error"><?php echo htmlspecialchars($error, ENT_QUOTES, 'UTF-8'); ?></div>
            <?php endif; ?>
            <?php if ($success !== ''): ?>
                <div class="msg success"><?php echo htmlspecialchars($success, ENT_QUOTES, 'UTF-8'); ?></div>
            <?php endif; ?>

            <?php if (count($reservations) === 0): ?>
                <div class="item muted">No reservations found.</div>
            <?php else: ?>
                <?php foreach ($reservations as $r): ?>
                    <?php
                        $rid       = (int)($r['id'] ?? 0);
                        $roomTitle = htmlspecialchars((string)($r['room_title'] ?? ''), ENT_QUOTES, 'UTF-8');
                        $ownerName = htmlspecialchars((string)($r['owner_name'] ?? ''), ENT_QUOTES, 'UTF-8');
                        $startDate = htmlspecialchars((string)($r['start_date'] ?? ''), ENT_QUOTES, 'UTF-8');
                        $endDate   = htmlspecialchars((string)($r['end_date'] ?? ''), ENT_QUOTES, 'UTF-8');
                        $note      = trim((string)($r['note'] ?? ''));
                        $status    = (string)($r['status'] ?? '');
                        $createdAt = htmlspecialchars((string)($r['created_at'] ?? ''), ENT_QUOTES, 'UTF-8');
                        $statusEsc = htmlspecialchars($status, ENT_QUOTES, 'UTF-8');
                    ?>
                    <div class="item">
                        <div class="row">
                            <div>
                                <div class="title"><?php echo $roomTitle; ?></div>
                                <div class="muted small">Owner: <?php echo $ownerName; ?></div>
                                <div class="muted small">Dates: <?php echo $startDate; ?> – <?php echo $endDate; ?></div>
                                <div class="muted small">Submitted: <?php echo $createdAt; ?></div>
                            </div>
                            <div style="display:flex;flex-direction:column;align-items:flex-end;gap:10px;">
                                <div class="badge <?php echo $statusEsc; ?>"><?php echo $statusEsc; ?></div>
                                <div class="actions">
                                    <?php if ($status === 'pending' || $status === 'approved'): ?>
                                        <form method="post">
                                            <input type="hidden" name="reservation_id" value="<?php echo $rid; ?>">
                                            <input type="hidden" name="action" value="cancel">
                                            <button class="cancel-btn" type="submit" onclick="return confirm('Cancel this reservation?');">Cancel</button>
                                        </form>
                                    <?php else: ?>
                                        <span class="muted small">No actions available.</span>
                                    <?php endif; ?>
                                </div>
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
