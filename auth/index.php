<?php
session_start();

require_once '../config/koneksi.php';
require_once '../function.php';

if (!empty($_SESSION['user_id'])) {
    header('Location: ../index.php');
    exit;
}

$error = '';
$emailInput = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $emailInput = trim($_POST['email'] ?? '');
    $password   = $_POST['password'] ?? '';

    if ($emailInput === '' || $password === '') {
        $error = 'Email dan password wajib diisi.';
    } elseif (!isset($conn) || !($conn instanceof mysqli)) {
        $error = 'Koneksi database belum tersedia.';
    } else {
        $stmt = mysqli_prepare(
            $conn,
            'SELECT id, full_name, email, password, role, avatar, monthly_target, is_active
             FROM users
             WHERE email = ?
             LIMIT 1'
        );
        mysqli_stmt_bind_param($stmt, 's', $emailInput);
        mysqli_stmt_execute($stmt);
        $res  = mysqli_stmt_get_result($stmt);
        $user = mysqli_fetch_assoc($res);
        mysqli_stmt_close($stmt);

        if (!$user || !password_verify($password, $user['password'])) {
            $error = 'Email atau password tidak sesuai.';
        } elseif ((int) $user['is_active'] !== 1) {
            $error = 'Akun sedang nonaktif. Hubungi Admin.';
        } else {
            session_regenerate_id(true);

            $_SESSION['user_id']        = (int) $user['id'];
            $_SESSION['full_name']      = $user['full_name'];
            $_SESSION['email']          = $user['email'];
            $_SESSION['role']           = $user['role'];
            $_SESSION['avatar']         = $user['avatar'] ?? '';
            $_SESSION['monthly_target'] = (float) $user['monthly_target'];

            setFlash('success', 'Selamat datang kembali, ' . $user['full_name'] . '.');
            header('Location: ../');
            exit;
        }
    }
}
?>
<!DOCTYPE html>
<html lang="id">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Masuk - Assalam mitra Management</title>
    <script>
        if (localStorage.getItem('app-theme') === 'light') {
            document.documentElement.setAttribute('data-theme', 'light');
        }
    </script>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css">
    <link rel="stylesheet" href="../assets/css/style.css?v=3">
</head>

<body class="auth-body">
    <button type="button" id="themeToggle" class="auth-theme-toggle" aria-label="Ganti Tema" title="Ganti Tema">
        <i id="themeIcon" class="fa-solid fa-sun"></i>
    </button>

    <div class="auth-card">
        <div class="auth-brand">
            <img src="../assets/img/logos/logo-ah.png" alt="Assalaam Hypermart">
            <p class="auth-subtitle">Sistem Manajemen Mitra Warung &amp; Instansi</p>
        </div>

        <?php if ($error !== ''): ?>
            <div class="alert-banner error">
                <span><?= e($error) ?></span>
            </div>
        <?php endif; ?>

        <form method="post" action="index.php" class="auth-form" autocomplete="on">
            <div class="form-group">
                <label for="email" class="form-label">Email</label>
                <div class="input-wrap">
                    <i class="fa-regular fa-envelope"></i>
                    <input
                        type="email"
                        id="email"
                        name="email"
                        class="form-control"
                        placeholder="nama@assalam.co.id"
                        value="<?= e($emailInput) ?>"
                        required
                        autofocus>
                </div>
            </div>

            <div class="form-group">
                <label for="password" class="form-label">Password</label>
                <div class="input-wrap">
                    <i class="fa-solid fa-lock"></i>
                    <input
                        type="password"
                        id="password"
                        name="password"
                        class="form-control"
                        placeholder="Masukkan password"
                        required>
                </div>
            </div>

            <button type="submit" class="btn-primary">
                <i class="fa-solid fa-right-to-bracket"></i>
                <span>Masuk</span>
            </button>
        </form>

        <div class="auth-footer">
            <span>&copy; <?= date('Y') ?> Assalaam Hypermart</span>
        </div>
    </div>

    <script>
        (function () {
            const root = document.documentElement;
            const toggleBtn = document.getElementById('themeToggle');
            const themeIcon = document.getElementById('themeIcon');

            function syncIcon() {
                const isLight = root.getAttribute('data-theme') === 'light';
                themeIcon.className = isLight ? 'fa-solid fa-moon' : 'fa-solid fa-sun';
                toggleBtn.title = isLight ? 'Ubah ke Mode Gelap' : 'Ubah ke Mode Terang';
            }

            syncIcon();

            toggleBtn.addEventListener('click', function () {
                const isLight = root.getAttribute('data-theme') === 'light';
                if (isLight) {
                    root.removeAttribute('data-theme');
                    localStorage.setItem('app-theme', 'dark');
                } else {
                    root.setAttribute('data-theme', 'light');
                    localStorage.setItem('app-theme', 'light');
                }
                syncIcon();
            });
        })();
    </script>
</body>

</html>