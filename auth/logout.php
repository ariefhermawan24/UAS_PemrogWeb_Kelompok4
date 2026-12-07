<?php
session_start();

require_once '../function.php';

if (empty($_SESSION['user_id'])) {
    header('Location: ./');
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'confirm_logout') {
    $_SESSION = [];

    if (ini_get('session.use_cookies')) {
        $params = session_get_cookie_params();
        setcookie(
            session_name(),
            '',
            time() - 42000,
            $params['path'],
            $params['domain'],
            $params['secure'],
            $params['httponly']
        );
    }

    session_destroy();

    header('Location: ./');
    exit;
}

$userName = $_SESSION['full_name'] ?? 'Pengguna';
$userRole = $_SESSION['role'] ?? '';
?>
<!DOCTYPE html>
<html lang="id">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Konfirmasi Keluar - Assalam Supplier Management</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css">
    <link rel="stylesheet" href="../assets/css/style.css">

    <script>
        if (localStorage.getItem('app-theme') === 'light') {
            document.documentElement.setAttribute('data-theme', 'light');
        }
    </script>
</head>

<body class="auth-body">
    <div class="auth-card">
        <div class="auth-brand">
            <img src="../assets/img/logos/logo-ah.png" alt="Assalaam Hypermart">
            <p class="auth-subtitle">Konfirmasi Keluar Sesi</p>
        </div>

        <p class="confirm-text">
            Yakin ingin keluar dari akun <strong><?= e($userName) ?></strong><?= $userRole !== '' ? ' (' . e($userRole) . ')' : '' ?>? Sesi kerja saat ini akan diakhiri.
        </p>

        <form method="post" action="logout.php" class="confirm-actions">
            <button type="submit" name="action" value="confirm_logout" class="btn-danger">
                <i class="fa-solid fa-right-from-bracket"></i>
                <span>Ya, Keluar</span>
            </button>
            <a href="../index.php" class="btn-secondary">
                <i class="fa-solid fa-xmark"></i>
                <span>Batal</span>
            </a>
        </form>

        <div class="auth-footer">
            <span>&copy; <?= date('Y') ?> Assalaam Hypermart</span>
        </div>
    </div>
</body>

</html>