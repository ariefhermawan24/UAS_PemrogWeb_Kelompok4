<?php
session_start();
ob_start();

require_once __DIR__ . '/config/koneksi.php';
require_once __DIR__ . '/function.php';

if (empty($_SESSION['user_id'])) {
    header('Location: auth/');
    exit;
}

if (!isset($conn) || !($conn instanceof mysqli)) {
    http_response_code(500);
    exit('Koneksi database tidak tersedia.');
}

$dbUser = getCurrentUser($conn, (int) $_SESSION['user_id']);
if (!$dbUser) {
    header('Location: auth/logout.php');
    exit;
}

$userName   = $dbUser['full_name'];
$userEmail  = $dbUser['email'];
$userRole   = $dbUser['role'];
$userAvatar = $dbUser['avatar'];

require_once __DIR__ . '/route.php';

$efisiensi  = getRingkasanEfisiensi($conn, $dbUser);
$targetPct  = $efisiensi['persen'];
$targetText = $efisiensi['teks'];

$flash       = getFlash();
$sidebarKeys = ['dashboard', 'products', 'contacts', 'leads', 'followup', 'target_tim'];
$pageTitle   = $activeRoute['title'];
$pageIcon    = $activeRoute['icon'];
$initials    = initialsFromName($userName);
?>
<!DOCTYPE html>
<html lang="id">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= e($pageTitle) ?> - Assalam Supplier Management</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css">
    <link rel="stylesheet" href="assets/css/style.css">

    <script>
        if (localStorage.getItem('app-theme') === 'light') {
            document.documentElement.setAttribute('data-theme', 'light');
        }
    </script>
</head>

<body>
    <div id="sidebarBackdrop" class="sidebar-backdrop"></div>

    <aside id="sidebar" class="sidebar">
        <div class="sidebar-brand">
            <div class="logo-box">
                <img src="assets/img/logos/logo-ah.png" alt="Assalaam Hypermart">
            </div>
        </div>

        <div class="sidebar-kpi">
            <div class="sidebar-kpi-top">
                <span>Efisiensi Bulan Ini</span>
                <span><?= $targetPct ?>%</span>
            </div>
            <div class="sidebar-kpi-value"><?= e($targetText) ?></div>
            <div class="progress-track">
                <div class="progress-fill" style="width: <?= $targetPct ?>%;"></div>
            </div>
        </div>

        <nav class="sidebar-nav">
            <div class="nav-label">Navigasi</div>
            <ul class="nav-list">
                <?php foreach ($sidebarKeys as $key): ?>
                    <?php $item = $routes[$key]; ?>
                    <?php if (!in_array($userRole, $item['roles'], true)) continue; ?>
                    <li>
                        <a href="index.php?page=<?= urlencode($key) ?>" class="nav-link <?= $activePage === $key ? 'active' : '' ?>">
                            <i class="fa-solid <?= e($item['icon']) ?>"></i>
                            <span><?= e($item['title']) ?></span>
                        </a>
                    </li>
                <?php endforeach; ?>
            </ul>
        </nav>
    </aside>

    <div class="main-wrapper">
        <header class="topbar">
            <div class="topbar-left">
                <button id="menuToggle" type="button" class="menu-toggle" aria-label="Buka menu">
                    <i class="fa-solid fa-bars"></i>
                </button>
                <div>
                    <h1 class="page-title"><?= e($pageTitle) ?></h1>
                    <p class="page-subtitle">Sistem Negosiasi Mitra Supplier</p>
                </div>
            </div>

            <div class="topbar-right">
                <button type="button" id="themeToggle" class="info-chip" aria-label="Ganti Tema" title="Ganti Tema">
                    <i class="fa-solid fa-sun" id="themeIcon"></i>
                </button>
                <span class="info-chip date-chip">
                    <i class="fa-regular fa-calendar"></i>
                    <?= e(tanggal_id()) ?>
                </span>

                <div class="account-menu">
                    <button id="profileTrigger" type="button" class="profile-trigger" aria-label="Menu akun">
                        <?php if ($userAvatar !== ''): ?>
                            <img src="<?= e($userAvatar) ?>" alt="<?= e($userName) ?>">
                        <?php else: ?>
                            <span><?= e($initials) ?></span>
                        <?php endif; ?>
                    </button>

                    <div id="accountDropdown" class="account-dropdown">
                        <div class="dropdown-header">
                            <div class="dropdown-user-info">
                                <div class="dropdown-username"><?= e($userName) ?></div>
                                <div class="dropdown-email"><?= e($userEmail) ?></div>
                            </div>
                            <span class="dropdown-role-badge <?= strtolower($userRole) === 'sales' ? 'sales' : '' ?>">
                                <?= e($userRole) ?>
                            </span>
                        </div>

                        <div class="dropdown-divider"></div>
                        <a href="index.php?page=profile" class="dropdown-item">
                            <i class="fa-solid fa-user"></i>
                            <span>Detail Akun</span>
                        </a>
                        <a href="index.php?page=change_password" class="dropdown-item">
                            <i class="fa-solid fa-key"></i>
                            <span>Ganti Password</span>
                        </a>
                        <div class="dropdown-divider"></div>

                        <a href="auth/logout.php" class="dropdown-item danger">
                            <i class="fa-solid fa-right-from-bracket"></i>
                            <span>Keluar</span>
                        </a>
                    </div>
                </div>
            </div>
        </header>

        <main class="main-content">
            <?php if ($flash !== null): ?>
                <div class="alert-banner <?= e($flash['type']) ?>">
                    <span><?= e($flash['message']) ?></span>
                </div>
            <?php endif; ?>

            <section class="panel-shell">
                <?php
                if (file_exists($activeRoute['file'])) {
                    require $activeRoute['file'];
                } else {
                    echo '<div class="panel-placeholder"><p class="placeholder-desc">File modul belum tersedia.</p></div>';
                }
                ?>
            </section>
        </main>

        <footer class="footer">
            <span>&copy; <?= date('Y') ?> Assalaam Hypermart - Vendor & Supply Management</span>
            <span>Pemograman Web (A2-3A)</span>
        </footer>
    </div>

    <script src="assets/script/script.js"></script>
</body>

</html>
<?php
if (ob_get_level() > 0) {
    ob_end_flush();
}
