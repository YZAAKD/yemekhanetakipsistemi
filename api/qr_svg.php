<?php
/**
 * YemekKart - Saf PHP QR Kod SVG Endpoint'i
 * Kullanım: api/qr_svg.php?data=YK-123456789ABC&size=220
 */

require_once __DIR__ . '/../inc/qr.php';

$data = trim((string) ($_GET['data'] ?? ''));
if ($data === '') {
    http_response_code(400);
    header('Content-Type: text/plain; charset=utf-8');
    echo 'QR verisi eksik.';
    exit;
}

$size = (int) ($_GET['size'] ?? 220);
$size = max(80, min(600, $size));

$margin = (int) ($_GET['margin'] ?? 2);
$margin = max(1, min(6, $margin));

$fg = preg_match('/^#[0-9a-fA-F]{6}$/', (string) ($_GET['fg'] ?? '')) ? $_GET['fg'] : '#0f172a';
$bg = preg_match('/^#[0-9a-fA-F]{6}$/', (string) ($_GET['bg'] ?? '')) ? $_GET['bg'] : '#ffffff';

header('Content-Type: image/svg+xml; charset=utf-8');
header('Cache-Control: public, max-age=604800');
echo SimpleQR::svg($data, $size, $margin, $fg, $bg);
