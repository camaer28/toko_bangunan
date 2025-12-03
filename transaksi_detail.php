<?php
// transaksi_detail.php
include 'auth.php';
require_peran(['Admin','Manajer','Kasir']);
include 'config/koneksi.php';

$id = isset($_GET['id']) ? intval($_GET['id']) : 0;
if ($id <= 0) {
    echo "ID transaksi tidak valid.";
    exit;
}

// ambil header transaksi
$stmt = $koneksi->prepare("SELECT t.id_transaksi, t.tanggal, t.total_harga, u.username 
                           FROM transaksi t
                           LEFT JOIN pengguna u ON t.id_kasir = u.id_pengguna
                           WHERE t.id_transaksi = ? LIMIT 1");
$stmt->bind_param("i", $id);
$stmt->execute();
$res = $stmt->get_result();
$data = $res->fetch_assoc();
$stmt->close();

if (!$data) {
    echo "Transaksi tidak ditemukan.";
    exit;
}

// ambil detail item
$stmt2 = $koneksi->prepare("SELECT td.jumlah, td.subtotal, p.nama_produk 
                            FROM transaksi_detail td
                            LEFT JOIN produk p ON td.id_produk = p.id_produk
                            WHERE td.id_transaksi = ?");
$stmt2->bind_param("i", $id);
$stmt2->execute();
$detRes = $stmt2->get_result();
$stmt2->close();

function rp($n) {
    return 'Rp ' . number_format($n, 0, ',', '.');
}
?>
<!doctype html>
<html>
<head>
  <meta charset="utf-8">
  <title>Detail Transaksi #<?= intval($data['id_transaksi']) ?></title>
  <meta name="viewport" content="width=device-width,initial-scale=1">
  <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css">
  <style>
:root { --g1:#7bd389; --g2:#4fc3f7; --g3:#8e6cff; --glass: rgba(255,255,255,0.94); }
body { min-height:100vh; margin:0; background: linear-gradient(120deg,var(--g1),var(--g2),var(--g3)); background-size:300% 300%; animation: gradientShift 12s ease infinite; color:#0b2030; }
@keyframes gradientShift {0%{background-position:0% 50%}50%{background-position:100% 50%}100%{background-position:0% 50%}}
.page-wrapper{min-height:100vh;display:flex;justify-content:center;align-items:center;padding:24px 12px;}
.container-modern{background:var(--glass);border-radius:18px;padding:26px;box-shadow:0 25px 60px rgba(0,0,0,0.12);backdrop-filter:blur(8px);max-width:1000px;width:100%;opacity:0;transform:translateY(18px) scale(.995);animation:fadeInUp 700ms cubic-bezier(.2,.9,.2,1) forwards;animation-delay:120ms}
@keyframes fadeInUp { to { opacity:1; transform:translateY(0) scale(1); } }
.page-title{display:flex;align-items:center;gap:12px;font-size:30px;font-weight:800;letter-spacing:1px;margin:0 0 8px 0;text-shadow:0px 3px 12px rgba(0,0,0,0.08);background:linear-gradient(90deg,#2ecc71 10%,#27ae60 45%,#3498db 85%);background-clip:text;-webkit-text-fill-color:transparent;background-size:200% 100%;animation:titleShimmer 4s linear infinite}
@keyframes titleShimmer{0%{background-position:0% 50%}50%{background-position:100% 50%}100%{background-position:0% 50%}}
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
.page-subtitle{color:rgba(11,32,48,0.8);margin-bottom:14px;font-size:14px}

/* shared buttons */
.btn-green{display:inline-flex;align-items:center;gap:6px;background:linear-gradient(90deg,#2ecc71,#27ae60);color:#fff!important;font-weight:600;padding:8px 16px;border-radius:8px;border:none;cursor:pointer;transition:.25s;box-shadow:0 2px 8px rgba(0,0,0,0.15);text-decoration:none!important}
.btn-blue{background:linear-gradient(90deg,#3498db,#2980b9);color:#fff!important;font-weight:600;padding:6px 14px;border-radius:8px;border:none;display:inline-flex;align-items:center;transition:.25s;text-decoration:none!important}
.btn-red{background:linear-gradient(90deg,#e74c3c,#c0392b);color:#fff!important;padding:6px 14px;border-radius:8px;font-weight:600;border:none;display:inline-flex;align-items:center;transition:.25s;text-decoration:none!important}
.btn-grey{background:#bdc3c7;color:#2c3e50!important;padding:8px 14px;border-radius:8px;font-weight:600;text-decoration:none!important;transition:.25s;border:none}
.back-dashboard{display:inline-flex;align-items:center;gap:6px;background:linear-gradient(90deg,#2ecc71,#27ae60);color:#fff!important;font-weight:600;padding:8px 16px;border-radius:8px;text-decoration:none;transition:.25s;box-shadow:0 2px 8px rgba(0,0,0,0.15)}
.table thead th { background: #f8f9fa; }
.table tbody td { vertical-align: middle; }
@media (max-width:900px){ .container-modern{padding:20px} .page-title{font-size:22px} }
  </style>
</head>
<body>
  <div class="page-wrapper">
    <div class="container-modern">

      <div style="display:flex;align-items:center;justify-content:space-between;gap:12px;flex-wrap:wrap;">
        <div>
          <div class="page-title">
            <span class="title-icon" aria-hidden="true">
              <!-- icon detail/check -->
              <svg width="20" height="20" viewBox="0 0 24 24" fill="none" xmlns="http://www.w3.org/2000/svg"><circle cx="12" cy="12" r="10" fill="rgba(255,255,255,0.85)"/><path d="M9 12l2 2 4-4" stroke="rgba(0,0,0,0.12)" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round"/></svg>
            </span>
            <span>Detail Transaksi #<?= intval($data['id_transaksi']) ?></span>
          </div>
          <div class="page-subtitle">Tanggal: <?= htmlspecialchars($data['tanggal']) ?> — Kasir: <?= htmlspecialchars($data['username']) ?></div>
        </div>

        <div style="margin-left:auto;">
          <a href="transaksi_list.php" class="back-dashboard"><i>←</i> Kembali</a>
        </div>
      </div>

      <div class="mt-3">
        <div class="table-responsive">
          <table class="table table-bordered">
            <thead>
              <tr>
                <th style="width:60px">#</th>
                <th>Produk</th>
                <th style="width:120px">Jumlah</th>
                <th style="width:160px">Subtotal</th>
              </tr>
            </thead>
            <tbody>
              <?php $i = 1; $grand = 0; if ($detRes && $detRes->num_rows > 0): ?>
                <?php while ($d = $detRes->fetch_assoc()): 
                  $grand += floatval($d['subtotal']);
                ?>
                  <tr>
                    <td><?= $i++ ?></td>
                    <td><?= htmlspecialchars($d['nama_produk']) ?></td>
                    <td><?= intval($d['jumlah']) ?></td>
                    <td class="text-end"><?= rp($d['subtotal']) ?></td>
                  </tr>
                <?php endwhile; ?>
              <?php else: ?>
                <tr><td colspan="4" class="text-center text-muted">Tidak ada item untuk transaksi ini.</td></tr>
              <?php endif; ?>

              <tr>
                <td colspan="3" class="text-end"><strong>Total</strong></td>
                <td class="text-end"><strong><?= rp($data['total_harga']) ?></strong></td>
              </tr>
            </tbody>
          </table>
        </div>

        <div class="mt-3">
          <a href="transaksi_list.php" class="btn-grey">← Kembali ke Daftar</a>
          <button class="btn-green" onclick="window.print()">Cetak</button>
          <!-- contoh: export detail CSV -->
          <a href="transaksi_detail.php?id=<?= intval($data['id_transaksi']) ?>&export=csv" class="btn btn-sm btn-blue ms-2" id="exportCsvBtn">Export CSV</a>
        </div>
      </div>

    </div> <!-- end container-modern -->
  </div> <!-- end page-wrapper -->

  <script>
    // Fitur kecil: jika user klik export CSV, kita request same page dengan param export=csv.
    (function(){
      document.getElementById('exportCsvBtn').addEventListener('click', function(e){
        // default link sudah menuju ?export=csv, no extra handler required.
      });
    })();
  </script>
</body>
</html>
