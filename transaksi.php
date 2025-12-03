<?php
include 'auth.php';
require_peran(['Admin','Kasir']); // Admin & Kasir boleh melakukan transaksi
include 'config/koneksi.php';

if (!isset($_SESSION['keranjang'])) {
    $_SESSION['keranjang'] = [];
}

/* ==========================
   AMBIL LIST PRODUK UNTUK DROPDOWN
========================== */
$produk_list = $koneksi->query("SELECT * FROM produk ORDER BY nama_produk ASC");

/* ==========================
   1. TAMBAH PRODUK KE KERANJANG
========================== */
if (isset($_POST['tambah_keranjang'])) {
    $id_produk = intval($_POST['id_produk']);
    $jumlah = intval($_POST['jumlah']);

    if ($id_produk > 0 && $jumlah > 0) {
        // ambil stok sekarang dengan prepared statement
        $stmtS = $koneksi->prepare("SELECT stok FROM produk WHERE id_produk = ? LIMIT 1");
        $stmtS->bind_param("i", $id_produk);
        $stmtS->execute();
        $rS = $stmtS->get_result()->fetch_assoc();
        $stmtS->close();

        $stok_now = $rS ? intval($rS['stok']) : 0;

        // jangan tambahkan jika melebihi stok
        $existing = isset($_SESSION['keranjang'][$id_produk]) ? intval($_SESSION['keranjang'][$id_produk]) : 0;
        if ($jumlah + $existing > $stok_now) {
            $error = "Jumlah melebihi stok tersedia (stok: $stok_now).";
        } else {
            if (!isset($_SESSION['keranjang'][$id_produk])) {
                $_SESSION['keranjang'][$id_produk] = $jumlah;
            } else {
                $_SESSION['keranjang'][$id_produk] += $jumlah;
            }
        }
    } else {
        $error = "Pilih produk dan masukkan jumlah valid.";
    }
    header("Location: transaksi.php");
    exit;
}

/* ==========================
   2. HAPUS ITEM DARI KERANJANG (via GET setelah konfirmasi modal)
========================== */
if (isset($_GET['hapus_item'])) {
    $id = intval($_GET['hapus_item']);
    if (isset($_SESSION['keranjang'][$id])) {
        unset($_SESSION['keranjang'][$id]);
    }
    header("Location: transaksi.php");
    exit;
}

/* ==========================
   3. CHECKOUT (SIMPAN TRANSAKSI) - pakai transaction untuk atomic
========================== */
if (isset($_POST['checkout'])) {
    if (count($_SESSION['keranjang']) == 0) {
        $error = "Keranjang masih kosong!";
    } else {
        // mulai transaksi MySQL
        $koneksi->begin_transaction();

        try {
            $total_harga = 0.0;
            // hitung total dan cek stok lagi
            foreach ($_SESSION['keranjang'] as $id_produk => $jumlah) {
                $stmtP = $koneksi->prepare("SELECT harga_jual, stok FROM produk WHERE id_produk = ? FOR UPDATE");
                $stmtP->bind_param("i", $id_produk);
                $stmtP->execute();
                $rp = $stmtP->get_result()->fetch_assoc();
                $stmtP->close();

                if (!$rp) throw new Exception("Produk (ID:$id_produk) tidak ditemukan.");
                $stok_now = intval($rp['stok']);
                if ($jumlah > $stok_now) throw new Exception("Stok produk tidak cukup untuk ID $id_produk (stok: $stok_now).");

                $subtotal = floatval($rp['harga_jual']) * $jumlah;
                $total_harga += $subtotal;
            }

            // simpan transaksi (total_harga, id_kasir)
            $kasir_id = $_SESSION['id_pengguna'];
            $stmt = $koneksi->prepare("INSERT INTO transaksi (total_harga, id_kasir) VALUES (?, ?)");
            $stmt->bind_param("di", $total_harga, $kasir_id);
            if (!$stmt->execute()) throw new Exception("Gagal menyimpan transaksi: " . $stmt->error);
            $id_transaksi = $stmt->insert_id;
            $stmt->close();

            // simpan detail & update stok
            foreach ($_SESSION['keranjang'] as $id_produk => $jumlah) {
                $stmtP = $koneksi->prepare("SELECT harga_jual, stok FROM produk WHERE id_produk = ? FOR UPDATE");
                $stmtP->bind_param("i", $id_produk);
                $stmtP->execute();
                $rp = $stmtP->get_result()->fetch_assoc();
                $stmtP->close();

                if (!$rp) throw new Exception("Produk (ID:$id_produk) tidak ditemukan.");
                $harga_jual = floatval($rp['harga_jual']);
                $stok_now = intval($rp['stok']);
                if ($jumlah > $stok_now) throw new Exception("Stok produk tidak cukup untuk ID $id_produk (stok: $stok_now).");

                $subtotal = $harga_jual * $jumlah;

                // insert detail
                $det = $koneksi->prepare("INSERT INTO transaksi_detail (id_transaksi, id_produk, jumlah, subtotal) VALUES (?, ?, ?, ?)");
                $det->bind_param("iiid", $id_transaksi, $id_produk, $jumlah, $subtotal);
                if (!$det->execute()) throw new Exception("Gagal simpan detail: " . $det->error);
                $det->close();

                // update stok
                $stok_baru = $stok_now - $jumlah;
                $upd = $koneksi->prepare("UPDATE produk SET stok = ? WHERE id_produk = ?");
                $upd->bind_param("ii", $stok_baru, $id_produk);
                if (!$upd->execute()) throw new Exception("Gagal update stok: " . $upd->error);
                $upd->close();
            }

            // commit
            $koneksi->commit();

            // kosongkan keranjang
            $_SESSION['keranjang'] = [];

            header("Location: transaksi.php?pesan=sukses&id=$id_transaksi");
            exit;

        } catch (Exception $ex) {
            $koneksi->rollback();
            $error = $ex->getMessage();
        }
    }
}

/* ==========================
   UTILS: format Rupiah helper (PHP)
========================== */
function rp($n) {
    return 'Rp ' . number_format($n, 0, ',', '.');
}
?>
<!doctype html>
<html>
<head>
  <meta charset="utf-8">
  <title>Transaksi Kasir</title>
  <meta name="viewport" content="width=device-width,initial-scale=1">
  <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css">
  <style>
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
@keyframes gradientShift { 0%{background-position:0% 50%}50%{background-position:100% 50%}100%{background-position:0% 50%} }

.page-wrapper{min-height:100vh;display:flex;justify-content:center;align-items:center;padding:24px 12px;}
.container-modern{background:var(--glass);border-radius:18px;padding:30px;box-shadow:0 25px 60px rgba(0,0,0,0.12);backdrop-filter:blur(8px);max-width:1100px;width:100%;opacity:0;transform:translateY(18px) scale(.995);animation:fadeInUp 700ms cubic-bezier(.2,.9,.2,1) forwards;animation-delay:120ms;}
@keyframes fadeInUp { to { opacity:1; transform:translateY(0) scale(1); } }

.page-title{display:flex;align-items:center;gap:12px;font-size:34px;font-weight:800;letter-spacing:1px;margin:0 0 8px 0;text-shadow:0px 3px 12px rgba(0,0,0,0.08);background:linear-gradient(90deg,#2ecc71 10%,#27ae60 45%,#3498db 85%);background-clip:text;-webkit-text-fill-color:transparent;background-size:200% 100%;animation:titleShimmer 4s linear infinite;transform:translateY(-2px);}
@keyframes titleShimmer {0%{background-position:0% 50%}50%{background-position:100% 50%}100%{background-position:0% 50%}}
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
.page-subtitle{color:rgba(11,32,48,0.8);margin-bottom:18px;font-size:14px}

/* shared buttons */
.btn-green{display:inline-flex;align-items:center;gap:6px;background:linear-gradient(90deg,#2ecc71,#27ae60);color:#fff!important;font-weight:600;padding:8px 16px;border-radius:8px;border:none;cursor:pointer;transition:.25s;box-shadow:0 2px 8px rgba(0,0,0,0.15);text-decoration:none!important}
.btn-green:hover{background:linear-gradient(90deg,#27ae60,#1e8449);transform:translateY(-2px);box-shadow:0 4px 14px rgba(39,174,96,0.45)}
.btn-blue{background:linear-gradient(90deg,#3498db,#2980b9);color:#fff!important;font-weight:600;padding:6px 14px;border-radius:8px;border:none;display:inline-flex;align-items:center;transition:.25s;text-decoration:none!important}
.btn-blue:hover{background:linear-gradient(90deg,#2980b9,#1f6390);transform:translateY(-2px);box-shadow:0 3px 10px rgba(52,152,219,0.45)}
.btn-red{background:linear-gradient(90deg,#e74c3c,#c0392b);color:#fff!important;padding:6px 14px;border-radius:8px;font-weight:600;border:none;display:inline-flex;align-items:center;transition:.25s;text-decoration:none!important}
.btn-red:hover{background:linear-gradient(90deg,#c0392b,#922b21);transform:translateY(-2px);box-shadow:0 3px 10px rgba(231,76,60,0.45)}
.btn-grey{background:#bdc3c7;color:#2c3e50!important;padding:8px 16px;border-radius:8px;font-weight:600;text-decoration:none!important;transition:.25s;border:none}
.btn-grey:hover{background:#95a5a6;color:#fff!important;transform:translateY(-2px);box-shadow:0 3px 10px rgba(149,165,166,0.45)}
.back-dashboard{display:inline-flex;align-items:center;gap:6px;background:linear-gradient(90deg,#2ecc71,#27ae60);color:#fff!important;font-weight:600;padding:8px 16px;border-radius:8px;text-decoration:none;transition:.25s;box-shadow:0 2px 8px rgba(0,0,0,0.15)}
.back-dashboard:hover{background:linear-gradient(90deg,#27ae60,#1e8449);transform:translateY(-2px);box-shadow:0 4px 14px rgba(39,174,96,0.45);color:#fff!important}

/* table/search/pagination */
.table thead th { background: #f8f9fa; }
.table tbody td { vertical-align: middle; }
.search-box { display:flex; gap:8px; margin-bottom:12px; }
.search-box .form-control { max-width:360px; }
.pagination .page-link { border-radius:8px; }

@media (max-width:900px){ .container-modern{padding:20px} .page-title{font-size:26px} .search-box{flex-wrap:wrap;gap:6px} }
  </style>
</head>
<body>
  <div class="page-wrapper">
    <div class="container-modern">

      <div style="display:flex;align-items:center;justify-content:space-between;gap:16px;flex-wrap:wrap;">
        <div>
          <div class="page-title">
            <span class="title-icon" aria-hidden="true">
              <!-- simple cart icon -->
              <svg width="20" height="20" viewBox="0 0 24 24" fill="none" xmlns="http://www.w3.org/2000/svg" aria-hidden="true">
                <path d="M3 3h2l1.4 7.2a3 3 0 003 2.8h7.2a1 1 0 00.98-.79l1.6-8.2H6" fill="rgba(255,255,255,0.85)"/>
                <circle cx="10" cy="20" r="1.5" fill="rgba(0,0,0,0.12)"/>
                <circle cx="18" cy="20" r="1.5" fill="rgba(0,0,0,0.12)"/>
              </svg>
            </span>
            <span>Transaksi Penjualan</span>
          </div>
        </div>

        <div style="margin-left:auto;">
          <a href="index.php" class="back-dashboard"><i>←</i>Dashboard</a>
        </div>
      </div>

      <?php if (!empty($_GET['pesan']) && $_GET['pesan']=='sukses'): ?>
        <div class="alert alert-success mt-3">Transaksi berhasil! ID: <?= intval($_GET['id']) ?></div>
      <?php endif; ?>

      <?php if (!empty($error)): ?>
        <div class="alert alert-danger mt-3"><?= htmlspecialchars($error) ?></div>
      <?php endif; ?>

      <div class="row mt-3">
        <div class="col-md-4">
          <h4>Tambah ke Keranjang</h4>
          <form method="post">
            <div class="mb-3">
              <label class="form-label">Pilih Produk</label>
              <select name="id_produk" class="form-select" required>
                <option value="">-- Pilih Produk --</option>
                <?php
                // reset pointer jika diperlukan
                $produk_list->data_seek(0);
                while($p = $produk_list->fetch_assoc()):
                ?>
                  <option value="<?= intval($p['id_produk']) ?>">
                    <?= htmlspecialchars($p['nama_produk']) ?> (Stok: <?= intval($p['stok']) ?>) — <?= rp($p['harga_jual']) ?>
                  </option>
                <?php endwhile; ?>
              </select>
            </div>

            <div class="mb-3">
              <label class="form-label">Jumlah</label>
              <input type="number" name="jumlah" class="form-control" min="1" value="1" required>
            </div>

            <button class="btn-green" name="tambah_keranjang">Tambah</button>
          </form>
        </div>

        <div class="col-md-8">
          <h4>Keranjang</h4>

          <table class="table table-bordered">
            <thead>
              <tr><th>Produk</th><th style="width:100px">Jumlah</th><th style="width:140px">Harga</th><th style="width:140px">Subtotal</th><th style="width:120px">Aksi</th></tr>
            </thead>
            <tbody>
              <?php
              $grand = 0;
              if (!empty($_SESSION['keranjang'])):
                foreach ($_SESSION['keranjang'] as $id_produk => $jumlah):
                    // gunakan prepared untuk mengambil harga & nama stok
                    $stmt = $koneksi->prepare("SELECT nama_produk, harga_jual FROM produk WHERE id_produk = ? LIMIT 1");
                    $stmt->bind_param("i", $id_produk);
                    $stmt->execute();
                    $pp = $stmt->get_result()->fetch_assoc();
                    $stmt->close();
                    if (!$pp) continue;
                    $subtotal = floatval($pp['harga_jual']) * $jumlah;
                    $grand += $subtotal;
              ?>
              <tr>
                <td><?= htmlspecialchars($pp['nama_produk']) ?></td>
                <td><?= intval($jumlah) ?></td>
                <td><?= rp($pp['harga_jual']) ?></td>
                <td><?= rp($subtotal) ?></td>
                <td>
                  <!-- tombol hapus memicu modal konfirmasi -->
                  <button class="btn-red btn-delete" data-id="<?= intval($id_produk) ?>" data-nama="<?= htmlspecialchars($pp['nama_produk'], ENT_QUOTES) ?>">Hapus</button>
                </td>
              </tr>
              <?php endforeach; else: ?>
                <tr><td colspan="5" class="text-center text-muted">Keranjang kosong.</td></tr>
              <?php endif; ?>
            </tbody>
          </table>

          <h4>Total: <span id="grand-total"><?= rp($grand) ?></span></h4>

          <form method="post" onsubmit="return confirm('Yakin ingin melakukan checkout?');">
            <button class="btn-green" name="checkout" <?= ($grand <= 0) ? 'disabled' : '' ?>>Checkout</button>
            <a href="transaksi.php" class="btn-grey ms-2">Reset</a>
          </form>
        </div>
      </div>

    </div> <!-- end container-modern -->
  </div> <!-- end page-wrapper -->

  <!-- Modal konfirmasi hapus item -->
  <div class="modal fade" id="deleteModal" tabindex="-1" aria-labelledby="deleteModalLabel" aria-hidden="true">
    <div class="modal-dialog">
      <div class="modal-content">
        <div class="modal-header">
          <h1 class="modal-title fs-5" id="deleteModalLabel">Konfirmasi Hapus Item</h1>
          <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
        </div>
        <div class="modal-body">
          <p id="deleteModalBody">Yakin ingin menghapus item ini dari keranjang?</p>
        </div>
        <div class="modal-footer">
          <button type="button" class="btn-grey" data-bs-dismiss="modal">Batal</button>
          <a href="#" class="btn-red" id="confirmDeleteBtn">Hapus</a>
        </div>
      </div>
    </div>
  </div>

  <!-- Bootstrap JS bundle -->
  <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>

  <!-- Inline JS: modal hapus + (optional) live update total jika ingin dikembangkan -->
  <script>
  (function(){
      var deleteModalEl = document.getElementById('deleteModal');
      var deleteModal = new bootstrap.Modal(deleteModalEl);
      var confirmBtn = document.getElementById('confirmDeleteBtn');
      var deleteModalBody = document.getElementById('deleteModalBody');

      document.querySelectorAll('.btn-delete').forEach(function(btn){
          btn.addEventListener('click', function(){
              var id = this.getAttribute('data-id');
              var nama = this.getAttribute('data-nama') || 'item ini';
              deleteModalBody.textContent = "Yakin ingin menghapus \"" + nama + "\" dari keranjang? Tindakan ini bisa dibatalkan dengan menambah ulang.";
              confirmBtn.setAttribute('href', 'transaksi.php?hapus_item=' + encodeURIComponent(id));
              deleteModal.show();
          });
      });
  })();
  </script>

</body>
</html>
