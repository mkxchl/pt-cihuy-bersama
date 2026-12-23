<?php
declare(strict_types=1);

// Front controller untuk runtime vercel-php. Semua request .php dan halaman
// direktori diarahkan ke sini oleh vercel.json, lalu diteruskan ke skrip asli
// yang terdaftar di $ruteDiizinkan. File PHP lain tidak pernah dieksekusi atau
// disajikan sebagai teks.

$akar = dirname(__DIR__);

$ruteDiizinkan = [
    '/index.php',
    '/api.php',
    '/beranda.php',
    '/login.php',
    '/logout.php',
    '/presentasi.php',
    '/slides.php',
    '/dashboard/index.php',
    '/dashboard/absensi.php',
    '/dashboard/cuti.php',
    '/dashboard/karyawan.php',
    '/dashboard/laporan.php',
    '/dashboard/pengaturan.php',
    '/dashboard/pengumuman.php',
    '/database/setup.php',
    '/database/tambah-karyawan.php',
];

$jalur = parse_url((string)($_SERVER['REQUEST_URI'] ?? '/'), PHP_URL_PATH);
$jalur = is_string($jalur) && $jalur !== '' ? rawurldecode($jalur) : '/';

if (str_contains($jalur, "\0") || str_contains($jalur, '..')) {
    tolak404();
}

$jalur = '/' . ltrim(preg_replace('#/+#', '/', $jalur) ?? $jalur, '/');

if (in_array($jalur . '/index.php', $ruteDiizinkan, true)) {
    $query = (string)($_SERVER['QUERY_STRING'] ?? '');
    header('Location: ' . $jalur . '/' . ($query !== '' ? '?' . $query : ''), true, 301);
    exit;
}

if (str_ends_with($jalur, '/')) {
    $jalur .= 'index.php';
}

if (!in_array($jalur, $ruteDiizinkan, true)) {
    tolak404();
}

$berkas = $akar . $jalur;
if (!is_file($berkas)) {
    tolak404();
}

$_SERVER['SCRIPT_NAME'] = $jalur;
$_SERVER['PHP_SELF'] = $jalur;
$_SERVER['SCRIPT_FILENAME'] = $berkas;
$_SERVER['DOCUMENT_ROOT'] = $akar;

chdir(dirname($berkas));
require $berkas;

function tolak404(): never
{
    http_response_code(404);
    header('Content-Type: text/plain; charset=utf-8');
    echo "404 - Halaman tidak ditemukan\n";
    exit;
}
