/**
 * Add methods to w2ui.grid prototype
 */
$(function() {
	/**
	 * auto-adjust columns width
	 */
	w2grid.prototype.autoAdjustColumnsWidth = function(maxRowCount = -1) {
		const self = w2ui[this.name]
		console.log(self)
		self.columns.forEach(function(col, idx) {
			if (maxRowCount > 0 && idx >= maxRowCount) return(false)
			let maxLen = 8;
			self.records.forEach(function(rec) {
				let val = String(rec[col.field] || '');
				if (val.length > maxLen) maxLen = val.length;
			});
			col.size = (maxLen * 8) + 'px';
		})
	}
	/**
	 * auto-adjust grid container size
	 */
	w2grid.prototype.autoAdjustGridSize = function(offset = 1) {
		$(this.box).height( $(window).height() - $(this.box).offset().top - offset )
		this.resize()
	}
	/**
	 * auto-set columns list
	 */
	w2grid.prototype.setColumns = function(refRecId = 0) {
		let columns = {}
		let columnid = 0;
		Object.keys(this.records[refRecId]).forEach(function(field) {
			if (field == 'recid') return(true)
			else if (field == 'w2ui') return(true)
			columns[ field ] = { field:field, text:field, columnid:columnid++ }
		})
		this.columns = Object.values(columns)
	}
	/**
	 * auto-set searches list
	 */
	w2grid.prototype.setSearches = function( limitRecords = 500 ) {
		searches = []
		const gridName = this.name
		w2ui[gridName].columns.forEach(function(col, idx) {
			const data = w2ui[gridName].records
				.slice(0, limitRecords)
				.map(obj => obj[col.field])
				.filter(v => v !== undefined && v !== "")
			if (data.every(v => typeof v === "number" && Number.isFinite(v) && Math.floor(v) !== v) == true) {
				searches.push({ field:col.field, text:col.text, type:'float' })
			} else if (data.every(v => typeof v === "number" && Number.isFinite(v) && Math.floor(v) === v) == true) {
				searches.push({ field:col.field, text:col.text, type:'int' })
			} else {
				searches.push({ field:col.field, text:col.text, type:'text', operator:'contains' })
			}
		})
		w2ui[gridName].searches = searches
	}
	/**
	 * fill grid with data
	 */
	w2grid.prototype.fillWithData = function(data) {
		const gridName = this.name
		Object.keys(data).forEach(function(k) {
			w2ui[gridName][k] = data[k]
		})
		if (w2ui[gridName].columns.lenght == 0) w2ui[gridName].setColumns()
		if (w2ui[gridName].searches.lenght == 0) w2ui[gridName].setSearches()
		w2ui[gridName].autoAdjustGridSize()
		w2ui[gridName].autoAdjustColumnsWidth()
	}
	/**
	 * get dataSet for visible columns and rows
	 */
/*
	w2grid.prototype.getFiltered = function() {
		const gridName = this.name
		w2ui[gridName].lock('Get filtered dataset...', true);
		output = {
			columns: w2ui[gridName].columns.filter(col => !col.hidden),
			records: []
		}
		ids = w2ui[gridName].last && w2ui[gridName].last.searchIds.length > 0 ? w2ui[gridName].last.searchIds : Object.keys(w2ui[gridName].records);
		records = ids.map(idx => w2ui[gridName].records[idx]);
		records.map(function(rec) {
			var row = {};
			output.columns.forEach(function(col) {
				row[col.field] = rec[col.field];
			});
			row['w2ui'] = (rec['w2ui'] ?? {})
			output.records.push(row)
		});
		output.gridName = w2ui[gridName].name
		output.metaData = (w2ui[gridName].metaData ?? {})
		w2ui[gridName].unlock();
		return(output)
	}
*/
w2grid.prototype.getFiltered = function() {
	const grid = this;
	grid.lock('Get filtered dataset...', true);
	try {
		const visibleColumns = grid.columns.filter(col => !col.hidden);
		const colCount = visibleColumns.length;
		const fields = new Array(colCount);
		for (let c = 0; c < colCount; c++) {
			fields[c] = visibleColumns[c].field;
		}

		const sourceRecords = grid.records;
		const hasSearchIds = grid.last && Array.isArray(grid.last.searchIds) && grid.last.searchIds.length > 0;
		const ids = hasSearchIds ? grid.last.searchIds : Object.keys(sourceRecords);

		const filteredRecords = new Array(ids.length);
		let outIdx = 0;

		for (let i = 0; i < ids.length; i++) {
			const rec = sourceRecords[ids[i]];
			if (!rec) continue;

			const row = {};
			for (let c = 0; c < colCount; c++) {
				const f = fields[c];
				row[f] = rec[f];
			}
			if (rec.w2ui !== undefined) {
				row.w2ui = rec.w2ui;
			}
			filteredRecords[outIdx++] = row;
		}
		filteredRecords.length = outIdx;

		return {
			columns: visibleColumns,
			records: filteredRecords,
			gridName: grid.name,
			metaData: grid.metaData ?? {}
		};
	} finally {
		grid.unlock();
	}
};
	/**
	 * export as .parquet file
	 */
	w2grid.prototype.exportAsParquet = async function(fileName = null) {
		import('https://cdn.jsdelivr.net/npm/@duckdb/duckdb-wasm/+esm').then(async function(duckdb) {
			console.clear()
			const JSDELIVR_BUNDLES = duckdb.getJsDelivrBundles();
			const bundle = await duckdb.selectBundle(JSDELIVR_BUNDLES);
			const worker_url = URL.createObjectURL(
				new Blob([`importScripts("${bundle.mainWorker}");`], { type: 'text/javascript' })
			);
			const worker = new Worker(worker_url);
			const db = new duckdb.AsyncDuckDB(new duckdb.ConsoleLogger(), worker);
			await db.instantiate(bundle.mainModule, bundle.pthreadWorker);
			URL.revokeObjectURL(worker_url);
			const conn = await db.connect();
			const gridName = self.name
			const records = w2ui[gridName].records;
			const cleanData = records.map(({ w2ui, ...rest }) => rest);
			const fileName = 'temp_data.json';
			const jsonString = JSON.stringify(cleanData);
			await db.registerFileText(fileName, jsonString);
			await conn.query(`CREATE TABLE grid_data AS SELECT * FROM read_json_auto('${fileName}');`);
			await conn.query(`COPY grid_data TO 'data.parquet' (FORMAT PARQUET);`);
			const buffer = await db.copyFileToBuffer('data.parquet');
			const blob = new Blob([buffer], { type: 'application/octet-stream' });
			const url = URL.createObjectURL(blob);
			const a = document.createElement('a');
			a.href = url;
			a.download = `${gridName}_export.parquet`;
			a.click();
			URL.revokeObjectURL(url);
			await db.dropFile(fileName);
			await db.dropFile('data.parquet');
			await conn.close();
			await db.terminate();
		})
	}
	
w2grid.prototype.exportAsXLSX = async function(fileName = null) {
	const grid = this;
	grid.lock("Preparazione dati...", true);
	await new Promise(resolve => setTimeout(resolve, 30));
	try {
		const tabActive = typeof tab !== 'undefined' ? tab.getActive() : null;
		if (!fileName) {
			fileName = `${tabActive?.main?.label || 'export'}.${tabActive?.child?.label || 'export'}.xlsx`;
		}
		console.log(1)
		const rawSheetName = tabActive?.child?.label || 'Sheet1';
		console.log(2)
		const sheetName = rawSheetName.replace(/[\\/?*[\]:]/g, '_').substring(0, 31);
		console.log(3)
		//-- const filtered = grid.getFiltered();
		const filtered = {
			columns: grid.columns,
			records: grid.records,
			gridName: grid.name,
			metaData: grid.metaData ?? {}
		}

		console.log(4)
		const visibleCols = filtered.columns.filter(col => !col.hidden);
		console.log(5)
		const fields = visibleCols.map(c => c.field);
		console.log(6)
		const headers = visibleCols.map(c => c.text);
		console.log(7)
		const colWidths = visibleCols.map(c => Math.max(10, Math.round((parseInt(c.size) || 75) / 6)));
		console.log(8)
		// Appiattimento dei riferimenti ai record (nessuna copia delle celle)
		const flatRecords = [];
		const collectRecords = (list) => {
			for (let i = 0; i < list.length; i++) {
				const rec = list[i];
				flatRecords.push(rec);
				if (rec.w2ui?.children?.length > 0) {
					collectRecords(rec.w2ui.children);
				}
			}
		};
		collectRecords(filtered.records);
		console.log(flatRecords)

		const workerCode = `
			importScripts('https://cdn.jsdelivr.net/npm/fflate@0.8.2/umd/index.js');

			const encoder = new TextEncoder();
			let zip = null;
			let sheetStream = null;
			let zipChunks = [];
			let rowIndex = 1;

			function escapeXml(val) {
				if (val === null || val === undefined) return '';
				return String(val)
					.replace(/&/g, '&amp;')
					.replace(/</g, '&lt;')
					.replace(/>/g, '&gt;')
					.replace(/"/g, '&quot;')
					.replace(/'/g, '&apos;');
			}

			function colLetter(colIdx) {
				let s = '';
				let n = colIdx + 1;
				while (n > 0) {
					const rem = (n - 1) % 26;
					s = String.fromCharCode(65 + rem) + s;
					n = Math.floor((n - 1) / 26);
				}
				return s;
			}

			function buildRowXml(rIdx, values) {
				let xml = '<row r="' + rIdx + '">';
				for (let c = 0; c < values.length; c++) {
					const v = values[c];
					if (v === null || v === undefined || v === '') continue;
					const ref = colLetter(c) + rIdx;
					if (typeof v === 'number' && Number.isFinite(v)) {
						xml += '<c r="' + ref + '"><v>' + v + '</v></c>';
					} else {
						xml += '<c r="' + ref + '" t="inlineStr"><is><t>' + escapeXml(v) + '</t></is></c>';
					}
				}
				xml += '</row>\\n';
				return xml;
			}

			function addStaticXmlFile(path, content) {
				const file = new fflate.ZipDeflate(path, { level: 1 });
				zip.add(file);
				file.push(encoder.encode(content), true);
			}

			self.onmessage = function(e) {
				const msg = e.data;
				try {
					if (msg.type === 'init') {
						zipChunks = [];
						rowIndex = 1;

						zip = new fflate.Zip((err, chunk, final) => {
							if (err) throw err;
							if (chunk && chunk.length > 0) {
								zipChunks.push(chunk);
							}
							if (final) {
								const blob = new Blob(zipChunks, {
									type: 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'
								});
								zipChunks = [];
								self.postMessage({ type: 'done', success: true, blob });
							}
						});

						const safeSheetName = escapeXml(msg.sheetName);

						addStaticXmlFile('[Content_Types].xml',
							'<?xml version="1.0" encoding="UTF-8" standalone="yes"?>' +
							'<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">' +
							'<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>' +
							'<Default Extension="xml" ContentType="application/xml"/>' +
							'<Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>' +
							'<Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>' +
							'</Types>'
						);

						addStaticXmlFile('_rels/.rels',
							'<?xml version="1.0" encoding="UTF-8" standalone="yes"?>' +
							'<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">' +
							'<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/>' +
							'</Relationships>'
						);

						addStaticXmlFile('xl/_rels/workbook.xml.rels',
							'<?xml version="1.0" encoding="UTF-8" standalone="yes"?>' +
							'<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">' +
							'<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/>' +
							'</Relationships>'
						);

						addStaticXmlFile('xl/workbook.xml',
							'<?xml version="1.0" encoding="UTF-8" standalone="yes"?>' +
							'<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">' +
							'<sheets><sheet name="' + safeSheetName + '" sheetId="1" r:id="rId1"/></sheets>' +
							'</workbook>'
						);

						// Avvia lo stream compresso del worksheet principale (level: 1 = velocissimo, bassissima RAM)
						sheetStream = new fflate.ZipDeflate('xl/worksheets/sheet1.xml', { level: 1 });
						zip.add(sheetStream);

						let colsXml = '<cols>';
						for (let i = 0; i < msg.colWidths.length; i++) {
							const idx = i + 1;
							colsXml += '<col min="' + idx + '" max="' + idx + '" width="' + msg.colWidths[i] + '" customWidth="1"/>';
						}
						colsXml += '</cols>';

						const sheetHeader =
							'<?xml version="1.0" encoding="UTF-8" standalone="yes"?>' +
							'<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">' +
							colsXml +
							'<sheetData>\\n' +
							buildRowXml(rowIndex++, msg.headers);

						sheetStream.push(encoder.encode(sheetHeader), false);
						self.postMessage({ type: 'ack' });

					} else if (msg.type === 'chunk') {
						let xmlBuffer = '';
						const rows = msg.rows;
						for (let i = 0; i < rows.length; i++) {
							xmlBuffer += buildRowXml(rowIndex++, rows[i]);
						}
						rows.length = 0;
						sheetStream.push(encoder.encode(xmlBuffer), false);
						self.postMessage({ type: 'ack' });
					} else if (msg.type === 'finish') {
						const sheetFooter = '</sheetData></worksheet>';
						sheetStream.push(encoder.encode(sheetFooter), true);
						zip.end();
					}
				} catch (err) {
					zipChunks = [];
					self.postMessage({ type: 'done', success: false, error: err.message || String(err) });
				}
			};
		`;
		const workerBlob = new Blob([workerCode], { type: 'application/javascript' });
		const workerUrl = URL.createObjectURL(workerBlob);
		const worker = new Worker(workerUrl);
		const sendAndWaitAck = (payload) => new Promise((resolve, reject) => {
			const onMsg = (e) => {
				if (e.data.type === 'ack') {
					worker.removeEventListener('message', onMsg);
					resolve();
				} else if (e.data.type === 'done' && !e.data.success) {
					worker.removeEventListener('message', onMsg);
					reject(new Error(e.data.error));
				}
			};
			worker.addEventListener('message', onMsg);
			worker.postMessage(payload);
		});
		worker.onerror = function(err) {
			console.error("Worker Execution Error:", err);
			worker.terminate();
			URL.revokeObjectURL(workerUrl);
			grid.unlock();
		};
		await sendAndWaitAck({
			type: 'init',
			sheetName,
			headers,
			colWidths
		});
		const CHUNK_SIZE = 5000;
		const total = flatRecords.length;
		for (let start = 0; start < total; start += CHUNK_SIZE) {
			const end = Math.min(start + CHUNK_SIZE, total);
			const rows = new Array(end - start);
			for (let i = start; i < end; i++) {
				const rec = flatRecords[i];
				const row = new Array(fields.length);
				for (let j = 0; j < fields.length; j++) {
					row[j] = rec[fields[j]];
				}
				rows[i - start] = row;
			}
			grid.lock(`Esportazione Excel (${Math.round((end / total) * 100)}%)...`, true);
			await sendAndWaitAck({ type: 'chunk', rows });
		}
		flatRecords.length = 0;
		grid.lock("Finalizzazione file...", true);
		worker.onmessage = function(e) {
			const data = e.data;
			if (data.type !== 'done') return;
			worker.terminate();
			URL.revokeObjectURL(workerUrl);
			grid.unlock();
			if (data.success) {
				saveAs(data.blob, fileName);
			} else {
				console.error("Export Error:", data.error);
			}
		};
		worker.postMessage({ type: 'finish' });
	} catch (e) {
		console.error("Export Preparation Error:", e);
		grid.unlock();
	}
};

/*
	w2grid.prototype.exportAsXLSX = async function(fileName = null) {
		const grid = this; // 'this' è già l'istanza della w2grid
		
		grid.lock("Preparazione dati...", true);
		await new Promise(resolve => setTimeout(resolve, 30));

		try {
			const tabActive = typeof tab !== 'undefined' ? tab.getActive() : null;
			if (!fileName) {
				fileName = `${tabActive?.main?.label || 'export'}.${tabActive?.child?.label || 'export'}.xlsx`;
			}

			// Sanitizza nome foglio (max 31 char, no caratteri vietati da Excel)
			const rawSheetName = tabActive?.child?.label || 'Sheet1';
			const sheetName = rawSheetName.replace(/[\\/?*[\]:]/g, '_').substring(0, 31);

			const filtered = grid.getFiltered();
			const visibleCols = filtered.columns.filter(col => !col.hidden);
			const fields = visibleCols.map(c => c.field);
			const headers = visibleCols.map(c => c.text);
			const colWidths = visibleCols.map(c => ({ wch: Math.max(10, Math.round((parseInt(c.size) || 75) / 6)) }));

			// Estrazione come Array di Array (molto più leggero per postMessage e memoria)
			const matrix = [headers];
			const extractData = (list) => {
				for (let i = 0; i < list.length; i++) {
					const rec = list[i];
					const row = new Array(fields.length);
					for (let j = 0; j < fields.length; j++) {
						row[j] = rec[fields[j]];
					}
					matrix.push(row);
					if (rec.w2ui?.children?.length > 0) {
						extractData(rec.w2ui.children);
					}
				}
			};
			extractData(filtered.records);

			grid.lock("Generazione file Excel...", true);

			const workerCode = `
				importScripts('https://cdn.sheetjs.com/xlsx-0.20.3/package/dist/xlsx.full.min.js');

				self.onmessage = function(e) {
					const { sheetName, matrix, colWidths } = e.data;
					try {
						const wb = XLSX.utils.book_new();
						const ws = XLSX.utils.aoa_to_sheet(matrix);
						ws['!cols'] = colWidths;
						XLSX.utils.book_append_sheet(wb, ws, sheetName);

						// Genera ArrayBuffer binario (compression: true riduce RAM/dimensione)
						const buffer = XLSX.write(wb, { bookType: 'xlsx', type: 'array', compression: true });
						self.postMessage({ success: true, buffer: buffer }, [buffer]);
					} catch (err) {
						self.postMessage({ success: false, error: err.message });
					}
				};
			`;

			const workerBlob = new Blob([workerCode], { type: 'application/javascript' });
			const workerUrl = URL.createObjectURL(workerBlob);
			const worker = new Worker(workerUrl);

			worker.onmessage = function(e) {
				const data = e.data;
				worker.terminate();
				URL.revokeObjectURL(workerUrl);
				grid.unlock();

				if (data.success) {
					saveAs(
						new Blob([data.buffer], { type: 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet' }),
						fileName
					);
				} else {
					console.error("Export Error:", data.error);
				}
			};

			worker.onerror = function(err) {
				console.error("Worker Execution Error:", err);
				worker.terminate();
				URL.revokeObjectURL(workerUrl);
				grid.unlock();
			};

			worker.postMessage({ sheetName, matrix, colWidths });

		} catch (e) {
			console.error("Export Preparation Error:", e);
			grid.unlock();
		}
	};
*/
	/**
	 * exportToCsv
	 */
	w2grid.prototype.exportAsCsv = function(filename = null) {
		const gridName = this.name
		tabActive = tab.getActive()
		if (filename == null) filename = tabActive?.main?.label + ".csv"
		w2ui[gridName].lock('Export data...', true);
		let csv = ""
		const data = this.getFiltered()
		Object.values(data.columns).forEach(function(col) {
			csv += (String(col.text).match(",") ? "\"" + col.text + "\"" : col.text) + ","
		})
		csv += "\n"
		Object.values(data.records).forEach(function(rec) {
			Object.values(data.columns).forEach(function(col) {
				csv += (String(rec[col.field]).match(",") ? "\"" + rec[col.field] + "\"" : rec[col.field]) + ","
			})
			csv += "\n"	
		})
		const blob = new Blob([csv], { type: "text/plain;charset=utf-8" });
		const url = URL.createObjectURL(blob);
		const a = document.createElement("a");
		a.href = url;
		a.download = filename; // nome del file scaricato
		document.body.appendChild(a);
		a.click();
		document.body.removeChild(a);
		URL.revokeObjectURL(url);
	};
	w2grid.prototype.copyGridToClipboard = function() {
		const data = this.getFiltered();
		let clipboardData = "";

		// 1. Gestione Grouped Columns (se presenti)
		if (this.columnGroups && this.columnGroups.length > 0) {
			let groupRow = [];
			this.columnGroups.forEach(group => {
				// Aggiungiamo il testo del gruppo
				groupRow.push(group.text || "");
				// Se il gruppo occupa più colonne (span > 1), aggiungiamo celle vuote 
				// per mantenere l'allineamento in Excel
				let span = group.span || 1;
				for (let i = 1; i < span; i++) {
					groupRow.push("");
				}
			});
			clipboardData += groupRow.join("\t") + "\n";
		}

		// 2. Intestazioni Colonne Standard
		const headers = data.columns.map(col => col.text || col.field);
		clipboardData += headers.join("\t") + "\n";

		// 3. Dati dei Record
		data.records.forEach(record => {
			const row = data.columns.map(col => {
				let val = record[col.field];
				// Gestione dei valori nulli o oggetti (es. per campi calcolati o complessi)
				if (val === null || val === undefined) return "";
				return typeof val === 'object' ? JSON.stringify(val) : val;
			});
			clipboardData += row.join("\t") + "\n";
		});

		// 4. Scrittura negli appunti
		navigator.clipboard.writeText(clipboardData).then(() => {
			w2utils.notify('Data (including groups) copied successfully.', { size: '120px', error: false });
		}).catch(err => {
			console.error('CopyToClipboard error:', err);
			alert('Error while copying data.');
		});
	}
	w2grid.prototype.getInfo = function() {
		const grid = w2ui[this.name];
		let popupMessage = "<table>"
		popupMessage += "<tr><td style='text-align:right; padding:0.5em;'>Grid Name:</td><td style='text-align:left; padding:0.5em;'>" + grid.name + "</td></tr>"
		popupMessage += "<tr><td style='text-align:right; padding:0.5em;'>Record Count:</td><td style='text-align:left; padding:0.5em;'>" + grid.records.length + "</td></tr>"
		popupMessage += "<tr><td style='text-align:right; padding:0.5em;'>Field Count:</td><td style='text-align:left; padding:0.5em;'>" + grid.columns.length + "</td></tr>"
		popupMessage += "<tr><td style='text-align:right; padding:0.5em;'>Format test measures:</td><td style='text-align:left; padding:0.5em;'><input name='" + grid.name + "_show_formatValues' type='checkbox' " + (grid.showFormatValues ? 'checked' : '') + " onclick=\"w2ui['" + grid.name + "'].renderData()\"></td></tr>"
		popupMessage += "<tr><td style='text-align:right; padding:0.5em;'>Show measure unit:</td><td style='text-align:left; padding:0.5em;'><input name='" + grid.name + "_show_measureUnit' type='checkbox' " + (grid.showMeasureUnit ? 'checked' : '') + " onclick=\"w2ui['" + grid.name + "'].renderData()\"></td></tr>"
		popupMessage += "<tr><td style='text-align:right; padding:0.5em;'>Sort test by number:</td><td style='text-align:left; padding:0.5em;'><input name='" + grid.name + "_show_sortTestByNumber' type='checkbox' " + (grid.sortTestByNumber ? 'checked' : '') + " onclick=\"w2ui['" + grid.name + "'].renderData()\"></td></tr>"
		popupMessage += "</table>"
		grid.message(popupMessage)
	};
	w2grid.prototype.renderData = function() {
		const grid = w2ui[this.name];
		grid.showFormatValues = $('input[name="' + grid.name + '_show_formatValues"]').is(':checked')
		grid.showMeasureUnit = $('input[name="' + grid.name + '_show_measureUnit"]').is(':checked')
		grid.sortTestByNumber = $('input[name="' + grid.name + '_show_sortTestByNumber"]').is(':checked')
		Object.values(grid.columns).forEach(function(col) {
			if (!col.testNum) return(true)
			const field = col.field
			col.render = function(record) {
				let value = record[ field ]
				if (grid.showFormatValues) {
					if (value == null || isNaN(value) || value === 0) {
						value = ""
					} else {
						value = window.fx.formatValue(value)
					}
				}
				if (grid.showMeasureUnit) value += (col.units ? col.units.trim() : "")
				return(value)
			}
		})
		if (grid.sortTestByNumber) {
			grid.columns.sort(function(a, b) {
				if (a.testNum && b.testNum) return(a.testNum - b.testNum)
				else						return(0)
			})
		} else {
			grid.columns.sort(function(a, b) {
				if (a.columnid && b.columnid)	return(a.columnid - b.columnid)
				else							return(0)
			})
		}
		grid.refresh()
	}
	/**
	 * Enable button on toolbar
	 */
	w2grid.prototype.toolbarButton = function() {
		const gridName = this.name
		w2ui[gridName].show.toolbar = true;
		w2ui[gridName].toolbar.add({
			type:'menu', id: w2ui[gridName].name + '_toolbar_ExportMenu', text:'Export', items: [
				{ text: 'Copy to clipboard', tag:'w2ui[gridName].copyGridToClipboard()' },
				{ text: 'Copy to PowerPoint', tag:'w2ui[gridName].copyToPowerpoint()' },
				{ text: 'Export as XLSX', tag:'w2ui[gridName].exportAsXLSX()' },
				{ text: 'Export as CSV', tag:'w2ui[gridName].exportAsCsv()' },
				{ text: 'Export as Project', tag:'w2ui[gridName].exportAsParquet()' },
			]
		})
		w2ui[gridName].toolbar.add({
			type:'menu', id: w2ui[gridName] + '_toolbar_DatasetMenu', text:'Dataset', items: [
				{ text: 'Field Selection', tag:'w2ui[gridName].showColumnSelector()' },
				{ text: 'Record Sorter', tag:'w2ui[gridName].recordSorter().showDialog()' },
				{ text: 'Merge Data', tag:'w2ui[gridName].merge()' },
				{ text: 'Get Table Info', tag:'w2ui[gridName].getInfo()' }
			]
		})
		/**
		 * Menu Tools
		 */
		const toolsMenuItems = []
		if (w2ui[gridName].metaData?.fileformat === "STDF.MAP") {
			toolsMenuItems.push({ text: 'Test List', tag:'new window.testList().show()' })
			toolsMenuItems.push({ text: 'zScore', type:'menu', items: [
				{ text:'on StDev', tag:'new window.statistics().show(\'stdev\')' },
				{ text:'on RobustDev', tag:'new window.statistics().show(\'robustdev\')' },
			]})
			toolsMenuItems.push({ text: 'Bin List', tag:'new window.binList().show()' })
		}
		if (toolsMenuItems.length > 0) {
			w2ui[gridName].toolbar.add({
				type:'menu', id: w2ui[gridName].name + '_toolbar_Tools', text:'Tools', items: toolsMenuItems
			})
		}
		/**
		 * Menu Chart
		 */
		const chartMenuItems = []
		if (w2ui[gridName].metaData?.fileformat === "STDF.MAP") {
			chartMenuItems.push({ text: 'Histogram', tag:'new window.chartHistogram()' })
			chartMenuItems.push({ text: 'Heatmap (exp)', tag:'new window.chartHeatmap()' })
			chartMenuItems.push({ text: 'Plot3D (exp)', tag:'new window.plot3d()' })
		}
		if (chartMenuItems.length > 0) {
			w2ui[gridName].toolbar.add({
				type:'menu', id: w2ui[gridName].name + '_toolbar_Chart', text:'Chart', items: chartMenuItems
			})
		}
		/**
		 * Menu Script
		 */
		w2ui[gridName].toolbar.add({
			type:'menu', id: w2ui[gridName] + '_toolbar_Script', text:'Script', items: [
				{ text: 'Javascript', tag:'w2ui[gridName].showJavascriptPanel()' },
				{ text: 'Python', tag:'w2ui[gridName].recordSorter().showPythonPanel()' }
			]
		})
		/**
		 * Handle onClick event
		 */
		w2ui[gridName].toolbar.on('click', function(event) {
			if (event.detail && event.detail.subItem) 	eval(event.detail.subItem.tag)
			else if (event.object && event.object.tag)	eval(event.object.tag)
		})
		w2ui[gridName].refresh();   // ridisegna la grid con la nuova toolbar
	};
	/**
	 * Aggiunge un selettore di colonne personalizzato (con filtro e selezione di massa)
	 * per la griglia w2ui corrente.
	 */
	w2grid.prototype.showColumnSelector = function() {
		const gridName = this.name;
		const columns = w2ui[gridName].columns.map(col => ({
			field: col.field,
			text: col.text || col.field, // Usa il testo o il field come fallback
			hidden: col.hidden,
		}));
		const columnFilterId = "columnFilter_" + gridName
		$('#' + columnFilterId).remove();

		w2ui[gridName].apply = function() {
			console.log( w2ui[gridName] )
			console.log('columnFilterId_list', $('#' + columnFilterId + "_list") )
			w2ui[gridName].columns.forEach(col => {
				const colText = col.text;
				const isVisible = $('#' + columnFilterId + '_list .column-checkbox[data-coltext="' + colText + '"]').prop('checked');
				console.log(isVisible)
				const shouldBeHidden = !isVisible; 
				if (col.hidden !== shouldBeHidden) {
					if (shouldBeHidden) col.hidden = true
					else				col.hidden = false
				}
			});
			w2ui[gridName].refresh()
			w2ui[gridName].resize();
			w2popup.close();
			return(true)
		}
		w2ui[gridName].filter = function() {
			const filterValue = new RegExp($("#" + columnFilterId + "_text").val(), 'i');
			$("#" + columnFilterId + "_list .column-checkbox").each(function(i, c) {
				if ( String($(c).data('coltext')).match(filterValue) )	$(c).closest('div').show()
				else													$(c).closest('div').hide()
			})
		}
		w2ui[gridName].toggle = function() {
			const flagValue = $("#" + columnFilterId + "_selectall").is(":checked");
			$("#" + columnFilterId + "_list .column-checkbox").each(function(i, c) {
				if ($(c).closest('div').is(":visible")) $(c).prop('checked', flagValue)
			})
		}
		// 2. Contenuto HTML del Popup
		let formContent = ""
		formContent += "<div style='padding: 10px; height: 100%;' id='" + columnFilterId + "'>"
		formContent += "	<div style='margin-bottom: 10px;'>"
		formContent += "		<input type='text' id='" + columnFilterId + "_text' placeholder='Filter by field' class='w2ui-input' style='width: 100%;' onkeyup='w2ui[\"" + gridName + "\"].filter()'>"
		formContent += "	</div>"
		formContent += "	<div style='margin-bottom: 10px;'>"
		formContent += "		<label>"
		formContent += "			<input type='checkbox' id='" + columnFilterId + "_selectall' onclick='w2ui[\"" + gridName + "\"].toggle()'>"
		formContent += "			**Select/Deselect all filtered**"
		formContent += "		</label>"
		formContent += "	</div>"
		formContent += "	<div id='" + columnFilterId + "_list' style='overflow-y: auto; flex-grow: 1; border: 1px solid #ccc; padding: 5px;'>"
		columns.forEach(col => {
			const isChecked = !col.hidden; // Se non è nascosto, è visualizzato (checked)
			formContent += "<div class='column-item' data-coltext='" + col.text + "' style='padding: 3px 0;'>"
			formContent += "	<label>"
			formContent += "		<input type='checkbox' class='column-checkbox' data-coltext='" + col.text + "' " + (!col.hidden ? "checked" : "") + ">&nbsp;&nbsp;"
			formContent += 				col.text
			formContent += "		</label>"
			formContent += "</div>"
		});			
		formContent += "	</div>"
		formContent += "</div>"
		w2popup.open({
			title: 'Field selection',
			body: formContent,
			width: 400,
			height: 500,
			modal: true,
			showMax: true,
			buttons: "<button class='w2ui-btn' onclick='w2ui[\"" + gridName + "\"].apply()'>Apply</button>",
			onOpen: function(event) {
				event.onComplete = function() {
					w2ui[gridName].filter()
				};
			},
		});
	};
	/**
	 * Hide w2ui grid search bar
	 */
	w2grid.prototype.hideSearchBar = function() {
		$("#tb_" + this.container + "-grid_toolbar_item_w2ui-search").hide()
		$("#tb_" + this.container + "-grid_toolbar_item_w2ui-reload").hide()
	}
	/**
	 * Merge grid (columns + records) into unique one
	 */
w2grid.prototype.merge = function() {
    const gridName = this.name;
    const tableListId = "tableList_" + gridName;
    const gridList = {};

    // 1. Estrazione delle griglie sorgente
    Object.values(tab.tabStore).forEach(function(t) {
        if (t.grid && tab.tabStore[t.parent]) {
            gridList[t.id] = {
                label: tab.tabStore[t.parent].label + "/" + tab.tabStore[t.id].label,
                grid: t.grid,
                parent: t.parent
            };
        }
    });

    // 2. Costruzione dinamica del form HTML
    const optionsHtml = Object.keys(gridList).map(id => `
        <div data-coltext="${id}" style="padding: 3px 0;">
            <label style="cursor: pointer;">
                <input type="checkbox" class="column-checkbox" data-coltext="${id}">&nbsp;&nbsp;${gridList[id].label}
            </label>
        </div>
    `).join('');

    const formContent = `
        <div style="padding: 10px; height: 100%; display: flex; flex-direction: column;" id="${tableListId}">
            <div id="${tableListId}_list" style="flex-grow: 1; border: 1px solid #ccc; padding: 5px; max-height: 300px; overflow-y: auto;">
                ${optionsHtml}
            </div>
            <div style="margin-top: 10px;">
                <label style="cursor: pointer;">
                    <input type="checkbox" id="${tableListId}_selectall">
                    Select/Deselect all
                </label>
            </div>
        </div>
    `;

    // 3. Apertura popup con gestione pulita degli eventi
    w2popup.open({
        title: 'Source selection',
        body: formContent,
        width: 400,
        height: 480,
        modal: true,
        showMax: true,
        buttons: `
            <button class="w2ui-btn" id="${tableListId}_btn_apply">Apply</button>
            <button class="w2ui-btn" onclick="w2popup.close()">Cancel</button>
        `,
        onOpen(event) {
            event.onComplete = function() {
                const $container =$("#" + tableListId);

                // Gestione Select/Deselect All
                $container.find("#" + tableListId + "_selectall").off('change').on('change', function() {
                    const isChecked = $(this).is(":checked");
                    $container.find(".column-checkbox:visible").prop('checked', isChecked);
                });

                // Handler per il bottone Apply con Feedback di Caricamento
                $("#" + tableListId + "_btn_apply").off('click').on('click', function() {
                    const selectedIds = [];
                    $("#" + tableListId + "_list .column-checkbox:checked").each(function() {
                        selectedIds.push($(this).attr("data-coltext"));
                    });

                    if (selectedIds.length < 2) {
                        w2alert("Please select at least 2 elements to merge.", "Warning");
                        return;
                    }

                    // 1. Blocca il popup mostrando lo spinner nativo w2ui
                    w2utils.lock("#w2ui-popup", { msg: "Merge ongoing...", spinner: true });

                    const mergeColumnsMap = {};
                    let mergeRecords = [];
                    let index = 0;

                    // 2. Elaborazione asincrona/a blocchi per permettere il rendering del testo
                    function processNextGrid() {
                        if (index < selectedIds.length) {
                            const id = selectedIds[index];
                            const obj = gridList[id];

                            if (obj && w2ui[obj.grid]) {
                                // Aggiorna il messaggio del lock con il nome della griglia corrente
                                w2utils.lock("#w2ui-popup", { 
                                    msg: `Merge ongoing: <b>${obj.label}</b>`, 
                                    spinner: true 
                                });

                                const targetGrid = w2ui[obj.grid];

                                // Unione colonne
                                targetGrid.columns.forEach(col => {
                                    if (!mergeColumnsMap[col.field]) {
                                        mergeColumnsMap[String(col.field)] = $.extend(true, {}, col);
                                    }
                                });

                                // Unione record con pulizia stati
                                const clonedRecords = targetGrid.records.map(r => {
                                    const cleanRecord = $.extend(true, {}, r);
                                    delete cleanRecord.w2ui;
                                    return cleanRecord;
                                });

                                mergeRecords = mergeRecords.concat(clonedRecords);
                            }

                            index++;
                            // Cede momentaneamente il controllo al thread UI del browser
                            setTimeout(processNextGrid, 15);
                        } else {
                            // 3. Generazione finale della nuova griglia
                            w2utils.lock("#w2ui-popup", { msg: "Finalizing grid...", spinner: true });

                            setTimeout(() => {
                                const finalColumns = Object.values(mergeColumnsMap).map((col, idx) => {
                                    col.columnid = idx + 1;
                                    return col;
                                });

                                mergeRecords.forEach((rec, idx) => {
                                    rec.recid = idx + 1;
                                });

                                const t1 = tab.create({ parent: '/', label: 'Merge', tag: 'Merge' });
                                const t2 = tab.create({ parent: t1.id, label: 'RawData', tag: 'RawData' });

                                const grid = new window.grid(t2.div);
                                grid.columns = finalColumns;
                                grid.records = mergeRecords;

                                if (typeof grid.setSearches === 'function') grid.setSearches();
                                if (typeof grid.autoAdjustColumnsWidth === 'function') grid.autoAdjustColumnsWidth();
                                if (typeof grid.toolbarButton === 'function') grid.toolbarButton();

                                grid.refresh();

                                // Sblocco e chiusura popup
                                w2utils.unlock("#w2ui-popup");
                                w2popup.close();
                            }, 50);
                        }
                    }

                    // Avvio del processo
                    setTimeout(processNextGrid, 10);
                });
            };
        }
    });
};
	/**
	 * Gestisce l'ordinamento del recordset
	 */
	w2grid.prototype.recordSorter = function() {
		const gridName = this.name
		const obj = {
			init() {
				if (!w2ui[gridName].sortList) {
					w2ui[gridName].sortList = [
						{ field:null, direction:'ASC' },
						{ field:null, direction:'ASC' },
						{ field:null, direction:'ASC' }
					]
				}
			},
			showDialog() {
				let formContent = ""
				formContent += "<div style='padding: 10px; height: 100%;'>"
				Object.keys(w2ui[gridName].sortList).forEach(function(k) {
					formContent += "	<div style='margin-bottom: 10px;'>"
					formContent += "		<label style='padding-top:1em;'>Criteria:</label><select type='text' name='columnSorter_" + w2ui[gridName].name + "_field_" + k + "' class='w2ui-input' style='width: 100%;'><option value=''></option>"
					Object.values(w2ui[gridName].columns).forEach(col => {
						formContent += "<option value='" + col.field + "'>" + col.text + "</option>"
					});
					formContent += "	</select>"
					formContent += "<input type='radio' name='columnSorter_" + w2ui[gridName].name + "_direction_" + k + "' value='ASC' />Ascending&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;<input type='radio' name='columnSorter_" + w2ui[gridName].name + "_direction_" + k + "' value='DESC' />Descending&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;"
					formContent += "</div>"
				})
				formContent += "</div>"
				w2popup.open({
					title: 'Field selection',
					body: formContent,
					width: 400,
					height: 400,
					modal: true,
					showMax: true,
					buttons: "<button class='w2ui-btn' onclick='w2ui[\"" + w2ui[gridName].name + "\"].recordSorter().updateSortCriteria()'>Apply</button>"
				});
				// valorizza i menu se l'utente ha gia' fatto una scelta precedentemente o se ci sono dei criteri preimpostati
				Object.keys(w2ui[gridName].sortList).forEach(function(k) {
					$("select[name='columnSorter_" + w2ui[gridName].name + "_field_" + k + "']").val( w2ui[gridName].sortList[k].field )
					$("input[name='columnSorter_" + w2ui[gridName].name + "_direction_" + k + "'][value='" + w2ui[gridName].sortList[k].direction + "']").prop('checked', true)
				})
			},
			updateSortCriteria(userInput = []) {
				if (userInput.length > 0) {
					Object.keys(userInput).forEach(function(k) {
						w2ui[gridName].sortList[k].field = userInput[k].field
						w2ui[gridName].sortList[k].direction = (userInput[k].direction ? userInput[k].direction : "ASC")
					})
				} else {
					Object.keys(w2ui[gridName].sortList).forEach(function(k) {
						w2ui[gridName].sortList[k].field = $("select[name='columnSorter_" + w2ui[gridName].name + "_field_" + k + "']").val()
						w2ui[gridName].sortList[k].direction = $("input[name='columnSorter_" + w2ui[gridName].name + "_direction_" + k + "']:checked").val()
					})
				}
				w2ui[w2ui[gridName].name].recordSorter().applySortCriteria()
			},
			applySortCriteria() {
				w2ui[gridName].records.sort(function(a, b) {
					const criteri = w2ui[gridName].sortList.filter(c => c.field);

					for (let c of criteri) {
						let campo = c.field;
						let dir = (c.direction === 'DESC') ? -1 : 1;

						let valA = a[campo];
						let valB = b[campo];

						// 1. Gestione Null/Undefined (sempre in fondo)
						if (valA == null && valB == null) continue;
						if (valA == null) return 1;
						if (valB == null) return -1;

						// 2. Tentativo di conversione numerica
						// Usiamo Number() o parseFloat() ma verifichiamo se il risultato è valido
						let numA = parseFloat(valA);
						let numB = parseFloat(valB);

						let isNumA = !isNaN(numA) && isFinite(numA);
						let isNumB = !isNaN(numB) && isFinite(numB);

						if (isNumA && isNumB) {
							// Confronto Numerico
							if (numA < numB) return -1 * dir;
							if (numA > numB) return 1 * dir;
						} else {
							// Confronto Alfabetico (Locale Sensitive per accentate/case)
							let strA = String(valA).toLowerCase();
							let strB = String(valB).toLowerCase();
							if (strA < strB) return -1 * dir;
							if (strA > strB) return 1 * dir;
						}
					}
					return 0;
				});
				w2ui[gridName].refresh();
				w2popup.close();
			}
		}
		obj.init()
		return(obj)
	}
	w2grid.prototype.copyToPowerpoint = async function() {
		const gridName = this.name
		if (w2ui[gridName].columns.length > 20) {
			alert('Warning! Too many columns to be pasted in PowerPoint. Export as XLS file an include as external object into your presentation.')
			return(true)
		}
		if (w2ui[gridName].records.length > 50) {
			alert('Warning! Too many columns to be pasted in PowerPoint. Export as XLS file an include as external object into your presentation.')
			return(true)
		}
		let html = "<table style='border-collapse: collapse; font-family: Calibri, sans-serif; width: 100%; border: 1px solid #cccccc;'>";
		if (w2ui[gridName].columnGroups && w2ui[gridName].columnGroups.length > 0) {
			html += "<colgroup>";
			w2ui[gridName].columnGroups.forEach(group => {
				html += "<col span='" + (group.span || 1) + "'>";
			});
			html += "</colgroup>";
		}
		html += "<thead><tr>";
		w2ui[gridName].columns.forEach(col => {
			if (!col.hidden) {
				html += "<th style='background-color: #4472C4; color: white; border: 1px solid #cccccc; padding: 8px; text-align: center; font-weight: bold;'>" + col.text + "</th>"
			}
		});
		html += "</tr></thead>";
		html += "<tbody>";
		w2ui[gridName].records.forEach(record => {
			html += "<tr>";
			const row = w2ui[gridName].columns.map(col => {
				let val = record[col.field];
				if (val === null || val === undefined || typeof val === 'object') return "";
				html += "<td style='border: 1px solid #cccccc; padding: 6px; background-color: ${bgColor}; ${cellColor} ${cellStyle}'>" + val + "</td>"
			});
			html += "</tr>";
		});
		html += "</tbody></table>";
		try {
			const blob = new Blob([html], { type: 'text/html' });
			const data = [new ClipboardItem({ 'text/html': blob, 'text/plain': new Blob([w2ui[gridName].records.length + " righe copiate"], { type: 'text/plain' }) })];
			await navigator.clipboard.write(data);
			if (w2ui[gridName].message) w2ui[gridName].message('Table copied successfully: you can paste into a PowerPoint presentation.');
		} catch (err) {
			console.error('Errore nel processo di copia:', err);
		}
	};
	w2grid.prototype.setHeader = function(title) {
		const gridName = this.name;
		w2ui[gridName].header = "<div style='font-weight:bold; color:blue;'>" + title + "</div>"
		w2ui[gridName].show.header = true
	}
})
window.grid = class {
	constructor(divName) {
		let grid = new w2grid({
			name: divName + '-grid',
			selectType: 'cell',
			reorderColumns: true,
			box: '#' + divName,
			container: divName,
			show: {
				toolbar: true,
				footer: true,
				header: false,
				lineNumbers: true,
			},
			searches: [],
			columns: [],
			records: [],
			onReload: function(event) {
				this.autoAdjustGridSize()
			},
			onDelete: function(event) {
				event.preventDefault();
			}
		})
		grid.clear()
		const tabId = divName.replace(/-div$/, '')
		if (tab?.tabStore?.[tabId])	tab.tabStore[tabId].grid = grid.name
		return(grid)
	}
}