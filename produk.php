<?php
include 'auth.php';
require_peran(['Admin', 'Manajer']);
include 'config/koneksi.php';

/* ==========================
   AMBIL LIST SUPPLIER (ke array supaya bisa dipakai ulang)
========================== */
$supplier_result = $koneksi->query("SELECT * FROM supplier ORDER BY nama_supplier ASC");
$suppliers = [];
while ($row = $supplier_result->fetch_assoc()) {
    $suppliers[] = $row;
}

/* ==========================
   HANDLER: TAMBAH PRODUK
========================== */
if (isset($_POST['tambah'])) {
    $nama_produk = trim($_POST['nama_produk']);
    $kategori = trim($_POST['kategori_produk']);
    $stok = intval($_POST['stok']);
    $harga_beli = floatval($_POST['harga_beli']);
    $harga_jual = floatval($_POST['harga_jual']);
    $id_supplier = intval($_POST['id_supplier']);

    if ($nama_produk == "" || $harga_beli <= 0 || $harga_jual <= 0) {
        $error = "Nama produk & harga tidak boleh kosong atau nol!";
    } else {
        $stmt = $koneksi->prepare("INSERT INTO produk (nama_produk, kategori_produk, stok, harga_beli, harga_jual, id_supplier) 
                                   VALUES (?, ?, ?, ?, ?, ?)");
        $stmt->bind_param("ssiddi", $nama_produk, $kategori, $stok, $harga_beli, $harga_jual, $id_supplier);

        if ($stmt->execute()) {
            header("Location: produk.php?pesan=ditambah");
            exit;
        } else {
            $error = "Gagal menambah produk: " . $stmt->error;
        }
        $stmt->close();
    }
}

/* ==========================
   HANDLER: UPDATE / EDIT PRODUK
========================== */
if (isset($_POST['update'])) {
    $id_produk = intval($_POST['id_produk']);
    $nama_produk = trim($_POST['nama_produk']);
    $kategori = trim($_POST['kategori_produk']);
    $stok = intval($_POST['stok']);
    $harga_beli = floatval($_POST['harga_beli']);
    $harga_jual = floatval($_POST['harga_jual']);
    $id_supplier = intval($_POST['id_supplier']);

    if ($nama_produk == "" || $harga_beli <= 0 || $harga_jual <= 0) {
        $error = "Nama produk & harga tidak boleh kosong atau nol!";
    } else {
        $stmt = $koneksi->prepare("UPDATE produk 
                                   SET nama_produk = ?, kategori_produk = ?, stok = ?, harga_beli = ?, harga_jual = ?, id_supplier = ?
                                   WHERE id_produk = ?");
        // tipe: s s i d d i i  -> "ssiddii"
        $stmt->bind_param("ssiddii", $nama_produk, $kategori, $stok, $harga_beli, $harga_jual, $id_supplier, $id_produk);

        if ($stmt->execute()) {
            header("Location: produk.php?pesan=diupdate");
            exit;
        } else {
            $error = "Gagal memperbarui produk: " . $stmt->error;
        }
        $stmt->close();
    }
}

/* ==========================
   HANDLER: HAPUS PRODUK (GET ?hapus=ID setelah konfirmasi modal)
========================== */
if (isset($_GET['hapus'])) {
    $id = intval($_GET['hapus']);

    // cek apakah produk sudah dipakai di transaksi
    $cek = $koneksi->prepare("SELECT COUNT(*) AS jml FROM transaksi_detail WHERE id_produk = ?");
    $cek->bind_param("i", $id);
    $cek->execute();
    $pakai = $cek->get_result()->fetch_assoc()['jml'];
    $cek->close();

    if ($pakai > 0) {
        $error = "Produk tidak bisa dihapus karena sudah ada di transaksi!";
    } else {
        $del = $koneksi->prepare("DELETE FROM produk WHERE id_produk = ?");
        $del->bind_param("i", $id);
        if ($del->execute()) {
            header("Location: produk.php?pesan=dihapus");
            exit;
        } else {
            $error = "Gagal menghapus produk: " . $del->error;
        }
        $del->close();
    }
}

/* ==========================
   AMBIL DATA PRODUK YANG DI-EDIT (jika ada)
========================== */
$edit_data = null;
if (isset($_GET['edit'])) {
    $id_edit = intval($_GET['edit']);
    $stmt = $koneksi->prepare("SELECT * FROM produk WHERE id_produk = ?");
    $stmt->bind_param("i", $id_edit);
    $stmt->execute();
    $res = $stmt->get_result();
    if ($res && $res->num_rows > 0) {
        $edit_data = $res->fetch_assoc();
    } else {
        $error = "Data produk yang ingin diedit tidak ditemukan.";
    }
    $stmt->close();
}

/* ==========================
   SEARCH & PAGINATION SETUP
   GET param: q, page
========================== */
$q = isset($_GET['q']) ? trim($_GET['q']) : '';
$page = isset($_GET['page']) ? max(1, intval($_GET['page'])) : 1;
$per_page = 10;
$offset = ($page - 1) * $per_page;

if ($q !== '') {
    $pattern = "%{$q}%";
    // total count with join
    $stmtCount = $koneksi->prepare("
        SELECT COUNT(*) AS total 
        FROM produk p
        LEFT JOIN supplier s ON p.id_supplier = s.id_supplier
        WHERE p.nama_produk LIKE ? OR p.kategori_produk LIKE ? OR s.nama_supplier LIKE ?
    ");
    $stmtCount->bind_param("sss", $pattern, $pattern, $pattern);
    $stmtCount->execute();
    $total = $stmtCount->get_result()->fetch_assoc()['total'];
    $stmtCount->close();

    // fetch page
    $stmt = $koneksi->prepare("
        SELECT p.*, s.nama_supplier 
        FROM produk p
        LEFT JOIN supplier s ON p.id_supplier = s.id_supplier
        WHERE p.nama_produk LIKE ? OR p.kategori_produk LIKE ? OR s.nama_supplier LIKE ?
        ORDER BY p.id_produk DESC
        LIMIT ?, ?
    ");
    $stmt->bind_param("sssii", $pattern, $pattern, $pattern, $offset, $per_page);
    $stmt->execute();
    $produk = $stmt->get_result();
} else {
    // total count
    $resCount = $koneksi->query("SELECT COUNT(*) AS total FROM produk");
    $total = $resCount->fetch_assoc()['total'];

    // fetch page
    $stmt = $koneksi->prepare("
        SELECT p.*, s.nama_supplier 
        FROM produk p
        LEFT JOIN supplier s ON p.id_supplier = s.id_supplier
        ORDER BY p.id_produk DESC
        LIMIT ?, ?
    ");
    $stmt->bind_param("ii", $offset, $per_page);
    $stmt->execute();
    $produk = $stmt->get_result();
}

// total pages
$total_pages = ($total > 0) ? ceil($total / $per_page) : 1;

/* ==========================
   UTILS: build page url preserving q
========================== */
function build_page_url($page_num) {
    $params = [];
    if (isset($_GET['q']) && trim($_GET['q']) !== '') $params['q'] = trim($_GET['q']);
    $params['page'] = $page_num;
    return 'produk.php?' . http_build_query($params);
}
?>
<!DOCTYPE html>
<html>
<head>
    <meta charset="utf-8">
    <title>Kelola Produk</title>
    <meta name="viewport" content="width=device-width,initial-scale=1">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css">
    <style>
    /* BACKGROUND: Animated Gradient (shared theme with supplier) */
:root {
  --g1: #7bd389;
  --g2: #4fc3f7;
  --g3: #8e6cff;
  --glass: rgba(255,255,255,0.92);
}

body {
  min-height: 100vh;
  margin: 0;
  background: linear-gradient(120deg, var(--g1), var(--g2), var(--g3));
  background-size: 300% 300%;
  animation: gradientShift 12s ease infinite;
  color: #0b2030;
}

@keyframes gradientShift {
  0% { background-position: 0% 50%; }
  50% { background-position: 100% 50%; }
  100% { background-position: 0% 50%; }
}

/* center page wrapper so container appears middle-screen */
.page-wrapper {
    min-height: 100vh;
    display: flex;
    justify-content: center;
    align-items: center;
    padding-top: 24px;
    padding-bottom: 24px;
}

/* container modern (glass card) + fade-in */
.container-modern {
  background: var(--glass);
  border-radius: 18px;
  padding: 30px;
  box-shadow: 0 25px 60px rgba(0,0,0,0.12);
  backdrop-filter: blur(8px);
  max-width: 1500px;
  width: 100%;
  opacity: 0;
  transform: translateY(18px) scale(0.995);
  animation: fadeInUp 700ms cubic-bezier(.2,.9,.2,1) forwards;
  animation-delay: 120ms;
}

@keyframes fadeInUp {
  to { opacity: 1; transform: translateY(0) scale(1); }
}

/* modern page title with icon + shimmer */
.page-title {
    display: flex;
    align-items: center;
    gap: 12px;
    font-size: 34px;
    font-weight: 800;
    letter-spacing: 1px;
    margin: 0 0 8px 0;
    text-shadow: 0px 3px 12px rgba(0,0,0,0.08);
    background: linear-gradient(90deg, #2ecc71 10%, #27ae60 45%, #3498db 85%);
    background-clip: text;
    -webkit-text-fill-color: transparent;
    background-size: 200% 100%;
    animation: titleShimmer 4s linear infinite;
    transform: translateY(-2px);
}

/* small subtitle under title */
.page-subtitle {
    color: rgba(11,32,48,0.8);
    margin-bottom: 18px;
    font-size: 14px;
}

/* title icon circle */
.title-icon {
  width:56px;
  height:56px;
  border-radius:12px;
  background-image: url('img/tb.jpg');
  background-size: 100px 100px; /* ukuran gambar di dalam kotak */
  background-repeat: no-repeat;
  background-position: center;
  background-color: rgba(255,255,255,0.06);
}

/* shimmer animation moves background gradient */
@keyframes titleShimmer {
  0% { background-position: 0% 50%; }
  50% { background-position: 100% 50%; }
  100% { background-position: 0% 50%; }
}

/* BUTTONS (shared) */
.btn-green {
    display: inline-flex;
    align-items: center;
    gap: 6px;
    background: linear-gradient(90deg, #2ecc71, #27ae60);
    color: #fff !important;
    font-weight: 600;
    padding: 8px 16px;
    border-radius: 8px;
    border: none;
    cursor: pointer;
    transition: 0.25s ease-in-out;
    box-shadow: 0 2px 8px rgba(0, 0, 0, 0.15);
    text-decoration: none !important;
}
.btn-green:hover {
    background: linear-gradient(90deg, #27ae60, #1e8449);
    transform: translateY(-2px);
    box-shadow: 0 4px 14px rgba(39, 174, 96, 0.45);
}

.btn-blue {
    background: linear-gradient(90deg, #3498db, #2980b9);
    color: #fff !important;
    font-weight: 600;
    padding: 6px 14px;
    border-radius: 8px;
    border: none;
    display: inline-flex;
    align-items: center;
    transition: .25s;
    text-decoration: none !important;
}
.btn-blue:hover {
    background: linear-gradient(90deg, #2980b9, #1f6390);
    transform: translateY(-2px);
    box-shadow: 0 3px 10px rgba(52, 152, 219, 0.45);
}

.btn-red {
    background: linear-gradient(90deg, #e74c3c, #c0392b);
    color: #fff !important;
    padding: 6px 14px;
    border-radius: 8px;
    font-weight: 600;
    border: none;
    display: inline-flex;
    align-items: center;
    transition: .25s;
    text-decoration: none !important;
}
.btn-red:hover {
    background: linear-gradient(90deg, #c0392b, #922b21);
    transform: translateY(-2px);
    box-shadow: 0 3px 10px rgba(231, 76, 60, 0.45);
}

.btn-grey {
    background: #bdc3c7;
    color: #2c3e50 !important;
    padding: 8px 16px;
    border-radius: 8px;
    font-weight: 600;
    text-decoration: none !important;
    transition: .25s;
    border: none;
}
.btn-grey:hover {
    background: #95a5a6;
    color: #fff !important;
    transform: translateY(-2px);
    box-shadow: 0 3px 10px rgba(149, 165, 166, 0.45);
}

/* BACK TO DASHBOARD – HIJAU CANTIK */
.back-dashboard {
    display: inline-flex;
    align-items: center;
    gap: 6px;
    background: linear-gradient(90deg, #2ecc71, #27ae60);
    color: #fff !important;
    font-weight: 600;
    padding: 8px 16px;
    border-radius: 8px;
    text-decoration: none;
    transition: 0.25s ease-in-out;
    box-shadow: 0 2px 8px rgba(0, 0, 0, 0.15);
}
.back-dashboard:hover {
    background: linear-gradient(90deg, #27ae60, #1e8449);
    transform: translateY(-2px);
    box-shadow: 0 4px 14px rgba(39, 174, 96, 0.45);
    color: #fff !important;
}

/* styling tabel supaya rapi */
.table thead th {
    background: #f8f9fa;
}
.table tbody td { vertical-align: middle; }

/* search box */
.search-box { display:flex; gap:8px; margin-bottom:12px; }
.search-box .form-control { max-width:360px; }

/* pagination style minor */
.pagination .page-link { border-radius: 8px; }

/* responsive tweaks */
@media (max-width: 900px) {
  .container-modern { padding: 20px; }
  .page-title { font-size: 26px; }
  .search-box { flex-wrap: wrap; gap:6px; }
}
    </style>
</head>

<body>
<div class="page-wrapper">
  <div class="container-modern">

    <div style="display:flex; align-items:center; justify-content:space-between; gap:16px; flex-wrap:wrap;">
      <div>
        <div class="page-title">
          <span class="title-icon" aria-hidden="true">
            <!-- icon produk -->
            <svg width="20" height="20" viewBox="0 0 24 24" fill="none" xmlns="http://www.w3.org/2000/svg" aria-hidden="true">
              <path d="M3 7.5L12 3l9 4.5v6a2 2 0 0 1-2 2h-14a2 2 0 0 1-2-2v-6z" fill="rgba(255,255,255,0.85)"/>
              <path d="M12 13.5a3 3 0 1 0 0-6 3 3 0 0 0 0 6z" fill="rgba(0,0,0,0.12)"/>
            </svg>
          </span>
          <span>Kelola Produk</span>
        </div>
      </div>

      <div style="margin-left:auto;">
        <a href="index.php" class="back-dashboard"><i>←</i>Dashboard</a>
      </div>
    </div>

    <!-- PESAN -->
    <?php if (!empty($_GET['pesan'])): ?>
        <div class="alert alert-success mt-3">
            <?php 
                if ($_GET['pesan'] == "ditambah") echo "Produk berhasil ditambah!";
                if ($_GET['pesan'] == "dihapus") echo "Produk berhasil dihapus!";
                if ($_GET['pesan'] == "diupdate") echo "Produk berhasil diperbarui!";
            ?>
        </div>
    <?php endif; ?>

    <?php if (!empty($error)): ?>
        <div class="alert alert-danger"><?= htmlspecialchars($error) ?></div>
    <?php endif; ?>

    <div class="row mt-3">

        <!-- LIST PRODUK -->
        <div class="col-md-8">
            <div class="d-flex justify-content-between align-items-center mb-2">
                <h4 class="mb-0">Daftar Produk</h4>
                <form method="get" class="search-box ms-auto">
                    <input type="text" name="q" value="<?= htmlspecialchars($q) ?>" class="form-control form-control-sm" placeholder="Cari nama, kategori, atau supplier...">
                    <button class="btn btn-sm btn-outline-secondary" type="submit">Cari</button>
                    <?php if ($q !== ''): ?>
                        <a href="produk.php" class="btn btn-sm btn-secondary">Reset</a>
                    <?php endif; ?>
                </form>
            </div>

            <div class="mb-2 text-muted small">
                Menampilkan <?= min($per_page, max(0, $total - $offset)) ?> item pada halaman <?= $page ?> — total <?= $total ?> hasil.
            </div>

            <table class="table table-bordered table-striped">
                <thead>
                    <tr>
                        <th>Nama</th>
                        <th>Kategori</th>
                        <th>Stok</th>
                        <th>Harga Jual</th>
                        <th>Supplier</th>
                        <th>Aksi</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if ($produk && $produk->num_rows > 0): ?>
                        <?php while ($p = $produk->fetch_assoc()): ?>
                        <tr>
                            <td><?= htmlspecialchars($p['nama_produk']) ?></td>
                            <td><?= htmlspecialchars($p['kategori_produk']) ?></td>
                            <td><?= $p['stok'] ?></td>
                            <td>Rp <?= number_format($p['harga_jual'], 0, ',', '.') ?></td>
                            <td><?= htmlspecialchars($p['nama_supplier']) ?></td>
                            <td>
                                <a class="btn-blue" href="produk.php?edit=<?= $p['id_produk'] ?>">Edit</a>

                                <!-- tombol hapus sekarang memicu modal konfirmasi -->
                                <button class="btn-red btn-delete"
                                    data-id="<?= $p['id_produk'] ?>" data-nama="<?= htmlspecialchars($p['nama_produk'], ENT_QUOTES) ?>">
                                     Hapus
                                </button>

                            </td>
                        </tr>
                        <?php endwhile; ?>
                    <?php else: ?>
                        <tr><td colspan="6" class="text-center text-muted">Tidak ada data produk.</td></tr>
                    <?php endif; ?>
                </tbody>
            </table>

            <!-- PAGINATION -->
            <nav aria-label="Page navigation example">
              <ul class="pagination">
                <!-- Prev -->
                <li class="page-item <?= ($page <= 1) ? 'disabled' : '' ?>">
                  <a class="page-link" href="<?= ($page <= 1) ? '#' : build_page_url($page - 1) ?>">Sebelumnya</a>
                </li>

                <?php
                $start = max(1, $page - 3);
                $end = min($total_pages, $page + 3);
                if ($start > 1) {
                    echo '<li class="page-item"><a class="page-link" href="'.build_page_url(1).'">1</a></li>';
                    if ($start > 2) echo '<li class="page-item disabled"><span class="page-link">…</span></li>';
                }
                for ($i = $start; $i <= $end; $i++):
                ?>
                    <li class="page-item <?= ($i == $page) ? 'active' : '' ?>"><a class="page-link" href="<?= build_page_url($i) ?>"><?= $i ?></a></li>
                <?php endfor;
                if ($end < $total_pages) {
                    if ($end < $total_pages - 1) echo '<li class="page-item disabled"><span class="page-link">…</span></li>';
                    echo '<li class="page-item"><a class="page-link" href="'.build_page_url($total_pages).'">'.$total_pages.'</a></li>';
                }
                ?>

                <!-- Next -->
                <li class="page-item <?= ($page >= $total_pages) ? 'disabled' : '' ?>">
                  <a class="page-link" href="<?= ($page >= $total_pages) ? '#' : build_page_url($page + 1) ?>">Berikutnya</a>
                </li>
              </ul>
            </nav>

        </div>

        <!-- FORM TAMBAH / EDIT PRODUK -->
        <div class="col-md-4">
            <?php if ($edit_data): ?>
                <h4>Edit Produk</h4>
                <form method="POST" id="form-edit">
                    <input type="hidden" name="id_produk" value="<?= intval($edit_data['id_produk']) ?>">
                    <div class="mb-2">
                        <label class="form-label">Nama Produk</label>
                        <input type="text" name="nama_produk" class="form-control" required value="<?= htmlspecialchars($edit_data['nama_produk']) ?>">
                    </div>

                    <div class="mb-2">
                        <label class="form-label">Kategori</label>
                        <input type="text" name="kategori_produk" class="form-control" value="<?= htmlspecialchars($edit_data['kategori_produk']) ?>">
                    </div>

                    <div class="mb-2">
                        <label class="form-label">Stok</label>
                        <input type="number" name="stok" class="form-control" min="0" value="<?= intval($edit_data['stok']) ?>">
                    </div>

                    <div class="mb-2">
                        <label class="form-label">Harga Beli</label>
                        <input type="number" step="0.01" name="harga_beli" id="harga_beli_edit" class="form-control" min="0" required value="<?= htmlspecialchars($edit_data['harga_beli']) ?>">
                        <span class="text-muted harga-preview" id="preview_harga_beli_edit">Rp <?= number_format($edit_data['harga_beli'],0,',','.') ?></span>
                    </div>

                    <div class="mb-2">
                        <label class="form-label">Harga Jual</label>
                        <input type="number" step="0.01" name="harga_jual" id="harga_jual_edit" class="form-control" min="0" required value="<?= htmlspecialchars($edit_data['harga_jual']) ?>">
                        <span class="text-muted harga-preview" id="preview_harga_jual_edit">Rp <?= number_format($edit_data['harga_jual'],0,',','.') ?></span>
                    </div>

                    <div class="mb-2">
                        <label class="form-label">Supplier</label>
                        <select name="id_supplier" class="form-select" required>
                            <option value="">-- Pilih Supplier --</option>
                            <?php foreach ($suppliers as $s): ?>
                                <option value="<?= $s['id_supplier'] ?>" <?= ($s['id_supplier'] == $edit_data['id_supplier']) ? 'selected' : '' ?>>
                                    <?= htmlspecialchars($s['nama_supplier']) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <button class="btn-green mt-2" name="update">Simpan Perubahan</button>
                    <a href="produk.php" class="btn-grey mt-2">Batal</a>
                </form>
            <?php else: ?>
                <h4>Tambah Produk</h4>
                <form method="POST" id="form-tambah">
                    <div class="mb-2">
                        <label class="form-label">Nama Produk</label>
                        <input type="text" name="nama_produk" class="form-control" required>
                    </div>

                    <div class="mb-2">
                        <label class="form-label">Kategori</label>
                        <input type="text" name="kategori_produk" class="form-control">
                    </div>

                    <div class="mb-2">
                        <label class="form-label">Stok</label>
                        <input type="number" name="stok" class="form-control" min="0" value="0">
                    </div>

                    <div class="mb-2">
                        <label class="form-label">Harga Beli</label>
                        <input type="number" step="0.01" name="harga_beli" id="harga_beli_add" class="form-control" min="0" required>
                        <span class="text-muted harga-preview" id="preview_harga_beli_add">Rp 0</span>
                    </div>

                    <div class="mb-2">
                        <label class="form-label">Harga Jual</label>
                        <input type="number" step="0.01" name="harga_jual" id="harga_jual_add" class="form-control" min="0" required>
                        <span class="text-muted harga-preview" id="preview_harga_jual_add">Rp 0</span>
                    </div>

                    <div class="mb-2">
                        <label class="form-label">Supplier</label>
                        <select name="id_supplier" class="form-select" required>
                            <option value="">-- Pilih Supplier --</option>
                            <?php foreach ($suppliers as $s): ?>
                                <option value="<?= $s['id_supplier'] ?>"><?= htmlspecialchars($s['nama_supplier']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <button class="btn-green mt-2" name="tambah">Tambah Produk</button>
                </form>
            <?php endif; ?>
        </div>

    </div><!-- end row -->

  </div> <!-- end container-modern -->
</div> <!-- end page-wrapper -->

<!-- Modal konfirmasi hapus -->
<div class="modal fade" id="deleteModal" tabindex="-1" aria-labelledby="deleteModalLabel" aria-hidden="true">
  <div class="modal-dialog">
    <div class="modal-content">
      <div class="modal-header">
        <h1 class="modal-title fs-5" id="deleteModalLabel">Konfirmasi Hapus</h1>
        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
      </div>
      <div class="modal-body">
        <p id="deleteModalBody">Yakin ingin menghapus produk ini?</p>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn-grey" data-bs-dismiss="modal">Batal</button>
        <!-- tombol ini akan diarahkan ke produk.php?hapus=ID -->
        <a href="#" class="btn-red" id="confirmDeleteBtn">Hapus</a>
      </div>
    </div>
  </div>
</div>

<!-- Bootstrap JS (bundle includes Popper) -->
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>

<!-- Inline JS: hapus modal + preview harga Rupiah realtime -->
<script>
(function(){
    // helper: format ke Rupiah tanpa decimal (sesuai tampilan)
    function formatRupiahNumber(n) {
        if (!isFinite(n)) return 'Rp 0';
        // bulatkan ke 0 decimal untuk tampilan harga (kamu bisa sesuaikan)
        return new Intl.NumberFormat('id-ID', { maximumFractionDigits: 0 }).format(Math.round(n));
    }

    // ---------- Preview harga untuk form tambah ----------
    var hbAdd = document.getElementById('harga_beli_add');
    var hjAdd = document.getElementById('harga_jual_add');
    var phbAdd = document.getElementById('preview_harga_beli_add');
    var phjAdd = document.getElementById('preview_harga_jual_add');

    if (hbAdd) {
        hbAdd.addEventListener('input', function(){
            var val = parseFloat(this.value);
            phbAdd.textContent = 'Rp ' + (isNaN(val) ? '0' : formatRupiahNumber(val));
        });
    }
    if (hjAdd) {
        hjAdd.addEventListener('input', function(){
            var val = parseFloat(this.value);
            phjAdd.textContent = 'Rp ' + (isNaN(val) ? '0' : formatRupiahNumber(val));
        });
    }

    // ---------- Preview harga untuk form edit ----------
    var hbEdit = document.getElementById('harga_beli_edit');
    var hjEdit = document.getElementById('harga_jual_edit');
    var phbEdit = document.getElementById('preview_harga_beli_edit');
    var phjEdit = document.getElementById('preview_harga_jual_edit');

    if (hbEdit) {
        hbEdit.addEventListener('input', function(){
            var val = parseFloat(this.value);
            phbEdit.textContent = 'Rp ' + (isNaN(val) ? '0' : formatRupiahNumber(val));
        });
    }
    if (hjEdit) {
        hjEdit.addEventListener('input', function(){
            var val = parseFloat(this.value);
            phjEdit.textContent = 'Rp ' + (isNaN(val) ? '0' : formatRupiahNumber(val));
        });
    }

    // ---------- Modal konfirmasi hapus ----------
    var deleteModalEl = document.getElementById('deleteModal');
    var deleteModal = new bootstrap.Modal(deleteModalEl);
    var confirmBtn = document.getElementById('confirmDeleteBtn');
    var deleteModalBody = document.getElementById('deleteModalBody');

    // attach event to all delete buttons
    document.querySelectorAll('.btn-delete').forEach(function(btn){
        btn.addEventListener('click', function(){
            var id = this.getAttribute('data-id');
            var nama = this.getAttribute('data-nama') || 'produk ini';
            // isi teks modal (escape sederhana)
            deleteModalBody.textContent = "Yakin ingin menghapus produk \"" + nama + "\"? Tindakan ini tidak bisa dibatalkan.";
            // set href confirm ke produk.php?hapus=id
            confirmBtn.setAttribute('href', 'produk.php?hapus=' + encodeURIComponent(id));
            deleteModal.show();
        });
    });

})();
</script>

</body>
</html>
