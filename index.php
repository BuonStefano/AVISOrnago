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
	<script src="./lib/alasql.extend.js"></script>
	<!-- local lib -->
	<script src="./lib/grid.js"></script>
	<script src="./lib/excelToDate.js"></script>
	<script src="./lib/saveObjectToFile.js"></script>
	<script src="./lib/class.aladb"></script>
	<script src="./lib/detectStruttura.js"></script>
	<script src="./lib/importWorkbook.js"></script>
	<script src="./lib/matchPrenotazioniDonatori.js"></script>
	<script src="./lib/escape.js"></script>
	<style>
		body { font-family: system-ui, sans-serif; margin: 2rem auto; padding: 0 1rem; }
		#stato { margin-top: 1rem; color: #555; }
	</style>
</head>
<body>
<script>
const input = document.getElementById('file');
const stato = document.getElementById('stato');
const db = new aladb()

$(function() {
	console.log('read xls files')
	$.ajax({
		url: 'php/scanXlsFiles.php',
		dataType: 'json'
	}).done(function(files) {
		const fileNames = Object.keys(files);
		let imported = 0;
		let failed = 0;
		const dataSet = {}
		fileNames.forEach(function(fileName) {
			try {
				console.log(`Lettura di ${fileName}...`);
				const workbook = XLSX.read(files[fileName], { type: 'base64' });
				const data = importWorkbook(workbook);
				if (data.type == null) {
					console.warn(`Formato non riconosciuto: ${fileName}`);
					failed++;
				} else {
					if (data.type == "donatori.anagrafica") {
						dataSet[data.type] = data.records
					} else if (data.type == "donatori.annotazioni")	{
						dataSet[data.type] = data.records
					} else if (data.type == "donatori.sospensioni")	{
						dataSet[data.type] = data.records
					} else {
						if (!dataSet[data.type]) dataSet[data.type] = []
						dataSet[data.type] = [...dataSet[data.type], ...Object.values(data.records)];
					}
					imported++;
				}
			} catch (err) {
				console.error(`Errore nella lettura di ${fileName}:`, err);
				failed++;
			}
		});
		console.log('dataSet', dataSet)
		/**
		 * Prepare table 'donatori' with all the data from 'donatori.anagrafica'
		 */
		if (dataSet['donatori.anagrafica']) {
			db.query(
				"CREATE TABLE donatori (" +
					"`Cap` STRING, " +
					"`Codice fiscale` STRING PRIMARY KEY, " +
					"`Cognome` STRING, " +
					"`Comune` STRING, " +
					"`Data dimissione` DATE, " +
					"`Data nascita` DATE, " +
					"`Data ultima donazione` DATE, " +
					"`Donazioni annullate` NUMBER, " +
					"`Donazioni non validate` NUMBER, " +
					"`Donazioni pregresse` NUMBER, " +
					"`Donazioni totale` NUMBER, " +
					"`Donazioni validate` NUMBER, " +
					"`EMail` STRING, " +
					"`Nome` STRING, " +
					"`Nome proprio` STRING, " +
					"`Provincia` STRING, " +
					"`Sesso` STRING, " +
					"`Sospeso` BOOLEAN, " +
					"`Stato associativo` STRING, " +
					"`Telefono casa` STRING, " +
					"`Telefono portatile` STRING, " +
					"`Tessera` STRING, " +
					"`Tessera sanitaria` STRING, " +
					"`Tipo dimissione` STRING, " +
					"`Tipo ultima donazione` STRING, " +
					"`Tot. validate` NUMBER, " +
					"`Via` STRING " +
				")"
			);
			db.query("CREATE INDEX idx on `donatori` (`Cognome`, `Nome`, `Tessera`)")
			let sql = "INSERT INTO donatori (`Cap`, `Codice fiscale`, `Cognome`, `Comune`, `Data dimissione`, `Data nascita`, `Data ultima donazione`, `Donazioni annullate`, `Donazioni non validate`, `Donazioni pregresse`, `Donazioni totale`, `Donazioni validate`, `EMail`, `Nome`, `Nome proprio`, `Provincia`, `Sesso`, `Sospeso`, `Stato associativo`, `Telefono casa`, `Telefono portatile`, `Tessera`, `Tessera sanitaria`, `Tipo dimissione`, `Tipo ultima donazione`, `Tot. validate`, `Via`) VALUES ";
			Object.values(dataSet['donatori.anagrafica']).forEach(function(rec, index) {
				if (index > 0) sql += ", ";
				sql += "('" + escape(rec['Cap']) + "', '" + escape(rec['Codice fiscale']) + "', '" + escape(rec['Cognome']) + "', '" + escape(rec['Comune']) + "', '" + escape(rec['Data dimissione']) + "', '" + escape(rec['Data nascita']) + "', '" + escape(rec['Data ultima donazione']) + "', " + rec['Donazioni annullate'] + ", " + rec['Donazioni non validate'] + ", " + rec['Donazioni pregresse'] + ", " + rec['Donazioni totale'] + ", " + rec['Donazioni validate'] + ", '" + escape(rec['EMail']) + "', '" + escape(rec['Nome']) + "', '" + escape(rec['Nome proprio']) + "', '" + escape(rec['Provincia']) + "', '" + escape(rec['Sesso']) + "', " + (rec['Sospeso'] ? 1 : 0) + ", '" + escape(rec['Stato associativo']) + "', '" + escape(rec['Telefono casa']) + "', '" + escape(rec['Telefono portatile']) + "', '" + escape(rec['Tessera']) + "', '" + escape(rec['Tessera sanitaria']) + "', '" + escape(rec['Tipo dimissione']) + "', '" + escape(rec['Tipo ultima donazione']) + "', " + rec['Tot. validate'] 	+ ", '"	+ escape(rec['Via']) + "')";
			})
			db.query(sql)
			const donatori = db.query(
				"SELECT ROW_NUMBER() OVER () AS recid, " +
				"d.`Cognome`, d.`Nome`, d.`Tessera`, d.`Stato associativo`, formatDate(d.`Data nascita`) AS `Data nascita`, " +
				"d.`Via`, d.`Comune`, d.`Cap`, d.`Provincia`, " +
				"d.`Telefono portatile`, d.`EMail`, formatDate(d.`Data dimissione`) AS `Data dimissione`, d.`Tipo dimissione`, " +
				"d.`Donazioni totale`, formatDate(d.`Data ultima donazione`) AS `Data ultima donazione`, d.`Tipo ultima donazione` " +
				"FROM `donatori` AS d "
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
		}
		/**
		 * Prepare table 'donazioni' with all the data from 'donazioni'
		 */
		if (dataSet['prenotazioni']) {
			if (!dataSet['donatori.anagrafica']) {
				console.warn('Impossibile abbinare le prenotazioni: anagrafica donatori assente.');
			} else {
				Object.values(dataSet['prenotazioni']).forEach(function(rec, index) {
					if (rec['Sezione'].search(/Prenot. sez./) >= 0) return(true)
					const codiceFiscale = trovaCodiceFiscaleDonatore(rec, dataSet);
					rec['Codice fiscale'] = (codiceFiscale ? codiceFiscale : "NOT DETECTED");
				})
			}
		}
	}).fail(function(xhr, status, error) {
		console.error('Impossibile caricare i file Excel:', status, error);
		stato.textContent = 'Impossibile caricare i file Excel dal server.';
	});
})
</script>
<div id='gridDonatori' style='height:500px'></div>
</body>
</html>