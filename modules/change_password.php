<?php
if (!isset($conn) || !($conn instanceof mysqli)) {
    echo '<div class="alert-banner error"><span>Koneksi database tidak tersedia.</span></div>';
    return;
}

$pwUserId = (int) ($_SESSION['user_id'] ?? $userId ?? 0);
if ($pwUserId <= 0) {
    echo '<div class="alert-banner error"><span>Sesi pengguna tidak valid.</span></div>';
    return;
}

$pwErrors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'change_password') {
    $currentPassword = (string) ($_POST['current_password'] ?? '');
    $newPassword     = (string) ($_POST['new_password'] ?? '');
    $confirmPassword = (string) ($_POST['confirm_password'] ?? '');

    if ($currentPassword === '' || $newPassword === '' || $confirmPassword === '') {
        $pwErrors[] = 'Semua field password wajib diisi.';
    }

    if ($newPassword !== '' && mb_strlen($newPassword) < 6) {
        $pwErrors[] = 'Password baru minimal 6 karakter.';
    }

    if ($newPassword !== '' && $confirmPassword !== '' && $newPassword !== $confirmPassword) {
        $pwErrors[] = 'Konfirmasi password baru tidak cocok.';
    }

    if (empty($pwErrors)) {
        $stmtPw = mysqli_prepare($conn, 'SELECT id, password FROM users WHERE id = ? LIMIT 1');
        mysqli_stmt_bind_param($stmtPw, 'i', $pwUserId);
        mysqli_stmt_execute($stmtPw);
        $resPw   = mysqli_stmt_get_result($stmtPw);
        $userRow = mysqli_fetch_assoc($resPw);
        mysqli_stmt_close($stmtPw);

        if (!$userRow || !password_verify($currentPassword, (string) $userRow['password'])) {
            $pwErrors[] = 'Password saat ini salah.';
        } elseif (password_verify($newPassword, (string) $userRow['password'])) {
            $pwErrors[] = 'Password baru harus berbeda dari password saat ini.';
        }
    }

    if (empty($pwErrors)) {
        $newHash = password_hash($newPassword, PASSWORD_DEFAULT);

        $stmtUpdatePw = mysqli_prepare($conn, 'UPDATE users SET password = ? WHERE id = ?');
        mysqli_stmt_bind_param($stmtUpdatePw, 'si', $newHash, $pwUserId);
        mysqli_stmt_execute($stmtUpdatePw);
        mysqli_stmt_close($stmtUpdatePw);

        setFlash('success', 'Password akun berhasil diperbarui.');
        redirectPage('change_password');
    }
}
?>

<?php if (!empty($pwErrors)): ?>
    <div class="alert-banner error">
        <?php foreach ($pwErrors as $err): ?>
            <div><?= e($err) ?></div>
        <?php endforeach; ?>
    </div>
<?php endif; ?>

<div class="module-grid-2">
    <div class="surface-card">
        <div class="card-head">
            <div>
                <h2 class="card-title">Keamanan Akun</h2>
                <p class="card-subtitle">Ketentuan pembaruan sandi masuk</p>
            </div>
        </div>

        <div class="meta-list">
            <div class="meta-row">
                <span class="meta-key">Panjang Minimal</span>
                <span class="meta-val">6 Karakter</span>
            </div>
            <div class="meta-row">
                <span class="meta-key">Verifikasi Sandi Lama</span>
                <span class="meta-val">Wajib Cocok</span>
            </div>
            <div class="meta-row">
                <span class="meta-key">Penyimpanan</span>
                <span class="meta-val">Hash Aman (Bcrypt/Argon)</span>
            </div>
        </div>

        <div class="profile-foot-actions action-row">
            <a href="index.php?page=profile" class="btn-ghost-sm">
                <i class="fa-solid fa-user"></i>
                <span>Kembali ke Detail Akun</span>
            </a>
        </div>
    </div>

    <div class="surface-card">
        <div class="card-head">
            <div>
                <h2 class="card-title">Ganti Password</h2>
                <p class="card-subtitle">Masukkan password saat ini dan tentukan password baru</p>
            </div>
        </div>

        <form
            method="post"
            action="index.php?page=change_password"
            class="module-form"
            autocomplete="off"
            onsubmit="return confirm('Yakin ingin memperbarui password akun ini?');"
        >
            <input type="hidden" name="action" value="change_password">

            <div class="form-group">
                <label for="current_password" class="form-label">Password Saat Ini</label>
                <input
                    type="password"
                    id="current_password"
                    name="current_password"
                    class="form-control plain-input"
                    placeholder="Masukkan password aktif"
                    required
                >
            </div>

            <div class="form-group">
                <label for="new_password" class="form-label">Password Baru</label>
                <input
                    type="password"
                    id="new_password"
                    name="new_password"
                    class="form-control plain-input"
                    placeholder="Minimal 6 karakter"
                    minlength="6"
                    required
                >
            </div>

            <div class="form-group">
                <label for="confirm_password" class="form-label">Konfirmasi Password Baru</label>
                <input
                    type="password"
                    id="confirm_password"
                    name="confirm_password"
                    class="form-control plain-input"
                    placeholder="Ulangi password baru"
                    minlength="6"
                    required
                >
            </div>

            <div class="form-actions-right">
                <button type="submit" class="btn-primary btn-inline">
                    <i class="fa-solid fa-key"></i>
                    <span>Perbarui Password</span>
                </button>
            </div>
        </form>
    </div>
</div>