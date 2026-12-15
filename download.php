<?php

declare(strict_types=1);

require __DIR__ . '/app/bootstrap.php';
require_auth();

$versionId = (int) ($_GET['version'] ?? 0);
$stmt = db()->prepare('SELECT v.*, d.confidentiality, d.status, d.office, d.owner_id FROM document_versions v JOIN documents d ON d.id = v.document_id WHERE v.id = ? LIMIT 1');
$stmt->execute([$versionId]);
$version = $stmt->fetch();

if (!$version) {
    http_response_code(404);
    exit('File record not found.');
}

if (!can_access_document($version)) {
    http_response_code(403);
    exit('You are not authorized to download this document version.');
}

$relative = str_replace(['../', '..\\'], '', (string) $version['stored_name']);
$path = $config['upload_path'] . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $relative);
if (!is_file($path)) {
    flash('warning', 'This sample file is a demo record only. Upload a real version to test secure downloads.');
    redirect(page_url('document', ['id' => $version['document_id']]));
}

header('Content-Type: ' . $version['mime_type']);
header('Content-Length: ' . filesize($path));
header('Content-Disposition: attachment; filename="' . rawurlencode($version['file_name']) . '"');
header('X-Content-Type-Options: nosniff');
readfile($path);
exit;

