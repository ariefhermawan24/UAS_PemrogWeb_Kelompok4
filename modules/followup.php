<?php
/**
 * @var mysqli $conn
 * @var string $userRole
 * @var array<string, mixed> $dbUser
 */

$isAdm = isAdmin($userRole);
$uid   = (int) $dbUser['id'];

$allowedChannels = ['WhatsApp', 'Telepon', 'Email', 'Kunjungan', 'Meeting'];

$leadsOptions = [];
if ($isAdm) {
    $resLeads = mysqli_query(
        $conn,
        'SELECT l.id, l.title, l.stage, c.company_name
         FROM leads l
         JOIN contacts c ON l.contact_id = c.id
         ORDER BY l.id DESC'
    );
    if ($resLeads) {
        while ($row = mysqli_fetch_assoc($resLeads)) {
            $row['id'] = (int) $row['id'];
            $leadsOptions[] = $row;
        }
        mysqli_free_result($resLeads);
    }
} else {
    $stmtLeads = mysqli_prepare(
        $conn,
        'SELECT l.id, l.title, l.stage, c.company_name
         FROM leads l
         JOIN contacts c ON l.contact_id = c.id
         WHERE l.sales_id = ?
         ORDER BY l.id DESC'
    );
    if ($stmtLeads) {
        mysqli_stmt_bind_param($stmtLeads, 'i', $uid);
        mysqli_stmt_execute($stmtLeads);
        $resLeads = mysqli_stmt_get_result($stmtLeads);
        if ($resLeads) {
            while ($row = mysqli_fetch_assoc($resLeads)) {
                $row['id'] = (int) $row['id'];
                $leadsOptions[] = $row;
            }
        }
        mysqli_stmt_close($stmtLeads);
    }
}

$validLeadIds = array_column($leadsOptions, 'id');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $act = $_POST['action'] ?? '';

    if ($act === 'create' || $act === 'update') {
        $id           = (int) ($_POST['id'] ?? 0);
        $leadId       = (int) ($_POST['lead_id'] ?? 0);
        $channel      = trim((string) ($_POST['channel'] ?? 'WhatsApp'));
        $summary      = trim((string) ($_POST['summary'] ?? ''));
        $fuDateRaw    = trim((string) ($_POST['followup_date'] ?? ''));
        $nextFuRaw    = trim((string) ($_POST['next_followup_at'] ?? ''));
        $isCompleted  = !empty($_POST['is_completed']) ? 1 : 0;

        if (!in_array($channel, $allowedChannels, true)) {
            $channel = 'WhatsApp';
        }

        if ($leadId <= 0 || !in_array($leadId, $validLeadIds, true) || $summary === '') {
            setFlash('error', 'Penawaran/order dan ringkasan catatan follow-up wajib diisi.');
            redirectPage('followup');
        }

        $fuTs       = $fuDateRaw !== '' ? strtotime($fuDateRaw) : time();
        $followupDt = date('Y-m-d H:i:s', $fuTs ?: time());

        $nextTs     = $nextFuRaw !== '' ? strtotime($nextFuRaw) : false;
        $nextFuDt   = $nextTs ? date('Y-m-d H:i:s', $nextTs) : null;

        if ($act === 'create') {
            $stmt = mysqli_prepare(
                $conn,
                'INSERT INTO follow_ups (lead_id, user_id, channel, summary, followup_date, next_followup_at, is_completed)
                 VALUES (?, ?, ?, ?, ?, ?, ?)'
            );
            if ($stmt) {
                mysqli_stmt_bind_param($stmt, 'iissssi', $leadId, $uid, $channel, $summary, $followupDt, $nextFuDt, $isCompleted);
                if (mysqli_stmt_execute($stmt)) {
                    setFlash('success', 'Catatan follow-up berhasil disimpan.');
                } else {
                    setFlash('error', 'Gagal menyimpan catatan follow-up.');
                }
                mysqli_stmt_close($stmt);
            }
        } elseif ($id > 0) {
            if (!$isAdm) {
                $stmtChk = mysqli_prepare(
                    $conn,
                    'SELECT f.user_id, l.sales_id
                     FROM follow_ups f
                     JOIN leads l ON f.lead_id = l.id
                     WHERE f.id = ?
                     LIMIT 1'
                );
                $canEdit = false;
                if ($stmtChk) {
                    mysqli_stmt_bind_param($stmtChk, 'i', $id);
                    mysqli_stmt_execute($stmtChk);
                    $rowChk = mysqli_fetch_assoc(mysqli_stmt_get_result($stmtChk));
                    mysqli_stmt_close($stmtChk);
                    $canEdit = $rowChk && ((int) ($rowChk['user_id'] ?? 0) === $uid || (int) ($rowChk['sales_id'] ?? 0) === $uid);
                }

                if (!$canEdit) {
                    setFlash('error', 'Anda tidak memiliki akses untuk mengubah log follow-up ini.');
                    redirectPage('followup');
                }
            }

            $stmt = mysqli_prepare(
                $conn,
                'UPDATE follow_ups
                 SET lead_id = ?, channel = ?, summary = ?, followup_date = ?, next_followup_at = ?, is_completed = ?
                 WHERE id = ?'
            );
            if ($stmt) {
                mysqli_stmt_bind_param($stmt, 'issssii', $leadId, $channel, $summary, $followupDt, $nextFuDt, $isCompleted, $id);
                if (mysqli_stmt_execute($stmt)) {
                    setFlash('success', 'Catatan follow-up berhasil diperbarui.');
                } else {
                    setFlash('error', 'Gagal memperbarui catatan follow-up.');
                }
                mysqli_stmt_close($stmt);
            }
        }

        redirectPage('followup');
    }

    if ($act === 'toggle_done') {
        $id = (int) ($_POST['id'] ?? 0);
        if ($id > 0) {
            $sqlToggle = $isAdm
                ? 'UPDATE follow_ups SET is_completed = IF(is_completed = 1, 0, 1) WHERE id = ?'
                : 'UPDATE follow_ups f JOIN leads l ON f.lead_id = l.id SET f.is_completed = IF(f.is_completed = 1, 0, 1) WHERE f.id = ? AND (f.user_id = ? OR l.sales_id = ?)';
            $stmt = mysqli_prepare($conn, $sqlToggle);
            if ($stmt) {
                if ($isAdm) {
                    mysqli_stmt_bind_param($stmt, 'i', $id);
                } else {
                    mysqli_stmt_bind_param($stmt, 'iii', $id, $uid, $uid);
                }
                mysqli_stmt_execute($stmt);
                $ok = mysqli_stmt_affected_rows($stmt) > 0;
                mysqli_stmt_close($stmt);
                setFlash($ok ? 'success' : 'error', $ok ? 'Status follow-up diperbarui.' : 'Data tidak ditemukan atau bukan milik Anda.');
            }
        }
        redirectPage('followup');
    }

    if ($act === 'delete') {
        $id = (int) ($_POST['id'] ?? 0);
        if ($id > 0) {
            $sqlDel = $isAdm
                ? 'DELETE FROM follow_ups WHERE id = ?'
                : 'DELETE f FROM follow_ups f JOIN leads l ON f.lead_id = l.id WHERE f.id = ? AND (f.user_id = ? OR l.sales_id = ?)';
            $stmt = mysqli_prepare($conn, $sqlDel);
            if ($stmt) {
                if ($isAdm) {
                    mysqli_stmt_bind_param($stmt, 'i', $id);
                } else {
                    mysqli_stmt_bind_param($stmt, 'iii', $id, $uid, $uid);
                }
                mysqli_stmt_execute($stmt);
                $ok = mysqli_stmt_affected_rows($stmt) > 0;
                mysqli_stmt_close($stmt);
                setFlash($ok ? 'success' : 'error', $ok ? 'Catatan follow-up berhasil dihapus.' : 'Data tidak ditemukan atau bukan milik Anda.');
            }
        }
        redirectPage('followup');
    }
}

$search        = trim((string) ($_GET['q'] ?? ''));
$channelFilter = trim((string) ($_GET['channel'] ?? 'all'));
$statusFilter  = trim((string) ($_GET['status'] ?? 'all'));

$where  = [];
$params = [];
$types  = '';

if (!$isAdm) {
    $where[]  = '(f.user_id = ? OR l.sales_id = ?)';
    $params[] = $uid;
    $params[] = $uid;
    $types   .= 'ii';
}

if (in_array($channelFilter, $allowedChannels, true)) {
    $where[]  = 'f.channel = ?';
    $params[] = $channelFilter;
    $types   .= 's';
}

if ($statusFilter === 'pending') {
    $where[] = 'f.is_completed = 0';
} elseif ($statusFilter === 'done') {
    $where[] = 'f.is_completed = 1';
}

if ($search !== '') {
    $where[]  = '(f.summary LIKE ? OR l.title LIKE ? OR c.company_name LIKE ? OR u.full_name LIKE ?)';
    $like     = '%' . $search . '%';
    $params[] = $like;
    $params[] = $like;
    $params[] = $like;
    $params[] = $like;
    $types   .= 'ssss';
}

$sql = 'SELECT f.*, l.title AS lead_title, l.stage AS lead_stage, c.company_name, c.contact_person, u.full_name AS pic_name
        FROM follow_ups f
        JOIN leads l ON f.lead_id = l.id
        JOIN contacts c ON l.contact_id = c.id
        JOIN users u ON f.user_id = u.id';
if ($where !== []) {
    $sql .= ' WHERE ' . implode(' AND ', $where);
}
$sql .= ' ORDER BY f.followup_date DESC, f.id DESC';

$followUps = [];
if ($types === '') {
    $res = mysqli_query($conn, $sql);
    if ($res) {
        while ($row = mysqli_fetch_assoc($res)) {
            $followUps[] = $row;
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
                $followUps[] = $row;
            }
        }
        mysqli_stmt_close($stmt);
    }
}
?>

<div class="card-head">
    <div>
        <div class="card-title">Log Follow-up &amp; Kunjungan Mitra</div>
        <div class="card-subtitle">Riwayat komunikasi, kunjungan ke warung/instansi, dan jadwal tindak lanjut penawaran</div>
    </div>
    <button type="button" class="btn-primary btn-inline" onclick="openFollowUpModal()">
        <i class="fa-solid fa-plus"></i> Catat Follow-up
    </button>
</div>

<form method="GET" action="index.php" class="module-toolbar">
    <input type="hidden" name="page" value="followup">

    <div class="toolbar-filters">
        <div class="search-box">
            <i class="fa-solid fa-magnifying-glass"></i>
            <input type="text" name="q" value="<?= e($search) ?>" placeholder="Cari ringkasan, warung/instansi, penawaran, atau PIC...">
        </div>

        <select name="channel" class="form-control" style="width: auto; min-width: 155px; padding: 8px 12px; font-size: 12.5px;" onchange="this.form.submit()">
            <option value="all">Semua Kanal</option>
            <?php foreach ($allowedChannels as $ch): ?>
                <option value="<?= e($ch) ?>" <?= $channelFilter === $ch ? 'selected' : '' ?>><?= e($ch) ?></option>
            <?php endforeach; ?>
        </select>

        <button type="submit" name="status" value="all" class="filter-pill <?= $statusFilter === 'all' ? 'active' : '' ?>">Semua</button>
        <button type="submit" name="status" value="pending" class="filter-pill <?= $statusFilter === 'pending' ? 'active' : '' ?>">Perlu Tindak Lanjut</button>
        <button type="submit" name="status" value="done" class="filter-pill <?= $statusFilter === 'done' ? 'active' : '' ?>">Selesai</button>
    </div>

    <div class="action-row">
        <button type="submit" class="btn-ghost-sm"><i class="fa-solid fa-filter"></i> Filter</button>
        <?php if ($search !== '' || $channelFilter !== 'all' || $statusFilter !== 'all'): ?>
            <a href="index.php?page=followup" class="btn-ghost-sm">Reset</a>
        <?php endif; ?>
    </div>
</form>

<div class="timeline-list">
    <?php if ($followUps !== []): ?>
        <?php foreach ($followUps as $fu): ?>
            <?php
            $done    = (int) ($fu['is_completed'] ?? 0) === 1;
            $fuModal = $fu;
            $fuModal['followup_date_input']    = !empty($fu['followup_date']) ? date('Y-m-d\TH:i', strtotime((string) $fu['followup_date'])) : '';
            $fuModal['next_followup_at_input'] = !empty($fu['next_followup_at']) ? date('Y-m-d\TH:i', strtotime((string) $fu['next_followup_at'])) : '';
            ?>
            <div class="surface-card" style="padding: 16px;">
                <div style="display: flex; justify-content: space-between; align-items: flex-start; gap: 12px; flex-wrap: wrap; margin-bottom: 8px;">
                    <div>
                        <div style="display: flex; align-items: center; gap: 8px; flex-wrap: wrap;">
                            <strong style="font-size: 14px; color: var(--text-main);"><?= e($fu['company_name']) ?></strong>
                            <span class="badge badge-blue"><?= e($fu['channel']) ?></span>
                            <span class="badge <?= $done ? 'badge-green' : 'badge-amber' ?>">
                                <?= $done ? 'Selesai' : 'Perlu Follow-up' ?>
                            </span>
                        </div>
                        <div style="font-size: 12px; color: var(--accent-primary-text); margin-top: 3px;">
                            <?= e($fu['lead_title']) ?> &middot; <span style="color: var(--text-muted);">Tahap: <?= e($fu['lead_stage']) ?></span>
                        </div>
                    </div>

                    <div class="action-row">
                        <form method="POST" action="index.php?page=followup" style="display: inline;">
                            <input type="hidden" name="action" value="toggle_done">
                            <input type="hidden" name="id" value="<?= (int) $fu['id'] ?>">
                            <button type="submit" class="btn-ghost-sm">
                                <i class="fa-solid <?= $done ? 'fa-rotate-left' : 'fa-check' ?>"></i>
                                <?= $done ? 'Buka Lagi' : 'Tandai Selesai' ?>
                            </button>
                        </form>
                        <button type="button" class="btn-ghost-sm" onclick='editFollowUpModal(<?= json_encode($fuModal, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) ?>)'>
                            <i class="fa-solid fa-pen"></i> Edit
                        </button>
                        <form method="POST" action="index.php?page=followup" style="display: inline;" onsubmit="return confirm('Hapus catatan follow-up ini?');">
                            <input type="hidden" name="action" value="delete">
                            <input type="hidden" name="id" value="<?= (int) $fu['id'] ?>">
                            <button type="submit" class="btn-danger-sm">
                                <i class="fa-solid fa-trash"></i>
                            </button>
                        </form>
                    </div>
                </div>

                <p style="font-size: 13px; color: var(--text-main); margin-bottom: 10px;"><?= e($fu['summary']) ?></p>

                <div style="display: flex; justify-content: space-between; flex-wrap: wrap; gap: 8px; font-size: 11.5px; color: var(--text-muted); border-top: 1px solid var(--border-color); padding-top: 10px;">
                    <div class="action-row">
                        <span><i class="fa-regular fa-clock"></i> Dicatat: <?= e(tanggal_id($fu['followup_date'], false)) ?> <?= date('H:i', strtotime((string) $fu['followup_date'])) ?></span>
                        <?php if (!empty($fu['next_followup_at'])): ?>
                            <span style="color: var(--accent-secondary-text); font-weight: 600;">
                                <i class="fa-regular fa-calendar-check"></i> Jadwal Berikutnya: <?= e(tanggal_id($fu['next_followup_at'], false)) ?> <?= date('H:i', strtotime((string) $fu['next_followup_at'])) ?>
                            </span>
                        <?php endif; ?>
                    </div>
                    <span>PIC: <strong style="color: var(--text-main);"><?= e($fu['pic_name']) ?></strong></span>
                </div>
            </div>
        <?php endforeach; ?>
    <?php else: ?>
        <div class="surface-card" style="text-align: center; padding: 28px; color: var(--text-muted);">
            Belum ada catatan follow-up yang sesuai dengan filter.
        </div>
    <?php endif; ?>
</div>

<div id="followUpModal" class="modal-overlay" onclick="if (event.target === this) closeFollowUpModal()">
    <div class="modal-box">
        <div class="modal-head">
            <div id="followUpModalTitle" class="modal-title">Catat Follow-up</div>
            <button type="button" class="btn-ghost-sm" onclick="closeFollowUpModal()"><i class="fa-solid fa-xmark"></i></button>
        </div>

        <form method="POST" action="index.php?page=followup">
            <div class="modal-body">
                <input type="hidden" name="action" id="fuAction" value="create">
                <input type="hidden" name="id" id="fuId" value="">

                <div class="form-group">
                    <label class="form-label" for="fuLead">Penawaran / Order Mitra</label>
                    <select name="lead_id" id="fuLead" class="form-control" required>
                        <option value="">-- Pilih Penawaran / Order --</option>
                        <?php foreach ($leadsOptions as $opt): ?>
                            <option value="<?= $opt['id'] ?>">
                                <?= e($opt['company_name']) ?> — <?= e($opt['title']) ?> (<?= e($opt['stage']) ?>)
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="form-grid-2">
                    <div class="form-group">
                        <label class="form-label" for="fuChannel">Kanal Komunikasi</label>
                        <select name="channel" id="fuChannel" class="form-control">
                            <?php foreach ($allowedChannels as $ch): ?>
                                <option value="<?= e($ch) ?>"><?= e($ch) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="form-group">
                        <label class="form-label" for="fuDate">Waktu Follow-up</label>
                        <input type="datetime-local" name="followup_date" id="fuDate" class="form-control mono" required>
                    </div>
                </div>

                <div class="form-group">
                    <label class="form-label" for="fuNextDate">Jadwal Follow-up Berikutnya (Opsional)</label>
                    <input type="datetime-local" name="next_followup_at" id="fuNextDate" class="form-control mono">
                </div>

                <div class="form-group">
                    <label class="form-label" for="fuSummary">Ringkasan Hasil Komunikasi / Kunjungan</label>
                    <textarea name="summary" id="fuSummary" rows="3" class="form-control" placeholder="Catat hasil nego harga, permintaan sampel, atau jadwal kirim ke warung/instansi..." required></textarea>
                </div>

                <div class="form-group">
                    <label style="display: inline-flex; align-items: center; gap: 8px; font-size: 12.5px; color: var(--text-main); cursor: pointer;">
                        <input type="checkbox" name="is_completed" id="fuCompleted" value="1">
                        <span>Tandai follow-up ini sudah selesai</span>
                    </label>
                </div>
            </div>

            <div class="modal-foot">
                <button type="button" class="btn-ghost-sm" onclick="closeFollowUpModal()">Batal</button>
                <button type="submit" class="btn-primary btn-inline" style="margin-top: 0;">Simpan Follow-up</button>
            </div>
        </form>
    </div>
</div>

<script>
    function nowLocalInputValue() {
        const d = new Date();
        d.setMinutes(d.getMinutes() - d.getTimezoneOffset());
        return d.toISOString().slice(0, 16);
    }

    function openFollowUpModal() {
        document.getElementById('followUpModalTitle').textContent = 'Catat Follow-up';
        document.getElementById('fuAction').value = 'create';
        document.getElementById('fuId').value = '';
        document.getElementById('fuLead').value = '';
        document.getElementById('fuChannel').value = 'WhatsApp';
        document.getElementById('fuDate').value = nowLocalInputValue();
        document.getElementById('fuNextDate').value = '';
        document.getElementById('fuSummary').value = '';
        document.getElementById('fuCompleted').checked = false;
        document.getElementById('followUpModal').classList.add('open');
    }

    function editFollowUpModal(item) {
        document.getElementById('followUpModalTitle').textContent = 'Edit Follow-up';
        document.getElementById('fuAction').value = 'update';
        document.getElementById('fuId').value = item.id;
        document.getElementById('fuLead').value = item.lead_id ? String(item.lead_id) : '';
        document.getElementById('fuChannel').value = item.channel || 'WhatsApp';
        document.getElementById('fuDate').value = item.followup_date_input || nowLocalInputValue();
        document.getElementById('fuNextDate').value = item.next_followup_at_input || '';
        document.getElementById('fuSummary').value = item.summary || '';
        document.getElementById('fuCompleted').checked = Number(item.is_completed) === 1;
        document.getElementById('followUpModal').classList.add('open');
    }

    function closeFollowUpModal() {
        document.getElementById('followUpModal').classList.remove('open');
    }
</script>