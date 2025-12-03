<?php
// ubah_password.php - ubah password dengan validasi, hashing, fallback, redirect ke dashboard
include 'auth.php';
include 'config/koneksi.php';
require_peran(['Admin','Manajer','Kasir']);

$id_pengguna = intval($_SESSION['id_pengguna'] ?? 0);
if ($id_pengguna <= 0) { header('Location: login.php'); exit; }

$error = '';
$success = '';
$auto_redirect = false;

if (isset($_POST['ganti_password'])) {
    $current = $_POST['current_password'] ?? '';
    $new = $_POST['new_password'] ?? '';
    $confirm = $_POST['confirm_password'] ?? '';

    if ($current === '' || $new === '' || $confirm === '') {
        $error = "Semua field harus diisi.";
    } elseif ($new !== $confirm) {
        $error = "Password baru dan konfirmasi tidak cocok.";
    } elseif (strlen($new) < 8) {
        $error = "Password baru minimal 8 karakter.";
    } else {
        // ambil hash password saat ini
        $stmt = $koneksi->prepare("SELECT password FROM pengguna WHERE id_pengguna = ? LIMIT 1");
        $stmt->bind_param('i', $id_pengguna);
        $stmt->execute();
        $res = $stmt->get_result();
        $row = $res->fetch_assoc();
        $stmt->close();

        if (!$row) {
            $error = "User tidak ditemukan.";
        } else {
            $hash = $row['password'];
            $verified = false;
            if (password_verify($current, $hash)) $verified = true;
            elseif ($current === $hash) $verified = true; // fallback plaintext (hapus nanti)
            if (!$verified) {
                $error = "Password saat ini salah.";
            } else {
                $new_hash = password_hash($new, PASSWORD_DEFAULT);
                $up = $koneksi->prepare("UPDATE pengguna SET password = ? WHERE id_pengguna = ?");
                $up->bind_param('si', $new_hash, $id_pengguna);
                if ($up->execute()) {
                    $success = "Password berhasil diubah. Mengarahkan ke dashboard...";
                    $auto_redirect = true;
                    header("Refresh:1; url=index.php");
                } else {
                    $error = "Gagal update password: " . $up->error;
                }
                $up->close();
            }
        }
    }
}

function esc($s){ return htmlspecialchars($s ?? '', ENT_QUOTES, 'UTF-8'); }
?>
<!doctype html>
<html>
<head>
  <meta charset="utf-8">
  <title>Ubah Password</title>
  <meta name="viewport" content="width=device-width,initial-scale=1">
  <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css">
  <style>
:root{--g1:#7bd389;--g2:#4fc3f7;--g3:#8e6cff;--card-bg:rgba(255,255,255,0.96);--muted:rgba(11,32,48,0.65)}
body{min-height:100vh;margin:0;font-family:Inter,system-ui,Arial;background:linear-gradient(120deg,var(--g1),var(--g2),var(--g3));background-size:300% 300%;animation:gradientShift 12s ease infinite;color:#071724;padding:28px}
@keyframes gradientShift{0%{background-position:0% 50%}50%{background-position:100% 50%}100%{background-position:0% 50%}}
.container-modern{max-width:760px;background:var(--card-bg);border-radius:16px;padding:26px;box-shadow:0 30px 60px rgba(6,24,60,0.12);backdrop-filter:blur(6px);margin:0 auto}
.page-title{font-weight:800;background:linear-gradient(90deg,#2ecc71,#27ae60,#3498db);background-clip:text;-webkit-text-fill-color:transparent;font-size:20px}
.form-actions{display:flex;gap:10px}
.small-muted{color:var(--muted)}
.strength { height:8px; border-radius:8px; background:#eee; overflow:hidden; }
.strength > i { display:block; height:100%; width:0%; transition: width .25s ease; }
.strength.weak > i { width:33%; background:#ff6b6b; }
.strength.fair > i { width:66%; background:#f6c85f; }
.strength.good > i { width:100%; background:#2ecc71; }
@media(max-width:700px){body{padding:14px}.container-modern{padding:18px}}
  </style>
</head>
<body>
  <div class="container-modern">
    <div class="mb-3 d-flex justify-content-between align-items-center">
      <div>
        <div class="page-title">Ubah Password</div>
        <div class="small-muted">Ganti password akun Anda secara aman</div>
      </div>
      <div>
        <a class="btn btn-ghost" href="profile.php">← Kembali ke Profil</a>
      </div>
    </div>

    <?php if ($error): ?><div class="alert alert-danger"><?= esc($error) ?></div><?php endif; ?>
    <?php if ($success): ?><div class="alert alert-success"><?= esc($success) ?></div><?php endif; ?>

    <form method="post" autocomplete="off" novalidate>
      <div class="mb-3">
        <label class="form-label">Password Saat ini</label>
        <input type="password" name="current_password" id="current_password" class="form-control" required>
      </div>

      <div class="mb-3">
        <label class="form-label">Password Baru</label>
        <input type="password" name="new_password" id="new_password" class="form-control" minlength="8" required>
        <div class="form-text small-muted">Minimal 8 karakter. Gunakan kombinasi huruf besar/kecil, angka, dan simbol jika memungkinkan.</div>
        <div style="margin-top:8px;">
          <div id="pwStrength" class="strength"><i></i></div>
          <div id="pwLabel" class="small-muted" style="margin-top:6px;">Kekuatan: -</div>
        </div>
      </div>

      <div class="mb-3">
        <label class="form-label">Konfirmasi Password Baru</label>
        <input type="password" name="confirm_password" id="confirm_password" class="form-control" minlength="8" required>
      </div>

      <div class="form-actions">
        <button class="btn btn-primary" name="ganti_password" type="submit">Ganti Password & Kembali ke Dashboard</button>
        <a class="btn btn-secondary" href="index.php">Batal</a>
      </div>
    </form>

    <footer class="mt-4 small-muted">&copy; <?= date('Y') ?> 2025 | Pemograman Web 2 </footer>
  </div>

<script>
(function(){
  var pw = document.getElementById('new_password');
  var label = document.getElementById('pwLabel');
  var bar = document.getElementById('pwStrength');

  function scorePassword(s){
    var score = 0;
    if (!s) return 0;
    // length
    if (s.length >= 8) score += 1;
    if (s.length >= 12) score += 1;
    // variations
    if (/[a-z]/.test(s)) score += 1;
    if (/[A-Z]/.test(s)) score += 1;
    if (/[0-9]/.test(s)) score += 1;
    if (/[^A-Za-z0-9]/.test(s)) score += 1;
    return Math.min(score, 6);
  }

  function updateStrength(){
    var s = pw.value || '';
    var sc = scorePassword(s);
    if (sc <= 2) { bar.className = 'strength weak'; label.textContent = 'Kekuatan: Lemah'; }
    else if (sc <= 4) { bar.className = 'strength fair'; label.textContent = 'Kekuatan: Cukup'; }
    else { bar.className = 'strength good'; label.textContent = 'Kekuatan: Kuat'; }
  }

  if (pw) pw.addEventListener('input', updateStrength);
  updateStrength();

})();
</script>
</body>
</html>
