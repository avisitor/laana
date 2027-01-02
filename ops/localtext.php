<?php
require_once __DIR__ . '/../vendor/autoload.php';

use Noiiolelo\LocalSourceLink;
use Noiiolelo\LocalSourceRegistry;

$file = LocalSourceLink::resolveFile($_GET['file'] ?? '');
if ($file === null) {
    http_response_code(404);
    header('Content-Type: text/plain; charset=UTF-8');
    echo "Source file not found\n";
    exit;
}

$mimeType = (new LocalSourceRegistry())->mimeType($file);
header('Content-Type: ' . ($mimeType ?? 'application/octet-stream'));
header('Content-Disposition: inline');
readfile($file);
