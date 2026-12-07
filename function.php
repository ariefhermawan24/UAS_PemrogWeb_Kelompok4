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
            $angka = rtrim(rtrim(number_format($abs / $batas, 1, ',', '.'), '0'), ',');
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

function getFlash(): ?array
{
    if (empty($_SESSION['flash'])) {
        return null;
    }

    $flash = $_SESSION['flash'];
    unset($_SESSION['flash']);

    return $flash;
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

    $tanggal = date('d', $ts) . ' ' . ($bulan[date('F', $ts)] ?? date('F', $ts)) . ' ' . date('Y', $ts);

    return $withDay ? (($hari[date('l', $ts)] ?? date('l', $ts)) . ', ' . $tanggal) : $tanggal;
}

function isAdmin(string $role): bool
{
    return $role === 'Admin';
}

function hitungNilaiOrder(float $hargaSatuan, int $qty): float
{
    return max(0.0, $hargaSatuan) * max(0, $qty);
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

    return strtoupper(substr($parts[0], 0, 1) . substr($parts[count($parts) - 1], 0, 1));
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

function queryScalarFloat(mysqli $conn, string $sql, string $types = '', mixed ...$params): float
{
    if ($types === '') {
        $res = mysqli_query($conn, $sql);
        if (!$res) {
            return 0.0;
        }
        $val = (float) (mysqli_fetch_row($res)[0] ?? 0);
        mysqli_free_result($res);
        return $val;
    }

    $stmt = mysqli_prepare($conn, $sql);
    if (!$stmt) {
        return 0.0;
    }

    mysqli_stmt_bind_param($stmt, $types, ...$params);
    mysqli_stmt_execute($stmt);
    $row = mysqli_fetch_row(mysqli_stmt_get_result($stmt));
    mysqli_stmt_close($stmt);

    return (float) ($row[0] ?? 0);
}

function getRingkasanPendapatan(mysqli $conn, array $user): array
{
    $admin = isAdmin($user['role']);
    $uid   = (int) $user['id'];

    $realisasi = $admin
        ? queryScalarFloat($conn, "SELECT COALESCE(SUM(offered_price * qty), 0) FROM leads WHERE stage = 'Won'")
        : queryScalarFloat($conn, "SELECT COALESCE(SUM(offered_price * qty), 0) FROM leads WHERE stage = 'Won' AND sales_id = ?", 'i', $uid);

    $target = $admin
        ? queryScalarFloat($conn, "SELECT COALESCE(SUM(monthly_target), 0) FROM users WHERE role = 'Sales' AND is_active = 1")
        : (float) $user['monthly_target'];

    return [
        'realisasi' => $realisasi,
        'target'    => $target,
        'persen'    => hitungPersenTarget($realisasi, $target),
        'teks'      => formatSingkatRupiah($realisasi) . ' / ' . formatSingkatRupiah($target),
    ];
}