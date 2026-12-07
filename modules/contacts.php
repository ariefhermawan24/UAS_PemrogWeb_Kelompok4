<?php
// ==================== LOGIC BACKEND ====================
$isAdm = isAdmin($userRole);
$uid   = (int) ($dbUser['id'] ?? 0);

$statusLabels = [
    'Prospect'        => 'Calon Supplier (Prospect)',
    'Active Supplier' => 'Supplier Aktif (Active Supplier)',
    'Inactive'        => 'Nonaktif (Inactive)',
];

// Daftar Sales aktif untuk dropdown PIC (khusus Admin)
$salesUsers = [];
if ($isAdm) {
    $resSales = mysqli_query(
        $conn,
        "SELECT id, full_name FROM users WHERE role = 'Sales' AND is_active = 1 ORDER BY full_name ASC"
    );
    while ($u = mysqli_fetch_assoc($resSales)) {
        $salesUsers[] = $u;
    }
}

// Proses Aksi POST (Tambah, Edit, Hapus)
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';

    if ($action === 'save') {
        $id            = (int) ($_POST['id'] ?? 0);
        $companyName   = trim($_POST['company_name'] ?? '');
        $contactPerson = trim($_POST['contact_person'] ?? '');
        $phone         = trim($_POST['phone'] ?? '');
        $email         = trim($_POST['email'] ?? '');
        $city          = trim($_POST['city'] ?? '');
        $address       = trim($_POST['address'] ?? '');
        $status        = $_POST['status'] ?? 'Prospect';
        $notes         = trim($_POST['notes'] ?? '');

        $assignedSalesId = $isAdm
            ? (int) ($_POST['assigned_sales_id'] ?? $uid)
            : $uid;

        if ($companyName === '' || $contactPerson === '') {
            setFlash('error', 'Nama Perusahaan Supplier dan Nama PIC wajib diisi.');
            redirectPage('contacts');
        }
        if (!array_key_exists($status, $statusLabels)) {
            setFlash('error', 'Status kemitraan supplier tidak valid.');
            redirectPage('contacts');
        }
        if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            setFlash('error', 'Format email supplier tidak valid.');
            redirectPage('contacts');
        }

        // Validasi kepemilikan data jika Sales sedang mengedit
        if ($id > 0 && !$isAdm) {
            $stmtOwn = mysqli_prepare($conn, 'SELECT id FROM contacts WHERE id = ? AND assigned_sales_id = ? LIMIT 1');
            mysqli_stmt_bind_param($stmtOwn, 'ii', $id, $uid);
            mysqli_stmt_execute($stmtOwn);
            $isOwner = mysqli_fetch_assoc(mysqli_stmt_get_result($stmtOwn)) !== null;
            mysqli_stmt_close($stmtOwn);

            if (!$isOwner) {
                setFlash('error', 'Anda tidak memiliki akses untuk mengubah mitra supplier ini.');
                redirectPage('contacts');
            }
        }

        $phoneParam   = $phone !== '' ? $phone : null;
        $emailParam   = $email !== '' ? $email : null;
        $cityParam    = $city !== '' ? $city : null;
        $addressParam = $address !== '' ? $address : null;
        $notesParam   = $notes !== '' ? $notes : null;
        $salesParam   = $assignedSalesId > 0 ? $assignedSalesId : null;

        if ($id > 0) {
            $stmt = mysqli_prepare(
                $conn,
                'UPDATE contacts
                SET company_name = ?, contact_person = ?, phone = ?, email = ?,
                    city = ?, address = ?, status = ?, assigned_sales_id = ?, notes = ?
                WHERE id = ?'
            );
            mysqli_stmt_bind_param(
                $stmt,
                'sssssssisi',
                $companyName,
                $contactPerson,
                $phoneParam,
                $emailParam,
                $cityParam,
                $addressParam,
                $status,
                $salesParam,
                $notesParam,
                $id
            );
            mysqli_stmt_execute($stmt);
            mysqli_stmt_close($stmt);

            setFlash('success', "Data supplier '{$companyName}' berhasil diperbarui.");
        } else {
            // Generate kode supplier otomatis (SUP-001, dst.)
            $maxRow       = mysqli_fetch_assoc(mysqli_query($conn, 'SELECT COALESCE(MAX(id), 0) AS max_id FROM contacts'));
            $nextNum      = ((int) ($maxRow['max_id'] ?? 0)) + 1;
            $supplierCode = sprintf('SUP-%03d', $nextNum);

            $stmt = mysqli_prepare(
                $conn,
                'INSERT INTO contacts
                    (supplier_code, company_name, contact_person, phone, email, city, address, status, assigned_sales_id, notes)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
            );
            mysqli_stmt_bind_param(
                $stmt,
                'ssssssssis',
                $supplierCode,
                $companyName,
                $contactPerson,
                $phoneParam,
                $emailParam,
                $cityParam,
                $addressParam,
                $status,
                $salesParam,
                $notesParam
            );
            mysqli_stmt_execute($stmt);
            mysqli_stmt_close($stmt);

            setFlash('success', "Mitra supplier '{$companyName}' ({$supplierCode}) berhasil ditambahkan.");
        }

        redirectPage('contacts');
    }

    if ($action === 'delete') {
        $id = (int) ($_POST['id'] ?? 0);

        if ($isAdm) {
            $stmt = mysqli_prepare($conn, 'DELETE FROM contacts WHERE id = ?');
            mysqli_stmt_bind_param($stmt, 'i', $id);
        } else {
            $stmt = mysqli_prepare($conn, 'DELETE FROM contacts WHERE id = ? AND assigned_sales_id = ?');
            mysqli_stmt_bind_param($stmt, 'ii', $id, $uid);
        }

        mysqli_stmt_execute($stmt);
        $affected = mysqli_stmt_affected_rows($stmt);
        mysqli_stmt_close($stmt);

        setFlash(
            $affected > 0 ? 'success' : 'error',
            $affected > 0 ? 'Data mitra supplier berhasil dihapus.' : 'Supplier tidak ditemukan atau akses ditolak.'
        );
        redirectPage('contacts');
    }
}

// Ambil Data Edit jika ada ?edit=ID
$editContact = null;
if (isset($_GET['edit'])) {
    $editId = (int) $_GET['edit'];
    if ($isAdm) {
        $stmt = mysqli_prepare($conn, 'SELECT * FROM contacts WHERE id = ? LIMIT 1');
        mysqli_stmt_bind_param($stmt, 'i', $editId);
    } else {
        $stmt = mysqli_prepare($conn, 'SELECT * FROM contacts WHERE id = ? AND assigned_sales_id = ? LIMIT 1');
        mysqli_stmt_bind_param($stmt, 'ii', $editId, $uid);
    }
    mysqli_stmt_execute($stmt);
    $editContact = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
    mysqli_stmt_close($stmt);
}

// Filter & Pencarian
$keyword      = trim($_GET['q'] ?? '');
$filterStatus = $_GET['status'] ?? '';
$filterCity   = trim($_GET['city'] ?? '');

$whereClauses = [];
$bindTypes    = '';
$bindParams   = [];

if (!$isAdm) {
    $whereClauses[] = 'c.assigned_sales_id = ?';
    $bindTypes     .= 'i';
    $bindParams[]   = $uid;
}
if (array_key_exists($filterStatus, $statusLabels)) {
    $whereClauses[] = 'c.status = ?';
    $bindTypes     .= 's';
    $bindParams[]   = $filterStatus;
}
if ($filterCity !== '') {
    $whereClauses[] = 'c.city = ?';
    $bindTypes     .= 's';
    $bindParams[]   = $filterCity;
}
if ($keyword !== '') {
    $whereClauses[] = '(c.supplier_code LIKE ? OR c.company_name LIKE ? OR c.contact_person LIKE ? OR c.phone LIKE ?)';
    $bindTypes     .= 'ssss';
    $like           = "%{$keyword}%";
    array_push($bindParams, $like, $like, $like, $like);
}

$whereSql = !empty($whereClauses) ? 'WHERE ' . implode(' AND ', $whereClauses) : '';
$sqlList  = "SELECT
                c.*,
                u.full_name AS sales_name,
                (SELECT COUNT(*) FROM leads l WHERE l.contact_id = c.id) AS total_leads
            FROM contacts c
            LEFT JOIN users u ON c.assigned_sales_id = u.id
            {$whereSql}
            ORDER BY c.id DESC";

$stmtList = mysqli_prepare($conn, $sqlList);
if ($bindTypes !== '') {
    mysqli_stmt_bind_param($stmtList, $bindTypes, ...$bindParams);
}
mysqli_stmt_execute($stmtList);
$contacts = mysqli_fetch_all(mysqli_stmt_get_result($stmtList), MYSQLI_ASSOC);
mysqli_stmt_close($stmtList);

// Ringkasan Mitra Supplier & Daftar Kota
$scopeWhere = $isAdm ? '' : "WHERE assigned_sales_id = {$uid}";
$summary    = mysqli_fetch_assoc(mysqli_query(
    $conn,
    "SELECT
        COUNT(*) AS total,
        COALESCE(SUM(CASE WHEN status = 'Active Supplier' THEN 1 ELSE 0 END), 0) AS active_cnt,
        COALESCE(SUM(CASE WHEN status = 'Prospect' THEN 1 ELSE 0 END), 0) AS prospect_cnt
    FROM contacts {$scopeWhere}"
)) ?: ['total' => 0, 'active_cnt' => 0, 'prospect_cnt' => 0];

$cities    = [];
$resCities = mysqli_query(
    $conn,
    "SELECT DISTINCT city FROM contacts WHERE city IS NOT NULL AND city != '' "
    . ($isAdm ? '' : "AND assigned_sales_id = {$uid} ")
    . 'ORDER BY city ASC'
);
while ($ct = mysqli_fetch_assoc($resCities)) {
    $cities[] = $ct['city'];
}
?>

<!-- ==================== TAMPILAN HTML (TANPA CSS) ==================== -->
<section>
    <header>
        <h1>Database Mitra Supplier &amp; Pemasok</h1>
        <p>
            Total Mitra: <strong><?= (int) $summary['total'] ?></strong> |
            Supplier Aktif: <strong><?= (int) $summary['active_cnt'] ?></strong> |
            Calon Supplier: <strong><?= (int) $summary['prospect_cnt'] ?></strong>
        </p>
    </header>

    <?php if ($flash = getFlash()): ?>
        <div role="alert">
            <strong><?= e(ucfirst($flash['type'])) ?>:</strong> <?= e($flash['message']) ?>
        </div>
    <?php endif; ?>

    <hr>

    <!-- Form Tambah / Edit Mitra Supplier -->
    <section>
        <h2><?= $editContact ? 'Edit Mitra Supplier (' . e($editContact['supplier_code'] ?? '') . ')' : 'Tambah Mitra Supplier Baru' ?></h2>
        <form method="POST" action="index.php?page=contacts">
            <input type="hidden" name="action" value="save">
            <input type="hidden" name="id" value="<?= (int) ($editContact['id'] ?? 0) ?>">

            <fieldset>
                <legend>Informasi Mitra Supplier</legend>

                <p>
                    <label for="company_name">Nama Perusahaan / Pabrik / Distributor *</label><br>
                    <input type="text" id="company_name" name="company_name" required
                        placeholder="PT Sumber Pangan Sejahtera"
                        value="<?= e($editContact['company_name'] ?? '') ?>">
                </p>

                <p>
                    <label for="contact_person">Nama PIC / Marketing Supplier *</label><br>
                    <input type="text" id="contact_person" name="contact_person" required
                        placeholder="Hendra Wijaya"
                        value="<?= e($editContact['contact_person'] ?? '') ?>">
                </p>

                <p>
                    <label for="phone">No. WhatsApp / Telepon</label><br>
                    <input type="text" id="phone" name="phone"
                        placeholder="0812xxxxxxxx"
                        value="<?= e($editContact['phone'] ?? '') ?>">
                </p>

                <p>
                    <label for="email">Email Supplier</label><br>
                    <input type="email" id="email" name="email"
                        placeholder="pic@supplier.co.id"
                        value="<?= e($editContact['email'] ?? '') ?>">
                </p>

                <p>
                    <label for="city">Kota / Wilayah Sumber Pasokan</label><br>
                    <input type="text" id="city" name="city"
                        placeholder="Surakarta"
                        value="<?= e($editContact['city'] ?? '') ?>">
                </p>

                <p>
                    <label for="status">Status Kemitraan *</label><br>
                    <select id="status" name="status" required>
                        <?php foreach ($statusLabels as $val => $label): ?>
                            <option value="<?= e($val) ?>"
                                <?= ($editContact['status'] ?? 'Prospect') === $val ? 'selected' : '' ?>>
                                <?= e($label) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </p>

                <?php if ($isAdm): ?>
                    <p>
                        <label for="assigned_sales_id">PIC Sales Trading *</label><br>
                        <select id="assigned_sales_id" name="assigned_sales_id" required>
                            <?php foreach ($salesUsers as $sales): ?>
                                <option value="<?= (int) $sales['id'] ?>"
                                    <?= (int) ($editContact['assigned_sales_id'] ?? 0) === (int) $sales['id'] ? 'selected' : '' ?>>
                                    <?= e($sales['full_name']) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </p>
                <?php endif; ?>

                <p>
                    <label for="address">Alamat Gudang / Pabrik Supplier</label><br>
                    <textarea id="address" name="address" rows="2"
                            placeholder="Jl. Adi Sucipto No. 45, Colomadu..."><?= e($editContact['address'] ?? '') ?></textarea>
                </p>

                <p>
                    <label for="notes">Catatan Kapasitas Pasokan &amp; TOP</label><br>
                    <textarea id="notes" name="notes" rows="2"
                            placeholder="Suplai beras stabil dan bisa kirim mingguan..."><?= e($editContact['notes'] ?? '') ?></textarea>
                </p>

                <p>
                    <button type="submit"><?= $editContact ? 'Simpan Perubahan' : 'Simpan Mitra Supplier' ?></button>
                    <?php if ($editContact): ?>
                        <a href="index.php?page=contacts">Batal Edit</a>
                    <?php endif; ?>
                </p>
            </fieldset>
        </form>
    </section>

    <hr>

    <!-- Filter & Tabel Daftar Mitra Supplier -->
    <section>
        <h2>Daftar Mitra Supplier</h2>
        <form method="GET" action="index.php">
            <input type="hidden" name="page" value="contacts">

            <label for="filter_q">Cari:</label>
            <input type="text" id="filter_q" name="q" placeholder="Kode, perusahaan, PIC, HP..."
                value="<?= e($keyword) ?>">

            <label for="filter_status">Status:</label>
            <select id="filter_status" name="status">
                <option value="">Semua Status</option>
                <?php foreach ($statusLabels as $val => $label): ?>
                    <option value="<?= e($val) ?>" <?= $filterStatus === $val ? 'selected' : '' ?>>
                        <?= e($label) ?>
                    </option>
                <?php endforeach; ?>
            </select>

            <label for="filter_city">Kota:</label>
            <select id="filter_city" name="city">
                <option value="">Semua Kota</option>
                <?php foreach ($cities as $ct): ?>
                    <option value="<?= e($ct) ?>" <?= $filterCity === $ct ? 'selected' : '' ?>>
                        <?= e($ct) ?>
                    </option>
                <?php endforeach; ?>
            </select>

            <button type="submit">Filter</button>
            <a href="index.php?page=contacts">Reset</a>
        </form>

        <br>

        <table border="1" cellpadding="6" cellspacing="0">
            <thead>
                <tr>
                    <th>Kode</th>
                    <th>Perusahaan &amp; Alamat</th>
                    <th>PIC &amp; Kontak</th>
                    <th>Kota</th>
                    <th>Status Kemitraan</th>
                    <?php if ($isAdm): ?>
                        <th>PIC Sales</th>
                    <?php endif; ?>
                    <th>Negosiasi</th>
                    <th>Catatan</th>
                    <th>Aksi</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($contacts)): ?>
                    <tr>
                        <td colspan="<?= $isAdm ? 9 : 8 ?>">Belum ada data mitra supplier yang sesuai.</td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($contacts as $sup): ?>
                        <tr>
                            <td><?= e($sup['supplier_code'] ?: '-') ?></td>
                            <td>
                                <strong><?= e($sup['company_name']) ?></strong>
                                <?php if (!empty($sup['address'])): ?>
                                    <br><small><?= e($sup['address']) ?></small>
                                <?php endif; ?>
                            </td>
                            <td>
                                <?= e($sup['contact_person']) ?>
                                <?php if (!empty($sup['phone'])): ?>
                                    <br><small>Telp/WA: <?= e($sup['phone']) ?></small>
                                <?php endif; ?>
                                <?php if (!empty($sup['email'])): ?>
                                    <br><small>Email: <?= e($sup['email']) ?></small>
                                <?php endif; ?>
                            </td>
                            <td><?= e($sup['city'] ?: '-') ?></td>
                            <td><?= e($statusLabels[$sup['status']] ?? $sup['status']) ?></td>
                            <?php if ($isAdm): ?>
                                <td><?= e($sup['sales_name'] ?: '-') ?></td>
                            <?php endif; ?>
                            <td><?= (int) $sup['total_leads'] ?></td>
                            <td><?= e($sup['notes'] ?: '-') ?></td>
                            <td>
                                <a href="index.php?page=contacts&amp;edit=<?= (int) $sup['id'] ?>">Edit</a>
                                <form method="POST" action="index.php?page=contacts"
                                      onsubmit="return confirm('Yakin ingin menghapus mitra <?= e($sup['company_name']) ?>? Riwayat negosiasi terkait juga akan terhapus.');">
                                    <input type="hidden" name="action" value="delete">
                                    <input type="hidden" name="id" value="<?= (int) $sup['id'] ?>">
                                    <button type="submit">Hapus</button>
                                </form>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </section>
</section>