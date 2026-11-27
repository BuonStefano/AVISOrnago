<?php
$path = $_SERVER['DOCUMENT_ROOT'] . "/json/";
$iterator = new RecursiveIteratorIterator(
	new RecursiveDirectoryIterator($path, RecursiveDirectoryIterator::SKIP_DOTS)
);

$fileList = [];
foreach ($iterator as $file) {
	if ($file->isFile()) {
		$fileName = str_replace("\\", "/", $file->getPathname());
		$fileList[ $fileName ] = json_decode(file_get_contents($fileName), true);
	}
}
echo json_encode($fileList);
?>