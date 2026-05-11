<?php
include 'db.php';

$role = (string)($_SESSION['user']['role'] ?? '');

if ($role === 'owner') {
    header('Location: owner_dashboard.php');
} elseif ($role === 'renter') {
    header('Location: renter_dashboard.php');
} else {
    header('Location: login.php');
}
exit;
