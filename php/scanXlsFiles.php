<?php
require_once __DIR__ . '/../config.php';

$path = $config['ROOT'] . $config['DATA_XLS'];
$root = realpath($path);
$iterator = new RecursiveIteratorIterator(
    new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS)
);

foreach ($iterator as $file) {
    if (!$file->isFile()) continue;
    $extension = strtolower($file->getExtension());
    if ($extension !== 'xls' && $extension !== 'xlsx') continue;
    $fileName = str_replace(DIRECTORY_SEPARATOR, '/', $file->getPathname());
    $fileList[$fileName] = base64_encode(file_get_contents($fileName));
}

//header('Content-Type: application/json; charset=utf-8');
ksort($fileList, SORT_NATURAL | SORT_FLAG_CASE);
echo json_encode($fileList, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
?>