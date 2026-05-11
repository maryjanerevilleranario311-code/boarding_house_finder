<?php
include 'db.php';

$error = '';

if (isset($_POST['register'])) {
    $name  = trim((string)($_POST['name'] ?? ''));
    $email = trim((string)($_POST['email'] ?? ''));
    $pass  = password_hash((string)($_POST['password'] ?? ''), PASSWORD_DEFAULT);
    $role  = (string)($_POST['role'] ?? 'renter');

    if (!in_array($role, ['owner', 'renter'], true)) {
        $role = 'renter';
    }

    $stmt = $conn->prepare("INSERT INTO users (name, email, password, role) VALUES (?, ?, ?, ?)");
    if ($stmt) {
        $stmt->bind_param('ssss', $name, $email, $pass, $role);
        if ($stmt->execute()) {
            $stmt->close();
            header('Location: login.php');
            exit;
        }
        $stmt->close();
    }

    $error = 'Signup failed. Email may already be in use.';
}
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Sign Up</title>
    <style>
        :root {
            --bg: #0b1020;
            --card: rgba(255,255,255,.08);
            --card-border: rgba(255,255,255,.14);
            --text: rgba(255,255,255,.92);
            --muted: rgba(255,255,255,.7);
            --input: rgba(255,255,255,.1);
            --input-border: rgba(255,255,255,.18);
            --primary: #7c3aed;
            --primary-hover: #6d28d9;
        }
        * { box-sizing: border-box; }
        body {
            margin: 0;
            min-height: 100vh;
            font-family: ui-sans-serif, system-ui, -apple-system, Segoe UI, Roboto, Arial, sans-serif;
            color: var(--text);
            background:
                radial-gradient(1000px 500px at 15% 10%, rgba(124,58,237,.35), transparent 60%),
                radial-gradient(900px 450px at 85% 20%, rgba(14,165,233,.28), transparent 55%),
                radial-gradient(700px 500px at 50% 110%, rgba(34,197,94,.18), transparent 60%),
                var(--bg);
            display: grid;
            place-items: center;
            padding: 24px;
        }
        .card {
            width: 100%;
            max-width: 420px;
            background: var(--card);
            border: 1px solid var(--card-border);
            border-radius: 16px;
            box-shadow: 0 16px 50px rgba(0,0,0,.45);
            backdrop-filter: blur(10px);
            padding: 22px;
        }
        h2 { margin: 0 0 14px; font-size: 22px; }
        .sub { margin: 0 0 18px; color: var(--muted); font-size: 14px; }
        .field { margin: 0 0 12px; }
        label { display: block; margin: 0 0 6px; font-size: 13px; color: var(--muted); }
        input, select {
            width: 100%;
            padding: 11px 12px;
            border-radius: 12px;
            border: 1px solid var(--input-border);
            background: var(--input);
            color: var(--text);
            outline: none;
        }
        input::placeholder { color: rgba(255,255,255,.55); }
        input:focus, select:focus {
            border-color: rgba(124,58,237,.55);
            box-shadow: 0 0 0 4px rgba(124,58,237,.18);
        }
        select option { background: #1a1f35; }
        .btn {
            width: 100%;
            padding: 11px 12px;
            border-radius: 12px;
            border: 0;
            background: var(--primary);
            color: #fff;
            font-weight: 600;
            cursor: pointer;
            transition: background 120ms ease, transform 120ms ease;
        }
        .btn:hover { background: var(--primary-hover); }
        .btn:active { transform: translateY(1px); }
        .msg {
            margin: 0 0 14px;
            padding: 10px 12px;
            border-radius: 12px;
            border: 1px solid rgba(239,68,68,.35);
            background: rgba(239,68,68,.12);
            color: rgba(255,255,255,.9);
            font-size: 14px;
        }
        .foot { margin-top: 14px; color: var(--muted); font-size: 14px; text-align: center; }
        .foot a { color: #fff; text-decoration: none; }
        .foot a:hover { text-decoration: underline; }
    </style>
</head>
<body>
<div class="card">
    <h2>Create account</h2>
    <p class="sub">Sign up to continue to the boarding system.</p>

    <?php if ($error !== ''): ?>
        <div class="msg"><?php echo htmlspecialchars($error, ENT_QUOTES, 'UTF-8'); ?></div>
    <?php endif; ?>

    <form method="POST">
        <div class="field">
            <label for="name">Name</label>
            <input id="name" type="text" name="name" placeholder="Your name" required>
        </div>
        <div class="field">
            <label for="email">Email</label>
            <input id="email" type="email" name="email" placeholder="you@example.com" required>
        </div>
        <div class="field">
            <label for="password">Password</label>
            <input id="password" type="password" name="password" placeholder="Create a password" required>
        </div>
        <div class="field">
            <label for="role">Role</label>
            <select id="role" name="role" required>
                <option value="renter">Renter</option>
                <option value="owner">Owner</option>
            </select>
        </div>
        <button class="btn" type="submit" name="register">Register</button>
    </form>

    <div class="foot">
        Already have an account? <a href="login.php">Login</a>
    </div>
</div>
</body>
</html>
