<?php
// pengguna.php
include 'auth.php';
require_peran(['Admin']); // hanya Admin boleh akses halaman user management
include 'config/koneksi.php';

/* ==========================
   HANDLER: TAMBAH PENGGUNA
========================== */
if (isset($_POST['tambah'])) {
    $username = trim($_POST['username']);
    $nama = trim($_POST['nama_lengkap']);
    $id_peran = intval($_POST['id_peran']);
    $password = $_POST['password'];

    // validasi sederhana
    if (empty($username) || empty($password) || $id_peran <= 0) {
        $error = "Username, password, dan peran harus diisi.";
    } else {
        // cek apakah username sudah ada
        $cek = $koneksi->prepare("SELECT id_pengguna FROM pengguna WHERE username = ? LIMIT 1");
        $cek->bind_param("s", $username);
        $cek->execute();
        $rcek = $cek->get_result();
        if ($rcek->num_rows > 0) {
            $error = "Username sudah terpakai.";
        } else {
            // hash password
            $hash = password_hash($password, PASSWORD_DEFAULT);
            $ins = $koneksi->prepare("INSERT INTO pengguna (username, password, nama_lengkap, id_peran) VALUES (?, ?, ?, ?)");
            $ins->bind_param("sssi", $username, $hash, $nama, $id_peran);
            if ($ins->execute()) {
                header("Location: pengguna.php?pesan=ditambah");
                exit;
            } else {
                $error = "Gagal tambah pengguna: " . $ins->error;
            }
            $ins->close();
        }
        $cek->close();
    }
}

/* ==========================
   HANDLER: UPDATE PENGGUNA
   - jika password dikosongkan, tidak diubah
========================== */
if (isset($_POST['update'])) {
    $id_pengguna = intval($_POST['id_pengguna']);
    $username = trim($_POST['username']);
    $nama = trim($_POST['nama_lengkap']);
    $id_peran = intval($_POST['id_peran']);
    $password = isset($_POST['password']) ? $_POST['password'] : '';

    if ($username === '' || $id_peran <= 0) {
        $error = "Username dan peran harus diisi.";
    } else {
        // cek username conflict (kecuali milik user ini)
        $cek = $koneksi->prepare("SELECT id_pengguna FROM pengguna WHERE username = ? AND id_pengguna != ? LIMIT 1");
        $cek->bind_param("si", $username, $id_pengguna);
        $cek->execute();
        $rcek = $cek->get_result();
        if ($rcek->num_rows > 0) {
            $error = "Username sudah dipakai oleh pengguna lain.";
        } else {
            if ($password !== '') {
                $hash = password_hash($password, PASSWORD_DEFAULT);
                $stmt = $koneksi->prepare("UPDATE pengguna SET username = ?, password = ?, nama_lengkap = ?, id_peran = ? WHERE id_pengguna = ?");
                $stmt->bind_param("ssssi", $username, $hash, $nama, $id_peran, $id_pengguna);
            } else {
                $stmt = $koneksi->prepare("UPDATE pengguna SET username = ?, nama_lengkap = ?, id_peran = ? WHERE id_pengguna = ?");
                $stmt->bind_param("ssii", $username, $nama, $id_peran, $id_pengguna);
            }

            if ($stmt->execute()) {
                header("Location: pengguna.php?pesan=diupdate");
                exit;
            } else {
                $error = "Gagal memperbarui pengguna: " . $stmt->error;
            }
            $stmt->close();
        }
        $cek->close();
    }
}

/* ==========================
   HANDLER: HAPUS PENGGUNA (GET ?hapus=ID setelah konfirmasi modal)
========================== */
if (isset($_GET['hapus'])) {
    $id_hapus = intval($_GET['hapus']);
    // jangan biarkan admin hapus akunnya sendiri
    if ($id_hapus == $_SESSION['id_pengguna']) {
        $error = "Anda tidak dapat menghapus akun sendiri.";
    } else {
        $del = $koneksi->prepare("DELETE FROM pengguna WHERE id_pengguna = ?");
        $del->bind_param("i", $id_hapus);
        if ($del->execute()) {
            header("Location: pengguna.php?pesan=dihapus");
            exit;
        } else {
            $error = "Gagal hapus pengguna: " . $del->error;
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
    $stmt = $koneksi->prepare("SELECT * FROM pengguna WHERE id_pengguna = ?");
    $stmt->bind_param("i", $id_edit);
    $stmt->execute();
    $resEdit = $stmt->get_result();
    if ($resEdit && $resEdit->num_rows > 0) {
        $edit_data = $resEdit->fetch_assoc();
    } else {
        $error = "Data pengguna yang ingin diedit tidak ditemukan.";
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
    // total count with role join
    $stmtCount = $koneksi->prepare("
        SELECT COUNT(*) AS total
        FROM pengguna u
        LEFT JOIN peran r ON u.id_peran = r.id_peran
        WHERE u.username LIKE ? OR u.nama_lengkap LIKE ? OR r.nama_peran LIKE ?
    ");
    $stmtCount->bind_param("sss", $pattern, $pattern, $pattern);
    $stmtCount->execute();
    $total = $stmtCount->get_result()->fetch_assoc()['total'];
    $stmtCount->close();

    // fetch page
    $stmt = $koneksi->prepare("
        SELECT u.id_pengguna, u.username, u.nama_lengkap, u.id_peran, r.nama_peran
        FROM pengguna u
        LEFT JOIN peran r ON u.id_peran = r.id_peran
        WHERE u.username LIKE ? OR u.nama_lengkap LIKE ? OR r.nama_peran LIKE ?
        ORDER BY u.id_pengguna DESC
        LIMIT ?, ?
    ");
    $stmt->bind_param("sssii", $pattern, $pattern, $pattern, $offset, $per_page);
    $stmt->execute();
    $res = $stmt->get_result();
} else {
    // total count
    $resCount = $koneksi->query("SELECT COUNT(*) AS total FROM pengguna");
    $total = $resCount->fetch_assoc()['total'];

    // fetch page
    $stmt = $koneksi->prepare("
        SELECT u.id_pengguna, u.username, u.nama_lengkap, u.id_peran, r.nama_peran
        FROM pengguna u
        LEFT JOIN peran r ON u.id_peran = r.id_peran
        ORDER BY u.id_pengguna DESC
        LIMIT ?, ?
    ");
    $stmt->bind_param("ii", $offset, $per_page);
    $stmt->execute();
    $res = $stmt->get_result();
}

// total pages
$total_pages = ($total > 0) ? ceil($total / $per_page) : 1;

/* ==========================
   ambil list peran untuk dropdown (pakai array supaya bisa dipakai ulang)
========================== */
$peranRes = $koneksi->query("SELECT * FROM peran ORDER BY nama_peran ASC");
$perans = [];
while ($r = $peranRes->fetch_assoc()) $perans[] = $r;

/* ==========================
   UTILS: build page url
========================== */
function build_page_url($page_num) {
    $params = [];
    if (isset($_GET['q']) && trim($_GET['q']) !== '') $params['q'] = trim($_GET['q']);
    $params['page'] = $page_num;
    return 'pengguna.php?' . http_build_query($params);
}
?>
<!doctype html>
<html>
<head>
  <meta charset="utf-8">
  <title>Manajemen Pengguna</title>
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
.container-modern{background:var(--glass);border-radius:18px;padding:30px;box-shadow:0 25px 60px rgba(0,0,0,0.12);backdrop-filter:blur(8px);max-width:1300px;width:100%;opacity:0;transform:translateY(18px) scale(.995);animation:fadeInUp 700ms cubic-bezier(.2,.9,.2,1) forwards;animation-delay:120ms;}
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
              <!-- user icon -->
              <svg width="20" height="20" viewBox="0 0 24 24" fill="none" xmlns="http://www.w3.org/2000/svg" aria-hidden="true">
                <path d="M12 12a4 4 0 100-8 4 4 0 000 8z" fill="rgba(255,255,255,0.85)"/>
                <path d="M4 20a8 8 0 0116 0" fill="rgba(0,0,0,0.08)"/>
              </svg>
            </span>
            <span>Manajemen Pengguna</span>
          </div>
          </div>

        <div style="margin-left:auto;">
          <a href="index.php" class="back-dashboard"><i>←</i>Dashboard</a>
        </div>
      </div>

      <?php if (!empty($_GET['pesan'])): ?>
        <div class="alert alert-success mt-3">
          <?php if ($_GET['pesan']=='ditambah') echo "Pengguna berhasil ditambah."; if ($_GET['pesan']=='dihapus') echo "Pengguna berhasil dihapus."; if ($_GET['pesan']=='diupdate') echo "Pengguna berhasil diperbarui."; ?>
        </div>
      <?php endif; ?>

      <?php if (!empty($error)): ?>
        <div class="alert alert-danger"><?= htmlspecialchars($error) ?></div>
      <?php endif; ?>

      <div class="row mt-3">
        <div class="col-md-7">
          <div class="d-flex justify-content-between align-items-center mb-2">
            <h4 class="mb-0">Daftar Pengguna</h4>
            <form method="get" class="search-box ms-auto">
              <input type="text" name="q" value="<?= htmlspecialchars($q) ?>" class="form-control form-control-sm" placeholder="Cari username, nama, atau peran...">
              <button class="btn btn-sm btn-outline-secondary" type="submit">Cari</button>
              <?php if ($q !== ''): ?><a href="pengguna.php" class="btn btn-sm btn-secondary">Reset</a><?php endif; ?>
            </form>
          </div>

          <div class="mb-2 text-muted small">
            Menampilkan <?= min($per_page, max(0, $total - $offset)) ?> item pada halaman <?= $page ?> — total <?= $total ?> hasil.
          </div>

          <table class="table table-bordered">
            <thead><tr><th style="width:80px">ID</th><th>Username</th><th>Nama Lengkap</th><th>Peran</th><th style="width:180px">Aksi</th></tr></thead>
            <tbody>
              <?php if ($res && $res->num_rows > 0): ?>
                <?php while($row = $res->fetch_assoc()): ?>
                  <tr>
                    <td><?= intval($row['id_pengguna']) ?></td>
                    <td><?= htmlspecialchars($row['username']) ?></td>
                    <td><?= htmlspecialchars($row['nama_lengkap']) ?></td>
                    <td><?= htmlspecialchars($row['nama_peran']) ?></td>
                    <td>
                      <a class="btn-blue" href="pengguna.php?edit=<?= $row['id_pengguna'] ?>">Edit</a>

                      <?php if ($row['id_pengguna'] != $_SESSION['id_pengguna']): ?>
                        <button class="btn-red btn-delete" data-id="<?= $row['id_pengguna'] ?>" data-username="<?= htmlspecialchars($row['username'], ENT_QUOTES) ?>">Hapus</button>
                      <?php else: ?>
                        <button class="btn-grey" disabled>Hapus</button>
                      <?php endif; ?>
                    </td>
                  </tr>
                <?php endwhile; ?>
              <?php else: ?>
                <tr><td colspan="5" class="text-center text-muted">Tidak ada data pengguna.</td></tr>
              <?php endif; ?>
            </tbody>
          </table>

          <!-- pagination -->
          <nav aria-label="Page navigation example">
            <ul class="pagination">
              <li class="page-item <?= ($page <= 1) ? 'disabled' : '' ?>"><a class="page-link" href="<?= ($page <=1) ? '#' : build_page_url($page-1) ?>">Sebelumnya</a></li>
              <?php
                $start = max(1, $page - 3);
                $end = min($total_pages, $page + 3);
                if ($start > 1) { echo '<li class="page-item"><a class="page-link" href="'.build_page_url(1).'">1</a></li>'; if ($start>2) echo '<li class="page-item disabled"><span class="page-link">…</span></li>'; }
                for ($i=$start;$i<=$end;$i++): ?>
                  <li class="page-item <?= ($i==$page)?'active':'' ?>"><a class="page-link" href="<?= build_page_url($i) ?>"><?= $i ?></a></li>
              <?php endfor;
                if ($end < $total_pages) { if ($end < $total_pages-1) echo '<li class="page-item disabled"><span class="page-link">…</span></li>'; echo '<li class="page-item"><a class="page-link" href="'.build_page_url($total_pages).'">'.$total_pages.'</a></li>'; }
              ?>
              <li class="page-item <?= ($page >= $total_pages) ? 'disabled' : '' ?>"><a class="page-link" href="<?= ($page >= $total_pages) ? '#' : build_page_url($page+1) ?>">Berikutnya</a></li>
            </ul>
          </nav>

        </div>

        <div class="col-md-5">
          <?php if ($edit_data): ?>
            <h4>Edit Pengguna</h4>
            <form method="post" id="form-edit" autocomplete="off">
              <input type="hidden" name="id_pengguna" value="<?= intval($edit_data['id_pengguna']) ?>">
              <div class="mb-3">
                <label class="form-label">Username</label>
                <input type="text" name="username" class="form-control" required value="<?= htmlspecialchars($edit_data['username']) ?>">
              </div>
              <div class="mb-3">
                <label class="form-label">Password (kosongkan jika tidak ingin mengubah)</label>
                <input type="password" name="password" class="form-control" autocomplete="new-password">
              </div>
              <div class="mb-3">
                <label class="form-label">Nama Lengkap</label>
                <input type="text" name="nama_lengkap" class="form-control" value="<?= htmlspecialchars($edit_data['nama_lengkap']) ?>">
              </div>
              <div class="mb-3">
                <label class="form-label">Peran</label>
                <select name="id_peran" class="form-select" required>
                  <option value="">-- Pilih Peran --</option>
                  <?php foreach($perans as $p): ?>
                    <option value="<?= $p['id_peran'] ?>" <?= ($p['id_peran'] == $edit_data['id_peran'])? 'selected' : '' ?>><?= htmlspecialchars($p['nama_peran']) ?></option>
                  <?php endforeach; ?>
                </select>
              </div>

              <button class="btn-green" name="update">Simpan Perubahan</button>
              <a href="pengguna.php" class="btn-grey ms-2">Batal</a>
            </form>
          <?php else: ?>
            <h4>Tambah Pengguna</h4>
            <form method="post" autocomplete="off">
              <div class="mb-3">
                <label class="form-label">Username</label>
                <input type="text" name="username" class="form-control" required>
              </div>
              <div class="mb-3">
                <label class="form-label">Password</label>
                <input type="password" name="password" class="form-control" required>
                <div class="form-text">Password akan di-hash otomatis.</div>
              </div>
              <div class="mb-3">
                <label class="form-label">Nama Lengkap</label>
                <input type="text" name="nama_lengkap" class="form-control">
              </div>
              <div class="mb-3">
                <label class="form-label">Peran</label>
                <select name="id_peran" class="form-select" required>
                  <option value="">-- Pilih Peran --</option>
                  <?php foreach($perans as $p): ?>
                    <option value="<?= $p['id_peran'] ?>"><?= htmlspecialchars($p['nama_peran']) ?></option>
                  <?php endforeach; ?>
                </select>
              </div>

              <button class="btn-green" name="tambah">Tambah Pengguna</button>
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
          <p id="deleteModalBody">Yakin ingin menghapus pengguna ini?</p>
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
              var username = this.getAttribute('data-username') || 'pengguna ini';
              deleteModalBody.textContent = "Yakin ingin menghapus pengguna \"" + username + "\"? Tindakan ini tidak bisa dibatalkan.";
              confirmBtn.setAttribute('href', 'pengguna.php?hapus=' + encodeURIComponent(id));
              deleteModal.show();
          });
      });
  })();
  </script>

</body>
</html>
