<?php
require __DIR__ . '/../src/bootstrap.php';

if (current_user_id() === null) {
    redirect('login.php');
}

// Hanya lewat tombol Keluar. Kalau GET juga diterima, situs lain bisa
// mengeluarkan pengguna cukup dengan memasang tautan atau gambar.
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    redirect('index.php');
}
csrf_check();

$_SESSION = [];
$cookie = session_get_cookie_params();
unset($cookie['lifetime']);
setcookie(session_name(), '', ['expires' => 1] + $cookie);
session_destroy();
redirect('login.php');
