<?php
$path = $_SERVER['DOCUMENT_ROOT'] . "/json/";
$records = json_decode($_POST['records'], true);
file_put_contents(
	$path . strtolower($_POST['type']) . ".json",
	json_encode([
		'type'		=> strtolower($_POST['type']),
		'records'	=> $records
	])
);
echo "File " . $_POST['type'] . ": " . count($records) . " records written";
?>