<?php
/**
 * @var mysqli $conn
 * @var string $userRole
 * @var array<string, mixed> $dbUser
 * @var array<string, mixed> $efisiensi
 * @var int $targetPct
 */

$isAdm = isAdmin($userRole);
$uid   = (int) $dbUser['id'];

$ringkasanEfisiensi = $efisiensi ?? getRingkasanEfisiensi($conn, $dbUser);
$capaianPct         = $targetPct ?? (int) ($ringkasanEfisiensi['persen'] ?? 0);

$wonRow = ['cnt' => 0, 'saving' => 0.0, 'po_val' => 0.0];
$actRow = ['cnt' => 0, 'po_val' => 0.0];
$supRow = ['cnt' => 0];
$prdRow = ['cnt' => 0, 'low_cnt' => 0];

if ($isAdm) {
    $resWon = mysqli_query(
        $conn,
        "SELECT COUNT(*) AS cnt,
                COALESCE(SUM(estimated_saving), 0) AS saving,
                COALESCE(SUM(offered_price * qty), 0) AS po_val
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
                COALESCE(SUM(offered_price * qty), 0) AS po_val
         FROM leads
         WHERE stage IN ('New', 'Contacted', 'Qualified')"
    );
    if ($resAct) {
        $actRow = mysqli_fetch_assoc($resAct) ?: $actRow;
        mysqli_free_result($resAct);
    }

    $resSup = mysqli_query(
        $conn,
        "SELECT COUNT(*) AS cnt
         FROM contacts
         WHERE status = 'Active Supplier'"
    );
    if ($resSup) {
        $supRow = mysqli_fetch_assoc($resSup) ?: $supRow;
        mysqli_free_result($resSup);
    }
} else {
    $stmtWon = mysqli_prepare(
        $conn,
        "SELECT COUNT(*) AS cnt,
                COALESCE(SUM(estimated_saving), 0) AS saving,
                COALESCE(SUM(offered_price * qty), 0) AS po_val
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
                COALESCE(SUM(offered_price * qty), 0) AS po_val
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

    $stmtSup = mysqli_prepare(
        $conn,
        "SELECT COUNT(*) AS cnt
         FROM contacts
         WHERE status = 'Active Supplier' AND assigned_sales_id = ?"
    );
    if ($stmtSup) {
        mysqli_stmt_bind_param($stmtSup, 'i', $uid);
        mysqli_stmt_execute($stmtSup);
        $resSup = mysqli_stmt_get_result($stmtSup);
        if ($resSup) {
            $supRow = mysqli_fetch_assoc($resSup) ?: $supRow;
        }
        mysqli_stmt_close($stmtSup);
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
    'New'       => ['label' => 'Baru Masuk (New)', 'color' => '#94a3b8'],
    'Contacted' => ['label' => 'Sudah Dihubungi (Contacted)', 'color' => '#38bdf8'],
    'Qualified' => ['label' => 'Nego Harga (Qualified)', 'color' => '#fbbf24'],
    'Won'       => ['label' => 'Deal Kontrak (Won)', 'color' => '#4ade80'],
    'Lost'      => ['label' => 'Batal (Lost)', 'color' => '#ef5350'],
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
                COALESCE(SUM(CASE WHEN l.stage = 'Won' THEN l.estimated_saving ELSE 0 END), 0) AS realisasi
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
                <?= $isAdm ? 'Capaian Efisiensi Harga Beli Divisi Trading' : 'Target Efisiensi Harga Beli Bulanan Saya' ?>
            </div>
            <div class="card-subtitle">
                <?= $isAdm ? 'Akumulasi penghematan dari seluruh kontrak supplier berstatus Won' : 'Selisih hemat (Harga Patokan − Harga Deal) × Qty' ?>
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
        <span>Realisasi Hemat: <strong class="mono" style="color: var(--accent-primary-text);"><?= formatRupiah($ringkasanEfisiensi['realisasi']) ?></strong></span>
        <span>Target Bulanan: <strong class="mono" style="color: var(--text-main);"><?= formatRupiah($ringkasanEfisiensi['target']) ?></strong></span>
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
                        <span>Hemat: <?= formatSingkatRupiah($s['realisasi']) ?></span>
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
            <span>Deal Kontrak Supplier</span>
            <div class="kpi-icon"><i class="fa-solid fa-handshake"></i></div>
        </div>
        <div class="kpi-val"><?= (int) $wonRow['cnt'] ?> Kontrak</div>
        <div class="kpi-sub">Hemat <strong style="color: var(--accent-primary-text);">+<?= formatSingkatRupiah($wonRow['saving']) ?></strong> (PO <?= formatSingkatRupiah($wonRow['po_val']) ?>)</div>
    </div>

    <div class="kpi-card">
        <div class="kpi-top">
            <span>Negosiasi Berjalan</span>
            <div class="kpi-icon amber"><i class="fa-solid fa-tags"></i></div>
        </div>
        <div class="kpi-val"><?= (int) $actRow['cnt'] ?> Penawaran</div>
        <div class="kpi-sub">Estimasi PO <strong style="color: #fbbf24;"><?= formatSingkatRupiah($actRow['po_val']) ?></strong></div>
    </div>

    <div class="kpi-card">
        <div class="kpi-top">
            <span>Mitra Supplier Aktif</span>
            <div class="kpi-icon"><i class="fa-solid fa-truck-field"></i></div>
        </div>
        <div class="kpi-val"><?= (int) $supRow['cnt'] ?> Mitra</div>
        <div class="kpi-sub">Pemasok terverifikasi kontrak</div>
    </div>

    <div class="kpi-card">
        <div class="kpi-top">
            <span>Komoditas Sourcing</span>
            <div class="kpi-icon amber"><i class="fa-solid fa-boxes-stacked"></i></div>
        </div>
        <div class="kpi-val"><?= (int) $prdRow['cnt'] ?> Item</div>
        <div class="kpi-sub"><?= (int) $prdRow['low_cnt'] ?> item stok menipis (&lt; 400)</div>
    </div>
</div>

<div class="module-grid-2" style="grid-template-columns: 1.2fr 1fr;">
    <div class="surface-card">
        <div class="card-head">
            <div>
                <div class="card-title">Distribusi Alur Negosiasi</div>
                <div class="card-subtitle">Progres penawaran supplier per tahapan</div>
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
                <div class="card-subtitle">Catatan negosiasi terkini</div>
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