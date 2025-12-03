<?php
session_start();
if (!isset($_SESSION['id_pengguna'])) {
    header("Location: login.php");
    exit;
}

function require_peran($daftar_peran = []) {
    if (empty($daftar_peran)) return;
    if (!isset($_SESSION['nama_peran']) || !in_array($_SESSION['nama_peran'], $daftar_peran)) {
        echo "<p>Akses ditolak.</p><p><a href='dashboard.php'>Kembali</a></p>";
        exit;
    }
}
?>
