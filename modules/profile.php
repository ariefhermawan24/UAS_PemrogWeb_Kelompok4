<?php
if (!isset($conn) || !($conn instanceof mysqli)) {
    echo '<div class="alert-banner error"><span>Koneksi database tidak tersedia.</span></div>';
    return;
}

$profileUserId = (int) ($_SESSION['user_id'] ?? $userId ?? 0);
if ($profileUserId <= 0) {
    echo '<div class="alert-banner error"><span>Sesi pengguna tidak valid.</span></div>';
    return;
}

$avatarDir = 'assets/img/avatars';
$avatarDirAbs = __DIR__ . '/../' . $avatarDir;
$profileErrors = [];

$deleteAvatarFile = static function (?string $avatarPath) use ($avatarDir): void {
    if ($avatarPath === null || $avatarPath === '') {
        return;
    }
    $normalized = ltrim(str_replace('\\', '/', $avatarPath), '/');
    if (str_starts_with($normalized, $avatarDir . '/')) {
        $absFile = __DIR__ . '/../' . $normalized;
        if (is_file($absFile)) {
            @unlink($absFile);
        }
    }
};

$fetchProfile = static function (mysqli $db, int $uid): ?array {
    $stmt = mysqli_prepare(
        $db,
        'SELECT id, full_name, email, role, avatar, monthly_target, is_active, created_at
         FROM users
         WHERE id = ?
         LIMIT 1'
    );
    mysqli_stmt_bind_param($stmt, 'i', $uid);
    mysqli_stmt_execute($stmt);
    $res = mysqli_stmt_get_result($stmt);
    $row = mysqli_fetch_assoc($res) ?: null;
    mysqli_stmt_close($stmt);

    return $row;
};

$profileData = $fetchProfile($conn, $profileUserId);
if (!$profileData) {
    echo '<div class="alert-banner error"><span>Data akun tidak ditemukan.</span></div>';
    return;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $postAction = $_POST['action'] ?? '';

    if ($postAction === 'remove_avatar') {
        $deleteAvatarFile($profileData['avatar'] ?? null);

        $stmtDel = mysqli_prepare($conn, 'UPDATE users SET avatar = NULL WHERE id = ?');
        mysqli_stmt_bind_param($stmtDel, 'i', $profileUserId);
        mysqli_stmt_execute($stmtDel);
        mysqli_stmt_close($stmtDel);

        $_SESSION['avatar'] = '';
        setFlash('success', 'Foto avatar dihapus, tampilan kembali ke inisial.');
        redirectPage('profile');
    }

    if ($postAction === 'update_profile') {
        $newFullName = trim($_POST['full_name'] ?? '');
        $newEmail    = trim($_POST['email'] ?? '');
        $newAvatar   = (string) ($profileData['avatar'] ?? '');

        if ($newFullName === '') {
            $profileErrors[] = 'Nama lengkap wajib diisi.';
        } elseif (mb_strlen($newFullName) < 3) {
            $profileErrors[] = 'Nama lengkap minimal 3 karakter.';
        }

        if ($newEmail === '') {
            $profileErrors[] = 'Email wajib diisi.';
        } elseif (!filter_var($newEmail, FILTER_VALIDATE_EMAIL)) {
            $profileErrors[] = 'Format email tidak valid.';
        }

        if (empty($profileErrors)) {
            $stmtCheck = mysqli_prepare($conn, 'SELECT id FROM users WHERE email = ? AND id != ? LIMIT 1');
            mysqli_stmt_bind_param($stmtCheck, 'si', $newEmail, $profileUserId);
            mysqli_stmt_execute($stmtCheck);
            $resCheck = mysqli_stmt_get_result($stmtCheck);
            $exists   = mysqli_fetch_assoc($resCheck);
            mysqli_stmt_close($stmtCheck);

            if ($exists) {
                $profileErrors[] = 'Email sudah digunakan akun lain.';
            }
        }

        $uploadedFile = $_FILES['avatar_file'] ?? null;
        if ($uploadedFile !== null && (int) ($uploadedFile['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
            $uploadErr = (int) $uploadedFile['error'];
            if ($uploadErr !== UPLOAD_ERR_OK) {
                $profileErrors[] = 'Gagal mengunggah file avatar (kode: ' . $uploadErr . ').';
            } else {
                $maxBytes = 2 * 1024 * 1024;
                if ((int) $uploadedFile['size'] > $maxBytes) {
                    $profileErrors[] = 'Ukuran file avatar maksimal 2 MB.';
                } else {
                    $finfo = new finfo(FILEINFO_MIME_TYPE);
                    $mime  = $finfo->file((string) $uploadedFile['tmp_name']);
                    $allowedMimes = [
                        'image/jpeg' => 'jpg',
                        'image/png'  => 'png',
                        'image/webp' => 'webp',
                        'image/gif'  => 'gif',
                    ];

                    if (!isset($allowedMimes[$mime])) {
                        $profileErrors[] = 'Format gambar harus JPG, PNG, WEBP, atau GIF.';
                    } else {
                        if (!is_dir($avatarDirAbs) && !mkdir($avatarDirAbs, 0775, true) && !is_dir($avatarDirAbs)) {
                            $profileErrors[] = 'Gagal membuat folder penyimpanan avatar.';
                        } else {
                            $ext      = $allowedMimes[$mime];
                            $fileName = 'user_' . $profileUserId . '_' . bin2hex(random_bytes(6)) . '.' . $ext;
                            $destAbs  = $avatarDirAbs . '/' . $fileName;
                            $destRel  = $avatarDir . '/' . $fileName;

                            if (!move_uploaded_file((string) $uploadedFile['tmp_name'], $destAbs)) {
                                $profileErrors[] = 'Gagal memindahkan file avatar ke folder tujuan.';
                            } else {
                                $deleteAvatarFile($profileData['avatar'] ?? null);
                                $newAvatar = $destRel;
                            }
                        }
                    }
                }
            }
        }

        if (empty($profileErrors)) {
            $avatarParam = $newAvatar !== '' ? $newAvatar : null;

            $stmtUpdate = mysqli_prepare(
                $conn,
                'UPDATE users
                 SET full_name = ?,
                     email = ?,
                     avatar = ?
                 WHERE id = ?'
            );
            mysqli_stmt_bind_param($stmtUpdate, 'sssi', $newFullName, $newEmail, $avatarParam, $profileUserId);
            mysqli_stmt_execute($stmtUpdate);
            mysqli_stmt_close($stmtUpdate);

            $_SESSION['full_name'] = $newFullName;
            $_SESSION['email']     = $newEmail;
            $_SESSION['avatar']    = $newAvatar;

            setFlash('success', 'Profil akun berhasil diperbarui.');
            redirectPage('profile');
        }
    }
}

$profileData = $fetchProfile($conn, $profileUserId);

$formFullName = $_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'update_profile'
    ? trim($_POST['full_name'] ?? '')
    : (string) $profileData['full_name'];

$formEmail = $_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'update_profile'
    ? trim($_POST['email'] ?? '')
    : (string) $profileData['email'];

$currentAvatar   = (string) ($profileData['avatar'] ?? '');
$profileInitials = initialsFromName((string) $profileData['full_name']);
$createdAtLabel  = !empty($profileData['created_at'])
    ? date('d M Y', strtotime((string) $profileData['created_at']))
    : '-';
?>

<?php if (!empty($profileErrors)): ?>
    <div class="alert-banner error">
        <?php foreach ($profileErrors as $err): ?>
            <div><?= e($err) ?></div>
        <?php endforeach; ?>
    </div>
<?php endif; ?>

<div class="module-grid-2">
    <div class="surface-card">
        <div class="card-head">
            <div>
                <h2 class="card-title">Ringkasan Akun</h2>
                <p class="card-subtitle">Informasi identitas dan hak akses sistem</p>
            </div>
            <span class="dropdown-role-badge <?= strtolower((string) $profileData['role']) === 'sales' ? 'sales' : '' ?>">
                <?= e($profileData['role']) ?>
            </span>
        </div>

        <div class="profile-identity">
            <div class="profile-avatar-lg">
                <?php if ($currentAvatar !== ''): ?>
                    <img src="<?= e($currentAvatar) ?>" alt="<?= e($profileData['full_name']) ?>">
                <?php else: ?>
                    <span><?= e($profileInitials) ?></span>
                <?php endif; ?>
            </div>
            <div>
                <div class="profile-name"><?= e($profileData['full_name']) ?></div>
                <div class="profile-email"><?= e($profileData['email']) ?></div>
            </div>
        </div>

        <div class="meta-list">
            <div class="meta-row">
                <span class="meta-key">Status Akun</span>
                <span class="meta-val"><?= (int) $profileData['is_active'] === 1 ? 'Aktif' : 'Nonaktif' ?></span>
            </div>
            <div class="meta-row">
                <span class="meta-key">Target Efisiensi / Bulan</span>
                <span class="meta-val"><?= e(formatRupiah($profileData['monthly_target'])) ?></span>
            </div>
            <div class="meta-row">
                <span class="meta-key">Terdaftar Sejak</span>
                <span class="meta-val"><?= e($createdAtLabel) ?></span>
            </div>
        </div>

        <div class="profile-foot-actions action-row">
            <a href="index.php?page=change_password" class="btn-ghost-sm">
                <i class="fa-solid fa-key"></i>
                <span>Ganti Password</span>
            </a>

            <?php if ($currentAvatar !== ''): ?>
                <form
                    method="post"
                    action="index.php?page=profile"
                    onsubmit="return confirm('Yakin ingin menghapus foto avatar dan kembali ke inisial?');"
                >
                    <input type="hidden" name="action" value="remove_avatar">
                    <button type="submit" class="btn-danger-sm">
                        <i class="fa-solid fa-trash"></i>
                        <span>Hapus Avatar</span>
                    </button>
                </form>
            <?php endif; ?>
        </div>
    </div>

    <div class="surface-card">
        <div class="card-head">
            <div>
                <h2 class="card-title">Ubah Profil</h2>
                <p class="card-subtitle">Perbarui nama tampilan, email login, atau foto avatar</p>
            </div>
        </div>

        <form method="post" action="index.php?page=profile" enctype="multipart/form-data" class="module-form" onsubmit="return confirm('Yakin ingin menyimpan perubahan profil akun ini?');">
            <input type="hidden" name="action" value="update_profile">

            <div class="form-group">
                <label for="full_name" class="form-label">Nama Lengkap</label>
                <input
                    type="text"
                    id="full_name"
                    name="full_name"
                    class="form-control plain-input"
                    value="<?= e($formFullName) ?>"
                    required
                >
            </div>

            <div class="form-group">
                <label for="email" class="form-label">Email</label>
                <input
                    type="email"
                    id="email"
                    name="email"
                    class="form-control plain-input"
                    value="<?= e($formEmail) ?>"
                    required
                >
            </div>

            <div class="form-group">
                <label for="avatar_file" class="form-label">Upload Foto Avatar (JPG, PNG, WEBP, GIF - Maks. 2 MB)</label>
                <input
                    type="file"
                    id="avatar_file"
                    name="avatar_file"
                    class="form-control file-input"
                    accept="image/jpeg,image/png,image/webp,image/gif"
                >
            </div>

            <div class="form-actions-right">
                <button type="submit" class="btn-primary btn-inline">
                    <i class="fa-solid fa-floppy-disk"></i>
                    <span>Simpan Perubahan</span>
                </button>
            </div>
        </form>
    </div>
</div>