<?php
$path = $_SERVER['DOCUMENT_ROOT'] . "/json/";
$records = json_decode($_POST['records'], true);

$fileName = $path . strtolower($_POST['type']) . ".json";

/*
 * Merge prenotazioni
 */
if ($_POST['type'] == "prenotazioni" && file_exists($fileName)) {
	$merge = array_merge(
		json_decode(file_get_contents($fileName), true)['records'],
		$records
	);
	$output = [];
	foreach($merge as $rec) {
		$key = $rec['Orario'] . "." . $rec['Tipo'] . "." . $rec['Struttura'];
		$output[$key] = $rec;
	}
	ksort($output);
	print_r($output);
	$records = array_values($output);
}

file_put_contents(
	$fileName,
	json_encode([
		'type'		=> strtolower($_POST['type']),
		'records'	=> $records
	])
);
echo "File " . $_POST['type'] . ": " . count($records) . " records written";
?>