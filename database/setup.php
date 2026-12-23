<?php
declare(strict_types=1);

header('Content-Type: text/plain; charset=utf-8');

require __DIR__ . '/../db.php';

date_default_timezone_set('Asia/Jakarta');

$konfigurasi = dbConfig();
$kunciSetup = (string)($konfigurasi['setup_key'] ?? '');
$kunci = (string)($_GET['key'] ?? $_POST['key'] ?? '');

if ($kunciSetup === '' || !hash_equals($kunciSetup, $kunci)) {
    http_response_code(403);
    echo "Akses ditolak. Buka database/setup.php?key=KUNCI_SETUP dari config.php\n";
    exit;
}

function kolomAda(string $tabel, string $kolom): bool
{
    return dbRow("SHOW COLUMNS FROM `$tabel` LIKE '$kolom'") !== null;
}

try {
    $koneksi = db();
} catch (Throwable $kesalahan) {
    http_response_code(500);
    echo "Gagal terhubung ke database: " . $kesalahan->getMessage() . "\n";
    echo "Periksa nilai host, port, name, user, dan pass di config.php\n";
    exit;
}

$schema = (string)file_get_contents(__DIR__ . '/schema.sql');
$schema = preg_replace('/^\s*--.*$/m', '', $schema) ?? $schema;
$jumlahTabel = 0;

foreach (explode(';', $schema) as $pernyataan) {
    $pernyataan = trim($pernyataan);
    if ($pernyataan === '') {
        continue;
    }
    if (preg_match('/^(CREATE\s+DATABASE|USE)\b/i', $pernyataan) === 1) {
        continue;
    }
    $koneksi->exec($pernyataan);
    if (preg_match('/^CREATE\s+TABLE\b/i', $pernyataan) === 1) {
        $jumlahTabel++;
    }
}
echo "Schema siap ($jumlahTabel tabel diproses).\n";

if (!kolomAda('karyawan', 'password')) {
    $koneksi->exec("ALTER TABLE karyawan ADD COLUMN password VARCHAR(255) NOT NULL DEFAULT '' AFTER telepon");
}
if (!kolomAda('karyawan', 'foto')) {
    $koneksi->exec("ALTER TABLE karyawan ADD COLUMN foto VARCHAR(255) NOT NULL DEFAULT '' AFTER telepon");
}
if (!kolomAda('izin', 'surat_sakit')) {
    $koneksi->exec("ALTER TABLE izin ADD COLUMN surat_sakit VARCHAR(255) NOT NULL DEFAULT '' AFTER keterangan");
}
if (!kolomAda('izin', 'disetujui_oleh')) {
    $koneksi->exec("ALTER TABLE izin ADD COLUMN disetujui_oleh VARCHAR(150) NOT NULL DEFAULT '' AFTER status");
}
$koneksi->exec(
    'UPDATE karyawan k INNER JOIN users u ON u.karyawan_id = k.id
     SET k.password = u.password
     WHERE (k.password IS NULL OR k.password = \'\') AND u.password IS NOT NULL AND u.password <> \'\''
);

$kolomRole = dbRow("SHOW COLUMNS FROM users LIKE 'role'");
$tipeRole = strtolower((string)($kolomRole['Type'] ?? $kolomRole['type'] ?? ''));
if ($kolomRole === null || !str_contains($tipeRole, 'superadmin') || !str_contains($tipeRole, "'hrd'")) {
    if (str_contains($tipeRole, "'admin'")) {
        $koneksi->exec("ALTER TABLE users MODIFY COLUMN role ENUM('superadmin', 'admin', 'hrd', 'manager', 'karyawan') NOT NULL DEFAULT 'karyawan'");
        $koneksi->exec("UPDATE users SET role = 'hrd' WHERE role = 'admin'");
    }
    $koneksi->exec("ALTER TABLE users MODIFY COLUMN role ENUM('superadmin', 'hrd', 'manager', 'karyawan') NOT NULL DEFAULT 'karyawan'");
}
echo "Struktur database diperbarui.\n";

$ada = dbRow('SELECT COUNT(*) AS jumlah FROM karyawan');
if ($ada !== null && (int)$ada['jumlah'] > 0) {
    echo "Database sudah berisi data. Proses selesai, tidak ada data yang ditimpa.\n";
    exit;
}

function timeToMinutes(string $jam): int
{
    $bagian = explode(':', $jam);
    return ((int)($bagian[0] ?? 0) * 60) + (int)($bagian[1] ?? 0);
}

function hitungKeterlambatan(string $masuk, string $jamMasuk = '08:00'): int
{
    if ($masuk === '') {
        return 0;
    }
    $selisih = timeToMinutes($masuk) - timeToMinutes($jamMasuk);
    return $selisih > 0 ? $selisih : 0;
}

function hitungDurasi(string $masuk, string $pulang): int
{
    if ($masuk === '' || $pulang === '') {
        return 0;
    }
    $durasi = timeToMinutes($pulang) - timeToMinutes($masuk);
    return $durasi > 0 ? $durasi : 0;
}

function formatDurasi(int $menit): string
{
    return intdiv($menit, 60) . 'j ' . ($menit % 60) . 'm';
}

function tentukanStatusAbsen(string $masuk, int $keterlambatan, bool $izinDisetujui = false): string
{
    if ($izinDisetujui) {
        return 'Izin';
    }
    if ($masuk === '') {
        return 'Alpha';
    }
    return $keterlambatan > 0 ? 'Terlambat' : 'Hadir';
}

$dataKaryawan = [
    ['2024001', 'Ari Rahman', 'Operasional', 'Staff Operasional', 'ari.rahman@cihuybersama.co.id', '0812-1000-1001', '2024-01-15'],
    ['2024002', 'Dewi Kartika', 'Produk', 'Product Lead', 'dewi.kartika@cihuybersama.co.id', '0812-1000-1002', '2023-08-10'],
    ['2024003', 'Rizky Saputra', 'Operasional', 'Supervisor Lapangan', 'rizky.saputra@cihuybersama.co.id', '0812-1000-1003', '2023-03-20'],
    ['2024004', 'Nadia Lestari', 'HRD', 'HR Officer', 'nadia.lestari@cihuybersama.co.id', '0812-1000-1004', '2024-02-01'],
    ['2024005', 'Budi Santoso', 'Teknologi', 'Web Developer', 'budi.santoso@cihuybersama.co.id', '0812-1000-1005', '2022-11-05'],
    ['2024006', 'Siti Aminah', 'Keuangan', 'Finance Staff', 'siti.aminah@cihuybersama.co.id', '0812-1000-1006', '2024-05-17'],
    ['2024007', 'Fajar Nugroho', 'Operasional', 'Driver', 'fajar.nugroho@cihuybersama.co.id', '0812-1000-1007', '2023-09-12'],
    ['2024008', 'Maya Sari', 'Produk', 'UI Designer', 'maya.sari@cihuybersama.co.id', '0812-1000-1008', '2024-07-22'],
    ['9000001', 'Super Admin', 'Sistem', 'Super Administrator', '', '', date('Y-m-d')],
];

$passwordAwal = [
    1 => 'karyawan123',
    3 => 'manager123',
    4 => 'admin123',
];

$stmtKaryawan = db()->prepare(
    'INSERT INTO karyawan (id, nip, nama, divisi, jabatan, email, telepon, password, tanggal_masuk, status)
     VALUES (:id, :nip, :nama, :divisi, :jabatan, :email, :telepon, :password, :tanggal_masuk, :status)'
);
foreach ($dataKaryawan as $indeks => $pegawai) {
    $stmtKaryawan->execute([
        'id' => $indeks + 1,
        'nip' => $pegawai[0],
        'nama' => $pegawai[1],
        'divisi' => $pegawai[2],
        'jabatan' => $pegawai[3],
        'email' => $pegawai[4],
        'telepon' => $pegawai[5],
        'password' => isset($passwordAwal[$indeks + 1]) ? password_hash($passwordAwal[$indeks + 1], PASSWORD_DEFAULT) : '',
        'tanggal_masuk' => $pegawai[6],
        'status' => 'Aktif',
    ]);
}

$stmtUser = db()->prepare(
    'INSERT INTO users (id, karyawan_id, username, password, nama, role, divisi, jabatan)
     VALUES (:id, :karyawan_id, :username, :password, :nama, :role, :divisi, :jabatan)'
);
$daftarUser = [
    [1, 4, '2024004', 'admin123', 'Nadia Lestari', 'hrd', 'HRD', 'HR Manager'],
    [2, 3, '2024003', 'manager123', 'Rizky Saputra', 'manager', 'Operasional', 'Supervisor Lapangan'],
    [3, 1, '2024001', 'karyawan123', 'Ari Rahman', 'karyawan', 'Operasional', 'Staff Operasional'],
    [4, 9, 'superadmin', 'superadmin123', 'Super Admin', 'superadmin', 'Sistem', 'Super Administrator'],
];
foreach ($daftarUser as $pengguna) {
    $stmtUser->execute([
        'id' => $pengguna[0],
        'karyawan_id' => $pengguna[1],
        'username' => $pengguna[2],
        'password' => password_hash($pengguna[3], PASSWORD_DEFAULT),
        'nama' => $pengguna[4],
        'role' => $pengguna[5],
        'divisi' => $pengguna[6],
        'jabatan' => $pengguna[7],
    ]);
}

$stmtAbsen = db()->prepare(
    'INSERT INTO absensi (karyawan_id, nama, tanggal, masuk, pulang, durasi, keterlambatan_menit, status, lokasi)
     VALUES (:karyawan_id, :nama, :tanggal, :masuk, :pulang, :durasi, :keterlambatan_menit, :status, :lokasi)'
);
$stmtIzin = db()->prepare(
    'INSERT INTO izin (karyawan_id, nama, jenis, tanggal, keterangan, status)
     VALUES (:karyawan_id, :nama, :jenis, :tanggal, :keterangan, :status)'
);

$hariIni = new DateTimeImmutable('today');
$polaMenit = [-4, 2, -2, -1, 12, 47, 0, 5];
$idAbsensi = 1;

for ($mundur = 11; $mundur >= 0; $mundur--) {
    $tanggalObj = $hariIni->modify('-' . $mundur . ' day');
    if ((int)$tanggalObj->format('N') > 5) {
        continue;
    }
    $tanggal = $tanggalObj->format('Y-m-d');
    foreach ($dataKaryawan as $indeks => $pegawai) {
        if ($indeks === 8) {
            continue;
        }
        if ($mundur === 0 && $indeks === 0) {
            continue;
        }
        if (($indeks * 3 + $mundur * 5) % 17 === 0) {
            $stmtIzin->execute([
                'karyawan_id' => $indeks + 1,
                'nama' => $pegawai[1],
                'jenis' => 'Izin sakit',
                'tanggal' => $tanggal,
                'keterangan' => 'Tidak masuk kerja karena kondisi kesehatan.',
                'status' => 'Disetujui',
            ]);
            continue;
        }
        $selisih = $polaMenit[($indeks + $mundur) % count($polaMenit)];
        $masuk = gmdate('H:i', (timeToMinutes('08:00') + $selisih) * 60);
        $pulang = gmdate('H:i', (timeToMinutes('17:00') + (($indeks + $mundur) % 7 - 3) * 4) * 60);
        $keterlambatan = hitungKeterlambatan($masuk);
        $stmtAbsen->execute([
            'karyawan_id' => $indeks + 1,
            'nama' => $pegawai[1],
            'tanggal' => $tanggal,
            'masuk' => $masuk . ':00',
            'pulang' => $pulang . ':00',
            'durasi' => formatDurasi(hitungDurasi($masuk, $pulang)),
            'keterlambatan_menit' => $keterlambatan,
            'status' => tentukanStatusAbsen($masuk, $keterlambatan),
            'lokasi' => 'Head Office - Jakarta',
        ]);
        $idAbsensi++;
    }
}

$stmtIzin->execute([
    'karyawan_id' => 1,
    'nama' => 'Ari Rahman',
    'jenis' => 'Cuti tahunan',
    'tanggal' => $hariIni->modify('+2 day')->format('Y-m-d'),
    'keterangan' => 'Keperluan keluarga.',
    'status' => 'Menunggu',
]);

$stmtPengumuman = db()->prepare(
    'INSERT INTO pengumuman (judul, kategori, isi, penulis, tanggal)
     VALUES (:judul, :kategori, :isi, :penulis, :tanggal)'
);
$dataPengumuman = [
    ['Jadwal shift bulan ini telah dibagikan', 'Operasional', 'Jadwal shift baru berlaku mulai minggu depan. Silakan cek jadwal masing-masing dan konfirmasi kepada supervisor apabila ada bentrok.', 'Nadia Lestari', $hariIni->format('Y-m-d')],
    ['Pengingat absen masuk pukul 08.00', 'HRD', 'Seluruh karyawan diwajibkan melakukan absen masuk maksimal pukul 08.00 WIB. Keterlambatan akan tercatat otomatis pada laporan kehadiran.', 'Nadia Lestari', $hariIni->modify('-1 day')->format('Y-m-d')],
    ['Rapat evaluasi kinerja tim', 'Kegiatan', 'Rapat evaluasi kinerja diadakan pada Jumat pukul 15.00 WIB di ruang meeting utama. Mohon kehadiran seluruh anggota tim.', 'Rizky Saputra', $hariIni->modify('-3 day')->format('Y-m-d')],
];
foreach ($dataPengumuman as $pengumuman) {
    $stmtPengumuman->execute([
        'judul' => $pengumuman[0],
        'kategori' => $pengumuman[1],
        'isi' => $pengumuman[2],
        'penulis' => $pengumuman[3],
        'tanggal' => $pengumuman[4],
    ]);
}

echo "Database berhasil dibuat dan diisi data.\n";
echo "Karyawan: " . count($dataKaryawan) . ", Absensi: " . ($idAbsensi - 1) . ", Users: " . count($daftarUser) . "\n";
echo "Login: superadmin / superadmin123 ( Ubah kata sandi setelah login )\n";
