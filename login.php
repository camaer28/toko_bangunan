<?php
// login.php (versi modern & konsisten)
session_start();
include 'config/koneksi.php'; // pastikan $koneksi (mysqli) tersedia

// kalau sudah login, redirect ke dashboard
if (!empty($_SESSION['id_pengguna'])) {
    header("Location: index.php");
    exit;
}

$pesan = '';
if (isset($_POST['login'])) {
    $user = trim($_POST['username']);
    $pass = $_POST['password'];

    // prepared statement untuk keamanan
    $stmt = $koneksi->prepare("SELECT p.id_pengguna, p.username, p.password, r.nama_peran 
                               FROM pengguna p
                               LEFT JOIN peran r ON p.id_peran = r.id_peran
                               WHERE p.username = ? LIMIT 1");
    $stmt->bind_param('s', $user);
    $stmt->execute();
    $res = $stmt->get_result();
    $data = $res->fetch_assoc();
    $stmt->close();

    if ($data) {
        $dbPass = $data['password'];

        // Jika password di DB sudah di-hash: gunakan password_verify
        if (password_verify($pass, $dbPass)) {
            // login sukses (hashed)
            $_SESSION['id_pengguna'] = $data['id_pengguna'];
            $_SESSION['username'] = $data['username'];
            $_SESSION['nama_peran'] = $data['nama_peran'] ?? 'Pengguna';
            header("Location: index.php");
            exit;
        }

        // === OPSI FALLBACK (sementara) ===
        // Jika di DB masih plaintext (sementara), cek langsung.
        // Hapus bagian ini setelah semua password di-hash.
        if ($pass === $dbPass) {
            $_SESSION['id_pengguna'] = $data['id_pengguna'];
            $_SESSION['username'] = $data['username'];
            $_SESSION['nama_peran'] = $data['nama_peran'] ?? 'Pengguna';
            header("Location: index.php");
            exit;
        }
        // ==================================

        $pesan = "Password salah. Periksa kembali kredensial Anda.";
    } else {
        $pesan = "Username tidak ditemukan.";
    }
}
?>
<!doctype html>
<html>
<head>
  <meta charset="utf-8">
  <title>Login | Toko Bahan Bangunan</title>
  <meta name="viewport" content="width=device-width,initial-scale=1">
  <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css">
  <style>
:root { --g1:#7bd389; --g2:#4fc3f7; --g3:#8e6cff; --glass: rgba(255,255,255,0.96); }
html,body { height:100%; }
body {
  min-height:100vh; margin:0; font-family:system-ui,-apple-system,Segoe UI,Roboto,"Helvetica Neue",Arial;
  background: linear-gradient(120deg,var(--g1),var(--g2),var(--g3));
  background-size:300% 300%; animation: gradientShift 12s ease infinite; color:#0b2030;
}
@keyframes gradientShift {0%{background-position:0% 50%}50%{background-position:100% 50%}100%{background-position:0% 50%}}

.page-wrapper{min-height:100vh;display:flex;align-items:center;justify-content:center;padding:28px;}
.card-login{
  width:100%;
  max-width:420px;
  background:var(--glass);
  border-radius:16px;
  padding:28px;
  box-shadow: 0 30px 60px rgba(6,24,60,0.12);
  backdrop-filter: blur(6px);
  transform: translateY(6px);
}

/* title */
.brand-title{display:flex;align-items:center;gap:12px;margin-bottom:6px}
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
.brand-icon{
  width:56px;height:56px;border-radius:12px;display:inline-flex;align-items:center;justify-content:center;
  background:linear-gradient(180deg,rgba(255,255,255,0.2),rgba(255,255,255,0.06));
  box-shadow:0 8px 22px rgba(9,30,60,0.06);
}
.brand-name{font-size:25px;font-weight:800; background:linear-gradient(90deg,#2ecc71,#27ae60,#3498db);background-clip:text; -webkit-text-fill-color:transparent;}

/* form */
.form-label { font-weight:600; font-size:13px; color:rgba(11,32,48,0.85); }
.btn-primary.custom { background: linear-gradient(90deg,#2ecc71,#27ae60); border:none; padding:10px 14px; font-weight:700; border-radius:10px; box-shadow:0 6px 20px rgba(39,174,96,0.12); }
.btn-primary.custom:hover { transform:translateY(-2px); box-shadow:0 10px 28px rgba(39,174,96,0.18); }

/* help text */
.small-muted { color: rgba(11,32,48,0.6); font-size:13px; margin-top:8px; }

/* responsive */
@media (max-width:480px){ .card-login{padding:20px} .brand-name{font-size:18px} }
  </style>
</head>
<body>
  <div class="page-wrapper">
    <div class="card-login">
      <div class="brand-title">
        <div class="title-icon" aria-hidden="true">
          <!-- simple logo -->
          <svg width="26" height="26" viewBox="0 0 24 24" fill="none" xmlns="http://www.w3.org/2000/svg" aria-hidden="true">
            <path d="M3 7h18v10H3z" fill="rgba(255,255,255,0.85)"/>
            <path d="M7 11h10v2H7z" fill="rgba(0,0,0,0.08)"/>
          </svg>
        </div>
        <div>
          <div class="brand-name">Toko Bahan Bangunan</div>
        </div>
      </div>

      <?php if (!empty($pesan)): ?>
        <div class="alert alert-danger"><?= htmlspecialchars($pesan) ?></div>
      <?php endif; ?>

      <form method="POST" autocomplete="off" novalidate>
        <div class="mb-3">
          <label class="form-label">Username</label>
          <input type="text" name="username" class="form-control form-control-lg" placeholder="Masukkan username" required autofocus>
        </div>

        <div class="mb-3">
          <label class="form-label">Password</label>
          <input type="password" name="password" class="form-control form-control-lg" placeholder="Masukkan password" required>
        </div>

        <div class="d-grid gap-2 mt-2">
          <button name="login" class="btn btn-primary custom">Login</button>
        </div>

        <div class="small-muted text-center mt-3">
          Jika mengalami masalah login, hubungi administrator.
        </div>
      </form>
    </div>
  </div>

  <!-- bootstrap bundle -->
  <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
