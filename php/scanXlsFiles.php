<?php
require_once __DIR__ . '/../config.php';

$fileList = array();
foreach($config['DATA_ROOT_XLS'] as $path) {
    if (!is_dir($path)) continue;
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
}

//header('Content-Type: application/json; charset=utf-8');
ksort($fileList, SORT_NATURAL | SORT_FLAG_CASE);
echo json_encode($fileList, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
?>