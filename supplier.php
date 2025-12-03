<?php
// supplier.php
include 'auth.php';
require_peran(['Admin','Manajer']); // Admin & Manajer boleh akses
include 'config/koneksi.php';

/* ==========================
   HANDLER: TAMBAH SUPPLIER
========================== */
if (isset($_POST['tambah'])) {
    $nama = trim($_POST['nama_supplier']);
    $alamat = trim($_POST['alamat']);
    $telp = trim($_POST['nomor_telp']);

    if ($nama === '') {
        $error = "Nama supplier tidak boleh kosong!";
    } else {
        $stmt = $koneksi->prepare("INSERT INTO supplier (nama_supplier, alamat, nomor_telp) VALUES (?, ?, ?)");
        $stmt->bind_param("sss", $nama, $alamat, $telp);
        if ($stmt->execute()) {
            header("Location: supplier.php?pesan=ditambah");
            exit;
        } else {
            $error = "Gagal tambah supplier: " . $stmt->error;
        }
        $stmt->close();
    }
}

/* ==========================
   HANDLER: UPDATE SUPPLIER
========================== */
if (isset($_POST['update'])) {
    $id_supplier = intval($_POST['id_supplier']);
    $nama = trim($_POST['nama_supplier']);
    $alamat = trim($_POST['alamat']);
    $telp = trim($_POST['nomor_telp']);

    if ($nama === '') {
        $error = "Nama supplier tidak boleh kosong!";
    } else {
        $stmt = $koneksi->prepare("UPDATE supplier SET nama_supplier = ?, alamat = ?, nomor_telp = ? WHERE id_supplier = ?");
        $stmt->bind_param("sssi", $nama, $alamat, $telp, $id_supplier);
        if ($stmt->execute()) {
            header("Location: supplier.php?pesan=diupdate");
            exit;
        } else {
            $error = "Gagal memperbarui supplier: " . $stmt->error;
        }
        $stmt->close();
    }
}

/* ==========================
   HANDLER: HAPUS SUPPLIER
   (actual delete terjadi saat ada GET ?hapus=ID, setelah user konfirmasi di modal)
========================== */
if (isset($_GET['hapus'])) {
    $id = intval($_GET['hapus']);

    // cek apakah supplier ini punya produk -> kalau iya, jangan hapus
    $cek = $koneksi->prepare("SELECT COUNT(*) as jumlah FROM produk WHERE id_supplier = ?");
    $cek->bind_param("i", $id);
    $cek->execute();
    $rescek = $cek->get_result()->fetch_assoc();
    $cek->close();

    if ($rescek['jumlah'] > 0) {
        $error = "Tidak dapat menghapus. Supplier ini masih terkait dengan produk.";
    } else {
        $del = $koneksi->prepare("DELETE FROM supplier WHERE id_supplier = ?");
        $del->bind_param("i", $id);
        if ($del->execute()) {
            header("Location: supplier.php?pesan=dihapus");
            exit;
        } else {
            $error = "Gagal hapus supplier: " . $del->error;
        }
        $del->close();
    }
}

/* ==========================
   AMBIL DATA YANG MAU DIEDIT (jika ada ?edit=)
========================== */
$edit_data = null;
if (isset($_GET['edit'])) {
    $id_edit = intval($_GET['edit']);
    $stmt = $koneksi->prepare("SELECT * FROM supplier WHERE id_supplier = ?");
    $stmt->bind_param("i", $id_edit);
    $stmt->execute();
    $r = $stmt->get_result();
    if ($r && $r->num_rows > 0) {
        $edit_data = $r->fetch_assoc();
    } else {
        $error = "Data supplier yang ingin diedit tidak ditemukan.";
    }
    $stmt->close();
}

/* ==========================
   SEARCH & PAGINATION SETUP
   - GET parameter 'q' = query string
   - GET parameter 'page' = page number (1-indexed)
========================== */
$q = isset($_GET['q']) ? trim($_GET['q']) : '';
$page = isset($_GET['page']) ? max(1, intval($_GET['page'])) : 1;
$per_page = 10; // ubah jika mau jumlah per halaman berbeda
$offset = ($page - 1) * $per_page;

// Hitung total & ambil data sesuai filter
if ($q !== '') {
    // gunakan wildcard untuk LIKE
    $pattern = "%{$q}%";

    // total count
    $stmtCount = $koneksi->prepare("SELECT COUNT(*) AS total FROM supplier WHERE nama_supplier LIKE ? OR alamat LIKE ? OR nomor_telp LIKE ?");
    $stmtCount->bind_param("sss", $pattern, $pattern, $pattern);
    $stmtCount->execute();
    $total = $stmtCount->get_result()->fetch_assoc()['total'];
    $stmtCount->close();

    // data page
    $stmt = $koneksi->prepare("SELECT * FROM supplier WHERE nama_supplier LIKE ? OR alamat LIKE ? OR nomor_telp LIKE ? ORDER BY nama_supplier ASC LIMIT ?, ?");
    // types: s s s i i
    $stmt->bind_param("sssii", $pattern, $pattern, $pattern, $offset, $per_page);
    $stmt->execute();
    $res = $stmt->get_result();
    // don't close yet until fetched
    // $stmt->close(); // will close later
} else {
    // tanpa filter
    $resCount = $koneksi->query("SELECT COUNT(*) AS total FROM supplier");
    $total = $resCount->fetch_assoc()['total'];

    $stmt = $koneksi->prepare("SELECT * FROM supplier ORDER BY nama_supplier ASC LIMIT ?, ?");
    $stmt->bind_param("ii", $offset, $per_page);
    $stmt->execute();
    $res = $stmt->get_result();
    // $stmt->close();
}

// total halaman
$total_pages = ($total > 0) ? ceil($total / $per_page) : 1;

/* ==========================
   UTILS: build url params preserving query
========================== */
function build_page_url($page_num) {
    $params = [];
    if (isset($_GET['q']) && trim($_GET['q']) !== '') $params['q'] = trim($_GET['q']);
    $params['page'] = $page_num;
    return 'supplier.php?' . http_build_query($params);
}
?>
<!doctype html>
<html>
<head>
  <meta charset="utf-8">
  <title>Kelola Supplier</title>
  <meta name="viewport" content="width=device-width,initial-scale=1">
  <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css">
  <style>
    /* BACKGROUND: Animated Gradient */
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
    align-items: center; /* center vertical */
    padding-top: 24px;   /* beri sedikit ruang atas/bawah */
    padding-bottom: 24px;
}

/* container modern (glass card) + fade-in */
.container-modern {
  background: var(--glass);
  border-radius: 18px;
  padding: 30px;
  box-shadow: 0 25px 60px rgba(0,0,0,0.12);
  backdrop-filter: blur(8px);
  max-width: 1300px;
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

/* ============================
   BUTTON UTAMA – HIJAU (Tambah, Simpan)
============================ */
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

/* ============================
   BUTTON EDIT – BIRU
============================ */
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

/* ============================
   BUTTON HAPUS – MERAH
============================ */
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

/* ============================
   BUTTON BATAL – ABU
============================ */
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
              <!-- simple SVG icon (supplier) -->
              <svg width="20" height="20" viewBox="0 0 24 24" fill="none" xmlns="http://www.w3.org/2000/svg" aria-hidden="true">
                <path d="M3 7.5L12 3l9 4.5v6a2 2 0 0 1-2 2h-14a2 2 0 0 1-2-2v-6z" fill="rgba(255,255,255,0.85)"/>
                <path d="M12 13.5a3 3 0 1 0 0-6 3 3 0 0 0 0 6z" fill="rgba(0,0,0,0.12)"/>
              </svg>
            </span>
            <span>Kelola Supplier</span>
          </div>
        </div>

        <div style="margin-left:auto;">
          <a href="index.php" class="back-dashboard"><i>←</i>Dashboard</a>
        </div>
      </div>

      <?php if (!empty($_GET['pesan'])): ?>
        <div class="alert alert-success mt-3">
          <?php
            if ($_GET['pesan']=='ditambah') echo "Supplier berhasil ditambah.";
            if ($_GET['pesan']=='dihapus') echo "Supplier berhasil dihapus.";
            if ($_GET['pesan']=='diupdate') echo "Supplier berhasil diperbarui.";
          ?>
        </div>
      <?php endif; ?>

      <?php if (!empty($error)): ?>
        <div class="alert alert-danger"><?= htmlspecialchars($error) ?></div>
      <?php endif; ?>

      <div class="row mt-3">
        <div class="col-md-7">
          <div class="d-flex justify-content-between align-items-center mb-2">
              <h4 class="mb-0">Daftar Supplier</h4>
              <form method="get" class="search-box ms-auto" onsubmit="">
                  <input type="text" name="q" value="<?= htmlspecialchars($q) ?>" class="form-control form-control-sm" placeholder="Cari nama, alamat, atau telp...">
                  <button class="btn btn-sm btn-outline-secondary" type="submit">Cari</button>
                  <?php if ($q !== ''): ?>
                      <a href="supplier.php" class="btn btn-sm btn-secondary">Reset</a>
                  <?php endif; ?>
              </form>
          </div>

          <div class="mb-2 text-muted small">
              Menampilkan <?= min($per_page, max(0, $total - $offset)) ?> item pada halaman <?= $page ?> — total <?= $total ?> hasil.
              <!-- Note: kalkulasi tampilan sederhana -->
          </div>

          <table class="table table-bordered">
            <thead>
              <tr>
                <th style="width:80px">ID</th>
                <th>Nama</th>
                <th>Alamat</th>
                <th>Telp</th>
                <th style="width:180px">Aksi</th>
              </tr>
            </thead>
            <tbody>
              <?php if ($res && $res->num_rows > 0): ?>
                  <?php while($row = $res->fetch_assoc()): ?>
                    <tr>
                      <td><?= intval($row['id_supplier']) ?></td>
                      <td><?= htmlspecialchars($row['nama_supplier']) ?></td>
                      <td><?= nl2br(htmlspecialchars($row['alamat'])) ?></td>
                      <td><?= htmlspecialchars($row['nomor_telp']) ?></td>
                      <td>
                        <a class="btn-blue" href="supplier.php?edit=<?= $row['id_supplier'] ?>">Edit</a>

                        <!-- tombol hapus sekarang memicu modal konfirmasi -->
                        <button
                          class="btn-red btn-delete"
                          data-id="<?= $row['id_supplier'] ?>"
                          data-nama="<?= htmlspecialchars($row['nama_supplier'], ENT_QUOTES) ?>">
                          Hapus
                        </button>
                      </td>
                    </tr>
                  <?php endwhile; ?>
              <?php else: ?>
                  <tr><td colspan="5" class="text-center text-muted">Tidak ada data supplier.</td></tr>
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
              // tampilkan range halaman (maks 7 link)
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

        <div class="col-md-5">
          <?php if ($edit_data): ?>
            <h4>Edit Supplier</h4>
            <form method="post" id="form-edit">
              <input type="hidden" name="id_supplier" value="<?= intval($edit_data['id_supplier']) ?>">
              <div class="mb-3">
                <label class="form-label">Nama Supplier</label>
                <input type="text" name="nama_supplier" class="form-control" required value="<?= htmlspecialchars($edit_data['nama_supplier']) ?>">
              </div>
              <div class="mb-3">
                <label class="form-label">Alamat</label>
                <textarea name="alamat" class="form-control"><?= htmlspecialchars($edit_data['alamat']) ?></textarea>
              </div>
              <div class="mb-3">
                <label class="form-label">Nomor Telepon</label>
                <input type="text" name="nomor_telp" class="form-control" value="<?= htmlspecialchars($edit_data['nomor_telp']) ?>">
              </div>

              <button class="btn-green" name="update">Simpan Perubahan</button>
              <a href="supplier.php" class="btn-grey ms-2">Batal</a>
            </form>
          <?php else: ?>
            <h4>Tambah Supplier</h4>
            <form method="post" id="form-tambah">
              <div class="mb-3">
                <label class="form-label">Nama Supplier</label>
                <input type="text" name="nama_supplier" class="form-control" required>
              </div>
              <div class="mb-3">
                <label class="form-label">Alamat</label>
                <textarea name="alamat" class="form-control"></textarea>
              </div>
              <div class="mb-3">
                <label class="form-label">Nomor Telepon</label>
                <input type="text" name="nomor_telp" class="form-control">
              </div>

              <button class="btn-green" name="tambah">Tambah Supplier</button>
            </form>
          <?php endif; ?>
        </div>
      </div>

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
          <p id="deleteModalBody">Yakin ingin menghapus supplier ini?</p>
        </div>
        <div class="modal-footer">
          <button type="button" class="btn-grey" data-bs-dismiss="modal">Batal</button>
          <a href="#" class="btn-red" id="confirmDeleteBtn">Hapus</a>
        </div>
      </div>
    </div>
  </div>

  <!-- Bootstrap JS (bundle includes Popper) -->
  <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>

  <!-- Inline JS: modal konfirmasi hapus -->
  <script>
  (function(){
      var deleteModalEl = document.getElementById('deleteModal');
      var deleteModal = new bootstrap.Modal(deleteModalEl);
      var confirmBtn = document.getElementById('confirmDeleteBtn');
      var deleteModalBody = document.getElementById('deleteModalBody');

      document.querySelectorAll('.btn-delete').forEach(function(btn){
          btn.addEventListener('click', function(){
              var id = this.getAttribute('data-id');
              var nama = this.getAttribute('data-nama') || 'supplier ini';
              deleteModalBody.textContent = "Yakin ingin menghapus supplier \"" + nama + "\"? Tindakan ini tidak bisa dibatalkan.";
              confirmBtn.setAttribute('href', 'supplier.php?hapus=' + encodeURIComponent(id));
              deleteModal.show();
          });
      });
  })();
  </script>

</body>
</html>
