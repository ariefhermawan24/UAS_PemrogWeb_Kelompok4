<?php
/**
 * @var mysqli $conn
 * @var string $userRole
 * @var array<string, mixed> $dbUser
 * @var array<string, mixed> $pendapatan
 * @var int $targetPct
 */

$isAdm = isAdmin($userRole);
$uid   = (int) $dbUser['id'];

$ringkasanPendapatan = $pendapatan ?? getRingkasanPendapatan($conn, $dbUser);
$capaianPct          = $targetPct ?? (int) ($ringkasanPendapatan['persen'] ?? 0);

$wonRow = ['cnt' => 0, 'revenue' => 0.0];
$actRow = ['cnt' => 0, 'order_val' => 0.0];
$cusRow = ['cnt' => 0];
$prdRow = ['cnt' => 0, 'low_cnt' => 0];

if ($isAdm) {
    $resWon = mysqli_query(
        $conn,
        "SELECT COUNT(*) AS cnt,
                COALESCE(SUM(offered_price * qty), 0) AS revenue
         FROM leads
         WHERE stage = 'Won'"
    );
    if ($resWon) {
        $wonRow = mysqli_fetch_assoc($resWon) ?: $wonRow;
        mysqli_free_result($resWon);
    }

    $resAct = mysqli_query(
        $conn,
        "SELECT COUNT(*) AS cnt,
                COALESCE(SUM(offered_price * qty), 0) AS order_val
         FROM leads
         WHERE stage IN ('New', 'Contacted', 'Qualified')"
    );
    if ($resAct) {
        $actRow = mysqli_fetch_assoc($resAct) ?: $actRow;
        mysqli_free_result($resAct);
    }

    $resCus = mysqli_query(
        $conn,
        "SELECT COUNT(*) AS cnt
         FROM contacts
         WHERE status = 'Active Customer'"
    );
    if ($resCus) {
        $cusRow = mysqli_fetch_assoc($resCus) ?: $cusRow;
        mysqli_free_result($resCus);
    }
} else {
    $stmtWon = mysqli_prepare(
        $conn,
        "SELECT COUNT(*) AS cnt,
                COALESCE(SUM(offered_price * qty), 0) AS revenue
         FROM leads
         WHERE stage = 'Won' AND sales_id = ?"
    );
    if ($stmtWon) {
        mysqli_stmt_bind_param($stmtWon, 'i', $uid);
        mysqli_stmt_execute($stmtWon);
        $resWon = mysqli_stmt_get_result($stmtWon);
        if ($resWon) {
            $wonRow = mysqli_fetch_assoc($resWon) ?: $wonRow;
        }
        mysqli_stmt_close($stmtWon);
    }

    $stmtAct = mysqli_prepare(
        $conn,
        "SELECT COUNT(*) AS cnt,
                COALESCE(SUM(offered_price * qty), 0) AS order_val
         FROM leads
         WHERE stage IN ('New', 'Contacted', 'Qualified') AND sales_id = ?"
    );
    if ($stmtAct) {
        mysqli_stmt_bind_param($stmtAct, 'i', $uid);
        mysqli_stmt_execute($stmtAct);
        $resAct = mysqli_stmt_get_result($stmtAct);
        if ($resAct) {
            $actRow = mysqli_fetch_assoc($resAct) ?: $actRow;
        }
        mysqli_stmt_close($stmtAct);
    }

    $stmtCus = mysqli_prepare(
        $conn,
        "SELECT COUNT(*) AS cnt
         FROM contacts
         WHERE status = 'Active Customer' AND assigned_sales_id = ?"
    );
    if ($stmtCus) {
        mysqli_stmt_bind_param($stmtCus, 'i', $uid);
        mysqli_stmt_execute($stmtCus);
        $resCus = mysqli_stmt_get_result($stmtCus);
        if ($resCus) {
            $cusRow = mysqli_fetch_assoc($resCus) ?: $cusRow;
        }
        mysqli_stmt_close($stmtCus);
    }
}

$resPrd = mysqli_query(
    $conn,
    "SELECT COUNT(*) AS cnt,
            COALESCE(SUM(CASE WHEN stock_qty < 400 THEN 1 ELSE 0 END), 0) AS low_cnt
     FROM products"
);
if ($resPrd) {
    $prdRow = mysqli_fetch_assoc($resPrd) ?: $prdRow;
    mysqli_free_result($resPrd);
}

$stages = [
    'New'       => ['label' => 'Order Baru (New)', 'color' => '#94a3b8'],
    'Contacted' => ['label' => 'Sudah Dihubungi (Contacted)', 'color' => '#38bdf8'],
    'Qualified' => ['label' => 'Nego Penawaran (Qualified)', 'color' => '#fbbf24'],
    'Won'       => ['label' => 'Order Deal (Won)', 'color' => '#4ade80'],
    'Lost'      => ['label' => 'Batal / Tidak Deal (Lost)', 'color' => '#ef5350'],
];

$stageStats      = [];
$totalLeadsCount = 0;

if ($isAdm) {
    $resStages = mysqli_query(
        $conn,
        "SELECT stage,
                COUNT(*) AS cnt,
                COALESCE(SUM(offered_price * qty), 0) AS total_val
         FROM leads
         GROUP BY stage"
    );
    if ($resStages) {
        while ($r = mysqli_fetch_assoc($resStages)) {
            $stageStats[$r['stage']] = $r;
            $totalLeadsCount += (int) $r['cnt'];
        }
        mysqli_free_result($resStages);
    }
} else {
    $stmtStages = mysqli_prepare(
        $conn,
        "SELECT stage,
                COUNT(*) AS cnt,
                COALESCE(SUM(offered_price * qty), 0) AS total_val
         FROM leads
         WHERE sales_id = ?
         GROUP BY stage"
    );
    if ($stmtStages) {
        mysqli_stmt_bind_param($stmtStages, 'i', $uid);
        mysqli_stmt_execute($stmtStages);
        $resStages = mysqli_stmt_get_result($stmtStages);
        if ($resStages) {
            while ($r = mysqli_fetch_assoc($resStages)) {
                $stageStats[$r['stage']] = $r;
                $totalLeadsCount += (int) $r['cnt'];
            }
        }
        mysqli_stmt_close($stmtStages);
    }
}

$fuRows = [];
if ($isAdm) {
    $resFu = mysqli_query(
        $conn,
        "SELECT f.*, l.title AS lead_title, c.company_name, u.full_name AS pic_name
         FROM follow_ups f
         JOIN leads l ON f.lead_id = l.id
         JOIN contacts c ON l.contact_id = c.id
         JOIN users u ON f.user_id = u.id
         ORDER BY f.followup_date DESC, f.id DESC
         LIMIT 4"
    );
    if ($resFu) {
        while ($fu = mysqli_fetch_assoc($resFu)) {
            $fuRows[] = $fu;
        }
        mysqli_free_result($resFu);
    }
} else {
    $stmtFu = mysqli_prepare(
        $conn,
        "SELECT f.*, l.title AS lead_title, c.company_name, u.full_name AS pic_name
         FROM follow_ups f
         JOIN leads l ON f.lead_id = l.id
         JOIN contacts c ON l.contact_id = c.id
         JOIN users u ON f.user_id = u.id
         WHERE f.user_id = ? OR l.sales_id = ?
         ORDER BY f.followup_date DESC, f.id DESC
         LIMIT 4"
    );
    if ($stmtFu) {
        mysqli_stmt_bind_param($stmtFu, 'ii', $uid, $uid);
        mysqli_stmt_execute($stmtFu);
        $resFu = mysqli_stmt_get_result($stmtFu);
        if ($resFu) {
            while ($fu = mysqli_fetch_assoc($resFu)) {
                $fuRows[] = $fu;
            }
        }
        mysqli_stmt_close($stmtFu);
    }
}

$salesBreakdown = [];
if ($isAdm) {
    $resSales = mysqli_query(
        $conn,
        "SELECT u.id,
                u.full_name,
                u.monthly_target,
                COALESCE(SUM(CASE WHEN l.stage = 'Won' THEN l.offered_price * l.qty ELSE 0 END), 0) AS realisasi
         FROM users u
         LEFT JOIN leads l ON l.sales_id = u.id
         WHERE u.role = 'Sales' AND u.is_active = 1
         GROUP BY u.id, u.full_name, u.monthly_target
         ORDER BY u.full_name ASC"
    );
    if ($resSales) {
        while ($s = mysqli_fetch_assoc($resSales)) {
            $salesBreakdown[] = $s;
        }
        mysqli_free_result($resSales);
    }
}
?>

<div class="surface-card" style="margin-bottom: 20px;">
    <div class="card-head" style="margin-bottom: 12px;">
        <div>
            <div class="card-title">
                <?= $isAdm ? 'Capaian Pendapatan Warung &amp; Instansi' : 'Target Pendapatan Bulanan Saya' ?>
            </div>
            <div class="card-subtitle">
                <?= $isAdm ? 'Akumulasi nilai order berstatus Won dari warung dan instansi' : 'Akumulasi nilai order deal (Harga Penawaran × Qty)' ?>
            </div>
        </div>
        <div style="text-align: right;">
            <span style="font-size: 22px; font-weight: 700; color: var(--accent-primary-text);"><?= $capaianPct ?>%</span>
            <?php if ($isAdm): ?>
                <div style="margin-top: 4px;">
                    <a href="index.php?page=target_tim" class="btn-ghost-sm">
                        <i class="fa-solid fa-sliders"></i> Atur Target Sales
                    </a>
                </div>
            <?php endif; ?>
        </div>
    </div>

    <div class="progress-track" style="height: 8px; margin-bottom: 10px;">
        <div class="progress-fill" style="width: <?= $capaianPct ?>%;"></div>
    </div>

    <div style="display: flex; justify-content: space-between; flex-wrap: wrap; gap: 8px; font-size: 12.5px; color: var(--text-muted);">
        <span>Realisasi Pendapatan: <strong class="mono" style="color: var(--accent-primary-text);"><?= formatRupiah($ringkasanPendapatan['realisasi']) ?></strong></span>
        <span>Target Bulanan: <strong class="mono" style="color: var(--text-main);"><?= formatRupiah($ringkasanPendapatan['target']) ?></strong></span>
    </div>

    <?php if ($isAdm && $salesBreakdown !== []): ?>
        <div class="form-grid-2" style="margin-top: 16px; padding-top: 16px; border-top: 1px solid var(--border-color);">
            <?php foreach ($salesBreakdown as $s): ?>
                <?php $sPct = hitungPersenTarget((float) $s['realisasi'], (float) $s['monthly_target']); ?>
                <div style="background: var(--bg-card); border: 1px solid var(--border-color); border-radius: var(--radius-sm); padding: 12px;">
                    <div style="display: flex; justify-content: space-between; font-size: 12.5px; margin-bottom: 6px;">
                        <strong><?= e($s['full_name']) ?></strong>
                        <span style="color: var(--accent-primary-text); font-weight: 700;"><?= $sPct ?>%</span>
                    </div>
                    <div class="progress-track" style="margin-bottom: 6px;">
                        <div class="progress-fill" style="width: <?= $sPct ?>%;"></div>
                    </div>
                    <div style="display: flex; justify-content: space-between; font-size: 11px; color: var(--text-muted);" class="mono">
                        <span>Pendapatan: <?= formatSingkatRupiah($s['realisasi']) ?></span>
                        <span>Target: <?= formatSingkatRupiah($s['monthly_target']) ?></span>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
</div>

<div class="kpi-grid">
    <div class="kpi-card">
        <div class="kpi-top">
            <span>Order Deal (Won)</span>
            <div class="kpi-icon"><i class="fa-solid fa-handshake"></i></div>
        </div>
        <div class="kpi-val"><?= (int) $wonRow['cnt'] ?> Order</div>
        <div class="kpi-sub">Pendapatan <strong style="color: var(--accent-primary-text);"><?= formatSingkatRupiah($wonRow['revenue']) ?></strong></div>
    </div>

    <div class="kpi-card">
        <div class="kpi-top">
            <span>Penawaran Berjalan</span>
            <div class="kpi-icon amber"><i class="fa-solid fa-tags"></i></div>
        </div>
        <div class="kpi-val"><?= (int) $actRow['cnt'] ?> Penawaran</div>
        <div class="kpi-sub">Potensi order <strong style="color: var(--accent-secondary-text);"><?= formatSingkatRupiah($actRow['order_val']) ?></strong></div>
    </div>

    <div class="kpi-card">
        <div class="kpi-top">
            <span>Customer Aktif</span>
            <div class="kpi-icon"><i class="fa-solid fa-store"></i></div>
        </div>
        <div class="kpi-val"><?= (int) $cusRow['cnt'] ?> Customer</div>
        <div class="kpi-sub">Warung &amp; instansi terdaftar</div>
    </div>

    <div class="kpi-card">
        <div class="kpi-top">
            <span>Katalog Barang</span>
            <div class="kpi-icon amber"><i class="fa-solid fa-boxes-stacked"></i></div>
        </div>
        <div class="kpi-val"><?= (int) $prdRow['cnt'] ?> Item</div>
        <div class="kpi-sub"><?= (int) $prdRow['low_cnt'] ?> item stok menipis (&lt; 400)</div>
    </div>
</div>

<div class="dashboard-split">
    <div class="surface-card">
        <div class="card-head">
            <div>
                <div class="card-title">Distribusi Alur Penawaran</div>
                <div class="card-subtitle">Progres penawaran warung &amp; instansi per tahap</div>
            </div>
            <a href="index.php?page=leads" class="btn-ghost-sm">Lihat Board</a>
        </div>

        <div style="display: flex; flex-direction: column; gap: 14px;">
            <?php foreach ($stages as $key => $meta): ?>
                <?php
                $cnt = (int) ($stageStats[$key]['cnt'] ?? 0);
                $val = (float) ($stageStats[$key]['total_val'] ?? 0);
                $pct = $totalLeadsCount > 0 ? (int) round(($cnt / $totalLeadsCount) * 100) : 0;
                ?>
                <div>
                    <div style="display: flex; justify-content: space-between; font-size: 12.5px; margin-bottom: 5px;">
                        <span>
                            <span style="display: inline-block; width: 8px; height: 8px; border-radius: 50%; background: <?= e($meta['color']) ?>; margin-right: 6px;"></span>
                            <?= e($meta['label']) ?> <strong>(<?= $cnt ?>)</strong>
                        </span>
                        <span class="mono" style="color: var(--text-muted);"><?= formatRupiah($val) ?></span>
                    </div>
                    <div class="progress-track">
                        <div class="progress-fill" style="width: <?= $pct ?>%; background-color: <?= e($meta['color']) ?>;"></div>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>
    </div>

    <div class="surface-card">
        <div class="card-head">
            <div>
                <div class="card-title">Log Follow-up Terbaru</div>
                <div class="card-subtitle">Catatan kunjungan &amp; penawaran terkini</div>
            </div>
            <a href="index.php?page=followup" class="btn-ghost-sm">Semua Log</a>
        </div>

        <div class="timeline-list">
            <?php if ($fuRows !== []): ?>
                <?php foreach ($fuRows as $fu): ?>
                    <div style="background: var(--bg-card); border: 1px solid var(--border-color); border-radius: var(--radius-sm); padding: 12px;">
                        <div style="display: flex; justify-content: space-between; gap: 8px; margin-bottom: 4px;">
                            <strong style="font-size: 13px;"><?= e($fu['company_name']) ?></strong>
                            <span class="badge badge-green"><?= e($fu['channel']) ?></span>
                        </div>
                        <div style="font-size: 11.5px; color: var(--accent-primary-text); margin-bottom: 6px;"><?= e($fu['lead_title']) ?></div>
                        <p style="font-size: 12px; color: var(--text-muted); margin-bottom: 8px;"><?= e($fu['summary']) ?></p>
                        <div style="display: flex; justify-content: space-between; font-size: 11px; color: var(--text-muted); border-top: 1px solid var(--border-color); padding-top: 6px;">
                            <span><i class="fa-regular fa-clock"></i> <?= e(tanggal_id($fu['followup_date'] ?? null, false)) ?></span>
                            <span>PIC: <?= e($fu['pic_name']) ?></span>
                        </div>
                    </div>
                <?php endforeach; ?>
            <?php else: ?>
                <p style="font-size: 12.5px; color: var(--text-muted); text-align: center; padding: 20px 0;">Belum ada catatan follow-up.</p>
            <?php endif; ?>
        </div>
    </div>
</div>