<?php
declare(strict_types=1);

// Router untuk server bawaan PHP (php -S) saat pengembangan lokal. Meniru
// aturan vercel.json: file internal diblokir, aset statis disajikan langsung,
// dan semua permintaan lain diteruskan ke front controller api/index.php.

$jalur = rawurldecode((string)parse_url((string)($_SERVER['REQUEST_URI'] ?? '/'), PHP_URL_PATH));

$diblokir = [
    '#^/(api|data|database)(/(?!.*\.php$).*)?$#',
    '#\.(sql|ini|env|log|docx|pptx|fig)$#i',
    '#^/(vercel\.json|\.vercelignore|\.env.*|\.git.*)$#',
];
foreach ($diblokir as $pola) {
    if (preg_match($pola, $jalur) && !str_ends_with($jalur, '.php')) {
        http_response_code(404);
        header('Content-Type: text/plain; charset=utf-8');
        echo "404 - Halaman tidak ditemukan\n";
        return true;
    }
}

$berkas = __DIR__ . $jalur;
if (!str_ends_with($jalur, '.php') && !str_contains($jalur, '..') && is_file($berkas)) {
    return false;
}

require __DIR__ . '/api/index.php';
return true;
