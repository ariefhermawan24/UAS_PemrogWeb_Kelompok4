<?php
/**
 * @var mysqli $conn
 * @var string $userRole
 * @var array<string, mixed> $dbUser
 */

$isAdm = isAdmin($userRole);
$uid   = (int) $dbUser['id'];

$allowedStages = ['New', 'Contacted', 'Qualified', 'Won', 'Lost'];

$contactsList = [];
if ($isAdm) {
    $resCnt = mysqli_query($conn, 'SELECT id, company_name, contact_person, status FROM contacts ORDER BY company_name ASC');
    if ($resCnt) {
        while ($row = mysqli_fetch_assoc($resCnt)) {
            $row['id'] = (int) $row['id'];
            $contactsList[] = $row;
        }
        mysqli_free_result($resCnt);
    }
} else {
    $stmtCnt = mysqli_prepare($conn, 'SELECT id, company_name, contact_person, status FROM contacts WHERE assigned_sales_id = ? ORDER BY company_name ASC');
    if ($stmtCnt) {
        mysqli_stmt_bind_param($stmtCnt, 'i', $uid);
        mysqli_stmt_execute($stmtCnt);
        $resCnt = mysqli_stmt_get_result($stmtCnt);
        if ($resCnt) {
            while ($row = mysqli_fetch_assoc($resCnt)) {
                $row['id'] = (int) $row['id'];
                $contactsList[] = $row;
            }
        }
        mysqli_stmt_close($stmtCnt);
    }
}

$productsList = [];
$resPrd = mysqli_query($conn, 'SELECT id, sku, name, unit, benchmark_price, stock_qty FROM products ORDER BY name ASC');
if ($resPrd) {
    while ($row = mysqli_fetch_assoc($resPrd)) {
        $row['id'] = (int) $row['id'];
        $productsList[] = $row;
    }
    mysqli_free_result($resPrd);
}

$salesList = [];
$resSls = mysqli_query($conn, "SELECT id, full_name FROM users WHERE role = 'Sales' AND is_active = 1 ORDER BY full_name ASC");
if ($resSls) {
    while ($row = mysqli_fetch_assoc($resSls)) {
        $row['id'] = (int) $row['id'];
        $salesList[] = $row;
    }
    mysqli_free_result($resSls);
}

$validContactIds = array_column($contactsList, 'id');
$validProductIds = array_column($productsList, 'id');
$validSalesIds   = array_column($salesList, 'id');

$syncLeadState = static function (mysqli $db, int $leadId, int $contactId, string $stage): void {
    $syncDone = ($stage === 'Won' || $stage === 'Lost') ? 1 : 0;

    if ($leadId > 0) {
        $stmtFu = mysqli_prepare($db, 'UPDATE follow_ups SET is_completed = ? WHERE lead_id = ?');
        if ($stmtFu) {
            mysqli_stmt_bind_param($stmtFu, 'ii', $syncDone, $leadId);
            mysqli_stmt_execute($stmtFu);
            mysqli_stmt_close($stmtFu);
        }
    }

    if ($contactId > 0) {
        $stmtStat = mysqli_prepare(
            $db,
            "SELECT
                COUNT(*) AS total_leads,
                COALESCE(SUM(CASE WHEN stage = 'Won' THEN 1 ELSE 0 END), 0) AS won_total,
                COALESCE(SUM(CASE WHEN stage NOT IN ('Won', 'Lost') THEN 1 ELSE 0 END), 0) AS active_pipeline
             FROM leads
             WHERE contact_id = ?"
        );
        if ($stmtStat) {
            mysqli_stmt_bind_param($stmtStat, 'i', $contactId);
            mysqli_stmt_execute($stmtStat);
            $stat = mysqli_fetch_assoc(mysqli_stmt_get_result($stmtStat));
            mysqli_stmt_close($stmtStat);

            $totalLeads     = (int) ($stat['total_leads'] ?? 0);
            $wonTotal       = (int) ($stat['won_total'] ?? 0);
            $activePipeline = (int) ($stat['active_pipeline'] ?? 0);

            if ($wonTotal > 0) {
                $computedStatus = 'Active Customer';
            } elseif ($activePipeline > 0 || $totalLeads === 0) {
                $computedStatus = 'Prospect';
            } else {
                $computedStatus = 'Inactive';
            }

            $stmtCnt = mysqli_prepare($db, 'UPDATE contacts SET status = ? WHERE id = ?');
            if ($stmtCnt) {
                mysqli_stmt_bind_param($stmtCnt, 'si', $computedStatus, $contactId);
                mysqli_stmt_execute($stmtCnt);
                mysqli_stmt_close($stmtCnt);
            }
        }
    }
};

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $act = $_POST['action'] ?? '';

    if ($act === 'create' || $act === 'update') {
        $id           = (int) ($_POST['id'] ?? 0);
        $title        = trim((string) ($_POST['title'] ?? ''));
        $contactId    = (int) ($_POST['contact_id'] ?? 0);
        $rawProductId = (int) ($_POST['product_id'] ?? 0);
        $productId    = in_array($rawProductId, $validProductIds, true) ? $rawProductId : null;
        $stage        = trim((string) ($_POST['stage'] ?? 'New'));
        $targetPrice  = max(0.0, (float) ($_POST['target_price'] ?? 0));
        $offeredPrice = max(0.0, (float) ($_POST['offered_price'] ?? 0));
        $qty          = max(1, (int) ($_POST['qty'] ?? 1));
        $lostReason   = trim((string) ($_POST['lost_reason'] ?? ''));
        $closingRaw   = trim((string) ($_POST['closing_date'] ?? ''));
        $closingDate  = $closingRaw !== '' ? $closingRaw : null;

        if (!in_array($stage, $allowedStages, true)) {
            $stage = 'New';
        }

        if ($isAdm) {
            $rawSalesId = (int) ($_POST['sales_id'] ?? 0);
            $salesId = in_array($rawSalesId, $validSalesIds, true) ? $rawSalesId : $uid;
        } else {
            $salesId = $uid;
        }

        if ($title === '' || !in_array($contactId, $validContactIds, true)) {
            setFlash('error', 'Judul penawaran dan mitra warung/instansi wajib dipilih.');
            redirectPage('leads');
        }

        $estSaving = max(0.0, abs($targetPrice - $offeredPrice) * $qty);
        $lostParam = $stage === 'Lost' && $lostReason !== '' ? $lostReason : null;

        if ($act === 'create') {
            $stmt = mysqli_prepare(
                $conn,
                'INSERT INTO leads (title, contact_id, product_id, sales_id, stage, target_price, offered_price, qty, estimated_saving, lost_reason, closing_date)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
            );
            if ($stmt) {
                mysqli_stmt_bind_param(
                    $stmt,
                    'siiisddidss',
                    $title,
                    $contactId,
                    $productId,
                    $salesId,
                    $stage,
                    $targetPrice,
                    $offeredPrice,
                    $qty,
                    $estSaving,
                    $lostParam,
                    $closingDate
                );
                if (mysqli_stmt_execute($stmt)) {
                    $newLeadId = (int) mysqli_insert_id($conn);
                    $syncLeadState($conn, $newLeadId, $contactId, $stage);
                    setFlash('success', 'Penawaran / order berhasil ditambahkan dan status terkait diselaraskan.');
                } else {
                    setFlash('error', 'Gagal menyimpan data negosiasi harga.');
                }
                mysqli_stmt_close($stmt);
            }
        } elseif ($id > 0) {
            $prevContactId = 0;
            $stmtChk = mysqli_prepare($conn, 'SELECT sales_id, contact_id FROM leads WHERE id = ? LIMIT 1');
            $canEdit = false;
            if ($stmtChk) {
                mysqli_stmt_bind_param($stmtChk, 'i', $id);
                mysqli_stmt_execute($stmtChk);
                $rowChk = mysqli_fetch_assoc(mysqli_stmt_get_result($stmtChk));
                mysqli_stmt_close($stmtChk);
                if ($rowChk) {
                    $prevContactId = (int) ($rowChk['contact_id'] ?? 0);
                    $canEdit = $isAdm || ((int) ($rowChk['sales_id'] ?? 0) === $uid);
                }
            }

            if (!$canEdit) {
                setFlash('error', 'Anda tidak memiliki akses untuk mengubah negosiasi ini.');
                redirectPage('leads');
            }

            $stmt = mysqli_prepare(
                $conn,
                'UPDATE leads
                 SET title = ?, contact_id = ?, product_id = ?, sales_id = ?, stage = ?, target_price = ?, offered_price = ?, qty = ?, estimated_saving = ?, lost_reason = ?, closing_date = ?
                 WHERE id = ?'
            );
            if ($stmt) {
                mysqli_stmt_bind_param(
                    $stmt,
                    'siiisddidssi',
                    $title,
                    $contactId,
                    $productId,
                    $salesId,
                    $stage,
                    $targetPrice,
                    $offeredPrice,
                    $qty,
                    $estSaving,
                    $lostParam,
                    $closingDate,
                    $id
                );
                if (mysqli_stmt_execute($stmt)) {
                    $syncLeadState($conn, $id, $contactId, $stage);
                    if ($prevContactId > 0 && $prevContactId !== $contactId) {
                        $syncLeadState($conn, 0, $prevContactId, $stage);
                    }
                    setFlash('success', 'Data penawaran / order berhasil diperbarui dan status terkait diselaraskan.');
                } else {
                    setFlash('error', 'Gagal memperbarui data negosiasi.');
                }
                mysqli_stmt_close($stmt);
            }
        }

        redirectPage('leads');
    }

    if ($act === 'move_stage') {
        $id       = (int) ($_POST['id'] ?? 0);
        $newStage = trim((string) ($_POST['stage'] ?? ''));

        if ($id > 0 && in_array($newStage, $allowedStages, true)) {
            $sqlMove = $isAdm
                ? 'UPDATE leads SET stage = ? WHERE id = ?'
                : 'UPDATE leads SET stage = ? WHERE id = ? AND sales_id = ?';
            $stmt = mysqli_prepare($conn, $sqlMove);
            if ($stmt) {
                if ($isAdm) {
                    mysqli_stmt_bind_param($stmt, 'si', $newStage, $id);
                } else {
                    mysqli_stmt_bind_param($stmt, 'sii', $newStage, $id, $uid);
                }
                $okMove = mysqli_stmt_execute($stmt) && mysqli_stmt_errno($stmt) === 0;
                mysqli_stmt_close($stmt);

                if ($okMove) {
                    $stmtGet = mysqli_prepare($conn, 'SELECT contact_id FROM leads WHERE id = ? LIMIT 1');
                    $targetContactId = 0;
                    if ($stmtGet) {
                        mysqli_stmt_bind_param($stmtGet, 'i', $id);
                        mysqli_stmt_execute($stmtGet);
                        $rGet = mysqli_fetch_assoc(mysqli_stmt_get_result($stmtGet));
                        mysqli_stmt_close($stmtGet);
                        $targetContactId = (int) ($rGet['contact_id'] ?? 0);
                    }

                    $syncLeadState($conn, $id, $targetContactId, $newStage);
                    setFlash('success', "Tahap penawaran diubah ke {$newStage} dan status terkait diselaraskan.");
                } else {
                    setFlash('error', 'Gagal mengubah tahap penawaran.');
                }
            }
        }
        redirectPage('leads');
    }

    if ($act === 'delete') {
        $id = (int) ($_POST['id'] ?? 0);
        if ($id > 0) {
            $stmtCntId = mysqli_prepare($conn, 'SELECT contact_id FROM leads WHERE id = ? LIMIT 1');
            $delContactId = 0;
            if ($stmtCntId) {
                mysqli_stmt_bind_param($stmtCntId, 'i', $id);
                mysqli_stmt_execute($stmtCntId);
                $rDel = mysqli_fetch_assoc(mysqli_stmt_get_result($stmtCntId));
                mysqli_stmt_close($stmtCntId);
                $delContactId = (int) ($rDel['contact_id'] ?? 0);
            }

            $sqlDel = $isAdm ? 'DELETE FROM leads WHERE id = ?' : 'DELETE FROM leads WHERE id = ? AND sales_id = ?';
            $stmt = mysqli_prepare($conn, $sqlDel);
            if ($stmt) {
                if ($isAdm) {
                    mysqli_stmt_bind_param($stmt, 'i', $id);
                } else {
                    mysqli_stmt_bind_param($stmt, 'ii', $id, $uid);
                }
                mysqli_stmt_execute($stmt);
                $ok = mysqli_stmt_affected_rows($stmt) > 0;
                mysqli_stmt_close($stmt);

                if ($ok) {
                    if ($delContactId > 0) {
                        $syncLeadState($conn, 0, $delContactId, 'New');
                    }
                    setFlash('success', 'Penawaran berhasil dihapus.');
                } else {
                    setFlash('error', 'Data tidak ditemukan atau bukan milik Anda.');
                }
            }
        }
        redirectPage('leads');
    }
}

$viewMode    = ($_GET['view'] ?? 'board') === 'table' ? 'table' : 'board';
$search      = trim((string) ($_GET['q'] ?? ''));
$stageFilter = trim((string) ($_GET['stage'] ?? 'all'));
$salesFilter = (int) ($_GET['sales_id'] ?? 0);

$where  = [];
$params = [];
$types  = '';

if (!$isAdm) {
    $where[]  = 'l.sales_id = ?';
    $params[] = $uid;
    $types   .= 'i';
} elseif ($salesFilter > 0) {
    $where[]  = 'l.sales_id = ?';
    $params[] = $salesFilter;
    $types   .= 'i';
}

if (in_array($stageFilter, $allowedStages, true)) {
    $where[]  = 'l.stage = ?';
    $params[] = $stageFilter;
    $types   .= 's';
}

if ($search !== '') {
    $where[]  = '(l.title LIKE ? OR c.company_name LIKE ? OR p.name LIKE ?)';
    $like     = '%' . $search . '%';
    $params[] = $like;
    $params[] = $like;
    $params[] = $like;
    $types   .= 'sss';
}

$sql = 'SELECT l.*,
               (l.offered_price * l.qty) AS order_total,
               c.company_name, c.contact_person,
               p.name AS product_name, p.unit AS product_unit,
               u.full_name AS sales_name
        FROM leads l
        JOIN contacts c ON l.contact_id = c.id
        LEFT JOIN products p ON l.product_id = p.id
        JOIN users u ON l.sales_id = u.id';
if ($where !== []) {
    $sql .= ' WHERE ' . implode(' AND ', $where);
}
$sql .= ' ORDER BY l.id DESC';

$leads = [];
if ($types === '') {
    $res = mysqli_query($conn, $sql);
    if ($res) {
        while ($row = mysqli_fetch_assoc($res)) {
            $leads[] = $row;
        }
        mysqli_free_result($res);
    }
} else {
    $stmt = mysqli_prepare($conn, $sql);
    if ($stmt) {
        mysqli_stmt_bind_param($stmt, $types, ...$params);
        mysqli_stmt_execute($stmt);
        $res = mysqli_stmt_get_result($stmt);
        if ($res) {
            while ($row = mysqli_fetch_assoc($res)) {
                $leads[] = $row;
            }
        }
        mysqli_stmt_close($stmt);
    }
}

$stageMeta = [
    'New'       => ['label' => 'Baru', 'css' => 'stage-new', 'badge' => 'badge-muted'],
    'Contacted' => ['label' => 'Dihubungi', 'css' => 'stage-contacted', 'badge' => 'badge-blue'],
    'Qualified' => ['label' => 'Nego Harga', 'css' => 'stage-qualified', 'badge' => 'badge-amber'],
    'Won'       => ['label' => 'Deal (Won)', 'css' => 'stage-won', 'badge' => 'badge-green'],
    'Lost'      => ['label' => 'Batal (Lost)', 'css' => 'stage-lost', 'badge' => 'badge-red'],
];

$grouped = array_fill_keys($allowedStages, []);
foreach ($leads as $item) {
    $st = $item['stage'] ?? 'New';
    $grouped[$st][] = $item;
}
?>

<div class="card-head">
    <div>
        <div class="card-title">Negosiasi Harga &amp; Penawaran Order</div>
        <div class="card-subtitle">Kelola penawaran komoditas ke warung &amp; instansi serta pantau nilai order yang masuk pendapatan</div>
    </div>
    <div class="action-row">
        <a href="index.php?page=leads&amp;view=board<?= $stageFilter !== 'all' ? '&amp;stage=' . urlencode($stageFilter) : '' ?><?= $search !== '' ? '&amp;q=' . urlencode($search) : '' ?><?= $salesFilter > 0 ? '&amp;sales_id=' . $salesFilter : '' ?>" class="filter-pill <?= $viewMode === 'board' ? 'active' : '' ?>">
            <i class="fa-solid fa-columns"></i> Board
        </a>
        <a href="index.php?page=leads&amp;view=table<?= $stageFilter !== 'all' ? '&amp;stage=' . urlencode($stageFilter) : '' ?><?= $search !== '' ? '&amp;q=' . urlencode($search) : '' ?><?= $salesFilter > 0 ? '&amp;sales_id=' . $salesFilter : '' ?>" class="filter-pill <?= $viewMode === 'table' ? 'active' : '' ?>">
            <i class="fa-solid fa-table"></i> Tabel
        </a>
        <button type="button" class="btn-primary btn-inline" style="margin-top: 0;" onclick="openLeadModal()">
            <i class="fa-solid fa-plus"></i> Buat Penawaran
        </button>
    </div>
</div>

<form method="GET" action="index.php" class="module-toolbar">
    <input type="hidden" name="page" value="leads">
    <input type="hidden" name="view" value="<?= e($viewMode) ?>">

    <div class="toolbar-filters">
        <div class="search-box">
            <i class="fa-solid fa-magnifying-glass"></i>
            <input type="text" name="q" value="<?= e($search) ?>" placeholder="Cari judul penawaran, warung/instansi, atau komoditas...">
        </div>

        <select name="stage" class="form-control" style="width: auto; min-width: 155px; padding: 8px 12px; font-size: 12.5px;" onchange="this.form.submit()">
            <option value="all">Semua Tahap</option>
            <?php foreach ($allowedStages as $stageOption): ?>
                <option value="<?= e($stageOption) ?>" <?= $stageFilter === $stageOption ? 'selected' : '' ?>><?= e($stageMeta[$stageOption]['label']) ?> (<?= e($stageOption) ?>)</option>
            <?php endforeach; ?>
        </select>

        <?php if ($isAdm): ?>
            <select name="sales_id" class="form-control" style="width: auto; min-width: 165px; padding: 8px 12px; font-size: 12.5px;" onchange="this.form.submit()">
                <option value="0">Semua Sales</option>
                <?php foreach ($salesList as $sl): ?>
                    <option value="<?= $sl['id'] ?>" <?= $salesFilter === $sl['id'] ? 'selected' : '' ?>><?= e($sl['full_name']) ?></option>
                <?php endforeach; ?>
            </select>
        <?php endif; ?>
    </div>

    <div class="action-row">
        <button type="submit" class="btn-ghost-sm"><i class="fa-solid fa-filter"></i> Filter</button>
        <?php if ($search !== '' || $stageFilter !== 'all' || $salesFilter > 0): ?>
            <a href="index.php?page=leads&amp;view=<?= e($viewMode) ?>" class="btn-ghost-sm">Reset</a>
        <?php endif; ?>
    </div>
</form>

<?php if ($viewMode === 'board'): ?>
    <div class="kanban-board">
        <?php foreach ($allowedStages as $colStage): ?>
            <?php
            $colItems = $grouped[$colStage];
            $colSum   = array_sum(array_map(static fn(array $r): float => (float) ($r['order_total'] ?? 0), $colItems));
            ?>
            <div class="kanban-col <?= e($stageMeta[$colStage]['css']) ?>">
                <div class="kanban-col-head">
                    <span><?= e($stageMeta[$colStage]['label']) ?></span>
                    <span class="badge badge-muted mono"><?= count($colItems) ?></span>
                </div>
                <div style="font-size: 11.5px; color: var(--text-muted);" class="mono">
                    Total: <strong style="color: var(--text-main);"><?= formatSingkatRupiah($colSum) ?></strong>
                </div>

                <?php if ($colItems !== []): ?>
                    <?php foreach ($colItems as $item): ?>
                        <?php
                        $itemStage = (string) ($item['stage'] ?? 'New');
                        $itemColor = match ($itemStage) {
                            'Won'     => 'var(--accent-primary-text)',
                            'Lost'    => 'var(--danger)',
                            default   => 'var(--accent-secondary-text)',
                        };
                        ?>
                        <div class="kanban-card">
                            <div style="display: flex; justify-content: space-between; align-items: flex-start; gap: 8px;">
                                <div style="font-weight: 700; font-size: 13px; color: var(--text-main);"><?= e($item['title']) ?></div>
                            </div>
                            <div style="font-size: 12px; color: var(--accent-primary-text); font-weight: 600;">
                                <i class="fa-solid fa-store"></i> <?= e($item['company_name']) ?>
                            </div>
                            <?php if (!empty($item['product_name'])): ?>
                                <div style="font-size: 11.5px; color: var(--text-muted);">
                                    <?= e($item['product_name']) ?> &middot; <span class="mono"><?= number_format((int) $item['qty'], 0, ',', '.') ?> <?= e($item['product_unit'] ?? 'Unit') ?></span>
                                </div>
                            <?php endif; ?>

                            <?php if ($itemStage === 'Lost' && !empty($item['lost_reason'])): ?>
                                <div style="background: rgba(239, 83, 80, 0.1); border: 1px solid rgba(239, 83, 80, 0.35); border-radius: 6px; padding: 7px 9px; font-size: 11.5px; color: var(--danger);">
                                    <strong>Alasan Batal:</strong> <?= e($item['lost_reason']) ?>
                                </div>
                            <?php endif; ?>

                            <div style="background: var(--bg-card); border: 1px solid var(--border-color); border-radius: 6px; padding: 8px; font-size: 11.5px;" class="mono">
                                <div style="display: flex; justify-content: space-between; color: var(--text-muted);">
                                    <span>Harga Nego:</span>
                                    <span style="color: var(--text-main);"><?= formatRupiah($item['offered_price']) ?></span>
                                </div>
                                <div style="display: flex; justify-content: space-between; margin-top: 3px; font-weight: 700;">
                                    <span>Nilai Order:</span>
                                    <span style="color: <?= $itemColor ?>;">
                                        <?= formatRupiah($item['order_total']) ?>
                                    </span>
                                </div>
                            </div>

                            <div style="display: flex; justify-content: space-between; font-size: 11px; color: var(--text-muted);">
                                <span>PIC: <?= e($item['sales_name']) ?></span>
                                <?php if (!empty($item['closing_date'])): ?>
                                    <span class="mono"><?= e($item['closing_date']) ?></span>
                                <?php endif; ?>
                            </div>

                            <div style="display: flex; align-items: center; justify-content: space-between; gap: 6px; padding-top: 6px; border-top: 1px solid var(--border-color);">
                                <form method="POST" action="index.php?page=leads&amp;view=board" style="flex: 1;">
                                    <input type="hidden" name="action" value="move_stage">
                                    <input type="hidden" name="id" value="<?= (int) $item['id'] ?>">
                                    <select name="stage" class="form-control" style="padding: 5px 8px; font-size: 11.5px;" onchange="this.form.submit()">
                                        <?php foreach ($allowedStages as $optStage): ?>
                                            <option value="<?= e($optStage) ?>" <?= $itemStage === $optStage ? 'selected' : '' ?>>
                                                <?= e($stageMeta[$optStage]['label']) ?>
                                            </option>
                                        <?php endforeach; ?>
                                    </select>
                                </form>

                                <button type="button" class="btn-ghost-sm" style="padding: 5px 8px;" onclick='editLeadModal(<?= json_encode($item, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) ?>)'>
                                    <i class="fa-solid fa-pen"></i>
                                </button>
                                <form method="POST" action="index.php?page=leads&amp;view=board" style="display: inline;" onsubmit="return confirm('Hapus penawaran ini?');">
                                    <input type="hidden" name="action" value="delete">
                                    <input type="hidden" name="id" value="<?= (int) $item['id'] ?>">
                                    <button type="submit" class="btn-danger-sm" style="padding: 5px 8px;">
                                        <i class="fa-solid fa-trash"></i>
                                    </button>
                                </form>
                            </div>
                        </div>
                    <?php endforeach; ?>
                <?php else: ?>
                    <div style="font-size: 12px; color: var(--text-muted); text-align: center; padding: 18px 8px;">
                        Kosong
                    </div>
                <?php endif; ?>
            </div>
        <?php endforeach; ?>
    </div>
<?php else: ?>
    <div class="table-wrap">
        <table class="data-table">
            <thead>
                <tr>
                    <th>Penawaran / Order</th>
                    <th>Mitra</th>
                    <th>Komoditas &amp; Qty</th>
                    <th>Harga Acuan / Nego</th>
                    <th>Total Nilai Order</th>
                    <th>Tahap</th>
                    <th>Sales</th>
                    <th style="text-align: right;">Aksi</th>
                </tr>
            </thead>
            <tbody>
                <?php if ($leads !== []): ?>
                    <?php foreach ($leads as $item): ?>
                        <?php
                        $st       = (string) ($item['stage'] ?? 'New');
                        $rowColor = match ($st) {
                            'Won'     => 'var(--accent-primary-text)',
                            'Lost'    => 'var(--danger)',
                            default   => 'var(--accent-secondary-text)',
                        };
                        ?>
                        <tr>
                            <td>
                                <div style="font-weight: 600; color: var(--text-main);"><?= e($item['title']) ?></div>
                                <?php if ($st === 'Lost' && !empty($item['lost_reason'])): ?>
                                    <div style="font-size: 11.5px; color: var(--danger);">Alasan: <?= e($item['lost_reason']) ?></div>
                                <?php elseif (!empty($item['closing_date'])): ?>
                                    <div style="font-size: 11.5px; color: var(--text-muted);" class="mono">Target: <?= e($item['closing_date']) ?></div>
                                <?php endif; ?>
                            </td>
                            <td>
                                <div style="font-weight: 500;"><?= e($item['company_name']) ?></div>
                                <div style="font-size: 11.5px; color: var(--text-muted);"><?= e($item['contact_person']) ?></div>
                            </td>
                            <td>
                                <div><?= e($item['product_name'] ?: '-') ?></div>
                                <div style="font-size: 11.5px; color: var(--text-muted);" class="mono">
                                    <?= number_format((int) $item['qty'], 0, ',', '.') ?> <?= e($item['product_unit'] ?? 'Unit') ?>
                                </div>
                            </td>
                            <td class="mono" style="font-size: 12px;">
                                <div style="color: var(--text-muted);">Acuan: <?= formatRupiah($item['target_price']) ?></div>
                                <div style="color: var(--text-main); font-weight: 600;">Nego: <?= formatRupiah($item['offered_price']) ?></div>
                            </td>
                            <td class="mono" style="font-weight: 700; color: <?= $rowColor ?>;">
                                <?= formatRupiah($item['order_total']) ?>
                            </td>
                            <td>
                                <span class="badge <?= e($stageMeta[$st]['badge'] ?? 'badge-muted') ?>">
                                    <?= e($stageMeta[$st]['label'] ?? $st) ?>
                                </span>
                            </td>
                            <td><?= e($item['sales_name']) ?></td>
                            <td style="text-align: right; white-space: nowrap;">
                                <div class="action-row" style="justify-content: flex-end; flex-wrap: nowrap !important; gap: 6px;">
                                    <button type="button" class="btn-ghost-sm" style="flex-shrink: 0;" onclick='editLeadModal(<?= json_encode($item, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) ?>)'>
                                        <i class="fa-solid fa-pen"></i> Edit
                                    </button>
                                    <form method="POST" action="index.php?page=leads&amp;view=table" style="display: inline-flex; flex-shrink: 0; margin: 0;" onsubmit="return confirm('Hapus penawaran ini?');">
                                        <input type="hidden" name="action" value="delete">
                                        <input type="hidden" name="id" value="<?= (int) $item['id'] ?>">
                                        <button type="submit" class="btn-danger-sm" style="flex-shrink: 0;">
                                            <i class="fa-solid fa-trash"></i>
                                        </button>
                                    </form>
                                </div>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php else: ?>
                    <tr>
                        <td colspan="8" style="text-align: center; padding: 28px; color: var(--text-muted);">
                            Belum ada data negosiasi harga / penawaran.
                        </td>
                    </tr>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
<?php endif; ?>

<div id="leadModal" class="modal-overlay" onclick="if (event.target === this) closeLeadModal()">
    <div class="modal-box">
        <div class="modal-head">
            <div id="leadModalTitle" class="modal-title">Buat Penawaran / Order</div>
            <button type="button" class="btn-ghost-sm" onclick="closeLeadModal()"><i class="fa-solid fa-xmark"></i></button>
        </div>

        <form method="POST" action="index.php?page=leads&amp;view=<?= e($viewMode) ?>">
            <div class="modal-body">
                <input type="hidden" name="action" id="leadAction" value="create">
                <input type="hidden" name="id" id="leadId" value="">

                <div class="form-group">
                    <label class="form-label" for="leadTitle">Judul Penawaran / Order</label>
                    <input type="text" name="title" id="leadTitle" class="form-control" placeholder="Contoh: Order Beras 5 kg - Warung Barokah" required>
                </div>

                <div class="form-grid-2">
                    <div class="form-group">
                        <label class="form-label" for="leadContact">Mitra Warung / Instansi</label>
                        <select name="contact_id" id="leadContact" class="form-control" required>
                            <option value="">-- Pilih Mitra --</option>
                            <?php foreach ($contactsList as $cnt): ?>
                                <option value="<?= $cnt['id'] ?>"><?= e($cnt['company_name']) ?> (<?= e($cnt['contact_person']) ?>)</option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="form-group">
                        <label class="form-label" for="leadProduct">Komoditas</label>
                        <select name="product_id" id="leadProduct" class="form-control" onchange="syncBenchmarkPrice(this)">
                            <option value="0" data-price="">-- Pilih Komoditas --</option>
                            <?php foreach ($productsList as $prd): ?>
                                <option value="<?= $prd['id'] ?>" data-price="<?= e($prd['benchmark_price']) ?>">
                                    <?= e($prd['name']) ?> (<?= e($prd['unit']) ?>)
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </div>

                <div class="form-grid-2">
                    <div class="form-group">
                        <label class="form-label" for="leadStage">Tahap Penawaran</label>
                        <select name="stage" id="leadStage" class="form-control" onchange="toggleLostReason()">
                            <?php foreach ($allowedStages as $stOption): ?>
                                <option value="<?= e($stOption) ?>"><?= e($stageMeta[$stOption]['label']) ?> (<?= e($stOption) ?>)</option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="form-group">
                        <label class="form-label" for="leadClosing">Tanggal Target Deal</label>
                        <input type="date" name="closing_date" id="leadClosing" class="form-control mono">
                    </div>
                </div>

                <?php if ($isAdm): ?>
                    <div class="form-group">
                        <label class="form-label" for="leadSales">Sales Penanggung Jawab</label>
                        <select name="sales_id" id="leadSales" class="form-control">
                            <?php foreach ($salesList as $sl): ?>
                                <option value="<?= $sl['id'] ?>"><?= e($sl['full_name']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                <?php endif; ?>

                <div class="form-grid-2">
                    <div class="form-group">
                        <label class="form-label" for="leadTargetPrice">Harga Acuan / Satuan (Rp)</label>
                        <input type="number" step="0.01" min="0" name="target_price" id="leadTargetPrice" class="form-control mono" oninput="recalcOrderPreview()" readonly required>
                    </div>
                    <div class="form-group">
                        <label class="form-label" for="leadOfferedPrice">Harga Penawaran / Nego (Rp)</label>
                        <input type="number" step="0.01" min="0" name="offered_price" id="leadOfferedPrice" class="form-control mono" oninput="recalcOrderPreview()" required>
                    </div>
                </div>

                <div class="form-grid-2">
                    <div class="form-group">
                        <label class="form-label" for="leadQty">Jumlah (Qty)</label>
                        <input type="number" min="1" name="qty" id="leadQty" class="form-control mono" value="1" oninput="recalcOrderPreview()" required>
                    </div>
                    <div class="form-group">
                        <label class="form-label">Estimasi Nilai Order</label>
                        <div id="orderTotalPreview" class="form-control mono" style="background: var(--bg-panel); font-weight: 700; color: var(--accent-primary-text);">
                            Rp 0
                        </div>
                    </div>
                </div>

                <div class="form-group" id="lostReasonWrap" style="display: none;">
                    <label class="form-label" for="leadLostReason">Alasan Batal / Tidak Deal (Lost)</label>
                    <input type="text" name="lost_reason" id="leadLostReason" class="form-control" placeholder="Contoh: Harga kurang bersaing atau stok tidak sesuai">
                </div>
            </div>

            <div class="modal-foot">
                <button type="button" class="btn-ghost-sm" onclick="closeLeadModal()">Batal</button>
                <button type="submit" class="btn-primary btn-inline" style="margin-top: 0;">Simpan Penawaran</button>
            </div>
        </form>
    </div>
</div>

<script>
    function formatIdr(num) {
        return 'Rp ' + Math.round(Number(num) || 0).toLocaleString('id-ID');
    }

    function recalcOrderPreview() {
        const price = parseFloat(document.getElementById('leadOfferedPrice').value) || 0;
        const qty   = parseInt(document.getElementById('leadQty').value, 10) || 0;
        document.getElementById('orderTotalPreview').textContent = formatIdr(price * qty);
    }

    function syncBenchmarkPrice(selectEl) {
        const opt = selectEl.options[selectEl.selectedIndex];
        const benchmark = opt ? opt.getAttribute('data-price') : '';
        const targetInput = document.getElementById('leadTargetPrice');
        const offeredInput = document.getElementById('leadOfferedPrice');

        if (benchmark !== '' && benchmark !== null && parseFloat(benchmark) > 0) {
            targetInput.value = benchmark;
            if (!offeredInput.value || parseFloat(offeredInput.value) === 0) {
                offeredInput.value = benchmark;
            }
            recalcOrderPreview();
        }
    }

    function toggleLostReason() {
        const stage = document.getElementById('leadStage').value;
        document.getElementById('lostReasonWrap').style.display = stage === 'Lost' ? 'flex' : 'none';
    }

    function openLeadModal() {
        document.getElementById('leadModalTitle').textContent = 'Buat Penawaran / Order';
        document.getElementById('leadAction').value = 'create';
        document.getElementById('leadId').value = '';
        document.getElementById('leadTitle').value = '';
        document.getElementById('leadContact').value = '';
        document.getElementById('leadProduct').value = '0';
        document.getElementById('leadStage').value = 'New';
        document.getElementById('leadClosing').value = '';
        const salesEl = document.getElementById('leadSales');
        if (salesEl && salesEl.options.length > 0) {
            salesEl.selectedIndex = 0;
        }
        document.getElementById('leadTargetPrice').value = '';
        document.getElementById('leadOfferedPrice').value = '';
        document.getElementById('leadQty').value = '1';
        document.getElementById('leadLostReason').value = '';
        toggleLostReason();
        recalcOrderPreview();
        document.getElementById('leadModal').classList.add('open');
    }

    function editLeadModal(item) {
        document.getElementById('leadModalTitle').textContent = 'Edit Penawaran / Order';
        document.getElementById('leadAction').value = 'update';
        document.getElementById('leadId').value = item.id;
        document.getElementById('leadTitle').value = item.title || '';
        document.getElementById('leadContact').value = item.contact_id || '';

        const productSelect = document.getElementById('leadProduct');
        productSelect.value = item.product_id ? String(item.product_id) : '0';

        document.getElementById('leadStage').value = item.stage || 'New';
        document.getElementById('leadClosing').value = item.closing_date || '';

        const salesEl = document.getElementById('leadSales');
        if (salesEl && item.sales_id) {
            salesEl.value = String(item.sales_id);
        }

        const opt = productSelect.options[productSelect.selectedIndex];
        const productBenchmark = opt ? opt.getAttribute('data-price') : '';
        const itemTarget = parseFloat(item.target_price);

        let finalTarget = 0;
        if (!Number.isNaN(itemTarget) && itemTarget > 0) {
            finalTarget = item.target_price;
        } else if (productBenchmark !== '' && productBenchmark !== null) {
            finalTarget = productBenchmark;
        }

        document.getElementById('leadTargetPrice').value = finalTarget;
        document.getElementById('leadOfferedPrice').value = item.offered_price || 0;
        document.getElementById('leadQty').value = item.qty || 1;
        document.getElementById('leadLostReason').value = item.lost_reason || '';

        toggleLostReason();
        recalcOrderPreview();
        document.getElementById('leadModal').classList.add('open');
    }

    function closeLeadModal() {
        document.getElementById('leadModal').classList.remove('open');
    }
</script>