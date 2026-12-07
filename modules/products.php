<?php
$isAdm = isAdmin($userRole);

$defaultCategories = [
    'Sembako',
    'Minyak & Gula',
    'Minuman Kemasan',
    'Kebutuhan Rumah Tangga',
];

$defaultUnits = [
    'Karung',
    'Pouch',
    'Pack',
    'Dus',
    'Pcs',
    'Jerigen',
    'Bal/Sak',
];

// Proses Aksi POST (Khusus Admin)
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!$isAdm) {
        setFlash('error', 'Hanya Admin yang dapat mengelola data komoditas.');
        redirectPage('products');
    }

    $action = $_POST['action'] ?? '';

    if ($action === 'save') {
        $id             = (int) ($_POST['id'] ?? 0);
        $sku            = strtoupper(trim($_POST['sku'] ?? ''));
        $name           = trim($_POST['name'] ?? '');
        $category       = trim($_POST['category'] ?? '');
        $unit           = trim($_POST['unit'] ?? '');
        $benchmarkPrice = (float) ($_POST['benchmark_price'] ?? 0);
        $stockQty       = (int) ($_POST['stock_qty'] ?? 0);
        $description    = trim($_POST['description'] ?? '');

        if ($sku === '' || $name === '' || $category === '' || $unit === '') {
            setFlash('error', 'SKU, Nama Komoditas, Kategori, dan Satuan wajib diisi.');
            redirectPage('products');
        }
        if ($benchmarkPrice <= 0) {
            setFlash('error', 'Patokan harga beli harus lebih dari Rp 0.');
            redirectPage('products');
        }
        if ($stockQty < 0) {
            setFlash('error', 'Stok gudang tidak boleh bernilai negatif.');
            redirectPage('products');
        }

        // Cek duplikasi kode SKU
        $stmtDup = mysqli_prepare($conn, 'SELECT id FROM products WHERE sku = ? AND id != ? LIMIT 1');
        mysqli_stmt_bind_param($stmtDup, 'si', $sku, $id);
        mysqli_stmt_execute($stmtDup);
        $isDuplicate = mysqli_fetch_assoc(mysqli_stmt_get_result($stmtDup)) !== null;
        mysqli_stmt_close($stmtDup);

        if ($isDuplicate) {
            setFlash('error', "Kode SKU '{$sku}' sudah terdaftar pada komoditas lain.");
            redirectPage('products');
        }

        $descParam = $description !== '' ? $description : null;

        if ($id > 0) {
            $stmt = mysqli_prepare(
                $conn,
                'UPDATE products
                SET sku = ?, name = ?, category = ?, unit = ?, benchmark_price = ?, stock_qty = ?, description = ?
                WHERE id = ?'
            );
            mysqli_stmt_bind_param($stmt, 'ssssdisi', $sku, $name, $category, $unit, $benchmarkPrice, $stockQty, $descParam, $id);
            mysqli_stmt_execute($stmt);
            mysqli_stmt_close($stmt);

            setFlash('success', "Komoditas '{$name}' berhasil diperbarui.");
        } else {
            $stmt = mysqli_prepare(
                $conn,
                'INSERT INTO products (sku, name, category, unit, benchmark_price, stock_qty, description)
                 VALUES (?, ?, ?, ?, ?, ?, ?)'
            );
            mysqli_stmt_bind_param($stmt, 'ssssdis', $sku, $name, $category, $unit, $benchmarkPrice, $stockQty, $descParam);
            mysqli_stmt_execute($stmt);
            mysqli_stmt_close($stmt);

            setFlash('success', "Komoditas '{$name}' berhasil ditambahkan.");
        }

        redirectPage('products');
    }

    if ($action === 'delete') {
        $id   = (int) ($_POST['id'] ?? 0);
        $stmt = mysqli_prepare($conn, 'DELETE FROM products WHERE id = ?');
        mysqli_stmt_bind_param($stmt, 'i', $id);
        mysqli_stmt_execute($stmt);
        $affected = mysqli_stmt_affected_rows($stmt);
        mysqli_stmt_close($stmt);

        setFlash(
            $affected > 0 ? 'success' : 'error',
            $affected > 0 ? 'Komoditas berhasil dihapus.' : 'Data komoditas tidak ditemukan.'
        );
        redirectPage('products');
    }
}

// Ambil Data Edit (Khusus Admin jika ada ?edit=ID)
$editProduct = null;
if ($isAdm && isset($_GET['edit'])) {
    $editId = (int) $_GET['edit'];
    $stmt   = mysqli_prepare($conn, 'SELECT * FROM products WHERE id = ? LIMIT 1');
    mysqli_stmt_bind_param($stmt, 'i', $editId);
    mysqli_stmt_execute($stmt);
    $editProduct = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
    mysqli_stmt_close($stmt);
}

// Filter & Pencarian
$keyword        = trim($_GET['q'] ?? '');
$filterCategory = trim($_GET['category'] ?? '');
$filterStock    = $_GET['stock'] ?? '';

$whereClauses = [];
$bindTypes    = '';
$bindParams   = [];

if ($keyword !== '') {
    $whereClauses[] = '(sku LIKE ? OR name LIKE ? OR description LIKE ?)';
    $bindTypes     .= 'sss';
    $like           = "%{$keyword}%";
    array_push($bindParams, $like, $like, $like);
}
if ($filterCategory !== '') {
    $whereClauses[] = 'category = ?';
    $bindTypes     .= 's';
    $bindParams[]   = $filterCategory;
}
if ($filterStock === 'low') {
    $whereClauses[] = 'stock_qty < 400';
} elseif ($filterStock === 'safe') {
    $whereClauses[] = 'stock_qty >= 400';
}

$whereSql = !empty($whereClauses) ? 'WHERE ' . implode(' AND ', $whereClauses) : '';
$stmtList = mysqli_prepare($conn, "SELECT * FROM products {$whereSql} ORDER BY stock_qty ASC, name ASC");
if ($bindTypes !== '') {
    mysqli_stmt_bind_param($stmtList, $bindTypes, ...$bindParams);
}
mysqli_stmt_execute($stmtList);
$products = mysqli_fetch_all(mysqli_stmt_get_result($stmtList), MYSQLI_ASSOC);
mysqli_stmt_close($stmtList);

// Ringkasan Stok & Daftar Kategori
$summary = mysqli_fetch_assoc(mysqli_query(
    $conn,
    "SELECT
        COUNT(*) AS total_item,
        COALESCE(SUM(CASE WHEN stock_qty < 400 THEN 1 ELSE 0 END), 0) AS low_stock
    FROM products"
)) ?: ['total_item' => 0, 'low_stock' => 0];

$categories = $defaultCategories;
$resCats    = mysqli_query($conn, 'SELECT DISTINCT category FROM products ORDER BY category ASC');
while ($c = mysqli_fetch_assoc($resCats)) {
    if (!in_array($c['category'], $categories, true)) {
        $categories[] = $c['category'];
    }
}
?>

<!-- ==================== TAMPILAN HTML ==================== -->
<section>
    <header>
        <h1>Komoditas &amp; Patokan Harga Beli Trading</h1>
        <p>
            Total Komoditas: <strong><?= (int) $summary['total_item'] ?></strong> |
            Stok Menipis (&lt; 400): <strong><?= (int) $summary['low_stock'] ?></strong>
        </p>
        <?php if (!$isAdm): ?>
            <p><em>Acuan harga beli maksimal saat melakukan negosiasi ke mitra supplier (Mode Baca).</em></p>
        <?php endif; ?>
    </header>

    <?php if ($flash = getFlash()): ?>
        <div role="alert">
            <strong><?= e(ucfirst($flash['type'])) ?>:</strong> <?= e($flash['message']) ?>
        </div>
    <?php endif; ?>

    <?php if ($isAdm): ?>
        <hr>
        <section>
            <h2><?= $editProduct ? 'Edit Komoditas (' . e($editProduct['sku']) . ')' : 'Tambah Komoditas &amp; Patokan Baru' ?></h2>
            <form method="POST" action="index.php?page=products">
                <input type="hidden" name="action" value="save">
                <input type="hidden" name="id" value="<?= (int) ($editProduct['id'] ?? 0) ?>">

                <fieldset>
                    <legend>Informasi Komoditas</legend>

                    <p>
                        <label for="sku">Kode SKU *</label><br>
                        <input type="text" id="sku" name="sku" required placeholder="BRS-006"
                            value="<?= e($editProduct['sku'] ?? '') ?>">
                    </p>

                    <p>
                        <label for="name">Nama Komoditas *</label><br>
                        <input type="text" id="name" name="name" required placeholder="Beras Premium Karung 5 kg"
                            value="<?= e($editProduct['name'] ?? '') ?>">
                    </p>

                    <p>
                        <label for="category">Kategori *</label><br>
                        <select id="category" name="category" required>
                            <?php foreach ($categories as $cat): ?>
                                <option value="<?= e($cat) ?>"
                                    <?= ($editProduct['category'] ?? '') === $cat ? 'selected' : '' ?>>
                                    <?= e($cat) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </p>

                    <p>
                        <label for="unit">Satuan Beli *</label><br>
                        <select id="unit" name="unit" required>
                            <?php
                            $currentUnit = $editProduct['unit'] ?? 'Karung';
                            $unitOptions = in_array($currentUnit, $defaultUnits, true)
                                ? $defaultUnits
                                : array_merge([$currentUnit], $defaultUnits);
                            ?>
                            <?php foreach ($unitOptions as $unit): ?>
                                <option value="<?= e($unit) ?>" <?= $currentUnit === $unit ? 'selected' : '' ?>>
                                    <?= e($unit) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </p>

                    <p>
                        <label for="benchmark_price">Patokan Harga Beli Maksimal (Rp) *</label><br>
                        <input type="number" id="benchmark_price" name="benchmark_price" required min="1" step="100"
                            value="<?= e((string) ($editProduct['benchmark_price'] ?? '')) ?>">
                    </p>

                    <p>
                        <label for="stock_qty">Stok Gudang Saat Ini *</label><br>
                        <input type="number" id="stock_qty" name="stock_qty" required min="0"
                            value="<?= e((string) ($editProduct['stock_qty'] ?? 0)) ?>">
                    </p>

                    <p>
                        <label for="description">Keterangan / Spesifikasi Patokan</label><br>
                        <textarea id="description" name="description" rows="2"
                                placeholder="Patokan harga beli maksimal gudang utama..."><?= e($editProduct['description'] ?? '') ?></textarea>
                    </p>

                    <p>
                        <button type="submit"><?= $editProduct ? 'Simpan Perubahan' : 'Tambah Komoditas' ?></button>
                        <?php if ($editProduct): ?>
                            <a href="index.php?page=products">Batal Edit</a>
                        <?php endif; ?>
                    </p>
                </fieldset>
            </form>
        </section>
    <?php endif; ?>

    <hr>

    <!-- Filter & Tabel Daftar Komoditas -->
    <section>
        <h2>Daftar Komoditas</h2>
        <form method="GET" action="index.php">
            <input type="hidden" name="page" value="products">

            <label for="filter_q">Cari:</label>
            <input type="text" id="filter_q" name="q" placeholder="SKU, nama, keterangan..."
                value="<?= e($keyword) ?>">

            <label for="filter_category">Kategori:</label>
            <select id="filter_category" name="category">
                <option value="">Semua Kategori</option>
                <?php foreach ($categories as $cat): ?>
                    <option value="<?= e($cat) ?>" <?= $filterCategory === $cat ? 'selected' : '' ?>>
                        <?= e($cat) ?>
                    </option>
                <?php endforeach; ?>
            </select>

            <label for="filter_stock">Kondisi Stok:</label>
            <select id="filter_stock" name="stock">
                <option value="">Semua Kondisi</option>
                <option value="low" <?= $filterStock === 'low' ? 'selected' : '' ?>>Stok Menipis (&lt; 400)</option>
                <option value="safe" <?= $filterStock === 'safe' ? 'selected' : '' ?>>Stok Aman (&ge; 400)</option>
            </select>

            <button type="submit">Filter</button>
            <a href="index.php?page=products">Reset</a>
        </form>

        <br>

        <table border="1" cellpadding="6" cellspacing="0">
            <thead>
                <tr>
                    <th>SKU</th>
                    <th>Nama Komoditas</th>
                    <th>Kategori</th>
                    <th>Satuan</th>
                    <th>Patokan Harga Beli Maks</th>
                    <th>Stok Gudang</th>
                    <th>Status Stok</th>
                    <th>Keterangan</th>
                    <?php if ($isAdm): ?>
                        <th>Aksi</th>
                    <?php endif; ?>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($products)): ?>
                    <tr>
                        <td colspan="<?= $isAdm ? 9 : 8 ?>">Tidak ada data komoditas yang sesuai.</td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($products as $prod): ?>
                        <?php $isLow = (int) $prod['stock_qty'] < 400; ?>
                        <tr>
                            <td><?= e($prod['sku']) ?></td>
                            <td><strong><?= e($prod['name']) ?></strong></td>
                            <td><?= e($prod['category']) ?></td>
                            <td><?= e($prod['unit']) ?></td>
                            <td><strong><?= e(formatRupiah($prod['benchmark_price'])) ?></strong></td>
                            <td><?= (int) $prod['stock_qty'] ?></td>
                            <td><?= $isLow ? 'Butuh Restock' : 'Stok Aman' ?></td>
                            <td><?= e($prod['description'] ?: '-') ?></td>
                            <?php if ($isAdm): ?>
                                <td>
                                    <a href="index.php?page=products&amp;edit=<?= (int) $prod['id'] ?>">Edit</a>
                                    <form method="POST" action="index.php?page=products"
                                        onsubmit="return confirm('Yakin ingin menghapus komoditas <?= e($prod['name']) ?>?');">
                                        <input type="hidden" name="action" value="delete">
                                        <input type="hidden" name="id" value="<?= (int) $prod['id'] ?>">
                                        <button type="submit">Hapus</button>
                                    </form>
                                </td>
                            <?php endif; ?>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </section>
</section>