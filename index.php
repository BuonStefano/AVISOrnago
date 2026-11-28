<?php include_once("config.php"); ?>
<!DOCTYPE html>
<html lang="it">
<head>
	<meta charset="UTF-8">
	<meta name="viewport" content="width=device-width, initial-scale=1">
	<title>Excel → JSON</title>
	<!-- x -->
	<script src="https://cdnjs.cloudflare.com/ajax/libs/xlsx/0.18.5/xlsx.full.min.js"></script>
	<!-- jQuery -->
	<script src="https://cdn.jsdelivr.net/npm/jquery@4.1.0/dist/jquery.min.js"></script>
	<!-- w2ui -->
	<link rel="stylesheet" type="text/css" href="https://cdn.jsdelivr.net/gh/vitmalina/w2ui@master/dist/w2ui.min.css">
	<script type='text/javascript' src='./lib/w2ui.es6.min.js?globals'></script>
	<!-- alasql -->
	<script src="https://cdn.jsdelivr.net/npm/alasql"></script>
	<!-- local lib -->
	<script src="./lib/grid.js"></script>
	<script src="./lib/excelToDate.js"></script>
	<script src="./lib/saveObjectToFile.js"></script>
	<script src="./lib/class.data"></script>
	<script src="./lib/detectStruttura.js"></script>
	<script src="./lib/importWorkbook.js"></script>
	<style>
		body { font-family: system-ui, sans-serif; margin: 2rem auto; padding: 0 1rem; }
		#stato { margin-top: 1rem; color: #555; }
	</style>
</head>
<body>
<h1>Excel → JSON (1.0)</h1>
<input type="file" id="file" accept=".xls,.xlsx">
<p id="stato">Seleziona un file .xls o .xlsx. Il risultato appare nella console (F12).</p>

<script>
const input = document.getElementById('file');
const stato = document.getElementById('stato');
const dataSet = new data()

/**
 * Detect file type and translate into json object
 */
function detectDataset(result) {
	const data = {
		'type' : null,
		'records' : {}
	}
	/**
	 * Donatori con dettaglio e date
	 */
	if (result[0]['Cognome'] && result[0]['Gruppo'] && result[0]['N° don.'] && result[0]['N° don. (anno corr)'] && result[0]['N° don. (anno prec)']) {
		data.type = "donatori.annotazioni"
		let lastRowNum = 0;
		Object.keys(result).forEach(function(rowNum) {
			result[rowNum].note = []
			if (result[rowNum]['Tessera'] != "") {
				data.records[rowNum] = result[rowNum]
				lastRowNum = rowNum
			} else {
				result[lastRowNum].note = [ ...result[lastRowNum].note, ...(result[rowNum]['Cognome'].split("\r\n")) ]
			}
		})
	/**
	 * Donatori anagrafica
	 */
	} else if (result[0]['__EMPTY'] == "Cognome" && result[0]["__EMPTY_1"] == "Nome") {
		data.type = "donatori.anagrafica"
		const keys = Object.values(result.shift());
		Object.keys(result).forEach(function(rowNum) {
			let values = Object.values(result[rowNum]);
			values = Object.fromEntries(keys.map((key, index) => [key, values[index]]));
			values['Data dimissione'] = excelToDate(values['Data dimissione'])
			values['Data nascita'] = excelToDate(values['Data nasc.'])
			values['Data ultima donazione'] = excelToDate(values['Data ultima donazione'])
			values['Tessera'] = values['Tesserino']
			values['Donazioni totale'] = values['Tot. don.']
			values['Donazioni validate'] = values['Tot. validate']
			values['Donazioni non validate'] = values['Tot. non validate']
			values['Donazioni annullate'] = values['Tot. annullate']
			values['Donazioni pregresse'] = values['Tot. pregresse']
			values['Nome proprio'] = (values['Telefono lavoro'] ? values['Telefono lavoro'] : values['Nome'])
			values['Sospeso'] = "N"
			delete values['Data nasc.']
			delete values['Tesserino']
			delete values['Tot. don.']
			delete values['Tot. non validate']
			delete values['Tot. annullate']
			delete values['Tot. pregresse']
			delete values['Telefono lavoro']
			data.records[ values['Codice fiscale'] ] = values
		})
	/**
	 * Donatori sospesi
	 */
	} else if (result[0]['Cognome'] && result[0]['Gruppo'] && result[0]['Note sospensione'] && result[0]['Note generali']) {
		data.type = "donatori.sospensioni"
		Object.keys(result).forEach(function(rowNum) {
			const record = result[rowNum]
			delete record['__EMPTY']
			delete record['__EMPTY_1']
			delete record['__EMPTY_2']
			delete record['__EMPTY_3']
			record['Data inizio'] = excelToDate(record['Data inizio'])
			record['Data fine'] = excelToDate(record['Data fine'])
			record['Data fine prevista'] = excelToDate(record['Data fine prevista'])
			data.records[rowNum] = record;
		})
	/**
	 * Elenco donazioni
	 */
	} else if (result[0]['__EMPTY_1'] == "Annull." && result[0]["__EMPTY_2"] == "Annull. Sez.") {
		data.type = "donazioni"
		const keys = Object.values(result.shift());
		let struttura = ""
		Object.keys(result).forEach(function(rowNum) {
			const values = Object.values(result[rowNum]);
			const record = Object.fromEntries(keys.map((key, index) => [key, values[index]]));
			if (record['Cognome'] == "Cognome" && record['Nome'] == "Nome") return(true)
			//-- if (record['Cognome'] == "") struttura = detectStruttura(record['N° tessera'])
			if (!record['Data']) return(true)
			record['Struttura'] = struttura
			record['Data'] = excelToDate(record['Data']);
			record['Data nascita'] = excelToDate(record['Nascita']);
			delete(record['Nascita'])
			if (record['Annull.'] == "Annull." && record['Annull. Sez.'] == "Annull. Sez.") return(true)
			data.records[rowNum] = record
		})
	/**
	 * Elenco prenotazioni UdR
	 */
	} else if (result[0]['__EMPTY_1'] == "Sezione" && result[0]["__EMPTY_2"] == "Cognome/Nome") {
		data.type = "prenotazioni"
		const keys = Object.values(result.shift());
		let struttura = null;
		Object.keys(result).forEach(function(rowNum) {
			const values = Object.values(result[rowNum]);
			const record = Object.fromEntries(keys.map((key, index) => [key, values[index]]));
			if (record['Orario'] == "Orario" && record['Tessera'] == "Tessera") return(true)
			if (record['Tessera'].search(/BUSNAGO/) >= 0) {
				struttura = "UDR BUSNAGO"
				return(true)
			}
			record['Orario'] = excelToDate(record['Orario'])
			data.records[rowNum] = record
		})
		Object.values(data.records).forEach(function(rec) {
			rec['Struttura'] = struttura
		})
	} else {
		console.log(result)
	}
	return(data)
}

input.addEventListener('change', (e) => {
	const file = e.target.files[0];
	if (!file) return;
	const reader = new FileReader();
	reader.onload = (ev) => {
		try {
			const workbook = XLSX.read(ev.target.result, { type: 'array' });
			importWorkbook(workbook);
			stato.textContent = `Lettura completata.`;
		} catch (err) {
			console.error('Errore nella lettura del file:', err);
			stato.textContent = 'Errore nella lettura del file.';
		}
	};
	reader.onerror = () => {
		stato.textContent = 'Impossibile leggere il file.';
	};
	reader.readAsArrayBuffer(file);
});

$(function() {
	console.log('read xls files')
	$.ajax({
		url: 'php/scanXlsFiles.php',
		dataType: 'json'
	}).done(function(files) {
		console.log(files)
		const fileNames = Object.keys(files);
		let imported = 0;
		let failed = 0;

		fileNames.forEach(function(fileName) {
			try {
				const workbook = XLSX.read(files[fileName], { type: 'base64' });
				const data = importWorkbook(workbook);
				if (data.type == null) {
					console.warn(`Formato non riconosciuto: ${fileName}`);
					failed++;
				} else {
					imported++;
				}
			} catch (err) {
				console.error(`Errore nella lettura di ${fileName}:`, err);
				failed++;
			}
		});

		stato.textContent = `${imported} file Excel letti${failed ? `, ${failed} non riusciti` : ''}.`;
	}).fail(function(xhr, status, error) {
		console.error('Impossibile caricare i file Excel:', status, error);
		stato.textContent = 'Impossibile caricare i file Excel dal server.';
	});
	return(false)

	dataSet.read();
	const donatori = dataSet.query(
		"SELECT ROW_NUMBER() OVER () AS recid, d.*, s.*, dn.* " +
		"FROM `donatori` AS d " +
		"LEFT JOIN `sospensioni` AS s ON d.`Codice fiscale` = s.`Codice fiscale` " +
		"LEFT JOIN `donazioni` AS dn ON d.`Codice fiscale` = dn.`Codice fiscale` " +
		"AND dn.`Data` = (" +
		"	SELECT MAX(d2.`Data`) " +
		"	FROM `donazioni` AS d2 " +
		"	WHERE d2.`Codice fiscale` = d.`Codice fiscale`" +
		")"
	);
	const grid = new w2grid({
		name: 'gridDonatori',
		show: {
			toolbar: true,
			selectColumn: true
		},
		box: '#gridDonatori',
		multiSearch:false,
		records: donatori
	})
	grid.setSearches()
	grid.setColumns(10)
	grid.autoAdjustColumnsWidth()
	grid.toolbarButton()
	grid.refresh()
})
</script>
<div id='gridDonatori' style='height:1000px'></div>
</body>
</html>