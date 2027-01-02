<?php

use Noiiolelo\LocalSourceLink;
use Noiiolelo\LocalSourceRegistry;

require_once __DIR__ . '/../vendor/autoload.php';
\Avisitor\Env\Loader::load(__DIR__ . '/../.env');

$rawFile = $_GET['file'] ?? '';
$file = is_string($rawFile) ? LocalSourceLink::resolveFile($rawFile) : null;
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
