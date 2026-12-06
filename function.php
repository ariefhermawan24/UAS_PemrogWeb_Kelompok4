<?php

function e(mixed $value): string
{
    return htmlspecialchars((string) ($value ?? ''), ENT_QUOTES, 'UTF-8');
}

function formatRupiah(float|int|string $amount): string
{
    return 'Rp ' . number_format((float) $amount, 0, ',', '.');
}

function formatSingkatRupiah(float|int|string $amount): string
{
    $nilai = (float) $amount;
    $sign  = $nilai < 0 ? '-' : '';
    $abs   = abs($nilai);

    $units = [
        1_000_000_000_000 => 'B',
        1_000_000_000     => 'M',
        1_000_000         => 'Jt',
        1_000             => 'K',
    ];

    foreach ($units as $batas => $satuan) {
        if ($abs >= $batas) {
            $angka     = rtrim(rtrim(number_format($abs / $batas, 1, ',', '.'), '0'), ',');
            return "Rp {$sign}{$angka} {$satuan}";
        }
    }

    return 'Rp ' . $sign . number_format($abs, 0, ',', '.');
}

function redirectPage(string $page): never
{
    header('Location: index.php?page=' . urlencode($page));
    exit;
}

function setFlash(string $type, string $message): void
{
    $_SESSION['flash'] = ['type' => $type, 'message' => $message];
}

function tanggal_id(int|string|null $timestamp = null, bool $withDay = true): string
{
    $ts = match (true) {
        is_int($timestamp)    => $timestamp,
        is_string($timestamp) => strtotime($timestamp) ?: time(),
        default               => time(),
    };

    $hari = [
        'Sunday'    => 'Minggu',
        'Monday'    => 'Senin',
        'Tuesday'   => 'Selasa',
        'Wednesday' => 'Rabu',
        'Thursday'  => 'Kamis',
        'Friday'    => 'Jumat',
        'Saturday'  => 'Sabtu',
    ];

    $bulan = [
        'January'   => 'Januari',
        'February'  => 'Februari',
        'March'     => 'Maret',
        'April'     => 'April',
        'May'       => 'Mei',
        'June'      => 'Juni',
        'July'      => 'Juli',
        'August'    => 'Agustus',
        'September' => 'September',
        'October'   => 'Oktober',
        'November'  => 'November',
        'December'  => 'Desember',
    ];

    $namaHari  = $hari[date('l', $ts)] ?? date('l', $ts);
    $namaBulan = $bulan[date('F', $ts)] ?? date('F', $ts);
    $tanggal   = date('d', $ts) . ' ' . $namaBulan . ' ' . date('Y', $ts);

    return $withDay ? ($namaHari . ', ' . $tanggal) : $tanggal;
}

function getFlash(): ?array
{
    if (empty($_SESSION['flash'])) {
        return null;
    }

    $flash = $_SESSION['flash'];
    unset($_SESSION['flash']);

    return $flash;
}

function isAdmin(string $role): bool
{
    return $role === 'Admin';
}

function hitungEfisiensi(float $hargaPatokan, float $hargaDeal, int $qty): float
{
    if ($qty <= 0 || $hargaDeal >= $hargaPatokan) {
        return 0.0;
    }

    return ($hargaPatokan - $hargaDeal) * $qty;
}

function hitungPersenTarget(float $realisasi, float $target): int
{
    if ($target <= 0) {
        return 0;
    }

    return (int) max(0, min(100, round(($realisasi / $target) * 100)));
}

function initialsFromName(string $name): string
{
    $parts = preg_split('/\s+/', trim($name)) ?: [];
    if ($parts === []) {
        return 'AH';
    }
    if (count($parts) === 1) {
        return strtoupper(substr($parts[0], 0, 2));
    }

    $first = $parts[0];
    $last  = $parts[count($parts) - 1];

    return strtoupper(substr($first, 0, 1) . substr($last, 0, 1));
}

function getCurrentUser(mysqli $conn, int $userId): ?array
{
    $stmt = mysqli_prepare(
        $conn,
        'SELECT id, full_name, email, role, avatar, monthly_target, is_active
         FROM users
         WHERE id = ?
         LIMIT 1'
    );
    if (!$stmt) {
        return null;
    }

    mysqli_stmt_bind_param($stmt, 'i', $userId);
    mysqli_stmt_execute($stmt);
    $user = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
    mysqli_stmt_close($stmt);

    if (!$user || (int) $user['is_active'] !== 1) {
        return null;
    }

    $user['id']             = (int) $user['id'];
    $user['avatar']         = $user['avatar'] ?? '';
    $user['monthly_target'] = (float) $user['monthly_target'];

    foreach (['id', 'full_name', 'email', 'role', 'avatar', 'monthly_target'] as $key) {
        $_SESSION[$key] = $user[$key];
    }

    return $user;
}

function getRingkasanEfisiensi(mysqli $conn, array $user): array
{
    $realisasi = 0.0;
    $target    = 0.0;

    if (isAdmin($user['role'])) {
        $resSaving = mysqli_query($conn, "SELECT COALESCE(SUM(estimated_saving), 0) AS total FROM leads WHERE stage = 'Won'");
        if ($resSaving) {
            $realisasi = (float) (mysqli_fetch_assoc($resSaving)['total'] ?? 0);
            mysqli_free_result($resSaving);
        }

        $resTarget = mysqli_query($conn, "SELECT COALESCE(SUM(monthly_target), 0) AS total FROM users WHERE role = 'Sales' AND is_active = 1");
        if ($resTarget) {
            $target = (float) (mysqli_fetch_assoc($resTarget)['total'] ?? 0);
            mysqli_free_result($resTarget);
        }
    } else {
        $stmt = mysqli_prepare($conn, "SELECT COALESCE(SUM(estimated_saving), 0) AS total FROM leads WHERE stage = 'Won' AND sales_id = ?");
        if ($stmt) {
            mysqli_stmt_bind_param($stmt, 'i', $user['id']);
            mysqli_stmt_execute($stmt);
            $row = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
            $realisasi = (float) ($row['total'] ?? 0);
            mysqli_stmt_close($stmt);
        }

        $target = $user['monthly_target'];
    }

    return [
        'realisasi' => $realisasi,
        'target'    => $target,
        'persen'    => hitungPersenTarget($realisasi, $target),
        'teks'      => formatSingkatRupiah($realisasi) . ' / ' . formatSingkatRupiah($target),
    ];
}