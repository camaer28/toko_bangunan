<?php
// profile.php - lihat & edit profil (seragam dengan dashboard)
// - fitur: nama_lengkap, email, nomor_telp, avatar upload (GD thumbnail), auto-add columns jika belum ada
// - proteksi: auth.php required (harus ada session id_pengguna)
include 'auth.php';
include 'config/koneksi.php';
require_peran(['Admin','Manajer','Kasir']);

$id_pengguna = intval($_SESSION['id_pengguna'] ?? 0);
if ($id_pengguna <= 0) { header('Location: login.php'); exit; }

$error = '';
$success = '';

// ensure additional columns exist: email, nomor_telp, avatar, email_verified
$cols_needed = [
    'email' => "ALTER TABLE pengguna ADD COLUMN email VARCHAR(255) DEFAULT NULL",
    'nomor_telp' => "ALTER TABLE pengguna ADD COLUMN nomor_telp VARCHAR(50) DEFAULT NULL",
    'avatar' => "ALTER TABLE pengguna ADD COLUMN avatar VARCHAR(255) DEFAULT NULL",
    'email_verified' => "ALTER TABLE pengguna ADD COLUMN email_verified TINYINT(1) NOT NULL DEFAULT 0"
];
foreach ($cols_needed as $col => $alterSql) {
    $check = $koneksi->query("SHOW COLUMNS FROM pengguna LIKE '".$koneksi->real_escape_string($col)."'");
    if ($check && $check->num_rows == 0) {
        // try to add; ignore failures silently but capture error if needed
        @$koneksi->query($alterSql);
    }
}

// fetch current user data including optional columns
$selectCols = "id_pengguna, username, nama_lengkap";
$maybe = ['email','nomor_telp','avatar','email_verified'];
foreach ($maybe as $c) {
    $r = $koneksi->query("SHOW COLUMNS FROM pengguna LIKE '".$koneksi->real_escape_string($c)."'");
    if ($r && $r->num_rows > 0) $selectCols .= ", `$c`";
}
$stmt = $koneksi->prepare("SELECT $selectCols FROM pengguna WHERE id_pengguna = ? LIMIT 1");
$stmt->bind_param('i', $id_pengguna);
$stmt->execute();
$res = $stmt->get_result();
$user = $res->fetch_assoc();
$stmt->close();
if (!$user) { echo "Pengguna tidak ditemukan."; exit; }

// handle profile update
if (isset($_POST['update_profil'])) {
    $nama_lengkap = trim($_POST['nama_lengkap'] ?? '');
    $email = trim($_POST['email'] ?? '');
    $nomor_telp = trim($_POST['nomor_telp'] ?? '');

    if ($nama_lengkap === '') {
        $error = "Nama lengkap tidak boleh kosong.";
    } elseif ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $error = "Format email tidak valid.";
    } else {
        // handle avatar upload if ada
        $avatar_filename = $user['avatar'] ?? null;
        if (!empty($_FILES['avatar']['name'])) {
            $up = $_FILES['avatar'];
            if ($up['error'] === UPLOAD_ERR_OK) {
                // validate mime & extension
                $allowed = ['image/jpeg'=>'jpg','image/png'=>'png','image/webp'=>'webp'];
                $finfo = finfo_open(FILEINFO_MIME_TYPE);
                $mime = finfo_file($finfo, $up['tmp_name']);
                finfo_close($finfo);
                if (!array_key_exists($mime, $allowed)) {
                    $error = "Tipe file tidak didukung. Gunakan JPG/PNG/WEBP.";
                } elseif ($up['size'] > 3 * 1024 * 1024) {
                    $error = "Ukuran avatar maksimal 3MB.";
                } else {
                    // create uploads folder
                    $uploadDir = __DIR__ . '/uploads/avatars';
                    if (!is_dir($uploadDir)) mkdir($uploadDir, 0755, true);
                    // unique name
                    $ext = $allowed[$mime];
                    $base = 'avatar_'.$id_pengguna.'_'.time();
                    $target = $base . '.' . $ext;
                    $targetPath = $uploadDir . '/' . $target;
                    if (!move_uploaded_file($up['tmp_name'], $targetPath)) {
                        $error = "Gagal menyimpan file avatar.";
                    } else {
                        // create thumbnail 200x200 (maintain ratio, crop center)
                        $thumbPath = $uploadDir . '/' . $base . '_200.' . $ext;
                        // try GD
                        $ok = false;
                        if (function_exists('imagecreatefromstring')) {
                            $data = file_get_contents($targetPath);
                            $srcImg = @imagecreatefromstring($data);
                            if ($srcImg !== false) {
                                $w = imagesx($srcImg);
                                $h = imagesy($srcImg);
                                $size = 200;
                                // crop square center
                                if ($w > $h) {
                                    $src_x = intval(($w - $h) / 2);
                                    $src_y = 0;
                                    $src_w = $src_h = $h;
                                } else {
                                    $src_x = 0;
                                    $src_y = intval(($h - $w) / 2);
                                    $src_w = $src_h = $w;
                                }
                                $thumb = imagecreatetruecolor($size, $size);
                                // preserve transparency for png/webp
                                if ($ext === 'png' || $ext === 'webp') {
                                    imagealphablending($thumb, false);
                                    imagesavealpha($thumb, true);
                                    $transparent = imagecolorallocatealpha($thumb, 0, 0, 0, 127);
                                    imagefilledrectangle($thumb, 0, 0, $size, $size, $transparent);
                                }
                                imagecopyresampled($thumb, $srcImg, 0, 0, $src_x, $src_y, $size, $size, $src_w, $src_h);
                                // save
                                if ($ext === 'jpg' || $ext === 'jpeg') imagejpeg($thumb, $thumbPath, 90);
                                elseif ($ext === 'png') imagepng($thumb, $thumbPath);
                                elseif ($ext === 'webp') imagewebp($thumb, $thumbPath, 90);
                                imagedestroy($thumb);
                                imagedestroy($srcImg);
                                // remove original upload to save space (optional)
                                @unlink($targetPath);
                                $avatar_filename = 'uploads/avatars/' . basename($thumbPath);
                                $ok = true;
                            }
                        }
                        if (!$ok) {
                            // fallback: if GD not available or failed, keep original file path
                            $avatar_filename = 'uploads/avatars/' . $target;
                        }
                    }
                }
            } else {
                $error = "Upload error (code {$up['error']}).";
            }
        }

        // if no error, update DB
        if ($error === '') {
            // build update query dynamically depending on available columns
            $fields = ['nama_lengkap' => $nama_lengkap];
            // check columns
            $hasEmail = ($koneksi->query("SHOW COLUMNS FROM pengguna LIKE 'email'")->num_rows > 0);
            $hasTelp  = ($koneksi->query("SHOW COLUMNS FROM pengguna LIKE 'nomor_telp'")->num_rows > 0);
            $hasAvatar= ($koneksi->query("SHOW COLUMNS FROM pengguna LIKE 'avatar'")->num_rows > 0);

            if ($hasEmail) $fields['email'] = ($email === '' ? null : $email);
            if ($hasTelp) $fields['nomor_telp'] = ($nomor_telp === '' ? null : $nomor_telp);
            if ($hasAvatar && $avatar_filename) $fields['avatar'] = $avatar_filename;

            // build sql
            $setParts = [];
            $types = '';
            $values = [];
            foreach ($fields as $k => $v) {
                $setParts[] = "`$k` = ?";
                // strings (s) or i
                $types .= 's';
                $values[] = $v;
            }
            $types .= 'i';
            $values[] = $id_pengguna;

            $sql = "UPDATE pengguna SET " . implode(', ', $setParts) . " WHERE id_pengguna = ?";
            $stmt = $koneksi->prepare($sql);
            // bind dynamically
            $stmt->bind_param($types, ...$values);
            if ($stmt->execute()) {
                $success = "Profil berhasil diperbarui. Mengarahkan ke dashboard...";
                // refresh local $user
                header("Refresh:1; url=index.php");
                // update session username display if needed (we keep username same)
                $user = array_merge($user, $fields);
            } else {
                $error = "Gagal memperbarui profil: " . $stmt->error;
            }
            $stmt->close();
        }
    }
}

function esc($s){ return htmlspecialchars($s ?? '', ENT_QUOTES, 'UTF-8'); }
?>
<!doctype html>
<html>
<head>
  <meta charset="utf-8">
  <title>Profil Saya</title>
  <meta name="viewport" content="width=device-width,initial-scale=1">
  <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css">
  <style>
/* konsisten styling */
:root{--g1:#7bd389;--g2:#4fc3f7;--g3:#8e6cff;--card-bg:rgba(255,255,255,0.96);--muted:rgba(11,32,48,0.65)}
body{min-height:100vh;margin:0;font-family:Inter,system-ui,Arial;background:linear-gradient(120deg,var(--g1),var(--g2),var(--g3));background-size:300% 300%;animation:gradientShift 12s ease infinite;color:#071724;padding:28px}
@keyframes gradientShift{0%{background-position:0% 50%}50%{background-position:100% 50%}100%{background-position:0% 50%}}
.container-modern{max-width:1000px;background:var(--card-bg);border-radius:16px;padding:26px;box-shadow:0 30px 60px rgba(6,24,60,0.12);backdrop-filter:blur(6px);margin:0 auto}
.page-title{font-weight:800;background:linear-gradient(90deg,#2ecc71,#27ae60,#3498db);background-clip:text;-webkit-text-fill-color:transparent;font-size:22px}
.avatar-circle{width:92px;height:92px;border-radius:14px;background:#f6f7fb;display:flex;align-items:center;justify-content:center;font-weight:800;color:#0b2030;font-size:28px}
.small-muted{color:var(--muted)}
.btn-ghost{background:transparent;border:1px solid rgba(11,32,48,0.06);padding:8px 12px;border-radius:10px}
.card { border-radius:12px; box-shadow: 0 10px 30px rgba(9,30,60,0.04); }
input[type=file] { padding:6px 3px; }
@media(max-width:700px){body{padding:14px}.container-modern{padding:18px}}
  </style>
</head>
<body>
  <div class="container-modern">
    <div class="d-flex align-items-center justify-content-between mb-3">
      <div>
        <div class="page-title">Profil Saya</div>
        <div class="small-muted">Informasi akun & pengaturan</div>
      </div>
      <div class="text-end">
        <a class="btn btn-ghost" href="index.php">← Kembali ke Dashboard</a>
      </div>
    </div>

    <?php if ($error): ?><div class="alert alert-danger"><?= esc($error) ?></div><?php endif; ?>
    <?php if ($success): ?><div class="alert alert-success"><?= esc($success) ?></div><?php endif; ?>

    <div class="row g-3">
      <div class="col-md-5">
        <div class="card p-3">
          <div class="d-flex gap-3 align-items-center">
            <div>
              <?php if (!empty($user['avatar'])): ?>
                <img src="<?= esc($user['avatar']) ?>" alt="avatar" style="width:92px;height:92px;border-radius:12px;object-fit:cover;">
              <?php else: ?>
                <div class="avatar-circle"><?= esc(substr($user['username'],0,2)) ?></div>
              <?php endif; ?>
            </div>
            <div>
              <div style="font-weight:800; font-size:18px;"><?= esc($user['username']) ?></div>
              <div class="small-muted"><?= esc($_SESSION['nama_peran'] ?? '') ?></div>
              <div style="margin-top:8px;">
                <a class="btn btn-sm btn-ghost" href="ubah_password.php">Ubah Password</a>
              </div>
            </div>
          </div>

          <hr class="my-3">

          <div>
            <h6 class="mb-1">Detail</h6>
            <div class="small-muted">Nama: <strong><?= esc($user['nama_lengkap'] ?? '-') ?></strong></div>
            <?php if (isset($user['email'])): ?><div class="small-muted">Email: <strong><?= esc($user['email'] ?: '-') ?></strong></div><?php endif; ?>
            <?php if (isset($user['nomor_telp'])): ?><div class="small-muted">Telp: <strong><?= esc($user['nomor_telp'] ?: '-') ?></strong></div><?php endif; ?>
          </div>
        </div>
      </div>

      <div class="col-md-7">
        <div class="card p-3">
          <h5>Edit Profil</h5>
          <form method="post" enctype="multipart/form-data" novalidate>
            <div class="mb-3">
              <label class="form-label">Nama Lengkap</label>
              <input type="text" name="nama_lengkap" class="form-control" required value="<?= esc($user['nama_lengkap'] ?? '') ?>">
            </div>

            <?php if (array_key_exists('email', $user)): ?>
            <div class="mb-3">
              <label class="form-label">Email</label>
              <input type="email" name="email" class="form-control" value="<?= esc($user['email'] ?? '') ?>">
              <div class="form-text small-muted">Jika mengubah email, verifikasi email (opsional) bisa ditambahkan nanti.</div>
            </div>
            <?php endif; ?>

            <?php if (array_key_exists('nomor_telp', $user)): ?>
            <div class="mb-3">
              <label class="form-label">Nomor Telepon</label>
              <input type="text" name="nomor_telp" class="form-control" value="<?= esc($user['nomor_telp'] ?? '') ?>">
            </div>
            <?php endif; ?>

            <div class="mb-3">
              <label class="form-label">Avatar (jpg/png/webp, max 3MB)</label>
              <input type="file" name="avatar" accept="image/*" class="form-control">
              <?php if (!empty($user['avatar'])): ?>
                <div class="mt-2 small-muted">Avatar saat ini: <a href="<?= esc($user['avatar']) ?>" target="_blank">lihat</a></div>
              <?php endif; ?>
            </div>

            <div class="d-flex gap-2">
              <button class="btn btn-success" name="update_profil" type="submit">Simpan & Kembali ke Dashboard</button>
              <a class="btn btn-secondary" href="index.php">Batal</a>
            </div>
          </form>
        </div>
      </div>
    </div>

    <footer class="mt-4 small-muted text-center">&copy; <?= date('Y') ?> | Pemograman Web 2 </footer>
  </div>

</body>
</html>
