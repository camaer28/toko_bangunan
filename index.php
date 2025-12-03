<?php
include 'auth.php';
include 'config/koneksi.php';

// ambil role & username dari session
$username_session = isset($_SESSION['username']) ? $_SESSION['username'] : 'User';
$role_session = isset($_SESSION['nama_peran']) ? $_SESSION['nama_peran'] : 'Pengguna';
$id_session = intval($_SESSION['id_pengguna'] ?? 0);

/* =========================
   AMBIL DATA PENGGUNA (avatar, nama_lengkap)
   - Jika kolom tidak ada, kita tetap fallback aman
========================= */
$user_avatar = '';
$user_namalengkap = '';
if ($id_session > 0) {
    // pastikan kolom avatar ada
    $hasAvatar = ($koneksi->query("SHOW COLUMNS FROM pengguna LIKE 'avatar'")->num_rows > 0);
    $selectCols = "username";
    if ($hasAvatar) $selectCols .= ", avatar";
    // cek nama_lengkap juga
    if ($koneksi->query("SHOW COLUMNS FROM pengguna LIKE 'nama_lengkap'")->num_rows > 0) $selectCols .= ", nama_lengkap";

    $stmtU = $koneksi->prepare("SELECT $selectCols FROM pengguna WHERE id_pengguna = ? LIMIT 1");
    $stmtU->bind_param('i', $id_session);
    $stmtU->execute();
    $resU = $stmtU->get_result();
    if ($resU && $resU->num_rows > 0) {
        $ud = $resU->fetch_assoc();
        $user_namalengkap = $ud['nama_lengkap'] ?? '';
        if ($hasAvatar && !empty($ud['avatar'])) {
            // hanya gunakan path jika file ada di server (lebih aman)
            $possible = __DIR__ . '/' . $ud['avatar'];
            if (file_exists($possible)) {
                // simpan path relatif untuk src
                $user_avatar = $ud['avatar'];
            } else {
                // kalau file tidak ada, jangan pakai
                $user_avatar = '';
            }
        }
    }
    $stmtU->close();
}

/* =========================
   DATA: statistik & list
========================= */
// 1. Hitung jumlah produk
$res_produk = $koneksi->query("SELECT COUNT(*) AS total_produk FROM produk");
$total_produk = intval($res_produk->fetch_assoc()['total_produk'] ?? 0);

// 2. Hitung jumlah supplier
$res_supplier = $koneksi->query("SELECT COUNT(*) AS total_supplier FROM supplier");
$total_supplier = intval($res_supplier->fetch_assoc()['total_supplier'] ?? 0);

// 3. Jumlah transaksi hari ini + omzet
$res_trx_today = $koneksi->query("SELECT COUNT(*) AS total_trx_today, COALESCE(SUM(total_harga),0) AS omzet_today
                                  FROM transaksi
                                  WHERE DATE(tanggal) = CURDATE()");
$data_trx_today = $res_trx_today->fetch_assoc();
$total_trx_today = intval($data_trx_today['total_trx_today'] ?? 0);
$omzet_today = floatval($data_trx_today['omzet_today'] ?? 0.0);

// 4. 5 transaksi terakhir
$res_trx_last = $koneksi->query("SELECT t.id_transaksi, t.tanggal, t.total_harga, u.username
                                 FROM transaksi t
                                 LEFT JOIN pengguna u ON t.id_kasir = u.id_pengguna
                                 ORDER BY t.tanggal DESC
                                 LIMIT 5");

// 5. Produk stok rendah
$stok_threshold = 5;
$res_stok_rendah = $koneksi->prepare("SELECT id_produk, nama_produk, stok FROM produk WHERE stok <= ? ORDER BY stok ASC LIMIT 10");
$res_stok_rendah->bind_param("i", $stok_threshold);
$res_stok_rendah->execute();
$stok_rendah_res = $res_stok_rendah->get_result();
$res_stok_rendah->close();

function rp($n) {
    return 'Rp ' . number_format($n, 0, ',', '.');
}

/* quick menu config */
$quick_menu_items = [
    ['title'=>'Kelola Produk','href'=>'produk.php','class'=>'green','roles'=>['Admin','Manajer']],
    ['title'=>'Kelola Supplier','href'=>'supplier.php','class'=>'orange','roles'=>['Admin','Manajer']],
    ['title'=>'Transaksi (Kasir)','href'=>'transaksi.php','class'=>'transaksi','roles'=>['Admin','Kasir']],
    ['title'=>'Lihat Transaksi','href'=>'transaksi_list.php','class'=>'ghost','roles'=>['Admin','Manajer','Kasir']],
    ['title'=>'Manajemen Pengguna','href'=>'pengguna.php','class'=>'blue','roles'=>['Admin']],
];

function initials($name) {
    $name = trim($name);
    if ($name === '') return 'U';
    $parts = preg_split('/\s+/', $name);
    $ini = strtoupper(substr($parts[0],0,1));
    if (count($parts) > 1) $ini .= strtoupper(substr($parts[count($parts)-1],0,1));
    return $ini;
}
?>
<!doctype html>
<html>
<head>
  <meta charset="utf-8">
  <title>Dashboard - Toko Bahan Bangunan</title>
  <meta name="viewport" content="width=device-width,initial-scale=1">
  <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css">
  <style>
:root {
  --g1: #7bd389;
  --g2: #4fc3f7;
  --g3: #8e6cff;
  --card-bg: rgba(255,255,255,0.96);
  --muted: rgba(11,32,48,0.65);
}

/* Animated gradient background */
html,body { height:100%; }
body {
  min-height: 100vh;
  margin: 0;
  font-family: Inter, system-ui, -apple-system, "Segoe UI", Roboto, "Helvetica Neue", Arial;
  background: linear-gradient(120deg, var(--g1), var(--g2), var(--g3));
  background-size: 300% 300%;
  animation: gradientShift 12s ease infinite;
  color: #071724;
}
@keyframes gradientShift { 0%{background-position:0% 50%}50%{background-position:100% 50%}100%{background-position:0% 50%} }

/* Centering wrapper */
.page-wrapper { min-height: 100vh; display: flex; align-items: center; justify-content: center; padding: 36px 16px; }

/* Glass container */
.container-modern {
  width: 100%; max-width: 1200px;
  background: var(--card-bg); border-radius: 16px; padding: 28px;
  box-shadow: 0 30px 60px rgba(6,24,60,0.12); backdrop-filter: blur(6px); overflow: hidden;
}

/* Header */
.header-row { display:flex; gap:12px; align-items:center; justify-content:space-between; flex-wrap:wrap; }
.page-title { display:flex; gap:12px; align-items:center; margin: 0; }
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

.title-text { font-size: 35px; font-weight: 800; line-height: 2; background: linear-gradient(90deg,#2ecc71,#27ae60,#3498db);background-clip: text; -webkit-text-fill-color: transparent; }

/* greeting area (modern) */
.greeting { display:flex; align-items:center; gap:12px; justify-content:flex-end; }
.avatar-btn {
  width:44px; height:44px; border-radius:10px; display:inline-flex; align-items:center; justify-content:center;
  background: linear-gradient(135deg, #ffffff, rgba(255,255,255,0.9)); color:#0b2030; font-weight:800; box-shadow:0 6px 18px rgba(9,30,60,0.06);
  border: none; cursor:pointer;
}
.avatar-img { width:44px; height:44px; border-radius:10px; object-fit:cover; display:block; }
.greeting-info { text-align:right; }
.greeting-name { font-weight:1000; font-size:20px; margin:0; }
.role-badge { display:inline-block; font-size:12px; padding:4px 8px; border-radius:999px; margin-top:4px; color:#fff; font-weight:700; }
.role-admin { background: linear-gradient(90deg,#2ecc71,#27ae60); }
.role-manajer { background: linear-gradient(90deg,#3498db,#2980b9); }
.role-kasir { background: linear-gradient(90deg,#34c759,#10b981); }
.role-default { background:#95a5a6; }

/* quick menu */
.quick-menu { display:flex; gap:8px; flex-wrap:wrap; margin-top:14px; justify-content:flex-end; }
.btn-quick { border-radius: 10px; padding: 8px 12px; font-weight:600; box-shadow: 0 6px 18px rgba(9,30,60,0.04); text-decoration:none; display:inline-flex; align-items:center; gap:8px; }
.btn-quick.green { background: linear-gradient(90deg,#2ecc71,#27ae60); color:#fff; }
.btn-quick.blue { background: linear-gradient(90deg,#3498db,#2980b9); color:#fff; }
.btn-quick.ghost { background: transparent; color: #0b2030; border: 1px solid rgba(11,32,48,0.06); }
.btn-quick.orange { background: linear-gradient(90deg,#f6c85f,#f39c12); color:#fff; }
.btn-quick.transaksi { background: linear-gradient(90deg,#34c759,#10b981); color:#fff; }

/* Stats grid */
.stats-grid { display:grid; grid-template-columns: repeat(4, 1fr); gap:18px; margin-top:20px; }
.stat-card { background: linear-gradient(180deg, #ffffff, #fbfbfb); border-radius: 12px; padding: 16px; box-shadow: 0 8px 22px rgba(9,30,60,0.04); }
.stat-title { color: var(--muted); font-size:13px; font-weight:600; margin-bottom:6px; }
.stat-value { font-size:26px; font-weight:800; margin:0; }

/* Recent & stok rendah */
.section-card { border-radius:12px; padding:18px; background:#fff; box-shadow: 0 12px 40px rgba(9,30,60,0.06); }
.section-title { font-weight:700; margin:0 0 8px 0; }
.table-sm th, .table-sm td { padding:10px 12px; vertical-align:middle; }

/* footer */
footer { color: var(--muted); margin-top:18px; font-size:13px; }

/* responsive */
@media (max-width:1100px) { .stats-grid { grid-template-columns: repeat(2, 1fr); } .quick-menu { justify-content:flex-start; } }
@media (max-width:700px) { .stats-grid { grid-template-columns: 1fr; } .title-text { font-size:18px; } .greeting-info { text-align:left; } .quick-menu { justify-content:flex-start; } }
  </style>
</head>
<body>
  <div class="page-wrapper">
    <div class="container-modern">

      <div class="header-row">
        <div>
          <div class="page-title">
            <div class="title-icon" aria-hidden="true">
              <svg width="26" height="26" viewBox="0 0 24 24" fill="none" xmlns="http://www.w3.org/2000/svg" aria-hidden="true">
                <rect x="3" y="3" width="7" height="8" rx="1" fill="rgba(255,255,255,0.9)"/>
                <rect x="14" y="3" width="7" height="5" rx="1" fill="rgba(255,255,255,0.9)"/>
                <rect x="14" y="10" width="7" height="11" rx="1" fill="rgba(255,255,255,0.9)"/>
                <rect x="3" y="12" width="7" height="8" rx="1" fill="rgba(255,255,255,0.9)"/>
              </svg>
            </div>
            <div>
              <div class="title-text">Toko Bahan Bangunan</div>
            </div>
          </div>
        </div>

        <div class="greeting" aria-live="polite">
          <!-- dropdown trigger (avatar) -->
          <div class="dropdown">
            <button class="avatar-btn dropdown-toggle" id="profileDropdownBtn" data-bs-toggle="dropdown" aria-expanded="false" aria-haspopup="true" title="<?= htmlspecialchars($username_session) ?>">
              <?php if (!empty($user_avatar)): ?>
                <img src="<?= htmlspecialchars($user_avatar) ?>" alt="avatar" class="avatar-img" />
              <?php else: ?>
                <?= htmlspecialchars(initials($username_session)) ?>
              <?php endif; ?>
            </button>
            <ul class="dropdown-menu dropdown-menu-end" aria-labelledby="profileDropdownBtn" style="min-width:220px;">
              <li class="px-3 py-2">
                <div style="display:flex;align-items:center;gap:12px;">
                  <div style="width:44px;height:44px;border-radius:8px;overflow:hidden;display:flex;align-items:center;justify-content:center;font-weight:800;color:#0b2030;">
                    <?php if (!empty($user_avatar)): ?>
                      <img src="<?= htmlspecialchars($user_avatar) ?>" alt="avatar" style="width:44px;height:44px;object-fit:cover;border-radius:8px;">
                    <?php else: ?>
                      <div style="width:44px;height:44px;border-radius:8px;background:#f6f7fb;display:flex;align-items:center;justify-content:center;font-weight:800;color:#0b2030;">
                        <?= htmlspecialchars(initials($username_session)) ?>
                      </div>
                    <?php endif; ?>
                  </div>
                  <div>
                    <div style="font-weight:800;"><?= htmlspecialchars($user_namalengkap ?: $username_session) ?></div>
                    <div style="font-size:13px;color:var(--muted);"><?= htmlspecialchars($role_session) ?></div>
                  </div>
                </div>
              </li>
              <li><hr class="dropdown-divider"></li>
              <li><a class="dropdown-item" href="profile.php">Profil Saya</a></li>
              <li><a class="dropdown-item" href="ubah_password.php">Ubah Password</a></li>
              <li><hr class="dropdown-divider"></li>
              <li><a class="dropdown-item text-danger" href="logout.php">Logout</a></li>
            </ul>
          </div>

          <div class="greeting-info">
            <div class="greeting-name"><?= htmlspecialchars($user_namalengkap ?: $username_session) ?></div>
            <?php
              $role_lower = strtolower($role_session);
              $badgeClass = 'role-default';
              if ($role_lower === 'admin') $badgeClass = 'role-admin';
              elseif ($role_lower === 'manajer' || $role_lower === 'manager') $badgeClass = 'role-manajer';
              elseif ($role_lower === 'kasir') $badgeClass = 'role-kasir';
            ?>
            <div>
              <span class="role-badge <?= $badgeClass ?>"><?= htmlspecialchars($role_session) ?></span>
            </div>
          </div>

        </div>
      </div>

      <!-- quick menu (render dynamic berdasarkan role) -->
      <div class="quick-menu" role="navigation" aria-label="Quick menu" style="margin-top:12px;">
        <?php foreach ($quick_menu_items as $item):
            $allowed = in_array($role_session, $item['roles']);
            if (!$allowed) continue;
        ?>
          <a class="btn-quick <?= htmlspecialchars($item['class']) ?>" href="<?= htmlspecialchars($item['href']) ?>"><?= htmlspecialchars($item['title']) ?></a>
        <?php endforeach; ?>
      </div>

      <!-- Stats -->
      <div class="stats-grid" role="region" aria-label="Statistik cepat">
        <div class="stat-card stat-card-1">
          <div class="stat-title">Total Produk</div>
          <div class="stat-value"><?= number_format($total_produk) ?></div>
          <div class="small" style="color:var(--muted); margin-top:6px;">Jumlah semua produk di katalog</div>
        </div>

        <div class="stat-card stat-card-2">
          <div class="stat-title">Total Supplier</div>
          <div class="stat-value"><?= number_format($total_supplier) ?></div>
          <div class="small" style="color:var(--muted); margin-top:6px;">Jumlah pemasok terdaftar</div>
        </div>

        <div class="stat-card stat-card-3">
          <div class="stat-title">Transaksi Hari Ini</div>
          <div class="stat-value"><?= number_format($total_trx_today) ?></div>
          <div class="small" style="color:var(--muted); margin-top:6px;">Per <?= date('d M Y') ?></div>
        </div>

        <div class="stat-card stat-card-4">
          <div class="stat-title">Omzet Hari Ini</div>
          <div class="stat-value"><?= rp($omzet_today) ?></div>
          <div class="small" style="color:var(--muted); margin-top:6px;">Total penjualan hari ini</div>
        </div>
      </div>

      <div class="row" style="margin-top:20px; gap:18px;">
        <div class="col-12 col-lg-7">
          <div class="section-card">
            <div style="display:flex; justify-content:space-between; align-items:center; gap:12px; margin-bottom:10px;">
              <div>
                <h5 class="section-title">5 Transaksi Terbaru</h5>
                <div class="small" style="color:var(--muted);">Riwayat singkat transaksi terbaru</div>
              </div>
              <div>
                <a href="transaksi_list.php" class="btn-quick ghost" style="padding:8px 10px;">Lihat Semua</a>
              </div>
            </div>

            <div class="table-responsive">
              <table class="table table-sm mb-0">
                <thead>
                  <tr>
                    <th style="width:80px">ID</th>
                    <th>Tanggal</th>
                    <th>Kasir</th>
                    <th class="text-end">Total</th>
                    <th style="width:110px"></th>
                  </tr>
                </thead>
                <tbody>
                  <?php if ($res_trx_last && $res_trx_last->num_rows > 0): ?>
                    <?php while ($r = $res_trx_last->fetch_assoc()): ?>
                      <tr>
                        <td><?= intval($r['id_transaksi']) ?></td>
                        <td><?= htmlspecialchars($r['tanggal']) ?></td>
                        <td><?= htmlspecialchars($r['username'] ?? '-') ?></td>
                        <td class="text-end"><?= rp($r['total_harga']) ?></td>
                        <td><a class="btn btn-sm btn-outline-primary" href="transaksi_detail.php?id=<?= intval($r['id_transaksi']) ?>">Detail</a></td>
                      </tr>
                    <?php endwhile; ?>
                  <?php else: ?>
                    <tr><td colspan="5" class="text-center text-muted">Belum ada transaksi.</td></tr>
                  <?php endif; ?>
                </tbody>
              </table>
            </div>
          </div>
        </div>

        <div class="col-12 col-lg-5">
          <div class="section-card">
            <div style="display:flex; justify-content:space-between; align-items:center; gap:12px; margin-bottom:10px;">
              <div>
                <h5 class="section-title">Produk Stok Rendah (≤ <?= intval($stok_threshold) ?>)</h5>
                <div class="small" style="color:var(--muted);">Segera restock agar tidak kehabisan</div>
              </div>
              <div>
                <a href="produk.php" class="btn-quick ghost" style="padding:8px 10px;">Kelola Produk</a>
              </div>
            </div>

            <?php if ($stok_rendah_res && $stok_rendah_res->num_rows > 0): ?>
              <div class="table-responsive">
                <table class="table table-sm mb-0">
                  <thead>
                    <tr><th>Produk</th><th style="width:90px">Stok</th><th style="width:120px"></th></tr>
                  </thead>
                  <tbody>
                    <?php while ($s = $stok_rendah_res->fetch_assoc()): ?>
                      <tr>
                        <td><?= htmlspecialchars($s['nama_produk']) ?></td>
                        <td><?= intval($s['stok']) ?></td>
                        <td>
                          <a class="btn btn-sm btn-outline-secondary" href="edit_produk.php?edit=<?= intval($s['id_produk']) ?>">Tambah Stok</a>
                        </td>
                      </tr>
                    <?php endwhile; ?>
                  </tbody>
                </table>
              </div>
            <?php else: ?>
              <p class="small-muted">Tidak ada produk stok rendah.</p>
            <?php endif; ?>
          </div>
        </div>
      </div>

      <footer>
        &copy; <?= date('Y') ?> | Pemograman Web 2 &nbsp;
      </footer>
    </div> <!-- end container-modern -->
  </div> <!-- end page-wrapper -->

  <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
  <script>
    // optional: keyboard accessibility — fokus ke dropdown ketika tombol dipicu via keyboard
    (function(){
      var btn = document.getElementById('profileDropdownBtn');
      if (btn) {
        btn.addEventListener('keydown', function(e){
          if (e.key === 'Enter' || e.key === ' ') {
            e.preventDefault();
            btn.click();
          }
        });
      }
    })();
  </script>
</body>
</html>
