<?php
/**
 * @var mysqli $conn
 * @var string $userRole
 * @var array<string, mixed> $dbUser
 */

$isAdm = isAdmin($userRole);
$uid   = (int) $dbUser['id'];

$allowedStatuses = ['Prospect', 'Active Customer', 'Inactive'];

$salesList = [];
$resSales = mysqli_query(
    $conn,
    "SELECT id, full_name FROM users WHERE role = 'Sales' AND is_active = 1 ORDER BY full_name ASC"
);
if ($resSales) {
    while ($row = mysqli_fetch_assoc($resSales)) {
        $row['id'] = (int) $row['id'];
        $salesList[] = $row;
    }
    mysqli_free_result($resSales);
}

$validSalesIds = array_column($salesList, 'id');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $act = $_POST['action'] ?? '';

    if ($act === 'create' || $act === 'update') {
        $id            = (int) ($_POST['id'] ?? 0);
        $customerCode  = strtoupper(trim((string) ($_POST['customer_code'] ?? '')));
        $companyName   = trim((string) ($_POST['company_name'] ?? ''));
        $contactPerson = trim((string) ($_POST['contact_person'] ?? ''));
        $phone         = trim((string) ($_POST['phone'] ?? ''));
        $email         = trim((string) ($_POST['email'] ?? ''));
        $city          = trim((string) ($_POST['city'] ?? ''));
        $address       = trim((string) ($_POST['address'] ?? ''));
        $status        = trim((string) ($_POST['status'] ?? 'Prospect'));
        $notes         = trim((string) ($_POST['notes'] ?? ''));

        if (!in_array($status, $allowedStatuses, true)) {
            $status = 'Prospect';
        }

        if ($isAdm) {
            $rawSalesId = (int) ($_POST['assigned_sales_id'] ?? 0);
            $assignedSalesId = in_array($rawSalesId, $validSalesIds, true) ? $rawSalesId : null;
        } else {
            $assignedSalesId = $uid;
        }

        if ($companyName === '' || $contactPerson === '') {
            setFlash('error', 'Nama warung/instansi dan kontak PIC wajib diisi.');
            redirectPage('contacts');
        }

        $codeParam    = $customerCode !== '' ? $customerCode : null;
        $phoneParam   = $phone !== '' ? $phone : null;
        $emailParam   = $email !== '' ? $email : null;
        $cityParam    = $city !== '' ? $city : null;
        $addressParam = $address !== '' ? $address : null;
        $notesParam   = $notes !== '' ? $notes : null;

        if ($act === 'create') {
            $stmt = mysqli_prepare(
                $conn,
                'INSERT INTO contacts (customer_code, company_name, contact_person, phone, email, city, address, status, assigned_sales_id, notes)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
            );
            if ($stmt) {
                mysqli_stmt_bind_param(
                    $stmt,
                    'ssssssssis',
                    $codeParam,
                    $companyName,
                    $contactPerson,
                    $phoneParam,
                    $emailParam,
                    $cityParam,
                    $addressParam,
                    $status,
                    $assignedSalesId,
                    $notesParam
                );
                if (mysqli_stmt_execute($stmt)) {
                    $newContactId = (int) mysqli_insert_id($conn);

                    if ($status === 'Inactive' && $newContactId > 0) {
                        $stmtLeadIds = mysqli_prepare($conn, 'SELECT id FROM leads WHERE contact_id = ?');
                        $leadIds = [];
                        if ($stmtLeadIds) {
                            mysqli_stmt_bind_param($stmtLeadIds, 'i', $newContactId);
                            mysqli_stmt_execute($stmtLeadIds);
                            $resL = mysqli_stmt_get_result($stmtLeadIds);
                            while ($rL = mysqli_fetch_assoc($resL)) {
                                $leadIds[] = (int) $rL['id'];
                            }
                            mysqli_stmt_close($stmtLeadIds);
                        }

                        $stmtUpdL = mysqli_prepare($conn, "UPDATE leads SET stage = 'Lost' WHERE contact_id = ?");
                        if ($stmtUpdL) {
                            mysqli_stmt_bind_param($stmtUpdL, 'i', $newContactId);
                            mysqli_stmt_execute($stmtUpdL);
                            mysqli_stmt_close($stmtUpdL);
                        }

                        foreach ($leadIds as $lid) {
                            $stmtFu = mysqli_prepare($conn, 'UPDATE follow_ups SET is_completed = 1 WHERE lead_id = ?');
                            if ($stmtFu) {
                                mysqli_stmt_bind_param($stmtFu, 'i', $lid);
                                mysqli_stmt_execute($stmtFu);
                                mysqli_stmt_close($stmtFu);
                            }
                        }
                    }

                    setFlash('success', 'Data mitra warung/instansi berhasil ditambahkan.');
                } else {
                    setFlash('error', 'Gagal menambahkan data mitra.');
                }
                mysqli_stmt_close($stmt);
            }
        } elseif ($id > 0) {
            if (!$isAdm) {
                $stmtCheck = mysqli_prepare($conn, 'SELECT assigned_sales_id FROM contacts WHERE id = ? LIMIT 1');
                $canEdit = false;
                if ($stmtCheck) {
                    mysqli_stmt_bind_param($stmtCheck, 'i', $id);
                    mysqli_stmt_execute($stmtCheck);
                    $existing = mysqli_fetch_assoc(mysqli_stmt_get_result($stmtCheck));
                    mysqli_stmt_close($stmtCheck);
                    $canEdit = $existing && (int) ($existing['assigned_sales_id'] ?? 0) === $uid;
                }

                if (!$canEdit) {
                    setFlash('error', 'Anda tidak memiliki akses untuk mengubah mitra ini.');
                    redirectPage('contacts');
                }
            }

            $stmt = mysqli_prepare(
                $conn,
                'UPDATE contacts
                 SET customer_code = ?, company_name = ?, contact_person = ?, phone = ?, email = ?, city = ?, address = ?, status = ?, assigned_sales_id = ?, notes = ?
                 WHERE id = ?'
            );
            if ($stmt) {
                mysqli_stmt_bind_param(
                    $stmt,
                    'ssssssssisi',
                    $codeParam,
                    $companyName,
                    $contactPerson,
                    $phoneParam,
                    $emailParam,
                    $cityParam,
                    $addressParam,
                    $status,
                    $assignedSalesId,
                    $notesParam,
                    $id
                );
                if (mysqli_stmt_execute($stmt)) {
                    if ($status === 'Inactive') {
                        $stmtLeadIds = mysqli_prepare($conn, 'SELECT id FROM leads WHERE contact_id = ?');
                        $leadIds = [];
                        if ($stmtLeadIds) {
                            mysqli_stmt_bind_param($stmtLeadIds, 'i', $id);
                            mysqli_stmt_execute($stmtLeadIds);
                            $resL = mysqli_stmt_get_result($stmtLeadIds);
                            while ($rL = mysqli_fetch_assoc($resL)) {
                                $leadIds[] = (int) $rL['id'];
                            }
                            mysqli_stmt_close($stmtLeadIds);
                        }

                        $stmtUpdL = mysqli_prepare($conn, "UPDATE leads SET stage = 'Lost' WHERE contact_id = ?");
                        if ($stmtUpdL) {
                            mysqli_stmt_bind_param($stmtUpdL, 'i', $id);
                            mysqli_stmt_execute($stmtUpdL);
                            mysqli_stmt_close($stmtUpdL);
                        }

                        foreach ($leadIds as $lid) {
                            $stmtFu = mysqli_prepare($conn, 'UPDATE follow_ups SET is_completed = 1 WHERE lead_id = ?');
                            if ($stmtFu) {
                                mysqli_stmt_bind_param($stmtFu, 'i', $lid);
                                mysqli_stmt_execute($stmtFu);
                                mysqli_stmt_close($stmtFu);
                            }
                        }
                    }

                    setFlash(
                        'success',
                        $status === 'Inactive'
                            ? 'Data mitra diperbarui menjadi Nonaktif dan seluruh kontrak terkait diubah ke Lost.'
                            : 'Data mitra berhasil diperbarui.'
                    );
                } else {
                    setFlash('error', 'Gagal memperbarui data mitra.');
                }
                mysqli_stmt_close($stmt);
            }
        }

        redirectPage('contacts');
    }

    if ($act === 'delete') {
        $id = (int) ($_POST['id'] ?? 0);
        if ($id > 0) {
            if ($isAdm) {
                $stmt = mysqli_prepare($conn, 'DELETE FROM contacts WHERE id = ?');
                if ($stmt) {
                    mysqli_stmt_bind_param($stmt, 'i', $id);
                    mysqli_stmt_execute($stmt);
                    mysqli_stmt_close($stmt);
                }
                setFlash('success', 'Data mitra berhasil dihapus.');
            } else {
                $stmt = mysqli_prepare($conn, 'DELETE FROM contacts WHERE id = ? AND assigned_sales_id = ?');
                if ($stmt) {
                    mysqli_stmt_bind_param($stmt, 'ii', $id, $uid);
                    mysqli_stmt_execute($stmt);
                    $affected = mysqli_stmt_affected_rows($stmt);
                    mysqli_stmt_close($stmt);
                    setFlash(
                        $affected > 0 ? 'success' : 'error',
                        $affected > 0 ? 'Data mitra berhasil dihapus.' : 'Mitra tidak ditemukan atau bukan milik Anda.'
                    );
                }
            }
        }
        redirectPage('contacts');
    }
}

$search       = trim((string) ($_GET['q'] ?? ''));
$statusFilter = trim((string) ($_GET['status'] ?? 'all'));
$salesFilter  = (int) ($_GET['sales_id'] ?? 0);

$where  = [];
$params = [];
$types  = '';

if (!$isAdm) {
    $where[]  = 'c.assigned_sales_id = ?';
    $params[] = $uid;
    $types   .= 'i';
} elseif ($salesFilter > 0) {
    $where[]  = 'c.assigned_sales_id = ?';
    $params[] = $salesFilter;
    $types   .= 'i';
}

if (in_array($statusFilter, $allowedStatuses, true)) {
    $where[]  = 'c.status = ?';
    $params[] = $statusFilter;
    $types   .= 's';
}

if ($search !== '') {
    $where[]  = '(c.customer_code LIKE ? OR c.company_name LIKE ? OR c.contact_person LIKE ? OR c.city LIKE ? OR c.phone LIKE ?)';
    $like     = '%' . $search . '%';
    $params[] = $like;
    $params[] = $like;
    $params[] = $like;
    $params[] = $like;
    $params[] = $like;
    $types   .= 'sssss';
}

$sql = 'SELECT c.*, u.full_name AS sales_name
        FROM contacts c
        LEFT JOIN users u ON c.assigned_sales_id = u.id';
if ($where !== []) {
    $sql .= ' WHERE ' . implode(' AND ', $where);
}
$sql .= ' ORDER BY c.id DESC';

$contacts = [];
if ($types === '') {
    $res = mysqli_query($conn, $sql);
    if ($res) {
        while ($row = mysqli_fetch_assoc($res)) {
            $contacts[] = $row;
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
                $contacts[] = $row;
            }
        }
        mysqli_stmt_close($stmt);
    }
}

$badgeMap = [
    'Active Customer' => 'badge-green',
    'Prospect'        => 'badge-amber',
    'Inactive'        => 'badge-muted',
];
?>

<div class="card-head">
    <div>
        <div class="card-title">Data Mitra Warung &amp; Instansi</div>
        <div class="card-subtitle">Kelola data warung, toko kelontong, dan instansi/pemerintah beserta PIC dan sales penanggung jawab</div>
    </div>
    <button type="button" class="btn-primary btn-inline" onclick="openContactModal()">
        <i class="fa-solid fa-plus"></i> Tambah Mitra
    </button>
</div>

<form method="GET" action="index.php" class="module-toolbar">
    <input type="hidden" name="page" value="contacts">

    <div class="toolbar-filters">
        <div class="search-box">
            <i class="fa-solid fa-magnifying-glass"></i>
            <input type="text" name="q" value="<?= e($search) ?>" placeholder="Cari kode, warung/instansi, PIC, kota, atau HP...">
        </div>

        <button type="submit" name="status" value="all" class="filter-pill <?= $statusFilter === 'all' ? 'active' : '' ?>">Semua</button>
        <button type="submit" name="status" value="Active Customer" class="filter-pill <?= $statusFilter === 'Active Customer' ? 'active' : '' ?>">Mitra Aktif</button>
        <button type="submit" name="status" value="Prospect" class="filter-pill <?= $statusFilter === 'Prospect' ? 'active' : '' ?>">Prospek</button>
        <button type="submit" name="status" value="Inactive" class="filter-pill <?= $statusFilter === 'Inactive' ? 'active' : '' ?>">Nonaktif</button>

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
        <?php if ($search !== '' || $statusFilter !== 'all' || $salesFilter > 0): ?>
            <a href="index.php?page=contacts" class="btn-ghost-sm">Reset</a>
        <?php endif; ?>
    </div>
</form>

<div class="table-wrap">
    <table class="data-table">
        <thead>
            <tr>
                <th>Kode</th>
                <th>Warung / Instansi</th>
                <th>Kontak PIC</th>
                <th>Kota</th>
                <th>Status</th>
                <th>Sales PIC</th>
                <th style="text-align: right; white-space: nowrap;">Aksi</th>
            </tr>
        </thead>
        <tbody>
            <?php if ($contacts !== []): ?>
                <?php foreach ($contacts as $c): ?>
                    <?php $st = (string) ($c['status'] ?? 'Prospect'); ?>
                    <tr>
                        <td class="mono" style="font-weight: 600; color: var(--accent-secondary-text);">
                            <?= e($c['customer_code'] ?: '-') ?>
                        </td>
                        <td>
                            <div style="font-weight: 600; color: var(--text-main);"><?= e($c['company_name']) ?></div>
                            <?php if (!empty($c['address'])): ?>
                                <div style="font-size: 11.5px; color: var(--text-muted);"><?= e($c['address']) ?></div>
                            <?php endif; ?>
                        </td>
                        <td>
                            <div style="font-weight: 500;"><?= e($c['contact_person']) ?></div>
                            <div style="font-size: 11.5px; color: var(--text-muted);" class="mono">
                                <?= e($c['phone'] ?: '-') ?><?= !empty($c['email']) ? ' · ' . e($c['email']) : '' ?>
                            </div>
                        </td>
                        <td><?= e($c['city'] ?: '-') ?></td>
                        <td>
                            <span class="badge <?= e($badgeMap[$st] ?? 'badge-muted') ?>">
                                <?= e($st === 'Active Customer' ? 'Mitra Aktif' : ($st === 'Prospect' ? 'Prospek' : 'Nonaktif')) ?>
                            </span>
                        </td>
                        <td><?= e($c['sales_name'] ?: 'Belum di-assign') ?></td>
                        <td style="text-align: right; white-space: nowrap;">
                            <div class="action-row" style="justify-content: flex-end; flex-wrap: nowrap !important; gap: 6px;">
                                <button type="button" class="btn-ghost-sm" style="flex-shrink: 0;" onclick='editContactModal(<?= json_encode($c, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) ?>)'>
                                    <i class="fa-solid fa-pen"></i> Edit
                                </button>
                                <form method="POST" action="index.php?page=contacts" style="display: inline-flex; flex-shrink: 0; margin: 0;" onsubmit="return confirm('Hapus data mitra ini?');">
                                    <input type="hidden" name="action" value="delete">
                                    <input type="hidden" name="id" value="<?= (int) $c['id'] ?>">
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
                    <td colspan="7" style="text-align: center; padding: 28px; color: var(--text-muted);">
                        Belum ada data mitra warung atau instansi yang sesuai filter.
                    </td>
                </tr>
            <?php endif; ?>
        </tbody>
    </table>
</div>

<div id="contactModal" class="modal-overlay" onclick="if (event.target === this) closeContactModal()">
    <div class="modal-box">
        <div class="modal-head">
            <div id="contactModalTitle" class="modal-title">Tambah Mitra</div>
            <button type="button" class="btn-ghost-sm" onclick="closeContactModal()"><i class="fa-solid fa-xmark"></i></button>
        </div>

        <form method="POST" action="index.php?page=contacts">
            <div class="modal-body">
                <input type="hidden" name="action" id="cntAction" value="create">
                <input type="hidden" name="id" id="cntId" value="">

                <div class="form-grid-2">
                    <div class="form-group">
                        <label class="form-label" for="cntCode">Kode Mitra</label>
                        <input type="text" name="customer_code" id="cntCode" class="form-control mono" placeholder="Contoh: WRG-005 / INS-004">
                    </div>
                    <div class="form-group">
                        <label class="form-label" for="cntStatus">Status Mitra</label>
                        <select name="status" id="cntStatus" class="form-control">
                            <option value="Prospect">Prospek (Prospect)</option>
                            <option value="Active Customer">Mitra Aktif (Active Customer)</option>
                            <option value="Inactive">Nonaktif (Inactive)</option>
                        </select>
                    </div>
                </div>

                <div class="form-group">
                    <label class="form-label" for="cntCompany">Nama Warung / Instansi</label>
                    <input type="text" name="company_name" id="cntCompany" class="form-control" placeholder="Contoh: Warung Berkah / Dinas Pendidikan..." required>
                </div>

                <div class="form-grid-2">
                    <div class="form-group">
                        <label class="form-label" for="cntPic">Nama Kontak / PIC</label>
                        <input type="text" name="contact_person" id="cntPic" class="form-control" placeholder="Nama pemilik warung atau PIC instansi" required>
                    </div>
                    <div class="form-group">
                        <label class="form-label" for="cntPhone">No. HP / WhatsApp</label>
                        <input type="text" name="phone" id="cntPhone" class="form-control mono" placeholder="08xxxxxxxxxx">
                    </div>
                </div>

                <div class="form-grid-2">
                    <div class="form-group">
                        <label class="form-label" for="cntEmail">Email</label>
                        <input type="email" name="email" id="cntEmail" class="form-control" placeholder="email@contoh.go.id">
                    </div>
                    <div class="form-group">
                        <label class="form-label" for="cntCity">Kota / Kabupaten</label>
                        <input type="text" name="city" id="cntCity" class="form-control" placeholder="Surakarta, Klaten, Boyolali...">
                    </div>
                </div>

                <?php if ($isAdm): ?>
                    <div class="form-group">
                        <label class="form-label" for="cntSales">Sales Penanggung Jawab</label>
                        <select name="assigned_sales_id" id="cntSales" class="form-control">
                            <option value="0">-- Belum di-assign --</option>
                            <?php foreach ($salesList as $sl): ?>
                                <option value="<?= $sl['id'] ?>"><?= e($sl['full_name']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                <?php endif; ?>

                <div class="form-group">
                    <label class="form-label" for="cntAddress">Alamat</label>
                    <input type="text" name="address" id="cntAddress" class="form-control" placeholder="Alamat lengkap warung atau kantor instansi">
                </div>

                <div class="form-group">
                    <label class="form-label" for="cntNotes">Catatan</label>
                    <textarea name="notes" id="cntNotes" rows="2" class="form-control" placeholder="Skema bayar, jadwal order rutin, atau kebutuhan khusus..."></textarea>
                </div>
            </div>

            <div class="modal-foot">
                <button type="button" class="btn-ghost-sm" onclick="closeContactModal()">Batal</button>
                <button type="submit" class="btn-primary btn-inline" style="margin-top: 0;">Simpan Mitra</button>
            </div>
        </form>
    </div>
</div>

<script>
    function openContactModal() {
        document.getElementById('contactModalTitle').textContent = 'Tambah Mitra';
        document.getElementById('cntAction').value = 'create';
        document.getElementById('cntId').value = '';
        document.getElementById('cntCode').value = '';
        document.getElementById('cntStatus').value = 'Prospect';
        document.getElementById('cntCompany').value = '';
        document.getElementById('cntPic').value = '';
        document.getElementById('cntPhone').value = '';
        document.getElementById('cntEmail').value = '';
        document.getElementById('cntCity').value = '';
        const salesSelect = document.getElementById('cntSales');
        if (salesSelect) {
            salesSelect.value = '0';
        }
        document.getElementById('cntAddress').value = '';
        document.getElementById('cntNotes').value = '';
        document.getElementById('contactModal').classList.add('open');
    }

    function editContactModal(item) {
        document.getElementById('contactModalTitle').textContent = 'Edit Mitra';
        document.getElementById('cntAction').value = 'update';
        document.getElementById('cntId').value = item.id;
        document.getElementById('cntCode').value = item.customer_code || '';
        document.getElementById('cntStatus').value = item.status || 'Prospect';
        document.getElementById('cntCompany').value = item.company_name || '';
        document.getElementById('cntPic').value = item.contact_person || '';
        document.getElementById('cntPhone').value = item.phone || '';
        document.getElementById('cntEmail').value = item.email || '';
        document.getElementById('cntCity').value = item.city || '';
        const salesSelect = document.getElementById('cntSales');
        if (salesSelect) {
            salesSelect.value = item.assigned_sales_id ? String(item.assigned_sales_id) : '0';
        }
        document.getElementById('cntAddress').value = item.address || '';
        document.getElementById('cntNotes').value = item.notes || '';
        document.getElementById('contactModal').classList.add('open');
    }

    function closeContactModal() {
        document.getElementById('contactModal').classList.remove('open');
    }
</script>