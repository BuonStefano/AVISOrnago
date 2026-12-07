<?php
header('Content-Type: application/json; charset=utf-8');

function respond(int $status, array $data): void {
	http_response_code($status);
	echo json_encode($data, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
	exit;
}

function hashString(string $input, int $length = 6): string {
	$hash = sha1($input, true);
	$digits = '';
	for ($i = 0; $i < strlen($hash); $i++) {
		$digits .= ord($hash[$i]) % 10;
	}
	return str_pad(substr($digits, 0, $length), $length, '0');
}

function safeFilePart(string $value): string {
	$part = preg_replace('/[^\p{L}\p{N}_-]+/u', '-', trim($value));
	return trim($part ?? '', '-_.');
}

function isWithinStorageRoot(string $path, string $storageRoot): bool {
	$rootPrefix = rtrim($storageRoot, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR;
	if (DIRECTORY_SEPARATOR === '\\') {
		return strncasecmp($path, $rootPrefix, strlen($rootPrefix)) === 0;
	}
	return strncmp($path, $rootPrefix, strlen($rootPrefix)) === 0;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
	respond(405, ['success' => false, 'error' => 'Metodo non consentito.']);
}

$cognome = safeFilePart((string)($_POST['cognome'] ?? ''));
$nome = safeFilePart((string)($_POST['nome'] ?? ''));
$codiceFiscale = strtoupper(trim((string)($_POST['codiceFiscale'] ?? '')));
$dataReferto = trim((string)($_POST['dataReferto'] ?? ''));
$qpdfPathInput = trim((string)($_POST['qpdf'] ?? ''));
$storageRootInput = trim((string)($_POST['ROOT'] ?? ''));
$plainSubdirectoryInput = trim((string)($_POST['REFERTI']['PLAIN.PATH'] ?? ''));
$cryptSubdirectoryInput = trim((string)($_POST['REFERTI']['CRYPT.PATH'] ?? ''));
$ownerPassword = (string)($_POST['ownerPassword'] ?? '');

if ($cognome === '' || $nome === '' || !preg_match('/^[A-Z0-9]{1,32}$/', $codiceFiscale)) {
	respond(400, ['success' => false, 'error' => 'Dati del donatore non validi.']);
}

if ($storageRootInput === '' || $plainSubdirectoryInput === '' || $cryptSubdirectoryInput === ''
	|| $ownerPassword === '') {
	respond(400, ['success' => false, 'error' => 'Configurazione del salvataggio PDF incompleta.']);
}

if ($dataReferto === '') {
	$dataReferto = 'ND';
} elseif (!preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $dataReferto, $dateParts)
	|| !checkdate((int)$dateParts[2], (int)$dateParts[3], (int)$dateParts[1])) {
	respond(400, ['success' => false, 'error' => 'Data del referto non valida.']);
}

if (!isset($_FILES['file']) || $_FILES['file']['error'] !== UPLOAD_ERR_OK
	|| !is_uploaded_file($_FILES['file']['tmp_name'])) {
	respond(400, ['success' => false, 'error' => 'Il PDF della pagina non è stato ricevuto correttamente.']);
}

$pdfSignature = file_get_contents($_FILES['file']['tmp_name'], false, null, 0, 5);
if ($pdfSignature !== '%PDF-') {
	respond(400, ['success' => false, 'error' => 'Il file caricato non è un PDF valido.']);
}

$fileName = $cognome . '-' . $nome . '.' . $codiceFiscale . '.' . $dataReferto . '.pdf';
$storageRoot = realpath(rtrim(str_replace(['/', '\\'], DIRECTORY_SEPARATOR, $storageRootInput), DIRECTORY_SEPARATOR));
if ($storageRoot === false || !is_dir($storageRoot)) {
	respond(400, ['success' => false, 'error' => 'Cartella radice di destinazione non valida.']);
}
$destinationDirectories = [];
$relativeSubdirectories = [];
foreach ([$plainSubdirectoryInput, $cryptSubdirectoryInput] as $subdirectoryInput) {
	$subdirectory = str_replace(['/', '\\'], DIRECTORY_SEPARATOR, $subdirectoryInput);
	if ($subdirectory === '') {
		respond(400, ['success' => false, 'error' => 'Percorso della cartella di destinazione non valido.']);
	}
	if (preg_match('/^(?:[A-Za-z]:|[\\\\\/])/', $subdirectory)) {
		$directory = realpath($subdirectory);
		if ($directory === false || !is_dir($directory) || !isWithinStorageRoot($directory, $storageRoot)) {
			respond(400, ['success' => false, 'error' => 'Percorso della cartella di destinazione non valido.']);
		}
		$rootPrefix = rtrim($storageRoot, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR;
		$relativeSubdirectory = substr($directory, strlen($rootPrefix));
	} else {
		$pathParts = explode(DIRECTORY_SEPARATOR, $subdirectory);
		if (in_array('..', $pathParts, true) || in_array('.', $pathParts, true)) {
			respond(400, ['success' => false, 'error' => 'Percorso della cartella di destinazione non valido.']);
		}
		$relativeSubdirectory = trim($subdirectory, DIRECTORY_SEPARATOR);
		if ($relativeSubdirectory === '') {
			respond(400, ['success' => false, 'error' => 'Percorso della cartella di destinazione non valido.']);
		}
		$directory = $storageRoot . DIRECTORY_SEPARATOR . $relativeSubdirectory;
	}
	$destinationDirectories[] = $directory;
	$relativeSubdirectories[] = $relativeSubdirectory;
}
$qpdfRelativePath = str_replace(['/', '\\'], DIRECTORY_SEPARATOR, $qpdfPathInput);
if ($qpdfRelativePath === ''
	|| preg_match('/^(?:[A-Za-z]:|[\\\\\/])/', $qpdfRelativePath)
	|| in_array('..', explode(DIRECTORY_SEPARATOR, $qpdfRelativePath), true)) {
	respond(400, ['success' => false, 'error' => 'Percorso qpdf non valido.']);
}
$qpdfPath = realpath($storageRoot . DIRECTORY_SEPARATOR . $qpdfRelativePath);
if ($qpdfPath !== false && !isWithinStorageRoot($qpdfPath, $storageRoot)) {
	$qpdfPath = false;
}

foreach ($destinationDirectories as $index => $directory) {
	if (!is_dir($directory) && !mkdir($directory, 0775, true) && !is_dir($directory)) {
		respond(500, ['success' => false, 'error' => 'Impossibile creare la cartella di destinazione.']);
	}
	$resolvedDirectory = realpath($directory);
	if ($resolvedDirectory === false || !is_dir($resolvedDirectory)
		|| !isWithinStorageRoot($resolvedDirectory, $storageRoot)) {
		respond(400, ['success' => false, 'error' => 'Percorso della cartella di destinazione non valido.']);
	}
	$destinationDirectories[$index] = $resolvedDirectory;
}

$plainDirectory = $destinationDirectories[0];
$cryptDirectory = $destinationDirectories[1];
$plainSubdirectory = $relativeSubdirectories[0];
$cryptSubdirectory = $relativeSubdirectories[1];
$plainFile = $plainDirectory . DIRECTORY_SEPARATOR . $fileName;
$cryptFile = $cryptDirectory . DIRECTORY_SEPARATOR . $fileName;
$alreadyExists = is_file($plainFile) && is_file($cryptFile);
if (!$alreadyExists && (!is_file($qpdfPath) || !function_exists('exec'))) {
	respond(500, ['success' => false, 'error' => 'Il programma qpdf non è disponibile.']);
}

if (!is_file($plainFile) && !move_uploaded_file($_FILES['file']['tmp_name'], $plainFile)) {
	respond(500, ['success' => false, 'error' => 'Impossibile salvare la pagina PDF.']);
}

if (!is_file($cryptFile)) {
	$userPassword = hashString($fileName);
	$command = escapeshellarg($qpdfPath) . ' --verbose --encrypt '
		. escapeshellarg($userPassword) . ' '
		. escapeshellarg($ownerPassword) . ' 256 -- '
		. escapeshellarg($plainFile) . ' '
		. escapeshellarg($cryptFile) . ' 2>&1';
	exec($command, $output, $exitCode);
	if ($exitCode !== 0) {
		error_log('qpdf failed: ' . implode("\n", $output));
		if (is_file($cryptFile)) unlink($cryptFile);
		respond(500, ['success' => false, 'error' => 'Impossibile cifrare il PDF.']);
	}
} else {
	$userPassword = hashString($fileName);
}

respond(200, [
	'success' => true,
	'alreadyExists' => $alreadyExists,
	'fileNamePlain' => trim(str_replace('\\', '/', $plainSubdirectory), '/') . '/' . $fileName,
	'fileNameCrypt' => trim(str_replace('\\', '/', $cryptSubdirectory), '/') . '/' . $fileName,
	'passwordUser' => $userPassword
]);
?>
