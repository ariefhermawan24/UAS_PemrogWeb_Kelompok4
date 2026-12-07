<?php
/**
 * @var mysqli $conn
 * @var string $userRole
 */

$isAdm = isAdmin($userRole);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!$isAdm) {
        setFlash('error', 'Hanya Admin yang dapat mengelola katalog komoditas.');
        redirectPage('products');
    }

    $act = $_POST['action'] ?? '';

    if ($act === 'create' || $act === 'update') {
        $id             = (int) ($_POST['id'] ?? 0);
        $sku            = strtoupper(trim((string) ($_POST['sku'] ?? '')));
        $name           = trim((string) ($_POST['name'] ?? ''));
        $category       = trim((string) ($_POST['category'] ?? ''));
        $unit           = trim((string) ($_POST['unit'] ?? 'Pcs'));
        $benchmarkPrice = (float) ($_POST['benchmark_price'] ?? 0);
        $stockQty       = (int) ($_POST['stock_qty'] ?? 0);
        $description    = trim((string) ($_POST['description'] ?? ''));

        if ($sku === '' || $name === '' || $category === '' || $unit === '') {
            setFlash('error', 'SKU, nama komoditas, kategori, dan satuan wajib diisi.');
            redirectPage('products');
        }

        if ($benchmarkPrice < 0 || $stockQty < 0) {
            setFlash('error', 'Harga acuan dan stok tidak boleh bernilai negatif.');
            redirectPage('products');
        }

        $descParam = $description !== '' ? $description : null;

        if ($act === 'create') {
            $stmt = mysqli_prepare(
                $conn,
                'INSERT INTO products (sku, name, category, unit, benchmark_price, stock_qty, description)
                 VALUES (?, ?, ?, ?, ?, ?, ?)'
            );
            if ($stmt) {
                mysqli_stmt_bind_param($stmt, 'ssssdis', $sku, $name, $category, $unit, $benchmarkPrice, $stockQty, $descParam);
                if (mysqli_stmt_execute($stmt)) {
                    setFlash('success', 'Komoditas baru berhasil ditambahkan ke katalog.');
                } else {
                    setFlash('error', 'Gagal menyimpan komoditas. Pastikan kode SKU unik.');
                }
                mysqli_stmt_close($stmt);
            }
        } elseif ($id > 0) {
            $stmt = mysqli_prepare(
                $conn,
                'UPDATE products
                 SET sku = ?, name = ?, category = ?, unit = ?, benchmark_price = ?, stock_qty = ?, description = ?
                 WHERE id = ?'
            );
            if ($stmt) {
                mysqli_stmt_bind_param($stmt, 'ssssdisi', $sku, $name, $category, $unit, $benchmarkPrice, $stockQty, $descParam, $id);
                if (mysqli_stmt_execute($stmt)) {
                    setFlash('success', 'Data komoditas berhasil diperbarui.');
                } else {
                    setFlash('error', 'Gagal memperbarui data komoditas.');
                }
                mysqli_stmt_close($stmt);
            }
        }

        redirectPage('products');
    }

    if ($act === 'delete') {
        $id = (int) ($_POST['id'] ?? 0);
        if ($id > 0) {
            $stmt = mysqli_prepare($conn, 'DELETE FROM products WHERE id = ?');
            if ($stmt) {
                mysqli_stmt_bind_param($stmt, 'i', $id);
                if (mysqli_stmt_execute($stmt)) {
                    setFlash('success', 'Komoditas berhasil dihapus dari katalog.');
                } else {
                    setFlash('error', 'Gagal menghapus komoditas.');
                }
                mysqli_stmt_close($stmt);
            }
        }
        redirectPage('products');
    }
}

$search         = trim((string) ($_GET['q'] ?? ''));
$selectedCat    = trim((string) ($_GET['cat'] ?? ''));
$stockFilter    = trim((string) ($_GET['stock'] ?? 'all'));

$categories = [];
$resCat = mysqli_query($conn, 'SELECT DISTINCT category FROM products ORDER BY category ASC');
if ($resCat) {
    while ($row = mysqli_fetch_assoc($resCat)) {
        if ($row['category'] !== '') {
            $categories[] = $row['category'];
        }
    }
    mysqli_free_result($resCat);
}

$where  = [];
$params = [];
$types  = '';

if ($search !== '') {
    $where[]  = '(sku LIKE ? OR name LIKE ? OR category LIKE ? OR description LIKE ?)';
    $like     = '%' . $search . '%';
    $params[] = $like;
    $params[] = $like;
    $params[] = $like;
    $params[] = $like;
    $types   .= 'ssss';
}

if ($selectedCat !== '') {
    $where[]  = 'category = ?';
    $params[] = $selectedCat;
    $types   .= 's';
}

if ($stockFilter === 'low') {
    $where[] = 'stock_qty < 400';
} elseif ($stockFilter === 'aman') {
    $where[] = 'stock_qty >= 400';
}

$sql = 'SELECT * FROM products';
if ($where !== []) {
    $sql .= ' WHERE ' . implode(' AND ', $where);
}
$sql .= ' ORDER BY category ASC, name ASC';

$products = [];
if ($types === '') {
    $res = mysqli_query($conn, $sql);
    if ($res) {
        while ($row = mysqli_fetch_assoc($res)) {
            $products[] = $row;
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
                $products[] = $row;
            }
        }
        mysqli_stmt_close($stmt);
    }
}
?>

<div class="card-head">
    <div>
        <div class="card-title">Katalog Komoditas &amp; Stok Gudang</div>
        <div class="card-subtitle">Daftar barang distribusi, harga acuan satuan, dan ketersediaan stok untuk warung &amp; instansi</div>
    </div>
    <?php if ($isAdm): ?>
        <button type="button" class="btn-primary btn-inline" onclick="openProductModal()">
            <i class="fa-solid fa-plus"></i> Tambah Komoditas
        </button>
    <?php endif; ?>
</div>

<form method="GET" action="index.php" class="module-toolbar">
    <input type="hidden" name="page" value="products">

    <div class="toolbar-filters">
        <div class="search-box">
            <i class="fa-solid fa-magnifying-glass"></i>
            <input type="text" name="q" value="<?= e($search) ?>" placeholder="Cari SKU, nama komoditas, atau kategori...">
        </div>

        <select name="cat" class="form-control" style="width: auto; min-width: 170px; padding: 8px 12px; font-size: 12.5px;" onchange="this.form.submit()">
            <option value="">Semua Kategori</option>
            <?php foreach ($categories as $cat): ?>
                <option value="<?= e($cat) ?>" <?= $selectedCat === $cat ? 'selected' : '' ?>><?= e($cat) ?></option>
            <?php endforeach; ?>
        </select>

        <button type="submit" name="stock" value="all" class="filter-pill <?= $stockFilter === 'all' ? 'active' : '' ?>">Semua Stok</button>
        <button type="submit" name="stock" value="low" class="filter-pill <?= $stockFilter === 'low' ? 'active' : '' ?>">Stok Menipis (&lt; 400)</button>
        <button type="submit" name="stock" value="aman" class="filter-pill <?= $stockFilter === 'aman' ? 'active' : '' ?>">Stok Aman</button>
    </div>

    <div class="action-row">
        <button type="submit" class="btn-ghost-sm"><i class="fa-solid fa-filter"></i> Terapkan</button>
        <?php if ($search !== '' || $selectedCat !== '' || $stockFilter !== 'all'): ?>
            <a href="index.php?page=products" class="btn-ghost-sm">Reset</a>
        <?php endif; ?>
    </div>
</form>

<div class="table-wrap">
    <table class="data-table">
        <thead>
            <tr>
                <th>SKU</th>
                <th>Komoditas</th>
                <th>Kategori</th>
                <th>Harga Acuan</th>
                <th>Stok Gudang</th>
                <?php if ($isAdm): ?>
                    <th style="text-align: right;">Aksi</th>
                <?php endif; ?>
            </tr>
        </thead>
        <tbody>
            <?php if ($products !== []): ?>
                <?php foreach ($products as $p): ?>
                    <?php $isLow = (int) $p['stock_qty'] < 400; ?>
                    <tr>
                        <td class="mono" style="font-weight: 600; color: var(--accent-secondary-text);"><?= e($p['sku']) ?></td>
                        <td>
                            <div style="font-weight: 600; color: var(--text-main);"><?= e($p['name']) ?></div>
                            <?php if (!empty($p['description'])): ?>
                                <div style="font-size: 11.5px; color: var(--text-muted);"><?= e($p['description']) ?></div>
                            <?php endif; ?>
                        </td>
                        <td><span class="badge badge-muted"><?= e($p['category']) ?></span></td>
                        <td class="mono" style="font-weight: 600;">
                            <?= formatRupiah($p['benchmark_price']) ?> <span style="font-weight: 400; color: var(--text-muted);">/ <?= e($p['unit']) ?></span>
                        </td>
                        <td>
                            <span class="badge <?= $isLow ? 'badge-amber' : 'badge-green' ?> mono">
                                <?= number_format((int) $p['stock_qty'], 0, ',', '.') ?> <?= e($p['unit']) ?>
                            </span>
                        </td>
                        <?php if ($isAdm): ?>
                            <td style="text-align: right;">
                                <div class="action-row" style="justify-content: flex-end;">
                                    <button type="button" class="btn-ghost-sm" onclick='editProductModal(<?= json_encode($p, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) ?>)'>
                                        <i class="fa-solid fa-pen"></i> Edit
                                    </button>
                                    <form method="POST" action="index.php?page=products" style="display: inline;" onsubmit="return confirm('Hapus komoditas ini dari katalog?');">
                                        <input type="hidden" name="action" value="delete">
                                        <input type="hidden" name="id" value="<?= (int) $p['id'] ?>">
                                        <button type="submit" class="btn-danger-sm">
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
                    <td colspan="<?= $isAdm ? 6 : 5 ?>" style="text-align: center; padding: 28px; color: var(--text-muted);">
                        Tidak ada data komoditas yang cocok dengan filter.
                    </td>
                </tr>
            <?php endif; ?>
        </tbody>
    </table>
</div>

<?php if ($isAdm): ?>
    <div id="productModal" class="modal-overlay" onclick="if (event.target === this) closeProductModal()">
        <div class="modal-box">
            <div class="modal-head">
                <div id="productModalTitle" class="modal-title">Tambah Komoditas</div>
                <button type="button" class="btn-ghost-sm" onclick="closeProductModal()"><i class="fa-solid fa-xmark"></i></button>
            </div>

            <form method="POST" action="index.php?page=products">
                <div class="modal-body">
                    <input type="hidden" name="action" id="prdAction" value="create">
                    <input type="hidden" name="id" id="prdId" value="">

                    <div class="form-grid-2">
                        <div class="form-group">
                            <label class="form-label" for="prdSku">Kode SKU</label>
                            <input type="text" name="sku" id="prdSku" class="form-control mono" placeholder="Contoh: BRS-009" required>
                        </div>
                        <div class="form-group">
                            <label class="form-label" for="prdUnit">Satuan</label>
                            <input type="text" name="unit" id="prdUnit" class="form-control" value="Pcs" placeholder="Karung, Dus, Pouch..." required>
                        </div>
                    </div>

                    <div class="form-group">
                        <label class="form-label" for="prdName">Nama Komoditas</label>
                        <input type="text" name="name" id="prdName" class="form-control" placeholder="Contoh: Beras Medium Karung 5 kg" required>
                    </div>

                    <div class="form-grid-2">
                        <div class="form-group">
                            <label class="form-label" for="prdCategory">Kategori</label>
                            <input type="text" name="category" id="prdCategory" class="form-control" list="categorySuggestions" placeholder="Contoh: Sembako" required>
                            <datalist id="categorySuggestions">
                                <?php foreach ($categories as $cat): ?>
                                    <option value="<?= e($cat) ?>"></option>
                                <?php endforeach; ?>
                            </datalist>
                        </div>
                        <div class="form-group">
                            <label class="form-label" for="prdPrice">Harga Acuan (Rp)</label>
                            <input type="number" step="0.01" min="0" name="benchmark_price" id="prdPrice" class="form-control mono" required>
                        </div>
                    </div>

                    <div class="form-group">
                        <label class="form-label" for="prdStock">Stok Gudang</label>
                        <input type="number" min="0" name="stock_qty" id="prdStock" class="form-control mono" value="0" required>
                    </div>

                    <div class="form-group">
                        <label class="form-label" for="prdDesc">Keterangan</label>
                        <textarea name="description" id="prdDesc" rows="2" class="form-control" placeholder="Catatan distribusi untuk warung atau instansi..."></textarea>
                    </div>
                </div>

                <div class="modal-foot">
                    <button type="button" class="btn-ghost-sm" onclick="closeProductModal()">Batal</button>
                    <button type="submit" class="btn-primary btn-inline" style="margin-top: 0;">Simpan Komoditas</button>
                </div>
            </form>
        </div>
    </div>

    <script>
        function openProductModal() {
            document.getElementById('productModalTitle').textContent = 'Tambah Komoditas';
            document.getElementById('prdAction').value = 'create';
            document.getElementById('prdId').value = '';
            document.getElementById('prdSku').value = '';
            document.getElementById('prdUnit').value = 'Pcs';
            document.getElementById('prdName').value = '';
            document.getElementById('prdCategory').value = '';
            document.getElementById('prdPrice').value = '';
            document.getElementById('prdStock').value = '0';
            document.getElementById('prdDesc').value = '';
            document.getElementById('productModal').classList.add('open');
        }

        function editProductModal(item) {
            document.getElementById('productModalTitle').textContent = 'Edit Komoditas';
            document.getElementById('prdAction').value = 'update';
            document.getElementById('prdId').value = item.id;
            document.getElementById('prdSku').value = item.sku;
            document.getElementById('prdUnit').value = item.unit;
            document.getElementById('prdName').value = item.name;
            document.getElementById('prdCategory').value = item.category;
            document.getElementById('prdPrice').value = item.benchmark_price;
            document.getElementById('prdStock').value = item.stock_qty;
            document.getElementById('prdDesc').value = item.description || '';
            document.getElementById('productModal').classList.add('open');
        }

        function closeProductModal() {
            document.getElementById('productModal').classList.remove('open');
        }
    </script>
<?php endif; ?>