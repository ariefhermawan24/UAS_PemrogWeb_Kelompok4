<?php
// Ambil data sesuai role (Admin lihat semua, Sales lihat miliknya)
$isAdm = isAdmin($userRole);
$uid   = (int) $dbUser['id'];

// 1. KPI Summary
$whereLead  = $isAdm ? '' : "WHERE sales_id = {$uid}";
$whereWon   = $isAdm ? "WHERE stage = 'Won'" : "WHERE stage = 'Won' AND sales_id = {$uid}";
$whereAct   = $isAdm ? "WHERE stage IN ('New','Contacted','Qualified')" : "WHERE stage IN ('New','Contacted','Qualified') AND sales_id = {$uid}";
$whereSup   = $isAdm ? "WHERE status = 'Active Supplier'" : "WHERE status = 'Active Supplier' AND assigned_sales_id = {$uid}";

$wonRow = mysqli_fetch_assoc(mysqli_query($conn, "SELECT COUNT(*) AS cnt, COALESCE(SUM(estimated_saving),0) AS saving, COALESCE(SUM(offered_price * qty),0) AS po_val FROM leads {$whereWon}"));
$actRow = mysqli_fetch_assoc(mysqli_query($conn, "SELECT COUNT(*) AS cnt, COALESCE(SUM(offered_price * qty),0) AS po_val FROM leads {$whereAct}"));
$supRow = mysqli_fetch_assoc(mysqli_query($conn, "SELECT COUNT(*) AS cnt FROM contacts {$whereSup}"));
$prdRow = mysqli_fetch_assoc(mysqli_query($conn, "SELECT COUNT(*) AS cnt, SUM(CASE WHEN stock_qty < 400 THEN 1 ELSE 0 END) AS low_cnt FROM products"));

// 2. Data Breakdown per Stage
$stages = [
    'New'       => ['label' => 'Baru Masuk (New)', 'color' => '#94a3b8'],
    'Contacted' => ['label' => 'Sudah Dihubungi (Contacted)', 'color' => '#38bdf8'],
    'Qualified' => ['label' => 'Nego Harga (Qualified)', 'color' => '#fbbf24'],
    'Won'       => ['label' => 'Deal Kontrak (Won)', 'color' => '#4ade80'],
    'Lost'      => ['label' => 'Batal (Lost)', 'color' => '#ef5350'],
];

$stageStats = [];
$totalLeadsCount = 0;
$resStages = mysqli_query($conn, "SELECT stage, COUNT(*) AS cnt, COALESCE(SUM(offered_price * qty),0) AS total_val FROM leads {$whereLead} GROUP BY stage");
while ($r = mysqli_fetch_assoc($resStages)) {
    $stageStats[$r['stage']] = $r;
    $totalLeadsCount += (int) $r['cnt'];
}

// 3. Log Follow-up Terbaru
$sqlFu = "SELECT f.*, l.title AS lead_title, c.company_name, u.full_name AS pic_name
          FROM follow_ups f
          JOIN leads l ON f.lead_id = l.id
          JOIN contacts c ON l.contact_id = c.id
          JOIN users u ON f.user_id = u.id
          " . ($isAdm ? '' : "WHERE f.user_id = {$uid} OR l.sales_id = {$uid}") . "
          ORDER BY f.followup_date DESC LIMIT 4";
$resFu = mysqli_query($conn, $sqlFu);
?>

<!-- Card Progress Target Efisiensi -->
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
            <span style="font-size: 22px; font-weight: 700; color: var(--accent-primary-text);"><?= $targetPct ?>%</span>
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
        <div class="progress-fill" style="width: <?= $targetPct ?>%;"></div>
    </div>

    <div style="display: flex; justify-content: space-between; flex-wrap: wrap; gap: 8px; font-size: 12.5px; color: var(--text-muted);">
        <span>Realisasi Hemat: <strong class="mono" style="color: var(--accent-primary-text);"><?= formatRupiah($efisiensi['realisasi']) ?></strong></span>
        <span>Target Bulanan: <strong class="mono" style="color: var(--text-main);"><?= formatRupiah($efisiensi['target']) ?></strong></span>
    </div>

    <?php if ($isAdm): ?>
        <?php
        $resSales = mysqli_query($conn, "SELECT u.id, u.full_name, u.monthly_target, COALESCE(SUM(l.estimated_saving),0) AS realisasi
                                         FROM users u
                                         LEFT JOIN leads l ON l.sales_id = u.id AND l.stage = 'Won'
                                         WHERE u.role = 'Sales' AND u.is_active = 1
                                         GROUP BY u.id");
        ?>
        <div class="form-grid-2" style="margin-top: 16px; padding-top: 16px; border-top: 1px solid var(--border-color);">
            <?php while ($s = mysqli_fetch_assoc($resSales)): ?>
                <?php $sPct = hitungPersenTarget((float)$s['realisasi'], (float)$s['monthly_target']); ?>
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
            <?php endwhile; ?>
        </div>
    <?php endif; ?>
</div>

<!-- 4 KPI Cards -->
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

<!-- Breakdown Alur Negosiasi & Log Follow-up -->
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
                $pct = $totalLeadsCount > 0 ? round(($cnt / $totalLeadsCount) * 100) : 0;
                ?>
                <div>
                    <div style="display: flex; justify-content: space-between; font-size: 12.5px; margin-bottom: 5px;">
                        <span>
                            <span style="display: inline-block; width: 8px; height: 8px; border-radius: 50%; background: <?= $meta['color'] ?>; margin-right: 6px;"></span>
                            <?= e($meta['label']) ?> <strong>(<?= $cnt ?>)</strong>
                        </span>
                        <span class="mono" style="color: var(--text-muted);"><?= formatRupiah($val) ?></span>
                    </div>
                    <div class="progress-track">
                        <div class="progress-fill" style="width: <?= $pct ?>%; background-color: <?= $meta['color'] ?>;"></div>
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
            <?php if (mysqli_num_rows($resFu) > 0): ?>
                <?php while ($fu = mysqli_fetch_assoc($resFu)): ?>
                    <div style="background: var(--bg-card); border: 1px solid var(--border-color); border-radius: var(--radius-sm); padding: 12px;">
                        <div style="display: flex; justify-content: space-between; gap: 8px; margin-bottom: 4px;">
                            <strong style="font-size: 13px;"><?= e($fu['company_name']) ?></strong>
                            <span class="badge badge-green"><?= e($fu['channel']) ?></span>
                        </div>
                        <div style="font-size: 11.5px; color: var(--accent-primary-text); margin-bottom: 6px;"><?= e($fu['lead_title']) ?></div>
                        <p style="font-size: 12px; color: var(--text-muted); margin-bottom: 8px;"><?= e($fu['summary']) ?></p>
                        <div style="display: flex; justify-content: space-between; font-size: 11px; color: var(--text-muted); border-top: 1px solid var(--border-color); padding-top: 6px;">
                            <span><i class="fa-regular fa-clock"></i> <?= tanggal_id($fu['followup_date'], false) ?></span>
                            <span>PIC: <?= e($fu['pic_name']) ?></span>
                        </div>
                    </div>
                <?php endwhile; ?>
            <?php else: ?>
                <p style="font-size: 12.5px; color: var(--text-muted); text-align: center; padding: 20px 0;">Belum ada catatan follow-up.</p>
            <?php endif; ?>
        </div>
    </div>
</div>