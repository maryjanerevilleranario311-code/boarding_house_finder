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
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: owner_dashboard.php');
    exit;
}

$roomId = (int)($_POST['id'] ?? 0);
if ($roomId <= 0) {
    header('Location: owner_dashboard.php');
    exit;
}

// Fetch image list first (must belong to this owner)
$stmt = $conn->prepare("SELECT image FROM rooms WHERE id = ? AND owner_id = ? LIMIT 1");
$stmt->bind_param('ii', $roomId, $userId);
$stmt->execute();
$row = $stmt->get_result()->fetch_assoc();
$stmt->close();

if (!$row) {
    header('Location: owner_dashboard.php');
    exit;
}

// Delete the room row
$stmt = $conn->prepare("DELETE FROM rooms WHERE id = ? AND owner_id = ? LIMIT 1");
$stmt->bind_param('ii', $roomId, $userId);
$ok = $stmt->execute();
$stmt->close();

if ($ok) {
    // Best-effort delete uploaded image files
    $uploadDir = __DIR__ . DIRECTORY_SEPARATOR . 'upload' . DIRECTORY_SEPARATOR;
    $images = array_filter(array_map('trim', explode(',', (string)($row['image'] ?? ''))), static fn($v) => $v !== '');
    foreach ($images as $img) {
        $base = basename($img);
        if ($base !== '' && $base === $img) {
            $path = $uploadDir . $base;
            if (is_file($path)) @unlink($path);
        }
    }
}

header('Location: owner_dashboard.php');
exit;
