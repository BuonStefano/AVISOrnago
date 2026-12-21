function importWorkbook(workbook) {
	const sheetName = workbook.SheetNames[0];
	if (!sheetName) throw new Error('Il file Excel non contiene fogli.');
	const result = XLSX.utils.sheet_to_json(workbook.Sheets[sheetName], {
		defval: ''
	});
	const data = detectDataset(result);
	return data;
}

/**
 * Detect file type and translate into json object
 */
function detectDataset(result) {
	const data = {
		'type' : null,
		'records' : {},
		'rawData': result
	}
	/**
	 * Donatori con dettaglio e date
	 */
	if ("Cognome" in result[0] && 'Gruppo' in result[0] && 'N° don.' in result[0] && 'N° don. (anno corr)' in result[0] && 'N° don. (anno prec)' in result[0]) {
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
			if (values['Tipo ultima donazione'] == "S")			values['Tipo ultima donazione'] = 'SANGUE'
			else if (values['Tipo ultima donazione'] == "P")	values['Tipo ultima donazione'] = 'PLASMA'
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
	} else if ("Cognome" in result[0] && "Gruppo" in result[0] && "Note sospensione" in result[0] && "Note generali" in result[0]) {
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
			if (record['Cognome'] == "" && record['Nome'] == "") return(true)
			record['Punto prelievo'] = detectStruttura(record['Punto prelievo'])
		if (!record['Punto prelievo']) console.warn('Punto prelievo non rilevato', record)
			if (!record['Data']) return(true)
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
			if (record['Cognome/Nome'] == "" && record['Tessera']) {
				struttura = detectStruttura(record['Tessera'])
				return(true)
			}
			record['Orario'] = excelToDate(record['Orario'])
			record['Data Nascita'] = excelToDate(record['Data Nascita'])
			record['Note'] = record['Cognome/Nome']
			data.records[rowNum] = record
		})
		let orarioStruttura = {}
		Object.keys(data.records).forEach(function(rowNum) {
			const rec = data.records[rowNum]
			rec['Struttura'] = struttura
			const key = struttura + "-" + rec['Orario']
			if (!orarioStruttura[key]) orarioStruttura[key] = 0
			orarioStruttura[key]++
			rec['Slot'] = orarioStruttura[key]
			data.records[rowNum] = rec
		})
	/**
	 * Elenco Comuni ISTAT
	 */
	} else if (result[0]['Codice Catastale del Comune'] != "" && result[0]['Denominazione in italiano'] != "") {
		data.type = "comuni"
		Object.keys(result).forEach(function(rowNum) {
			data.records[ result[rowNum]['Codice Catastale del Comune'] ] = {
				'Codice': result[rowNum]['Codice Catastale del Comune'],
				'Comune': result[rowNum]['Denominazione in italiano'],
				'Provincia': result[rowNum]['Sigla automobilistica'],
			}
		})
	}
	return(data)
}