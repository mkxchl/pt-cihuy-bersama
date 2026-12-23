<?php
declare(strict_types=1);

header('Content-Type: text/html; charset=utf-8');

require __DIR__ . '/../db.php';

date_default_timezone_set('Asia/Jakarta');

$konfigurasi = dbConfig();
$kunciSetup = (string)($konfigurasi['setup_key'] ?? '');
$kunci = (string)($_GET['key'] ?? $_POST['key'] ?? '');

if ($kunciSetup === '' || !hash_equals($kunciSetup, $kunci)) {
    http_response_code(403);
    echo 'Akses ditolak. Buka tambah-karyawan.php?key=KUNCI_SETUP dari config.php';
    exit;
}

$error = '';
$sukses = '';
$standar = [
    'nip' => '', 'nama' => '', 'divisi' => 'Operasional', 'jabatan' => 'Staff',
    'email' => '', 'telepon' => '', 'tanggal_masuk' => date('Y-m-d'),
    'status' => 'Aktif', 'username' => '', 'role' => 'karyawan',
];
$nilai = $standar;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    foreach (array_keys($nilai) as $kunciField) {
        $nilai[$kunciField] = trim((string)($_POST[$kunciField] ?? ''));
    }
    $password = (string)($_POST['password'] ?? '');

    if ($nilai['nip'] === '' || $nilai['nama'] === '' || $nilai['tanggal_masuk'] === '') {
        $error = 'NIP, nama, dan tanggal masuk wajib diisi.';
    } elseif (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $nilai['tanggal_masuk']) ||
        !checkdate((int)substr($nilai['tanggal_masuk'], 5, 2), (int)substr($nilai['tanggal_masuk'], 8, 2), (int)substr($nilai['tanggal_masuk'], 0, 4))) {
        $error = 'Tanggal masuk harus berformat YYYY-MM-DD.';
    } elseif (strlen($password) < 8) {
        $error = 'Kata sandi minimal 8 karakter.';
    } elseif (!in_array($nilai['role'], ['superadmin', 'hrd', 'manager', 'karyawan'], true)) {
        $error = 'Peran tidak dikenal.';
    } elseif (!in_array($nilai['status'], ['Aktif', 'Nonaktif'], true)) {
        $error = 'Status tidak dikenal.';
    } else {
        if ($nilai['username'] === '') {
            $nilai['username'] = $nilai['nip'];
        }
        if (dbRow('SELECT id FROM karyawan WHERE nip = :nip', ['nip' => $nilai['nip']]) !== null) {
            $error = 'NIP sudah terdaftar.';
        } elseif (dbRow('SELECT id FROM users WHERE username = :username', ['username' => $nilai['username']]) !== null) {
            $error = 'Username sudah terdaftar.';
        } else {
            $koneksi = db();
            $hash = password_hash($password, PASSWORD_DEFAULT);
            try {
                $koneksi->beginTransaction();

                $stmt = $koneksi->prepare(
                    'INSERT INTO karyawan (nip, nama, divisi, jabatan, email, telepon, password, tanggal_masuk, status)
                     VALUES (:nip, :nama, :divisi, :jabatan, :email, :telepon, :password, :tanggal_masuk, :status)'
                );
                $stmt->execute([
                    'nip' => $nilai['nip'],
                    'nama' => $nilai['nama'],
                    'divisi' => $nilai['divisi'],
                    'jabatan' => $nilai['jabatan'],
                    'email' => $nilai['email'],
                    'telepon' => $nilai['telepon'],
                    'password' => $hash,
                    'tanggal_masuk' => $nilai['tanggal_masuk'],
                    'status' => $nilai['status'],
                ]);
                $karyawanId = (int)$koneksi->lastInsertId();

                $stmt = $koneksi->prepare(
                    'INSERT INTO users (karyawan_id, username, password, nama, role, divisi, jabatan)
                     VALUES (:karyawan_id, :username, :password, :nama, :role, :divisi, :jabatan)'
                );
                $stmt->execute([
                    'karyawan_id' => $karyawanId,
                    'username' => $nilai['username'],
                    'password' => $hash,
                    'nama' => $nilai['nama'],
                    'role' => $nilai['role'],
                    'divisi' => $nilai['divisi'],
                    'jabatan' => $nilai['jabatan'],
                ]);

                $koneksi->commit();
                $sukses = 'Karyawan "' . $nilai['nama'] . '" dan user "' . $nilai['username'] . '" berhasil ditambahkan.';
                $nilai = $standar;
            } catch (Throwable $kesalahan) {
                if ($koneksi->inTransaction()) {
                    $koneksi->rollBack();
                }
                $error = 'Gagal menyimpan: ' . $kesalahan->getMessage();
            }
        }
    }
}

function e(string $nilai): string
{
    return htmlspecialchars($nilai, ENT_QUOTES, 'UTF-8');
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
  <meta charset="UTF-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1" />
  <title>Tambah Karyawan &amp; User</title>
  <style>
    body { font-family: Inter, system-ui, sans-serif; background: #f6f8f8; color: #0f172a; margin: 0; padding: 24px; }
    .wrap { max-width: 640px; margin: 0 auto; background: #fff; border: 1px solid #e2e8f0; border-radius: 16px; padding: 28px; }
    h1 { margin: 0 0 4px; font-size: 1.35rem; }
    p.petunjuk { margin: 0 0 20px; color: #475569; font-size: .875rem; }
    label { display: block; margin: 12px 0 6px; font-size: .8rem; font-weight: 700; text-transform: uppercase; color: #475569; }
    input, select { width: 100%; box-sizing: border-box; padding: 10px 12px; border: 1px solid #cbd5e1; border-radius: 8px; font: inherit; }
    button { margin-top: 20px; width: 100%; padding: 12px; border: 0; border-radius: 8px; background: #0f766e; color: #fff; font-weight: 700; cursor: pointer; }
    .alert { padding: 12px 14px; border-radius: 8px; margin-bottom: 16px; font-size: .9rem; }
    .alert-error { background: #fef2f2; color: #991b1b; }
    .alert-ok { background: #f0fdfa; color: #115e59; }
  </style>
</head>
<body>
  <div class="wrap">
    <h1>Tambah Karyawan &amp; User</h1>
    <p class="petunjuk">Data karyawan dan akun login dibuat sekaligus dengan kata sandi yang sama.</p>

    <?php if ($error !== ''): ?>
      <div class="alert alert-error"><?= e($error) ?></div>
    <?php endif; ?>
    <?php if ($sukses !== ''): ?>
      <div class="alert alert-ok"><?= e($sukses) ?></div>
    <?php endif; ?>

    <form method="post">
      <input type="hidden" name="key" value="<?= e($kunci) ?>" />

      <label for="nip">NIP</label>
      <input id="nip" name="nip" value="<?= e($nilai['nip']) ?>" required />

      <label for="nama">Nama</label>
      <input id="nama" name="nama" value="<?= e($nilai['nama']) ?>" required />

      <label for="divisi">Divisi</label>
      <input id="divisi" name="divisi" value="<?= e($nilai['divisi']) ?>" />

      <label for="jabatan">Jabatan</label>
      <input id="jabatan" name="jabatan" value="<?= e($nilai['jabatan']) ?>" />

      <label for="email">Email</label>
      <input id="email" name="email" type="email" value="<?= e($nilai['email']) ?>" />

      <label for="telepon">Telepon</label>
      <input id="telepon" name="telepon" value="<?= e($nilai['telepon']) ?>" />

      <label for="tanggal_masuk">Tanggal masuk</label>
      <input id="tanggal_masuk" name="tanggal_masuk" type="date" value="<?= e($nilai['tanggal_masuk']) ?>" required />

      <label for="status">Status</label>
      <select id="status" name="status">
        <option value="Aktif" <?= $nilai['status'] === 'Aktif' ? 'selected' : '' ?>>Aktif</option>
        <option value="Nonaktif" <?= $nilai['status'] === 'Nonaktif' ? 'selected' : '' ?>>Nonaktif</option>
      </select>

      <label for="username">Username (kosongkan = pakai NIP)</label>
      <input id="username" name="username" value="<?= e($nilai['username']) ?>" />

      <label for="password">Kata sandi (minimal 8 karakter)</label>
      <input id="password" name="password" type="password" minlength="8" required />

      <label for="role">Peran</label>
      <select id="role" name="role">
        <?php foreach (['karyawan', 'manager', 'hrd', 'superadmin'] as $peran): ?>
          <option value="<?= e($peran) ?>" <?= $nilai['role'] === $peran ? 'selected' : '' ?>><?= e(ucfirst($peran)) ?></option>
        <?php endforeach; ?>
      </select>

      <button type="submit">Simpan</button>
    </form>
  </div>
</body>
</html>
