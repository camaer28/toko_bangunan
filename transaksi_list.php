<?php
// transaksi_list.php
include 'auth.php';
require_peran(['Admin','Manajer','Kasir']);
include 'config/koneksi.php';

/* ==========================
   Ambil daftar kasir (untuk dropdown filter)
========================== */
$kasirList = $koneksi->query("SELECT id_pengguna, username FROM pengguna ORDER BY username ASC");
$kasirs = [];
while ($k = $kasirList->fetch_assoc()) $kasirs[] = $k;

/* ==========================
   Ambil filter dari GET
========================== */
$dari   = isset($_GET['dari']) ? trim($_GET['dari']) : '';
$sampai = isset($_GET['sampai']) ? trim($_GET['sampai']) : '';
$kasir  = isset($_GET['kasir']) ? intval($_GET['kasir']) : 0;
$q      = isset($_GET['q']) ? trim($_GET['q']) : '';

$page = isset($_GET['page']) ? max(1, intval($_GET['page'])) : 1;
$per_page = 12;
$offset = ($page - 1) * $per_page;

/* ==========================
   Build dynamic WHERE + params/types
========================== */
$whereParts = [];
$params = [];
$types = '';

// tanggal range
if ($dari !== '' && $sampai !== '') {
    $whereParts[] = "DATE(t.tanggal) BETWEEN ? AND ?";
    $params[] = $dari;
    $params[] = $sampai;
    $types .= "ss";
}

// filter kasir
if ($kasir > 0) {
    $whereParts[] = "t.id_kasir = ?";
    $params[] = $kasir;
    $types .= "i";
}

// filter teks (cari id_transaksi atau username)
if ($q !== '') {
    // kita cari ID (jika numeric) dan juga LIKE pada username
    if (ctype_digit($q)) {
        // jika numeric, cari exact id atau username LIKE
        $whereParts[] = "(t.id_transaksi = ? OR u.username LIKE ?)";
        $params[] = intval($q);
        $params[] = "%{$q}%";
        $types .= "is";
    } else {
        $whereParts[] = "u.username LIKE ?";
        $params[] = "%{$q}%";
        $types .= "s";
    }
}

// gabungkan where
$whereSQL = '';
if (count($whereParts) > 0) {
    $whereSQL = "WHERE " . implode(" AND ", $whereParts);
}

/* ==========================
   Helper untuk bind dynamic params ke prepared stmt
   (mysqli requires references)
========================== */
function bind_params_dynamic($stmt, $types, $params) {
    if ($types === '') return;
    // build array of references
    $refs = [];
    $refs[] = &$types;
    for ($i = 0; $i < count($params); $i++) {
        $refs[] = &$params[$i];
    }
    call_user_func_array([$stmt, 'bind_param'], $refs);
}

/* ==========================
   EXPORT CSV (jika ada ?export=csv)
   - mengambil semua baris hasil filter (tanpa LIMIT)
========================== */
if (isset($_GET['export']) && $_GET['export'] === 'csv') {
    $sqlExport = "
        SELECT t.id_transaksi, t.tanggal, t.total_harga, COALESCE(u.username, '-') AS username
        FROM transaksi t
        LEFT JOIN pengguna u ON t.id_kasir = u.id_pengguna
        {$whereSQL}
        ORDER BY t.tanggal DESC
    ";
    if ($types !== '') {
        $stmtE = $koneksi->prepare($sqlExport);
        bind_params_dynamic($stmtE, $types, $params);
        $stmtE->execute();
        $resE = $stmtE->get_result();
    } else {
        $resE = $koneksi->query($sqlExport);
    }

    // output CSV with BOM (untuk Excel)
    header('Content-Type: text/csv; charset=UTF-8');
    header('Content-Disposition: attachment; filename="transaksi_export_' . date('Ymd_His') . '.csv"');
    echo "\xEF\xBB\xBF"; // BOM

    $out = fopen('php://output', 'w');
    // header CSV
    fputcsv($out, ['ID Transaksi', 'Tanggal', 'Kasir (username)', 'Total Harga']);

    if ($resE && $resE->num_rows > 0) {
        while ($r = $resE->fetch_assoc()) {
            fputcsv($out, [
                $r['id_transaksi'],
                $r['tanggal'],
                $r['username'],
                number_format($r['total_harga'], 0, ',', '.')
            ]);
        }
    }
    fclose($out);
    exit;
}

/* ==========================
   COUNT TOTAL & AMBIL DATA (dengan pagination)
========================== */
if ($types !== '') {
    // count
    $countSQL = "SELECT COUNT(*) AS total FROM transaksi t LEFT JOIN pengguna u ON t.id_kasir = u.id_pengguna {$whereSQL}";
    $stmtCount = $koneksi->prepare($countSQL);
    bind_params_dynamic($stmtCount, $types, $params);
    $stmtCount->execute();
    $total = $stmtCount->get_result()->fetch_assoc()['total'];
    $stmtCount->close();

    // data page (tambahkan LIMIT)
    $dataSQL = "
        SELECT t.id_transaksi, t.tanggal, t.total_harga, COALESCE(u.username, '-') AS username
        FROM transaksi t
        LEFT JOIN pengguna u ON t.id_kasir = u.id_pengguna
        {$whereSQL}
        ORDER BY t.tanggal DESC
        LIMIT ?, ?
    ";
    // perlu clone params + append offset, per_page
    $params2 = $params;
    $types2 = $types . "ii";
    $params2[] = $offset;
    $params2[] = $per_page;

    $stmt = $koneksi->prepare($dataSQL);
    bind_params_dynamic($stmt, $types2, $params2);
    $stmt->execute();
    $res = $stmt->get_result();
    $stmt->close();
} else {
    // tanpa filter sama sekali
    $resCount = $koneksi->query("SELECT COUNT(*) AS total FROM transaksi");
    $total = $resCount->fetch_assoc()['total'];

    $stmt = $koneksi->prepare("
        SELECT t.id_transaksi, t.tanggal, t.total_harga, COALESCE(u.username, '-') AS username
        FROM transaksi t
        LEFT JOIN pengguna u ON t.id_kasir = u.id_pengguna
        ORDER BY t.tanggal DESC
        LIMIT ?, ?
    ");
    $stmt->bind_param("ii", $offset, $per_page);
    $stmt->execute();
    $res = $stmt->get_result();
    $stmt->close();
}

$total_pages = ($total > 0) ? ceil($total / $per_page) : 1;

/* ==========================
   UTILS: build page url (preserve filters)
========================== */
function build_page_url($page_num) {
    $params = [];
    if (isset($_GET['dari']) && trim($_GET['dari']) !== '') $params['dari'] = trim($_GET['dari']);
    if (isset($_GET['sampai']) && trim($_GET['sampai']) !== '') $params['sampai'] = trim($_GET['sampai']);
    if (isset($_GET['kasir']) && intval($_GET['kasir']) > 0) $params['kasir'] = intval($_GET['kasir']);
    if (isset($_GET['q']) && trim($_GET['q']) !== '') $params['q'] = trim($_GET['q']);
    $params['page'] = $page_num;
    return 'transaksi_list.php?' . http_build_query($params);
}

/* ==========================
   helper format Rupiah (PHP)
========================== */
function rp($n) {
    return 'Rp ' . number_format($n, 0, ',', '.');
}
?>
<!doctype html>
<html>
<head>
  <meta charset="utf-8">
  <title>Daftar Transaksi</title>
  <meta name="viewport" content="width=device-width,initial-scale=1">
  <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css">
  <style>
:root { --g1:#7bd389; --g2:#4fc3f7; --g3:#8e6cff; --glass: rgba(255,255,255,0.94); }
body { min-height:100vh; margin:0; background: linear-gradient(120deg,var(--g1),var(--g2),var(--g3)); background-size:300% 300%; animation: gradientShift 12s ease infinite; color:#0b2030; }
@keyframes gradientShift {0%{background-position:0% 50%}50%{background-position:100% 50%}100%{background-position:0% 50%}}
.page-wrapper{min-height:100vh;display:flex;justify-content:center;align-items:center;padding:24px 12px;}
.container-modern{background:var(--glass);border-radius:18px;padding:26px;box-shadow:0 25px 60px rgba(0,0,0,0.12);backdrop-filter:blur(8px);max-width:1300px;width:100%;opacity:0;transform:translateY(18px) scale(.995);animation:fadeInUp 700ms cubic-bezier(.2,.9,.2,1) forwards;animation-delay:120ms}
@keyframes fadeInUp { to { opacity:1; transform:translateY(0) scale(1); } }
.page-title{display:flex;align-items:center;gap:12px;font-size:32px;font-weight:800;letter-spacing:1px;margin:0 0 8px 0;text-shadow:0px 3px 12px rgba(0,0,0,0.08);background:linear-gradient(90deg,#2ecc71 10%,#27ae60 45%,#3498db 85%);background-clip:text;-webkit-text-fill-color:transparent;background-size:200% 100%;animation:titleShimmer 4s linear infinite}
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
.btn-green{display:inline-flex;align-items:center;gap:6px;background:linear-gradient(90deg,#2ecc71,#27ae60);color:#fff!important;font-weight:600;padding:8px 16px;border-radius:8px;border:none;cursor:pointer;transition:.25s;box-shadow:0 2px 8px rgba(0,0,0,0.15);text-decoration:none!important}
.btn-blue{background:linear-gradient(90deg,#3498db,#2980b9);color:#fff!important;font-weight:600;padding:6px 14px;border-radius:8px;border:none;display:inline-flex;align-items:center;transition:.25s;text-decoration:none!important}
.btn-red{background:linear-gradient(90deg,#e74c3c,#c0392b);color:#fff!important;padding:6px 14px;border-radius:8px;font-weight:600;border:none;display:inline-flex;align-items:center;transition:.25s;text-decoration:none!important}
.btn-grey{background:#bdc3c7;color:#2c3e50!important;padding:8px 14px;border-radius:8px;font-weight:600;text-decoration:none!important;transition:.25s;border:none}
.back-dashboard{display:inline-flex;align-items:center;gap:6px;background:linear-gradient(90deg,#2ecc71,#27ae60);color:#fff!important;font-weight:600;padding:8px 16px;border-radius:8px;text-decoration:none;transition:.25s;box-shadow:0 2px 8px rgba(0,0,0,0.15)}
.table thead th { background: #f8f9fa; }
.table tbody td { vertical-align: middle; }
.filter-row { display:flex; gap:8px; align-items:center; flex-wrap:wrap; }
@media (max-width:900px){ .container-modern{padding:20px} .page-title{font-size:26px} .filter-row{flex-direction:column;align-items:stretch} }
  </style>
</head>
<body>
  <div class="page-wrapper">
    <div class="container-modern">

      <div style="display:flex;align-items:center;justify-content:space-between;gap:16px;flex-wrap:wrap;">
        <div>
          <div class="page-title">
            <span class="title-icon" aria-hidden="true">
              <svg width="20" height="20" viewBox="0 0 24 24" fill="none" xmlns="http://www.w3.org/2000/svg"><path d="M3 6h18M3 12h18M3 18h18" stroke="rgba(255,255,255,0.85)" stroke-width="1.2" stroke-linecap="round"/></svg>
            </span>
            <span>Daftar Transaksi</span>
          </div>
        </div>

        <div style="margin-left:auto;">
          <a href="index.php" class="back-dashboard"><i>←</i>Dashboard</a>
        </div>
      </div>

      <div class="mt-3 mb-2">
        <form method="get" class="filter-row">
          <div>
            <label class="form-label small mb-1">Dari</label>
            <input type="date" name="dari" class="form-control form-control-sm" value="<?= htmlspecialchars($dari) ?>">
          </div>
          <div>
            <label class="form-label small mb-1">Sampai</label>
            <input type="date" name="sampai" class="form-control form-control-sm" value="<?= htmlspecialchars($sampai) ?>">
          </div>
          <div>
            <label class="form-label small mb-1">Kasir</label>
            <select name="kasir" class="form-select form-select-sm">
              <option value="0">— Semua Kasir —</option>
              <?php foreach($kasirs as $k): ?>
                <option value="<?= intval($k['id_pengguna']) ?>" <?= ($kasir == intval($k['id_pengguna'])) ? 'selected' : '' ?>><?= htmlspecialchars($k['username']) ?></option>
              <?php endforeach; ?>
            </select>
          </div>
          <div style="min-width:220px;">
            <label class="form-label small mb-1">Cari (ID atau username)</label>
            <input type="text" name="q" class="form-control form-control-sm" value="<?= htmlspecialchars($q) ?>" placeholder="Cari ID atau username...">
          </div>
          <div style="align-self:end;">
            <button class="btn btn-sm btn-outline-secondary" type="submit">Filter</button>
            <a class="btn btn-sm btn-grey" href="transaksi_list.php">Reset</a>
            <!-- tombol export CSV (preserve current filters) -->
            <a class="btn btn-sm btn-green" href="<?= 'transaksi_list.php?' . http_build_query(array_filter(['dari'=>$dari,'sampai'=>$sampai,'kasir'=>($kasir>0?$kasir:null),'q'=>($q!==''?$q:null),'export'=>'csv'])) ?>">Export CSV</a>
          </div>
        </form>
      </div>

      <div class="mb-2 text-muted small">
        Menampilkan halaman <?= $page ?> — total <?= intval($total) ?> transaksi.
      </div>

      <div class="table-responsive">
        <table class="table table-bordered table-striped">
          <thead>
            <tr><th style="width:90px">ID</th><th style="width:180px">Tanggal</th><th>Kasir</th><th style="width:160px">Total</th><th style="width:120px">Aksi</th></tr>
          </thead>
          <tbody>
            <?php if (!$res || $res->num_rows == 0): ?>
              <tr><td colspan="5" class="text-center text-muted">Tidak ada transaksi.</td></tr>
            <?php else: ?>
              <?php while ($row = $res->fetch_assoc()): ?>
                <tr>
                  <td><?= intval($row['id_transaksi']) ?></td>
                  <td><?= htmlspecialchars($row['tanggal']) ?></td>
                  <td><?= htmlspecialchars($row['username']) ?></td>
                  <td class="text-end"><?= rp(floatval($row['total_harga'])) ?></td>
                  <td>
                    <a class="btn-blue btn btn-sm" href="transaksi_detail.php?id=<?= intval($row['id_transaksi']) ?>">Detail</a>
                    <a class="btn btn-sm btn-green" href="cetak_transaksi.php?id=<?= intval($row['id_transaksi']) ?>" target="_blank">Cetak</a>
                  </td>
                </tr>
              <?php endwhile; ?>
            <?php endif; ?>
          </tbody>
        </table>
      </div>

      <!-- pagination -->
      <nav aria-label="Page navigation">
        <ul class="pagination">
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

          <li class="page-item <?= ($page >= $total_pages) ? 'disabled' : '' ?>">
            <a class="page-link" href="<?= ($page >= $total_pages) ? '#' : build_page_url($page + 1) ?>">Berikutnya</a>
          </li>
        </ul>
      </nav>

    </div> <!-- end container-modern -->
  </div> <!-- end page-wrapper -->

  <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
