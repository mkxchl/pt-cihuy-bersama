<?php
declare(strict_types=1);

$konfigurasiDb = require __DIR__ . '/config.php';

if (!defined('DB_HOST')) define('DB_HOST', (string)($konfigurasiDb['host'] ?? '127.0.0.1'));
if (!defined('DB_PORT')) define('DB_PORT', (int)($konfigurasiDb['port'] ?? 3306));
if (!defined('DB_NAME')) define('DB_NAME', (string)($konfigurasiDb['name'] ?? 'pt_cihuy_bersama'));
if (!defined('DB_USER')) define('DB_USER', (string)($konfigurasiDb['user'] ?? 'root'));
if (!defined('DB_PASS')) define('DB_PASS', (string)($konfigurasiDb['pass'] ?? ''));

function dbConfig(): array
{
    static $konfigurasi = null;
    if ($konfigurasi === null) {
        $konfigurasi = require __DIR__ . '/config.php';
    }
    return $konfigurasi;
}

function db(): PDO
{
    static $pdo = null;
    if ($pdo === null) {
        $dsn = 'mysql:host=' . DB_HOST . ';port=' . DB_PORT . ';dbname=' . DB_NAME . ';charset=utf8mb4';
        $opsi = [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
            PDO::ATTR_TIMEOUT => 10,
        ];
        $konfigurasi = dbConfig();
        if (!empty($konfigurasi['ssl'])) {
            $ca = (string)($konfigurasi['ssl_ca'] ?? '');
            if ($ca === '') {
                foreach (['/etc/pki/tls/certs/ca-bundle.crt', '/etc/ssl/certs/ca-certificates.crt', '/etc/ssl/cert.pem'] as $kandidat) {
                    if (is_file($kandidat)) {
                        $ca = $kandidat;
                        break;
                    }
                }
            }
            if ($ca !== '') {
                $opsi[PDO::MYSQL_ATTR_SSL_CA] = $ca;
            }
            $opsi[PDO::MYSQL_ATTR_SSL_VERIFY_SERVER_CERT] = true;
        }
        $pdo = new PDO($dsn, DB_USER, DB_PASS, $opsi);
    }
    return $pdo;
}

function dbAll(string $sql, array $params = []): array
{
    $stmt = db()->prepare($sql);
    $stmt->execute($params);
    return $stmt->fetchAll();
}

function dbRow(string $sql, array $params = []): ?array
{
    $stmt = db()->prepare($sql);
    $stmt->execute($params);
    $baris = $stmt->fetch();
    return $baris === false ? null : $baris;
}

function dbRun(string $sql, array $params = []): int
{
    $stmt = db()->prepare($sql);
    $stmt->execute($params);
    return $stmt->rowCount();
}

function dbInsert(string $sql, array $params = []): int
{
    dbRun($sql, $params);
    return (int)db()->lastInsertId();
}

function jamPendek(?string $jam): string
{
    if ($jam === null || $jam === '') {
        return '';
    }
    return substr($jam, 0, 5);
}

function dataKaryawan(?int $id = null): array
{
    $sql = 'SELECT id, nip, nama, divisi, jabatan, email, telepon, foto,
                    (password IS NOT NULL AND password <> \'\') AS punya_password,
                    DATE_FORMAT(tanggal_masuk, \'%Y-%m-%d\') AS tanggal_masuk, status
            FROM karyawan';
    $params = [];
    if ($id !== null) {
        $sql .= ' WHERE id = :id';
        $params['id'] = $id;
    }
    $sql .= ' ORDER BY id ASC';
    $hasil = [];
    foreach (dbAll($sql, $params) as $baris) {
        $baris['id'] = (int)$baris['id'];
        $baris['punya_password'] = (bool)$baris['punya_password'];
        $hasil[] = $baris;
    }
    return $hasil;
}

function cariKaryawan(int $id): ?array
{
    $hasil = dataKaryawan($id);
    return $hasil[0] ?? null;
}

function dataAbsensi(?int $karyawanId = null, ?string $tanggal = null): array
{
    $sql = 'SELECT a.id, a.karyawan_id, COALESCE(k.nama, a.nama) AS nama,
                   DATE_FORMAT(a.tanggal, \'%Y-%m-%d\') AS tanggal,
                   a.masuk, a.pulang, a.durasi, a.keterlambatan_menit, a.status, a.lokasi
            FROM absensi a LEFT JOIN karyawan k ON k.id = a.karyawan_id';
    $where = [];
    $params = [];
    if ($karyawanId !== null) {
        $where[] = 'a.karyawan_id = :karyawan_id';
        $params['karyawan_id'] = $karyawanId;
    }
    if ($tanggal !== null) {
        $where[] = 'a.tanggal = :tanggal';
        $params['tanggal'] = $tanggal;
    }
    if ($where !== []) {
        $sql .= ' WHERE ' . implode(' AND ', $where);
    }
    $sql .= ' ORDER BY a.tanggal DESC, a.id DESC';
    $hasil = [];
    foreach (dbAll($sql, $params) as $baris) {
        $baris['id'] = (int)$baris['id'];
        $baris['karyawan_id'] = (int)$baris['karyawan_id'];
        $baris['keterlambatan_menit'] = (int)$baris['keterlambatan_menit'];
        $baris['masuk'] = jamPendek($baris['masuk']);
        $baris['pulang'] = jamPendek($baris['pulang']);
        $hasil[] = $baris;
    }
    return $hasil;
}

function dataIzin(?int $karyawanId = null): array
{
    $sql = 'SELECT i.id, i.karyawan_id, COALESCE(k.nama, i.nama) AS nama, i.jenis,
                    DATE_FORMAT(i.tanggal, \'%Y-%m-%d\') AS tanggal, i.keterangan, i.status,
                    i.disetujui_oleh, i.surat_sakit
            FROM izin i LEFT JOIN karyawan k ON k.id = i.karyawan_id';
    $params = [];
    if ($karyawanId !== null) {
        $sql .= ' WHERE i.karyawan_id = :karyawan_id';
        $params['karyawan_id'] = $karyawanId;
    }
    $sql .= ' ORDER BY i.tanggal DESC, i.id DESC';
    $hasil = [];
    foreach (dbAll($sql, $params) as $baris) {
        $baris['id'] = (int)$baris['id'];
        $baris['karyawan_id'] = (int)$baris['karyawan_id'];
        $hasil[] = $baris;
    }
    return $hasil;
}

function dataPengumuman(): array
{
    $sql = 'SELECT id, judul, kategori, isi, penulis,
                   DATE_FORMAT(tanggal, \'%Y-%m-%d\') AS tanggal
            FROM pengumuman ORDER BY tanggal DESC, id DESC';
    $hasil = [];
    foreach (dbAll($sql) as $baris) {
        $baris['id'] = (int)$baris['id'];
        $hasil[] = $baris;
    }
    return $hasil;
}

function dataUsers(): array
{
    $hasil = [];
    foreach (dbAll('SELECT id, karyawan_id, username, password, nama, role, divisi, jabatan FROM users ORDER BY id ASC') as $baris) {
        $baris['id'] = (int)$baris['id'];
        $baris['karyawan_id'] = (int)$baris['karyawan_id'];
        $hasil[] = $baris;
    }
    return $hasil;
}

function namaFotoKaryawan(int $karyawanId): string
{
    if ($karyawanId <= 0) {
        return '';
    }
    $baris = dbRow('SELECT foto FROM karyawan WHERE id = :id', ['id' => $karyawanId]);
    return $baris === null ? '' : (string)($baris['foto'] ?? '');
}

function urlFotoKaryawan(string $foto): string
{
    if ($foto === '' || preg_match('/^[A-Za-z0-9_-]+\.(jpg|jpeg|png|webp|gif)$/', $foto) !== 1) {
        return '';
    }
    return appBase() . '/uploads/profil/' . $foto;
}

function simpanPasswordKaryawan(int $karyawanId, string $passwordBaru): bool
{
    $pegawai = cariKaryawan($karyawanId);
    if ($pegawai === null) {
        return false;
    }

    $hash = password_hash($passwordBaru, PASSWORD_DEFAULT);
    dbRun(
        'UPDATE karyawan SET password = :password WHERE id = :id',
        ['password' => $hash, 'id' => $karyawanId]
    );

    $pengguna = dbRow(
        'SELECT id FROM users WHERE karyawan_id = :karyawan_id ORDER BY id ASC LIMIT 1',
        ['karyawan_id' => $karyawanId]
    );
    if ($pengguna !== null) {
        dbRun(
            'UPDATE users SET password = :password WHERE karyawan_id = :karyawan_id',
            ['password' => $hash, 'karyawan_id' => $karyawanId]
        );
        return true;
    }

    $username = (string)$pegawai['nip'];
    if ($username === '' || dbRow('SELECT id FROM users WHERE username = :username', ['username' => $username]) !== null) {
        return false;
    }
    dbInsert(
        'INSERT INTO users (karyawan_id, username, password, nama, role, divisi, jabatan)
         VALUES (:karyawan_id, :username, :password, :nama, :role, :divisi, :jabatan)',
        [
            'karyawan_id' => $karyawanId,
            'username' => $username,
            'password' => $hash,
            'nama' => (string)$pegawai['nama'],
            'role' => 'karyawan',
            'divisi' => (string)$pegawai['divisi'],
            'jabatan' => (string)$pegawai['jabatan'],
        ]
    );
    return true;
}

function dataStore(): array
{
    return [
        'karyawan' => dataKaryawan(),
        'absensi' => dataAbsensi(),
        'izin' => dataIzin(),
        'pengumuman' => dataPengumuman(),
        'users' => dataUsers(),
    ];
}
