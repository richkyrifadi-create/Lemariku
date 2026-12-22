<?php
declare(strict_types=1);

/**
 * Pembatas percobaan login dan pendaftaran.
 *
 * Setiap percobaan dicatat dulu, baru dihitung. Urutan itu disengaja: kalau
 * dihitung dulu, banyak percobaan yang datang bersamaan akan sama-sama
 * melihat angka lama dan semuanya lolos.
 *
 * Semua fungsi menerima PDO lewat argumen, jadi bisa diuji dengan SQLite.
 */

const AUTH_WINDOW_MINUTES = 15;

/** Gagal login untuk satu akun dari satu IP. */
const AUTH_LOGIN_PER_ACCOUNT = 5;

/** Gagal login dari satu IP, ke akun mana pun. */
const AUTH_LOGIN_PER_IP = 20;

/** Percobaan daftar dari satu IP. */
const AUTH_REGISTER_PER_IP = 10;

/**
 * Kunci pencatatan untuk satu akun. Disimpan sebagai hash karena orang
 * kadang salah mengetik kata sandi di kolom email.
 *
 * Akun yang ada memakai id-nya, bukan teks email, karena MySQL menganggap
 * "a@x.id" dan "A@x.id" sama sementara hash-nya berbeda.
 */
function auth_account_key(?int $userId, string $email): string
{
    return hash('sha256', $userId !== null ? 'id:' . $userId : 'email:' . strtolower($email));
}

/**
 * Catat satu percobaan. Mengembalikan false kalau batasnya terlampaui;
 * percobaan yang ditolak tidak ikut dihitung, jadi blokirnya pasti berakhir.
 */
function auth_attempt(PDO $pdo, string $action, string $ip, string $accountKey = '', ?int $now = null): bool
{
    $now ??= time();
    $cutoff = date('Y-m-d H:i:s', $now - AUTH_WINDOW_MINUTES * 60);

    try {
        $pdo->prepare('DELETE FROM auth_attempts WHERE attempted_at < ?')->execute([$cutoff]);
    } catch (PDOException $exception) {
        if ($exception->getCode() !== '42S02') {
            throw $exception;
        }
        // Tabelnya belum ada. Sengaja berhenti, bukan melanjutkan tanpa
        // batas, supaya perlindungannya tidak mati diam-diam.
        http_response_code(503);
        exit('Basis data belum diperbarui. Impor migrations/006_batas_login.sql lewat phpMyAdmin.');
    }
    $pdo->prepare('INSERT INTO auth_attempts (action, ip, account_key, attempted_at) VALUES (?, ?, ?, ?)')
        ->execute([$action, $ip, $accountKey, date('Y-m-d H:i:s', $now)]);
    $id = (int) $pdo->lastInsertId();

    $stmt = $pdo->prepare('SELECT COUNT(*) FROM auth_attempts WHERE action = ? AND ip = ?');
    $stmt->execute([$action, $ip]);
    $perIp = (int) $stmt->fetchColumn();

    $allowed = $perIp <= ($action === 'login' ? AUTH_LOGIN_PER_IP : AUTH_REGISTER_PER_IP);

    if ($allowed && $action === 'login') {
        $stmt = $pdo->prepare('SELECT COUNT(*) FROM auth_attempts WHERE action = ? AND ip = ? AND account_key = ?');
        $stmt->execute([$action, $ip, $accountKey]);
        $allowed = (int) $stmt->fetchColumn() <= AUTH_LOGIN_PER_ACCOUNT;
    }

    if (!$allowed) {
        $pdo->prepare('DELETE FROM auth_attempts WHERE id = ?')->execute([$id]);
    }
    return $allowed;
}

/** Login berhasil: hapus catatan gagal untuk akun itu dari IP itu saja. */
function auth_clear(PDO $pdo, string $ip, string $accountKey): void
{
    $pdo->prepare("DELETE FROM auth_attempts WHERE action = 'login' AND ip = ? AND account_key = ?")
        ->execute([$ip, $accountKey]);
}

/**
 * Periksa kata sandi. Kalau akunnya tidak ada, tetap kerjakan hash seberat
 * aslinya, supaya lama respons tidak membocorkan email mana yang terdaftar.
 */
function password_matches(string $password, ?string $hash): bool
{
    if ($hash === null) {
        password_hash('penyama waktu', PASSWORD_DEFAULT);
        return false;
    }
    return password_verify($password, $hash);
}
