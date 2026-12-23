<?php include_once($_SERVER['DOCUMENT_ROOT'] . "/config.php"); ?>
<!DOCTYPE html>
<html lang="it">
<head>
	<meta charset="UTF-8">
	<meta name="viewport" content="width=device-width, initial-scale=1">
	<title>Excel → JSON</title>
	<!-- x -->
	<script src="https://cdnjs.cloudflare.com/ajax/libs/xlsx/0.18.5/xlsx.full.min.js"></script>
	<!-- jQuery -->
	<script src="https://cdn.jsdelivr.net/npm/jquery@3.7.1/dist/jquery.min.js"></script>
	<!-- jQuery UI -->
	<link rel="stylesheet" href="https://code.jquery.com/ui/1.14.1/themes/base/jquery-ui.css">
	<script src="https://code.jquery.com/ui/1.14.1/jquery-ui.min.js"></script>
	<!-- w2ui -->
	<link rel="stylesheet" type="text/css" href="https://cdn.jsdelivr.net/gh/vitmalina/w2ui@master/dist/w2ui.min.css">
	<script type='text/javascript' src='./lib/w2ui.es6.min.js?globals'></script>
	<script src="https://cdnjs.cloudflare.com/ajax/libs/pdf.js/3.11.174/pdf.min.js"></script>
	<script>
		pdfjsLib.GlobalWorkerOptions.workerSrc = 'https://cdnjs.cloudflare.com/ajax/libs/pdf.js/3.11.174/pdf.worker.min.js';
	</script>
	<script src="https://cdn.jsdelivr.net/npm/pdf-lib@1.17.1/dist/pdf-lib.min.js"></script>
	<script src="https://cdn.jsdelivr.net/npm/moment@2.30.1/moment.min.js"></script>
	<!-- alasql -->
	<script src="https://cdn.jsdelivr.net/npm/alasql"></script>
	<script src="./lib/alasql.extend.js"></script>
	<!-- local lib -->
	<script src="./lib/grid.js"></script>
	<script src="./lib/excelToDate.js"></script>
	<script src="./lib/saveObjectToFile.js"></script>
	<script src="./lib/detectStruttura.js"></script>
	<script src="./lib/importWorkbook.js"></script>
	<script src="./lib/matchDonatore.js"></script>
	<script src="./lib/escape.js"></script>
	<style>
		body { font-family: system-ui, sans-serif; margin: 0; padding: 0 1rem; background: #f4f7fb; color: #1e293b; }
		#stato { margin-top: 1rem; color: #555; }
		.data-browser {
			margin-top: 0;
			overflow: hidden;
			background: #fff;
			border: 1px solid #dbe3ec;
			border-radius: 12px;
			box-shadow: 0 6px 24px rgba(15, 23, 42, .08);
		}
		#dataTabs {
			display: flex;
			flex-direction: column;
			height: 100vh;
			box-sizing: border-box;
			padding: 8px 12px 0;
			background: #f8fafc;
			border: 1px solid #dbe3ec;
		}
		#dataTabs .ui-tabs-nav {
			padding: 0;
			border: 0;
			border-bottom: 1px solid #e2e8f0;
			border-radius: 0;
			background: transparent;
		}
		#dataTabs .ui-tabs-tab {
			margin-right: 4px;
			border: 0;
			border-radius: 8px 8px 0 0;
			background: transparent;
		}
		#dataTabs .ui-tabs-anchor {
			color: #475569;
			font-weight: 600;
			transition: background-color .15s ease, color .15s ease;
		}
		#dataTabs .ui-tabs-tab:hover:not(.ui-tabs-active) { background: #e8eef5; }
		#dataTabs .ui-tabs-tab:hover:not(.ui-tabs-active) .ui-tabs-anchor { color: #0f172a; }
		#dataTabs .ui-tabs-tab.ui-tabs-active {
			background: #fff;
			box-shadow: inset 0 -3px 0 #0f766e;
		}
		#dataTabs .ui-tabs-active .ui-tabs-anchor { color: #0f766e; }
		#dataTabs .ui-tabs-panel { flex: 1 1 0; min-height: 0; padding: 0; overflow: auto; }
		.data-browser-grid { height: 100%; background: #fff; }
	</style>
</head>
<body>
<script>
const input = document.getElementById('file');
const stato = document.getElementById('stato');
let gridsByTab = {};

$(function() {
	const gridDonatori = new w2grid({
		name: 'gridDonatori',
		show: {
			toolbar: true,
			selectColumn: true
		},
		box: '#gridDonatori',
		records: []
	})
	const gridDonazioni = new w2grid({
		name: 'gridDonazioni',
		show: {
			toolbar: true,
			selectColumn: true
		},
		box: '#gridDonazioni',
		records: []
	})
	const gridPrenotazioni = new w2grid({
		name: 'gridPrenotazioni',
		show: {
			toolbar: true,
			selectColumn: true
		},
		box: '#gridPrenotazioni',
		records: []
	})
	const gridSospensioni = new w2grid({
		name: 'gridSospensioni',
		show: {
			toolbar: true,
			selectColumn: true
		},
		box: '#gridSospensioni',
		records: []
	})
	gridsByTab = {
		tabDonatori: gridDonatori,
		tabDonazioni: gridDonazioni,
		tabPrenotazioni: gridPrenotazioni
	}
	gridDonatori.lock('Get remote data...', true)
	gridDonazioni.lock('Get remote data...', true)
	gridPrenotazioni.lock('Get remote data...', true)
	gridSospensioni.lock('Get remote data...', true)
	$.ajax({
		url: 'php/scanXlsFiles.php',
		dataType: 'json',
	}).done(function(files) {
		const fileNames = Object.keys(files);
		let imported = 0;
		let failed = 0;
		const dataSet = {}
		fileNames.forEach(function(fileName) {
			setTimeout(function() {
				gridDonatori.lock("Parse file " + fileName + "...", true)
				gridDonazioni.lock("Parse file " + fileName + "...", true)
				gridPrenotazioni.lock("Parse file " + fileName + "...", true)
				gridSospensioni.lock("Parse file " + fileName + "...", true)
			}, 100)
			try {
				const workbook = XLSX.read(files[fileName], { type: 'base64' });
				const data = importWorkbook(workbook);
				if (data.type == null) {
					console.warn(`Formato non riconosciuto: ${fileName}`, data);
					failed++;
				} else {
					if (data.type == "donatori.anagrafica") {
						dataSet[data.type] = data.records
					} else if (data.type == "donatori.annotazioni")	{
						dataSet[data.type] = data.records
					} else if (data.type == "donatori.sospensioni")	{
						dataSet[data.type] = data.records
					} else if (data.type == "comuni")	{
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
		window.AVIS = {}
		window.AVIS.config = <?php echo json_encode($config); ?>;
		setTimeout(function() {
			gridDonatori.lock("Fill table donatori", true)
			gridDonazioni.lock("Fill table donazioni", true)
			gridPrenotazioni.lock("Fill table prenotazioni", true)
			gridSospensioni.lock("Fill table sospensioni", true)
		}, 100)
		/**
		 * Prepare table 'donatori' with all the data from 'donatori.anagrafica'
		 */
		if (dataSet['donatori.anagrafica']) {
			alasql.query(
				"CREATE TABLE donatori (" +
					"`Cap` STRING, " +
					"`Codice fiscale` STRING PRIMARY KEY, " +
					"`Cognome` STRING, " +
					"`Comune` STRING, " +
					"`Data dimissione` DATE, " +
					"`Data nascita` DATE, " +
					"`Comune Nascita` STRING, " +
					"`Provincia Nascita` STRING, " +
					"`Data ultima donazione` DATETIME, " +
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
					"`Dimesso` BOOLEAN, " +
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
			alasql.query("CREATE INDEX idx on `donatori` (`Cognome`, `Nome`, `Tessera`)")
			let sql = "INSERT INTO donatori (`Cap`, `Codice fiscale`, `Cognome`, `Comune`, `Data dimissione`, `Data nascita`, `Comune nascita`, `Provincia nascita`, `Data ultima donazione`, `Donazioni annullate`, `Donazioni non validate`, `Donazioni pregresse`, `Donazioni totale`, `Donazioni validate`, `EMail`, `Nome`, `Nome proprio`, `Provincia`, `Sesso`, `Sospeso`, `Stato associativo`, `Dimesso`, `Telefono casa`, `Telefono portatile`, `Tessera`, `Tessera sanitaria`, `Tipo dimissione`, `Tipo ultima donazione`, `Tot. validate`, `Via`) VALUES ";
			Object.values(dataSet['donatori.anagrafica']).forEach(function(rec, index) {
				if (index > 0) sql += ", ";
				const comuneIstat = rec['Codice fiscale'].slice(-5, -1)
				const luogoNascita = dataSet['comuni'][comuneIstat]
				sql += "(" +
					"'" + escape(rec['Cap'])														+ "', " + 
					"'" + escape(rec['Codice fiscale'])												+ "', " +
					"'" + escape(rec['Cognome'])													+ "', " +
					"'" + escape(rec['Comune'])														+ "', " +
					"'" + alasql.formatDate(rec['Data dimissione'], 'YYYY-MM-DD')					+ "', " +
					"'" + alasql.formatDate(rec['Data nascita'], 'YYYY-MM-DD')						+ "', " +
					"'" + escape(luogoNascita ? luogoNascita['Comune'] : comuneIstat)				+ "', " +
					"'" + escape(luogoNascita ? luogoNascita['Provincia'] : comuneIstat)			+ "', " +
					"'" + alasql.formatDate(rec['Data ultima donazione'], 'YYYY-MM-DD hh:mm:ss')	+ "', " +
					"'" + escape(rec['Donazioni annullate'])										+ "', " +
					"'" + escape(rec['Donazioni non validate'])										+ "', " +
					"'" + escape(rec['Donazioni pregresse'])										+ "', " +
					"'" + escape(rec['Donazioni totale'])											+ "', " +
					"'" + escape(rec['Donazioni validate'])											+ "', " +
					"'" + escape(rec['EMail'])														+ "', " +
					"'" + escape(rec['Nome'])														+ "', " +
					"'" + escape(rec['Nome proprio'])												+ "', " +
					"'" + escape(rec['Provincia'])													+ "', " +
					"'" + escape(rec['Sesso'])														+ "', " +	
					"'" + (rec['Sospeso'] ? "Si" : "No")											+ "', " +
					"'" + escape(rec['Stato associativo'])											+ "', " +
					"'" + (rec['Stato associativo'].includes("DIMESSO") ? "Si" : "No")				+ "', " +
					"'" + escape(rec['Telefono casa'])												+ "', " +
					"'" + escape(rec['Telefono portatile'])											+ "', " +
					"'" + escape(rec['Tessera'])													+ "', " +
					"'" + escape(rec['Tessera sanitaria'])											+ "', " +
					"'" + escape(rec['Tipo dimissione'])											+ "', " +
					"'" + escape(rec['Tipo ultima donazione'])										+ "', " +
					"'" + escape(rec['Tot. validate'])												+ "', " +
					"'" + escape(rec['Via'])														+ "'" +
				")";
			})
			alasql.query(sql)
		}
		if (dataSet['donatori.sospensioni']) {
			if (!dataSet['donatori.anagrafica']) {
				console.warn('Impossibile abbinare le sospensioni: anagrafica donatori assente.');
			} else {
				alasql.query(
					"CREATE TABLE `sospensioni` (" +
						"`Codice fiscale` STRING, " +
						"`Data inizio` DATE, " +
						"`Data fine` DATE, " +
						"`Data fine prevista` DATE, " +
						"`Nota sospensione` STRING, " +
						"PRIMARY KEY (`Codice fiscale`, `Data inizio`)" +
					")"
				);
				Object.values(dataSet['donatori.sospensioni']).forEach(function(rec, index) {
					const codiceFiscale = matchDonatore(rec, dataSet);
					rec['Codice fiscale'] = (codiceFiscale ? codiceFiscale : "NA");
					if (rec['Codice fiscale'] == "NA") {
						console.warn("Codice fiscale non rilevato", rec);
					}
					alasql.query("INSERT IGNORE INTO `sospensioni` (`Codice fiscale`, `Data inizio`, `Data fine`, `Data fine prevista`, `Nota sospensione`) VALUES (" +
						"'" + escape(rec['Codice fiscale']) + "', " +
						"'" + alasql.formatDate(rec['Data inizio'], 'YYYY-MM-DD') + "', " +
						"'" + alasql.formatDate(rec['Data fine'], 'YYYY-MM-DD') + "', " +
						"'" + alasql.formatDate(rec['Data fine prevista'], 'YYYY-MM-DD') + "', " +
						"'" + escape(rec['Note sospensione']) + "'" +
					")")
				})
			}
		}

		/**
		 * Prepare table 'donazioni' with all the data from 'donazioni'
		 */
		if (dataSet['donazioni']) {
			if (!dataSet['donatori.anagrafica']) {
				console.warn('Impossibile abbinare le donazioni: anagrafica donatori assente.');
			} else {
				alasql.query(
					"CREATE TABLE donazioni (" +
						"`Codice fiscale` STRING, " +
						"`Orario` DATETIME, " +
						"`Struttura` STRING, " +
						"`Tipo` STRING, " +
						"`Note` STRING, " +
						"PRIMARY KEY (`Codice fiscale`, `Orario`)" +
					")"
				);
				Object.values(dataSet['donazioni']).forEach(function(rec, index) {
					const codiceFiscale = matchDonatore(rec, dataSet);
					rec['Codice fiscale'] = (codiceFiscale ? codiceFiscale : "NA");
					if (rec['Codice fiscale'] == "NA") {
						console.warn("Codice fiscale non rilevato", rec);
					}
					alasql.query("INSERT IGNORE INTO `donazioni` (`Codice fiscale`, `Orario`, `Struttura`, `Tipo`, `Note`) VALUES (" +
						"'" + escape(rec['Codice fiscale']) + "', " +
						"'" + alasql.formatDate(rec['Data'], 'YYYY-MM-DD hh:mm:ss') + "', " +
						"'" + escape(rec['Punto prelievo']) + "', " +
						"'Donazione di " + escape(rec['Tipo donazione']) + "', " +
						"'" + escape(rec['Note']) + "'" +
					")")
				})
			}
		}
		/**
		 * Prepare table 'prenotazioni' with all the data from 'prenotazioni'
		 */
		if (dataSet['prenotazioni']) {
			if (!dataSet['donatori.anagrafica']) {
				console.warn('Impossibile abbinare le prenotazioni: anagrafica donatori assente.');
			} else {
				alasql.query(
					"CREATE TABLE prenotazioni (" +
						"`Codice fiscale` STRING, " +
						"`Orario` DATETIME, " +
						"`Struttura` STRING, " +
						"`Slot` INTEGER, " +
						"`Tipo` STRING, " +
						"`Note` STRING, " +
						"PRIMARY KEY (`Orario`, `Struttura`, `Slot`)" +
					")"
				);
				alasql.query("CREATE INDEX idx on `prenotazioni` (`Codice fiscale`)")
				Object.values(dataSet['prenotazioni']).forEach(function(rec, index) {
					if (rec['Sezione'].search(/Prenot. sez./) >= 0) return(true)
					const codiceFiscale = matchDonatore(rec, dataSet);
					rec['Codice fiscale'] = (codiceFiscale ? codiceFiscale : "NA");
					if (rec['Codice fiscale'] == "NA") {
						console.warn("Codice fiscale non rilevato", rec);
					}
					alasql.query("INSERT INTO prenotazioni (`Codice fiscale`, `Orario`, `Struttura`, `Slot`, `Tipo`, `Note`) VALUES (" +
						"'" + escape(rec['Codice fiscale']) + "', " +
						"'" + alasql.formatDate(rec['Orario'], 'YYYY-MM-DD hh:mm:ss') + "', " +
						"'" + escape(rec['Struttura']) + "', " +
						"'" + escape(rec['Slot']) + "', " +
						"'Donazione di " + escape(rec['Tipo']) + "', " +
						"'" + escape(rec['Note']) + "'" +
					")")
				})
				
			}
		}
		/**
		 * Query table donatori, donazioni, prenotazioni
		 */
		const lastMonth = new Date();
		lastMonth.setDate(lastMonth.getDate() - 30);
		const prenotazioneRecente =
			"SELECT p.* " +
			"FROM `prenotazioni` AS p " +
			"WHERE p.`Orario` >= '" + formatDate(lastMonth, "YYYY-MM-DD") + "' " +
			"AND p.`Codice fiscale` IS NOT NULL " +
			"AND p.`Codice fiscale` <> '' " +
			"AND p.`Codice fiscale` <> 'NA' " +
			"AND NOT EXISTS (" +
			"	SELECT 1 FROM `prenotazioni` AS p2 " +
			"	WHERE p2.`Codice fiscale` = p.`Codice fiscale` " +
			"	AND p2.`Orario` >= '" + formatDate(lastMonth, "YYYY-MM-DD") + "' " +
			"	AND (p2.`Orario` > p.`Orario` " +
			"		OR (p2.`Orario` = p.`Orario` AND p2.`Struttura` < p.`Struttura`) " +
			"		OR (p2.`Orario` = p.`Orario` AND p2.`Struttura` = p.`Struttura` AND p2.`Slot` < p.`Slot`))" +
			")";
		const ultimaDonazione =
			"SELECT d1.* " +
			"FROM `donazioni` AS d1 " +
			"WHERE d1.`Codice fiscale` IS NOT NULL " +
			"AND d1.`Codice fiscale` <> '' " +
			"AND d1.`Codice fiscale` <> 'NA' " +
			"AND NOT EXISTS (" +
			"	SELECT 1 FROM `donazioni` AS d2 " +
			"	WHERE d2.`Codice fiscale` = d1.`Codice fiscale` " +
			"	AND d2.`Orario` > d1.`Orario`" +
			")";
		const sospensioniSql = "SELECT `Codice fiscale`, `Data inizio`, `Data fine`, `Data fine prevista`, `Nota sospensione` from `sospensioni`"
		const combinedRecords = alasql.query(
			"SELECT ROW_NUMBER() OVER () AS recid, " +
			"d.`Cognome`, d.`Nome`, d.`Nome proprio`, d.`Tessera`, d.`Stato associativo`, d.`Sesso`, " +
			"CASE WHEN d.`Stato associativo` LIKE '%DIMESSO' THEN 'Si' ELSE 'No' END AS Dimesso, " +
			"CASE WHEN s.`Data inizio` <> '' THEN 'Si' ELSE 'No' END AS Sospeso, " +
			"CASE WHEN p.`Orario` <> '' THEN 'Si' ELSE 'No' END AS Prenotato, " +
			"d.`Donazioni totale` AS `Donazioni Totale`, " +
			"formatDate(d.`Data nascita`) AS `Data nascita`, " +
			"d.`Comune nascita` + ' (' + d.`Provincia nascita` + ')' as `Comune nascita`, " +
			"d.`Via` + ', ' + d.`Comune` + ' (' + d.`Provincia` + ')' as `Indirizzo`, " +
			"d.`Telefono portatile`, d.`EMail`, " +
			"formatDate(p.`Orario`, { weekday: 'long', day: 'numeric', month: 'long', year: 'numeric', hour: '2-digit', minute: '2-digit', hourCycle: 'h23' }) + ' (' + p.`Tipo` + ' c/o ' + p.`Struttura` + ')' as `Ultima prenotazione`, " +
			"formatDate(l.`Orario`, { weekday: 'long', day: 'numeric', month: 'long', year: 'numeric' }) + ' (' + l.`Tipo` + ' c/o ' + l.`Struttura` + ')' as `Ultima donazione`, " +
			"daysSince(l.`Orario`) AS `Giorni ultima donazione`, " +
			"s.`Data inizio`, s.`Data fine`, s.`Data fine prevista`, s.`Nota sospensione`" +
			"FROM `donatori` AS d " +
			"LEFT JOIN (" + prenotazioneRecente + ") AS p " +
			"ON d.`Codice fiscale` = p.`Codice fiscale` " +
			"LEFT JOIN (" + ultimaDonazione + ") AS l " +
			"ON d.`Codice fiscale` = l.`Codice fiscale`" + 
			"LEFT JOIN (" + sospensioniSql + ") AS s " +
			"ON d.`Codice fiscale` = s.`Codice fiscale`"
		);
		const donazioni = alasql.query(
			"SELECT ROW_NUMBER() OVER () AS recid, * from `donazioni` order by `Orario`,`Struttura`,`Codice fiscale`"
		);
		const prenotazioni = alasql.query(
			"SELECT ROW_NUMBER() OVER () AS recid, * from `prenotazioni` ORDER by `Orario`, `Struttura`, `Slot`"
		);
		const sospensioni = alasql.query("SELECT ROW_NUMBER() OVER () AS recid, " + 
			"`donatori`.`Cognome`, `donatori`.`Nome`, `donatori`.`Data nascita`, " +
			"`sospensioni`.* " +
			"FROM `sospensioni`,`donatori` " +
			"WHERE `donatori`.`Dimesso` = 'No' AND `sospensioni`.`Codice fiscale` = `donatori`.`Codice fiscale` " +
			"ORDER BY `Data fine prevista`"
		);
		window.AVIS.donatori = dataSet['donatori.anagrafica'];
		window.AVIS.sospensioni = dataSet['donatori.sospensioni'];
		window.AVIS.annotazioni = dataSet['donatori.annotazioni'];
		window.AVIS.donazioni = donazioni;
		window.AVIS.prenotazioni = prenotazioni;
		window.AVIS.sospensioni = sospensioni;
		[
			[gridDonatori, combinedRecords],
			[gridDonazioni, donazioni],
			[gridPrenotazioni, prenotazioni],
			[gridSospensioni, sospensioni],
		].forEach(function([grid, records]) {
			grid.records = records;
			//-- grid.setColumns();
			grid.autoAdjustColumnsWidth();
			grid.toolbarButton();
			//-- grid.setSearches(searchList);
			grid.refresh();
		});
		setTimeout(function() {
			gridDonatori.columns = [
				{ field:"Cognome",					text:"Cognome",				sortable: true,  frozen:true },
				{ field:"Nome",						text:"Nome",				sortable: true,  frozen:true },
				{ field:"Nome proprio",				text:"Nome proprio",		sortable: true,  frozen:true },
				{ field:"Stato associativo",		text:"Stato associativo",	sortable: true,  frozen:true },
				{ field:"Sesso",					text:"Sesso",				sortable: true, },
				{ field:"Tessera",					text:"Tessera",				sortable: true, },
				{ field:"Dimesso",					text:"Dimesso",				sortable: true, },
				{ field:"Sospeso",					text:"Sospeso",				sortable: true, },
				{ field:"Prenotato",				text:"Prenotato",			sortable: true, },
				{ field:"Donazioni Totale",			text:"Totale donazioni",	sortable: true, },
				{ field:"Data nascita",				text:"Data nascita",		sortable: true, },
				{ field:"Comune nascita",			text:"Comune nascita",		sortable: true, },
				{ field:"Indirizzo",				text:"Indirizzo",			sortable: true, },
				{ field:"Telefono portatile",		text:"Telefono",			sortable: true, },
				{ field:"EMail",					text:"EMail",				sortable: true, },
				{ field:"Ultima prenotazione",		text:"Ultima prenotazione",	sortable: true, },
				{ field:"Ultima donazione",			text:"Ultima donazione",	sortable: true, },
				{ field:"Giorni ultima donazione",	text:"Giorni dall'ultima donazione", sortable: true },
				{ field:"Data inizio",				text:"Data inizio",			sortable: true, },
				{ field:"Data fine",				text:"Data fine",			sortable: true, },
				{ field:"Data fine prevista",		text:"Data fine prevista",	sortable: true, },
				{ field:"Nota sospensione",			text:"Nota sospesione",		sortable: true, },
			]
			gridDonatori.columns.forEach(function(column) {
				if (!column.editable) column.editable = {};
			});
			gridDonatori.sortData = [
				{ field: 'Cognome', direction: 'asc' },
				{ field: 'Nome', direction: 'asc' }
			]
			gridDonatori.searches = [
				{ field:'Cognome', text:'Cognome', type:'text', operator:'contains' },
				{ field:'Nome', text:'Nome', type:'text', operator:'contains' },
				{ field:'Stato associativo', text:'Stato associativo', type:'list', options: { items:['EFFETTIVO','CANDIDATO DONATORE','ASPIRANTE DONATORE'] } },
				{ field:'Dimesso', text:'Dimesso', type:'list', options: { items:['Si','No'] } },
				{ field:'Sospeso', text:'Sospeso', type:'list', options: { items:['Si','No'] } },
				{ field:'Prenotato', text:'Prenotato', type:'list', options: { items:['Si','No'] } },
			]
			gridDonatori.autoAdjustColumnsWidth()
			gridDonatori.toolbar.add({
				type:'menu', id: gridDonatori.name + '_toolbar_FilterMenu', text:'Filter', items: [
					{ text: 'Tutti', tag:'w2ui.gridDonatori.applyFilter(\'TUTTI\')' },
					{ text: 'Effettivi', tag:'w2ui.gridDonatori.applyFilter(\'EFFETTIVI\')' },
					{ text: 'Sospesi', tag:'w2ui.gridDonatori.applyFilter(\'SOSPESI\')' },
					{ text: 'Aspiranti', tag:'w2ui.gridDonatori.applyFilter(\'ASPIRANTI\')' },
					{ text: 'Contattabile', tag:'w2ui.gridDonatori.applyFilter(\'CONTATTABILE\')' },
				]
			})
			gridDonatori.applyFilter = function(filter) {
				console.log('Applying filter:', filter);
				let records = combinedRecords;
				if (filter === 'EFFETTIVI') {
					records = combinedRecords.filter(function(record) {
						return record['Stato associativo'] === 'EFFETTIVO' && record['Sospeso'] === 'No' && record['Dimesso'] === 'No';
					});
				} else if (filter === 'SOSPESI') {
					records = combinedRecords.filter(function(record) {
						return record['Sospeso'] === 'Si' && record['Dimesso'] === 'No';
					});
				} else if (filter === 'ASPIRANTI') {
					records = combinedRecords.filter(function(record) {
						return record['Stato associativo'] === 'ASPIRANTE DONATORE' || record['Stato associativo'] === 'CANDIDATO DONATORE';
					});
				} else if (filter === 'CONTATTABILE') {
					records = combinedRecords.filter(function(record) {
						return record['Sospeso'] === 'No' && record['Dimesso'] === 'No' && record['Prenotato'] === 'No' && record['Giorni ultima donazione'] >= 180;
					});
				}
				gridDonatori.records = records;
				gridDonatori.localSort(false, true);
				gridDonatori.refresh();
			}
			gridDonatori.localSort(false, true);
			gridDonatori.refresh();
			gridDonatori.unlock();
			gridDonazioni.unlock();
			gridPrenotazioni.unlock();
			gridSospensioni.unlock();
		}, 100)
	}).fail(function(xhr, status, error) {
		console.error('Impossibile caricare i file Excel:', status, error);
		stato.textContent = 'Impossibile caricare i file Excel dal server.';
	});
})
$(function() {
	$("#dataTabs").tabs({
		activate: function(event, ui) {
			const activeGrid = gridsByTab[ui.newPanel.attr('id')];
			if (activeGrid) activeGrid.refresh();
		}
	})
	$.ajax({
		url: 'tabs/referti/',
		dataType: 'html'
	}).done(function(html) {
		$('#tabReferti').html(html);
	}).fail(function(xhr, status, error) {
		console.error('Impossibile caricare il contenuto del tab Referti:', status, error);
		$('#tabReferti').html('<p>Impossibile caricare il contenuto del tab Referti.</p>');
	});
})
</script>
<div id='dataTabs' class='data-browser'>
	<ul>
		<li><a href='#tabDonatori'>Donatori</a></li>
		<li><a href='#tabDonazioni'>Donazioni</a></li>
		<li><a href='#tabPrenotazioni'>Prenotazioni</a></li>
		<li><a href='#tabSospensioni'>Sospensioni</a></li>
		<li><a href='#tabReferti'>Referti</a></li>
	</ul>
	<div id='tabDonatori'><div id='gridDonatori' class='data-browser-grid'></div></div>
	<div id='tabDonazioni'><div id='gridDonazioni' class='data-browser-grid'></div></div>
	<div id='tabPrenotazioni'><div id='gridPrenotazioni' class='data-browser-grid'></div></div>
	<div id='tabSospensioni'><div id='gridSospensioni' class='data-browser-grid'></div></div>
	<div id='tabReferti'></div>
</div>
</body>
</html>