<?php
/**
 * @var mysqli $conn
 * @var string $userRole
 * @var array<string, mixed> $dbUser
 */

$isAdm     = isAdmin($userRole);
$currentId = (int) ($dbUser['id'] ?? 0);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!$isAdm) {
        setFlash('error', 'Hanya Admin yang dapat mengelola target atau akun tim sales.');
        redirectPage('target_tim');
    }

    $act = $_POST['action'] ?? '';

    if ($act === 'create_sales') {
        $fullName      = trim((string) ($_POST['full_name'] ?? ''));
        $usernameInput = strtolower(trim((string) ($_POST['username'] ?? '')));
        $monthlyTarget = max(0.0, (float) ($_POST['monthly_target'] ?? 0));
        $isActive      = !empty($_POST['is_active']) ? 1 : 0;

        $cleanUsername = preg_replace('/[^a-z0-9._@-]/', '', $usernameInput) ?? '';

        if ($fullName === '' || $cleanUsername === '') {
            setFlash('error', 'Nama lengkap dan username wajib diisi.');
            redirectPage('target_tim');
        }

        $baseUser = str_contains($cleanUsername, '@')
            ? (strstr($cleanUsername, '@', true) ?: $cleanUsername)
            : $cleanUsername;
        $baseUser = preg_replace('/\.sales$/', '', $baseUser) ?: $cleanUsername;

        $email         = $baseUser . '.sales@assalam.co.id';
        $passwordPlain = $cleanUsername;
        $passwordHash  = password_hash($passwordPlain, PASSWORD_DEFAULT);

        $stmtCheck = mysqli_prepare($conn, 'SELECT id FROM users WHERE email = ? LIMIT 1');
        if ($stmtCheck) {
            mysqli_stmt_bind_param($stmtCheck, 's', $email);
            mysqli_stmt_execute($stmtCheck);
            $exists = mysqli_fetch_assoc(mysqli_stmt_get_result($stmtCheck));
            mysqli_stmt_close($stmtCheck);

            if ($exists) {
                setFlash('error', "Akun dengan email ({$email}) sudah terdaftar.");
                redirectPage('target_tim');
            }
        }

        $stmt = mysqli_prepare(
            $conn,
            "INSERT INTO users (full_name, email, password, role, avatar, monthly_target, is_active)
             VALUES (?, ?, ?, 'Sales', NULL, ?, ?)"
        );
        if ($stmt) {
            mysqli_stmt_bind_param($stmt, 'sssdi', $fullName, $email, $passwordHash, $monthlyTarget, $isActive);
            if (mysqli_stmt_execute($stmt)) {
                setFlash('success', "Akun sales {$fullName} berhasil dibuat. Email: {$email} | Password awal: {$passwordPlain}");
            } else {
                setFlash('error', 'Gagal menambahkan akun sales baru.');
            }
            mysqli_stmt_close($stmt);
        }

        redirectPage('target_tim');
    }

    if ($act === 'update_target') {
        $salesId       = (int) ($_POST['sales_id'] ?? 0);
        $monthlyTarget = max(0.0, (float) ($_POST['monthly_target'] ?? 0));
        $isActive      = !empty($_POST['is_active']) ? 1 : 0;

        if ($salesId <= 0) {
            setFlash('error', 'Anggota sales tidak valid.');
            redirectPage('target_tim');
        }

        $stmt = mysqli_prepare(
            $conn,
            "UPDATE users
             SET monthly_target = ?, is_active = ?
             WHERE id = ? AND role = 'Sales'"
        );
        if ($stmt) {
            mysqli_stmt_bind_param($stmt, 'dii', $monthlyTarget, $isActive, $salesId);
            if (mysqli_stmt_execute($stmt) && mysqli_stmt_affected_rows($stmt) >= 0) {
                setFlash('success', 'Target bulanan sales berhasil diperbarui.');
            } else {
                setFlash('error', 'Gagal memperbarui target bulanan sales.');
            }
            mysqli_stmt_close($stmt);
        }

        redirectPage('target_tim');
    }

    if ($act === 'delete_sales') {
        $salesId = (int) ($_POST['sales_id'] ?? 0);

        if ($salesId <= 0) {
            setFlash('error', 'Anggota sales tidak valid.');
            redirectPage('target_tim');
        }

        if ($salesId === $currentId) {
            setFlash('error', 'Anda tidak dapat menghapus akun yang sedang digunakan.');
            redirectPage('target_tim');
        }

        $stmt = mysqli_prepare($conn, "DELETE FROM users WHERE id = ? AND role = 'Sales'");
        if ($stmt) {
            mysqli_stmt_bind_param($stmt, 'i', $salesId);
            if (mysqli_stmt_execute($stmt) && mysqli_stmt_affected_rows($stmt) > 0) {
                setFlash('success', 'Akun sales berhasil dihapus.');
            } else {
                setFlash('error', 'Akun sales tidak ditemukan atau gagal dihapus.');
            }
            mysqli_stmt_close($stmt);
        }

        redirectPage('target_tim');
    }
}

$teamRows = [];
$resTeam = mysqli_query(
    $conn,
    "SELECT u.id,
            u.full_name,
            u.email,
            u.monthly_target,
            u.is_active,
            COUNT(CASE WHEN l.stage = 'Won' THEN 1 END) AS won_count,
            COALESCE(SUM(CASE WHEN l.stage = 'Won' THEN l.offered_price * l.qty ELSE 0 END), 0) AS realisasi,
            COUNT(CASE WHEN l.stage IN ('New', 'Contacted', 'Qualified') THEN 1 END) AS active_deals,
            COUNT(DISTINCT c.id) AS mitra_count
     FROM users u
     LEFT JOIN leads l ON l.sales_id = u.id
     LEFT JOIN contacts c ON c.assigned_sales_id = u.id
     WHERE u.role = 'Sales'
     GROUP BY u.id, u.full_name, u.email, u.monthly_target, u.is_active
     ORDER BY u.is_active DESC, realisasi DESC, u.full_name ASC"
);

if ($resTeam) {
    while ($row = mysqli_fetch_assoc($resTeam)) {
        $row['id']             = (int) $row['id'];
        $row['monthly_target'] = (float) $row['monthly_target'];
        $row['realisasi']      = (float) $row['realisasi'];
        $row['won_count']      = (int) $row['won_count'];
        $row['active_deals']   = (int) $row['active_deals'];
        $row['mitra_count']    = (int) $row['mitra_count'];
        $row['is_active']      = (int) $row['is_active'];
        $row['pct']            = hitungPersenTarget($row['realisasi'], $row['monthly_target']);
        $teamRows[]            = $row;
    }
    mysqli_free_result($resTeam);
}

$activeTeam     = array_filter($teamRows, static fn(array $m): bool => $m['is_active'] === 1);
$totalRealisasi = array_sum(array_column($activeTeam, 'realisasi'));
$totalTarget    = array_sum(array_column($activeTeam, 'monthly_target'));
$totalWon       = array_sum(array_column($activeTeam, 'won_count'));
$totalPct       = hitungPersenTarget((float) $totalRealisasi, (float) $totalTarget);
?>

<div class="card-head">
    <div>
        <div class="card-title">Target Pendapatan Tim Sales</div>
        <div class="card-subtitle">Pantau realisasi pendapatan order deal (Won) per sales terhadap target bulanan warung &amp; instansi</div>
    </div>
    <?php if ($isAdm): ?>
        <button type="button" class="btn-primary btn-inline" onclick="openAddSalesModal()">
            <i class="fa-solid fa-user-plus"></i> Tambah Sales
        </button>
    <?php endif; ?>
</div>

<div class="kpi-grid">
    <div class="kpi-card">
        <div class="kpi-top">
            <span>Total Realisasi Tim</span>
            <div class="kpi-icon"><i class="fa-solid fa-sack-dollar"></i></div>
        </div>
        <div class="kpi-val"><?= formatSingkatRupiah($totalRealisasi) ?></div>
        <div class="kpi-sub"><strong style="color: var(--accent-primary-text);"><?= formatRupiah($totalRealisasi) ?></strong></div>
    </div>

    <div class="kpi-card">
        <div class="kpi-top">
            <span>Total Target Bulanan</span>
            <div class="kpi-icon amber"><i class="fa-solid fa-bullseye"></i></div>
        </div>
        <div class="kpi-val"><?= formatSingkatRupiah($totalTarget) ?></div>
        <div class="kpi-sub">Dari <?= count($activeTeam) ?> sales aktif</div>
    </div>

    <div class="kpi-card">
        <div class="kpi-top">
            <span>Capaian Tim</span>
            <div class="kpi-icon"><i class="fa-solid fa-chart-line"></i></div>
        </div>
        <div class="kpi-val"><?= $totalPct ?>%</div>
        <div class="kpi-sub">Akumulasi seluruh sales aktif</div>
    </div>

    <div class="kpi-card">
        <div class="kpi-top">
            <span>Order Deal (Won)</span>
            <div class="kpi-icon amber"><i class="fa-solid fa-handshake"></i></div>
        </div>
        <div class="kpi-val"><?= $totalWon ?> Order</div>
        <div class="kpi-sub">Order terkonfirmasi deal</div>
    </div>
</div>

<div class="table-wrap">
    <table class="data-table">
        <thead>
            <tr>
                <th>Sales</th>
                <th>Mitra &amp; Nego Aktif</th>
                <th>Order Won</th>
                <th>Target Bulanan</th>
                <th>Realisasi Pendapatan</th>
                <th>Capaian</th>
                <?php if ($isAdm): ?>
                    <th style="text-align: right; white-space: nowrap;">Aksi</th>
                <?php endif; ?>
            </tr>
        </thead>
        <tbody>
            <?php if ($teamRows !== []): ?>
                <?php foreach ($teamRows as $m): ?>
                    <tr>
                        <td>
                            <div style="display: flex; align-items: center; gap: 8px;">
                                <span style="font-weight: 600; color: var(--text-main);"><?= e($m['full_name']) ?></span>
                                <span class="badge <?= $m['is_active'] === 1 ? 'badge-green' : 'badge-muted' ?>">
                                    <?= $m['is_active'] === 1 ? 'Aktif' : 'Nonaktif' ?>
                                </span>
                            </div>
                            <div style="font-size: 11.5px; color: var(--text-muted);"><?= e($m['email']) ?></div>
                        </td>
                        <td class="mono" style="font-size: 12px;">
                            <div><?= $m['mitra_count'] ?> Mitra</div>
                            <div style="color: var(--text-muted);"><?= $m['active_deals'] ?> Nego aktif</div>
                        </td>
                        <td class="mono" style="font-weight: 600;"><?= $m['won_count'] ?> Order</td>
                        <td class="mono"><?= formatRupiah($m['monthly_target']) ?></td>
                        <td class="mono" style="font-weight: 700; color: var(--accent-primary-text);">
                            <?= formatRupiah($m['realisasi']) ?>
                        </td>
                        <td style="min-width: 150px;">
                            <div style="display: flex; justify-content: space-between; font-size: 11.5px; margin-bottom: 4px;">
                                <span class="mono" style="font-weight: 700; color: var(--accent-primary-text);"><?= $m['pct'] ?>%</span>
                            </div>
                            <div class="progress-track">
                                <div class="progress-fill" style="width: <?= $m['pct'] ?>%;"></div>
                            </div>
                        </td>
                        <?php if ($isAdm): ?>
                            <td style="text-align: right; white-space: nowrap;">
                                <div class="action-row" style="justify-content: flex-end; flex-wrap: nowrap !important; gap: 6px;">
                                    <button type="button" class="btn-ghost-sm" style="flex-shrink: 0;" onclick='editTargetModal(<?= json_encode($m, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) ?>)'>
                                        <i class="fa-solid fa-sliders"></i> Atur Target
                                    </button>
                                    <form method="POST" action="index.php?page=target_tim" style="display: inline-flex; flex-shrink: 0; margin: 0;" onsubmit="return confirm('Hapus akun sales <?= e(addslashes((string) $m['full_name'])) ?>? Data penawaran &amp; follow-up terkait juga akan ikut terhapus.');">
                                        <input type="hidden" name="action" value="delete_sales">
                                        <input type="hidden" name="sales_id" value="<?= (int) $m['id'] ?>">
                                        <button type="submit" class="btn-danger-sm" style="flex-shrink: 0;" title="Hapus Sales">
                                            <i class="fa-solid fa-trash"></i>
                                        </button>
                                    </form>
                                </div>
                            </td>
                        <?php endif; ?>
                    </tr>
                <?php endforeach; ?>
            <?php else: ?>
                <tr>
                    <td colspan="<?= $isAdm ? 7 : 6 ?>" style="text-align: center; padding: 28px; color: var(--text-muted);">
                        Belum ada data anggota tim sales.
                    </td>
                </tr>
            <?php endif; ?>
        </tbody>
    </table>
</div>

<?php if ($isAdm): ?>
    <div id="addSalesModal" class="modal-overlay" onclick="if (event.target === this) closeAddSalesModal()">
        <div class="modal-box">
            <div class="modal-head">
                <div class="modal-title">Tambah Akun Sales</div>
                <button type="button" class="btn-ghost-sm" onclick="closeAddSalesModal()"><i class="fa-solid fa-xmark"></i></button>
            </div>

            <form method="POST" action="index.php?page=target_tim">
                <div class="modal-body">
                    <input type="hidden" name="action" value="create_sales">

                    <div class="form-group">
                        <label class="form-label" for="slsFullName">Nama Lengkap</label>
                        <input type="text" name="full_name" id="slsFullName" class="form-control" placeholder="Contoh: Dimas Saputra" required>
                    </div>

                    <div class="form-group">
                        <label class="form-label" for="slsUsername">Username (Otomatis Jadi Password Awal)</label>
                        <input type="text" name="username" id="slsUsername" class="form-control mono" placeholder="Contoh: dimas" oninput="syncSalesPreview()" required>
                        <div style="font-size: 11.5px; color: var(--text-muted); margin-top: 4px;">
                            Email login: <strong id="slsEmailPreview" class="mono">-.sales@assalam.co.id</strong> &middot; Password awal: <strong id="slsPassPreview" class="mono">-</strong>
                        </div>
                    </div>

                    <div class="form-group">
                        <label class="form-label" for="slsTarget">Target Pendapatan Bulanan (Rp)</label>
                        <input type="number" step="0.01" min="0" name="monthly_target" id="slsTarget" class="form-control mono" value="50000000" required>
                    </div>

                    <div class="form-group">
                        <label style="display: inline-flex; align-items: center; gap: 8px; font-size: 12.5px; color: var(--text-main); cursor: pointer;">
                            <input type="checkbox" name="is_active" id="slsActive" value="1" checked>
                            <span>Langsung aktifkan akun sales</span>
                        </label>
                    </div>
                </div>

                <div class="modal-foot">
                    <button type="button" class="btn-ghost-sm" onclick="closeAddSalesModal()">Batal</button>
                    <button type="submit" class="btn-primary btn-inline" style="margin-top: 0;">Simpan Sales</button>
                </div>
            </form>
        </div>
    </div>

    <div id="targetModal" class="modal-overlay" onclick="if (event.target === this) closeTargetModal()">
        <div class="modal-box">
            <div class="modal-head">
                <div id="targetModalTitle" class="modal-title">Atur Target Bulanan Sales</div>
                <button type="button" class="btn-ghost-sm" onclick="closeTargetModal()"><i class="fa-solid fa-xmark"></i></button>
            </div>

            <form method="POST" action="index.php?page=target_tim">
                <div class="modal-body">
                    <input type="hidden" name="action" value="update_target">
                    <input type="hidden" name="sales_id" id="tgtSalesId" value="">

                    <div class="form-group">
                        <label class="form-label">Nama Sales</label>
                        <input type="text" id="tgtSalesName" class="form-control" readonly>
                    </div>

                    <div class="form-group">
                        <label class="form-label" for="tgtMonthly">Target Pendapatan Bulanan (Rp)</label>
                        <input type="number" step="0.01" min="0" name="monthly_target" id="tgtMonthly" class="form-control mono" required>
                    </div>

                    <div class="form-group">
                        <label style="display: inline-flex; align-items: center; gap: 8px; font-size: 12.5px; color: var(--text-main); cursor: pointer;">
                            <input type="checkbox" name="is_active" id="tgtActive" value="1">
                            <span>Status sales aktif</span>
                        </label>
                    </div>
                </div>

                <div class="modal-foot">
                    <button type="button" class="btn-ghost-sm" onclick="closeTargetModal()">Batal</button>
                    <button type="submit" class="btn-primary btn-inline" style="margin-top: 0;">Simpan Target</button>
                </div>
            </form>
        </div>
    </div>

    <script>
        function syncSalesPreview() {
            const raw = document.getElementById('slsUsername').value.trim().toLowerCase();
            const clean = raw.replace(/[^a-z0-9._@-]/g, '');
            const baseUser = clean.includes('@') ? clean.split('@')[0] : clean;
            const normalizedBase = baseUser.replace(/\.sales$/, '');
            const emailText = normalizedBase === '' ? '-.sales@assalam.co.id' : (normalizedBase + '.sales@assalam.co.id');

            document.getElementById('slsEmailPreview').textContent = emailText;
            document.getElementById('slsPassPreview').textContent = clean === '' ? '-' : clean;
        }

        function openAddSalesModal() {
            document.getElementById('slsFullName').value = '';
            document.getElementById('slsUsername').value = '';
            document.getElementById('slsTarget').value = '50000000';
            document.getElementById('slsActive').checked = true;
            syncSalesPreview();
            document.getElementById('addSalesModal').classList.add('open');
        }

        function closeAddSalesModal() {
            document.getElementById('addSalesModal').classList.remove('open');
        }

        function editTargetModal(member) {
            document.getElementById('targetModalTitle').textContent = 'Atur Target - ' + member.full_name;
            document.getElementById('tgtSalesId').value = member.id;
            document.getElementById('tgtSalesName').value = member.full_name;
            document.getElementById('tgtMonthly').value = member.monthly_target;
            document.getElementById('tgtActive').checked = Number(member.is_active) === 1;
            document.getElementById('targetModal').classList.add('open');
        }

        function closeTargetModal() {
            document.getElementById('targetModal').classList.remove('open');
        }
    </script>
<?php endif; ?>