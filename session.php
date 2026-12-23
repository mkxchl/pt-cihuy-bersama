<?php
declare(strict_types=1);

require_once __DIR__ . '/db.php';

// Di Vercel setiap request bisa ditangani instance serverless berbeda dan
// /tmp tidak dibagi, jadi sesi file bawaan PHP akan hilang. Sesi disimpan di
// MySQL saat berjalan di Vercel atau saat SESSION_DRIVER=database.
final class SesiMysql implements SessionHandlerInterface
{
    private const TABEL = 'sesi_php';

    public function open(string $path, string $name): bool
    {
        db()->exec(
            'CREATE TABLE IF NOT EXISTS ' . self::TABEL . ' (
                id VARCHAR(128) NOT NULL,
                data MEDIUMBLOB NOT NULL,
                diperbarui INT UNSIGNED NOT NULL,
                PRIMARY KEY (id),
                KEY idx_sesi_diperbarui (diperbarui)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci'
        );
        return true;
    }

    public function close(): bool
    {
        return true;
    }

    public function read(string $id): string|false
    {
        $baris = dbRow(
            'SELECT data FROM ' . self::TABEL . ' WHERE id = :id AND diperbarui > :batas',
            ['id' => $id, 'batas' => time() - self::umur()]
        );
        return $baris === null ? '' : (string)$baris['data'];
    }

    public function write(string $id, string $data): bool
    {
        dbRun(
            'INSERT INTO ' . self::TABEL . ' (id, data, diperbarui) VALUES (:id, :data, :waktu)
             ON DUPLICATE KEY UPDATE data = VALUES(data), diperbarui = VALUES(diperbarui)',
            ['id' => $id, 'data' => $data, 'waktu' => time()]
        );
        return true;
    }

    public function destroy(string $id): bool
    {
        dbRun('DELETE FROM ' . self::TABEL . ' WHERE id = :id', ['id' => $id]);
        return true;
    }

    public function gc(int $max_lifetime): int|false
    {
        return dbRun('DELETE FROM ' . self::TABEL . ' WHERE diperbarui < :batas', ['batas' => time() - $max_lifetime]);
    }

    private static function umur(): int
    {
        return max(60, (int)ini_get('session.gc_maxlifetime'));
    }
}

function koneksiHttps(): bool
{
    if (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') {
        return true;
    }
    return strtolower((string)($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '')) === 'https';
}

function mulaiSesi(): void
{
    if (session_status() !== PHP_SESSION_NONE) {
        return;
    }

    $pakaiDatabase = getenv('VERCEL') !== false || strtolower((string)getenv('SESSION_DRIVER')) === 'database';
    if ($pakaiDatabase) {
        try {
            db();
            session_set_save_handler(new SesiMysql(), true);
        } catch (Throwable $kesalahan) {
            error_log('Sesi MySQL tidak tersedia, memakai sesi file: ' . $kesalahan->getMessage());
        }
    }

    session_set_cookie_params([
        'lifetime' => 0,
        'path' => '/',
        'secure' => koneksiHttps(),
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    session_start();
}

mulaiSesi();
