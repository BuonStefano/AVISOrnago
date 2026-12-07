<?php include_once($_SERVER['DOCUMENT_ROOT'] . "/config.php"); ?>

<style>
	#refertiLayout {
		display: grid;
		grid-template-columns: minmax(0, var(--referti-left-width, 1fr)) 10px minmax(0, 1fr);
		gap: 0.5rem;
		align-items: start;
	}
	#refertiSplitter {
		align-self: stretch;
		min-height: 350px;
		cursor: col-resize;
		touch-action: none;
		outline: none;
	}
	#refertiSplitter::after {
		display: block;
		width: 2px;
		height: 100%;
		margin: 0 auto;
		background: #bbb;
		content: "";
	}
	#refertiSplitter:hover::after,
	#refertiSplitter:focus-visible::after,
	#refertiSplitter.is-dragging::after {
		background: #337ab7;
	}
	#pdfCanvasContainer {
		height: 75vh;
		min-height: 350px;
		overflow: auto;
	}
	#pdfPages {
		margin-top: 0.75rem;
	}
	#refertiContainer {
		height: 75vh;
		min-height: 350px;
	}
	#refertiStatus {
		margin: 0.5rem 0;
	}
	@media (max-width: 800px) {
		#refertiLayout {
			grid-template-columns: minmax(0, 1fr);
			gap: 1rem;
		}
		#refertiSplitter {
			display: none;
		}
	}
</style>

<div id="refertiLayout">
	<div id="pdfCanvasContainer" class="colonna sinistra">
		<input type="file" id="fileInput" accept="application/pdf,.pdf" />
		<div id="refertiStatus" role="status" aria-live="polite"></div>
		<div id="pdfPages"></div>
	</div>
	<div id="refertiSplitter" role="separator" aria-label="Ridimensiona anteprima PDF e tabella" aria-orientation="vertical" aria-controls="pdfCanvasContainer refertiContainer" tabindex="0"></div>
	<div id="refertiContainer" class="colonna destra"></div>
</div>
<div id='refertiPopup'>
	<ul>
		<li><a href="#dettaglioReferto" name="tabDettaglio">Dettaglio referto</a></li>
		<li name="tabMail"><a href="#mailReferto">Mail</a></li>
		<li name="tabWhatsapp"><a href="#whatsappReferto">Whatsapp</a></li>
	</ul>
	<div id="dettaglioReferto"></div>
	<div id="mailReferto"></div>
	<div id="whatsappReferto"></div>
</div>
<script>
const refertiConfig = <?php echo json_encode([
	'avis' => $config['COMUNALE'],
	'root' => $config['ROOT'],
	'qpdfPath' => $config['QPDF.PATH'],
	'ownerPassword' => $config['PDF.OWNER.PASSWORD'],
	'cryptPath' => realpath($config['ROOT'] . DIRECTORY_SEPARATOR . $config['REFERTI']['CRYPT.PATH']),
	'plainPath' => realpath($config['ROOT'] . DIRECTORY_SEPARATOR . $config['REFERTI']['PLAIN.PATH'])
], JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP); ?>;
/*
 * Variable declaration
 */
let pdfDocJs = null;
let totalPages = 0;
let dataOut = {};

let pdfArrayBuffer = null;
let pdflibArrayBuffer = null;
let tesseractLoadingPromise = null;
function ensureTesseract() {
	if (window.Tesseract) return Promise.resolve(window.Tesseract);
	if (tesseractLoadingPromise) return tesseractLoadingPromise;

	tesseractLoadingPromise = new Promise((resolve, reject) => {
		const script = document.createElement('script');
		script.src = 'https://cdn.jsdelivr.net/npm/tesseract.js@5/dist/tesseract.min.js';
		script.onload = () => {
			if (window.Tesseract) resolve(window.Tesseract);
			else {
				tesseractLoadingPromise = null;
				reject(new Error('Tesseract loaded but not available'));
			}
		};
		script.onerror = () => {
			tesseractLoadingPromise = null;
			reject(new Error('Failed to load Tesseract.js'));
		};
		document.head.appendChild(script);
	});
	return tesseractLoadingPromise;
}
/*
 * Init
 */
$(function() {
	initRefertiSplitter();
	$('#refertiPopup').tabs().dialog({
		modal: true,
		width: 750,
		height: 800,
		autoOpen: false,
		title: 'Referto'
	})
	let donorClickTimer = null;
	new w2grid({
		name: 'refertiContainer',
		box: '#refertiContainer',
		records: [],
		columns: [
			{ field:'recid', text:'Pag', min:40, size:40 },
			{ field:'log', text:'log', min:40, size:100 },
			{
				field: 'donatore',
				text: 'Donatore',
				min: 180,
				render(record) {
					if (record.richiediDonatore) {
						return `<input type="text" class="refertiDonorSearch" data-recid="${Number(record.recid)}" placeholder="Cerca donatore..." aria-label="Cerca donatore per nome o codice fiscale" autocomplete="off" style="width:100%; box-sizing:border-box;">`;
					}
					return record.donatore || '';
				}
			},
			{
				field: 'referto',
				text: 'Referto',
				min: 80,
				render(record) {
					if (!record.codiceFiscale) return '';
					return `<a href="#" class="refertiOpenReport" data-recid="${Number(record.recid)}">Apri</a>`;
				}
			},
			{ field:'statoAssociativo', text:'Stato Associativo', min:100 },
			{ field:'codiceFiscale', text:'Codice Fiscale', min:150 },
			{ field:'dataNascita', text:'Data di Nascita', min:100 },
			{ field:'dataReferto', text:'Data Referto', min:100 },
			{ field:'tipoReferto', text:'Referto', min:100 },
			{ field:'strutturaReferto', text:'Struttura', min:100 },
			{ field:'fileNamePlain', text:'Nome File', min:100 },
			{ field:'fileNameCrypt', text:'Nome File Criptato', min:200 },
			{ field:'passwordUser', text:'Password Utente', min:40 },
			{ field:'passwordOwner', text:'Password Proprietario', min:40 }
		],
		show: { selectColumn: false },
		multiSelect: true,
		selectType: 'cell',     // 🔹 abilita selezione cella
		keyboard: true,
		onClick(event) {
			const detail = this.get(event.detail.recid);
			const field = this.columns[event.detail.column]?.field;
			if (detail) scrollToPdfPage(detail.pagina || event.detail.recid);
			if (donorClickTimer) {
				clearTimeout(donorClickTimer);
				donorClickTimer = null;
			}
			if (detail && getRefertiDonor(detail.codiceFiscale)) {
				if (field === 'donatore') {
					donorClickTimer = setTimeout(() => {
						donorClickTimer = null;
						this.showPopup(event.detail.recid);
					}, 350);
				} else {
					this.showPopup(event.detail.recid);
				}
			}
		},
		onDblClick(event) {
			if (this.columns[event.detail.column]?.field !== 'donatore') return;
			if (event.detail.originalEvent?.target?.closest('.refertiDonorSearch')) {
				event.preventDefault();
				return;
			}
			event.preventDefault();
			if (donorClickTimer) {
				clearTimeout(donorClickTimer);
				donorClickTimer = null;
			}
			const record = this.get(event.detail.recid);
			if (!record) return;
			record.richiediDonatore = true;
			this.refresh();
			const input = this.box.querySelector(`.refertiDonorSearch[data-recid="${Number(record.recid)}"]`);
			if (!input) return;
			input.value = record.donatore || '';
			input.focus();
			input.select();
		},
		showPopup(page) {
			let detail = this.get(page)
			if (!detail) return(false)
			r = new Referto( detail )
		}
	})
	document.getElementById('refertiContainer').addEventListener('click', event => {
		const link = event.target.closest('.refertiOpenReport');
		event.preventDefault();
		event.stopPropagation();
		const record = w2ui.refertiContainer.get( Number( $(link).data('recid') ) )
		if (!record || !getRefertiDonor(record.codiceFiscale)) {
			setRefertiStatus('Impossibile aprire il referto: selezionare un donatore valido.');
			return;
		}
		w2ui.refertiContainer.showPopup(record.recid);
	}, true);
	$('#refertiContainer')
		.on('focus', '.refertiDonorSearch', function() {
			const input = $(this);
			if (input.autocomplete('instance')) return;
			input.autocomplete({
				minLength: 2,
				source(request, response) {
					const searchTerms = normalizeMatchText(request.term).split(' ').filter(Boolean);
					const donors = Object.entries(window.AVIS.donatori || {})
						.map(([codiceFiscale, donor]) => normalizeRefertiDonor(donor, codiceFiscale));
					const matches = donors.filter(donor => {
						const searchable = normalizeMatchText(
							`${donor.cognome} ${donor.nome} ${donor.codiceFiscale}`
						);
						return searchTerms.every(term => searchable.includes(term));
					}).slice(0, 20).map(donor => {
						const birthDate = formatDateKey(donor.dataNascita).replace(/-/g, '/');
						return {
							label: `${donor.cognome} ${donor.nome} — ${birthDate ? `Data nascita: ${birthDate} — ` : ''}Codice fiscale: ${donor.codiceFiscale}`,
							value: `${donor.cognome} ${donor.nome}`,
							donor
						};
					});
					response(matches);
				},
				select(event, ui) {
					event.preventDefault();
					selectDonorForPage(Number(this.dataset.recid), ui.item.donor);
				}
			});
		})
		.on('keydown', '.refertiDonorSearch', function(event) {
			event.stopPropagation();
		});
	/*
	 * Carica e visualizza il PDF
	 */
	document.getElementById("fileInput").addEventListener("change", async (event) => {
		const file = event.target.files && event.target.files[0];
		if (!file) return;
		if (file.type !== 'application/pdf' && !/\.pdf$/i.test(file.name)) {
			setRefertiStatus('Selezionare un file PDF.');
			event.target.value = '';
			return;
		}
		const donors = window.AVIS.donatori || {};
		if (Object.keys(donors).length === 0) {
			setRefertiStatus('Elenco donatori non disponibile. Attendere il caricamento dei dati e riprovare.');
			event.target.value = '';
			return;
		}

		event.target.disabled = true;
		dataOut = {};
		document.getElementById('pdfPages').replaceChildren();
		w2ui.refertiContainer.records = [];
		w2ui.refertiContainer.refresh();
		setRefertiStatus('Caricamento PDF...');

		try {
			if (pdfDocJs) {
				await pdfDocJs.destroy();
				pdfDocJs = null;
			}
			pdflibArrayBuffer = await file.arrayBuffer();
			pdfArrayBuffer = new Uint8Array(pdflibArrayBuffer.slice(0));
			pdfDocJs = await pdfjsLib.getDocument({ data: pdfArrayBuffer }).promise;
			totalPages = pdfDocJs.numPages;
			if (totalPages === 0) throw new Error('Il PDF non contiene pagine.');

			setRefertiStatus(`Elaborazione di ${totalPages} pagine...`);
			const tesseract = await ensureTesseract();
			const availableCores = navigator.hardwareConcurrency || 4;
			const workerCount = Math.min(totalPages, Math.min(4, Math.max(2, availableCores - 1)));
			setRefertiStatus(`Avvio di ${workerCount} worker OCR...`);
			const workerResults = await Promise.allSettled(
				Array.from({ length: workerCount }, () => tesseract.createWorker('ita'))
			);
			const workers = workerResults
				.filter(result => result.status === 'fulfilled')
				.map(result => result.value);
			const initializationFailure = workerResults.find(result => result.status === 'rejected');
			if (initializationFailure) {
				await Promise.all(workers.map(worker => worker.terminate()));
				throw initializationFailure.reason;
			}

			let nextPage = 1;
			let processedPages = 0;
			try {
				const processingResults = await Promise.allSettled(workers.map(async worker => {
					while (nextPage <= totalPages) {
						const page = nextPage++;
						await renderPage(page, worker, donors);
						processedPages++;
						setRefertiStatus(`Elaborazione: ${processedPages} di ${totalPages} pagine...`);
					}
				}));
				const processingFailure = processingResults.find(result => result.status === 'rejected');
				if (processingFailure) throw processingFailure.reason;
			} finally {
				await Promise.all(workers.map(worker => worker.terminate()));
			}
			setRefertiStatus(`Elaborazione completata: ${totalPages} pagine.`);
		} catch (error) {
			console.error('Errore durante l’elaborazione del referto:', error);
			setRefertiStatus(`Impossibile elaborare il PDF: ${error.message || error}`);
		} finally {
			event.target.disabled = false;
			event.target.value = '';
		}
	});
})
function setRefertiStatus(message) {
	const status = document.getElementById('refertiStatus');
	if (status) status.textContent = message;
}

function initRefertiSplitter() {
	const layout = document.getElementById('refertiLayout');
	const splitter = document.getElementById('refertiSplitter');
	if (!layout || !splitter) return;

	const minimumPaneWidth = 240;
	const gapWidth = () => parseFloat(getComputedStyle(layout).columnGap) || 0;
	const availableWidth = () => layout.clientWidth - splitter.offsetWidth - 2 * gapWidth();
	const setLeftWidth = width => {
		const available = availableWidth();
		if (available < minimumPaneWidth * 2) return;
		const maximum = available - minimumPaneWidth;
		const leftWidth = Math.max(minimumPaneWidth, Math.min(width, maximum));
		layout.style.setProperty('--referti-left-width', `${leftWidth}px`);
		splitter.setAttribute('aria-valuemin', String(minimumPaneWidth));
		splitter.setAttribute('aria-valuemax', String(maximum));
		splitter.setAttribute('aria-valuenow', String(Math.round(leftWidth)));
	};
	const resizeGrid = () => {
		window.w2ui?.refertiContainer?.resize();
	};
	const resizeFromPointer = event => {
		const bounds = layout.getBoundingClientRect();
		setLeftWidth(event.clientX - bounds.left - gapWidth() - splitter.offsetWidth / 2);
	};

	const columns = getComputedStyle(layout).gridTemplateColumns.split(' ');
	setLeftWidth(parseFloat(columns[0]) || availableWidth() / 2);
	splitter.addEventListener('pointerdown', event => {
		if (event.button !== 0 || splitter.getClientRects().length === 0) return;
		splitter.classList.add('is-dragging');
		splitter.setPointerCapture(event.pointerId);
		resizeFromPointer(event);
	});
	splitter.addEventListener('pointermove', event => {
		if (splitter.hasPointerCapture(event.pointerId)) resizeFromPointer(event);
	});
	const finishPointerResize = event => {
		if (!splitter.hasPointerCapture(event.pointerId)) return;
		splitter.releasePointerCapture(event.pointerId);
		splitter.classList.remove('is-dragging');
		resizeGrid();
	};
	splitter.addEventListener('pointerup', finishPointerResize);
	splitter.addEventListener('pointercancel', finishPointerResize);
	splitter.addEventListener('keydown', event => {
		const available = availableWidth();
		if (available < minimumPaneWidth * 2) return;
		const columns = getComputedStyle(layout).gridTemplateColumns.split(' ');
		const currentWidth = parseFloat(columns[0]) || available / 2;
		const step = event.shiftKey ? 40 : 16;
		let nextWidth;
		if (event.key === 'ArrowLeft') nextWidth = currentWidth - step;
		else if (event.key === 'ArrowRight') nextWidth = currentWidth + step;
		else if (event.key === 'Home') nextWidth = minimumPaneWidth;
		else if (event.key === 'End') nextWidth = available - minimumPaneWidth;
		else return;
		event.preventDefault();
		setLeftWidth(nextWidth);
		resizeGrid();
	});
	window.addEventListener('resize', () => {
		if (splitter.getClientRects().length === 0) return;
		const columns = getComputedStyle(layout).gridTemplateColumns.split(' ');
		setLeftWidth(parseFloat(columns[0]) || availableWidth() / 2);
	});
}

function scrollToPdfPage(pageNumber) {
	const container = document.getElementById('pdfCanvasContainer');
	const page = document.getElementById(`divpdfCanvas${pageNumber}`);
	if (!container || !page) return;
	const top = page.getBoundingClientRect().top - container.getBoundingClientRect().top + container.scrollTop;
	container.scrollTo({ top: Math.max(0, top), behavior: 'smooth' });
}

function normalizeMatchText(value) {
	return String(value || '')
		.normalize('NFD')
		.replace(/[\u0300-\u036f]/g, '')
		.toUpperCase()
		.replace(/[^A-Z0-9]+/g, ' ')
		.trim()
		.replace(/\s+/g, ' ');
}

function capitalizeWords(value) {
	return String(value || '')
		.toLocaleLowerCase('it-IT')
		.replace(/(^|[^\p{L}\p{N}])(\p{L})/gu, (match, separator, letter) =>
			separator + letter.toLocaleUpperCase('it-IT')
		);
}

function formatDateKey(value) {
	if (!value) return '';
	const date = value instanceof Date ? value : new Date(value);
	if (Number.isNaN(date.getTime())) return '';
	const pad = part => String(part).padStart(2, '0');
	return `${pad(date.getDate())}-${pad(date.getMonth() + 1)}-${date.getFullYear()}`;
}

function extractReportDates(text) {
	const normalized = String(text || '')
		.normalize('NFD')
		.replace(/[\u0300-\u036f]/g, '')
		.toUpperCase()
		.replace(/\s+/g, ' ');
	const datePattern = '(\\d{1,2})\\s*[./-]\\s*(\\d{1,2})\\s*[./-]\\s*(\\d{4})';
	const birthMatch = normalized.match(new RegExp(
		`DATA\\s+(?:DI\\s+)?NASC[I1]TA\\s*[:\\-]?\\s*${datePattern}`,
		'i'
	));
	const reportMatch = normalized.match(new RegExp(
		`DATA\\s+APER.{0,4}?\\s*[:\\-]?\\s*${datePattern}`,
		'i'
	));
	const asDateKey = match => match
		? `${String(match[1]).padStart(2, '0')}-${String(match[2]).padStart(2, '0')}-${match[3]}`
		: '';
	return {
		birthDate: asDateKey(birthMatch),
		reportDate: asDateKey(reportMatch)
	};
}

function extractHeaderReportDate(lines, viewport) {
	const datePattern = /(\d{1,2})\s*[./-]\s*(\d{1,2})\s*[./-]\s*(\d{4})\s+\d{1,2}\s*[:.]\s*\d{2}/;
	for (const line of lines || []) {
		const bbox = line.bbox || {};
		if (bbox.x0 > viewport.width * 0.4 || bbox.y0 > viewport.height * 0.25) continue;
		const match = String(line.text || '').match(datePattern);
		if (!match) continue;
		const day = Number(match[1]);
		const month = Number(match[2]);
		const year = Number(match[3]);
		const daysInMonth = month >= 1 && month <= 12
			? new Date(year, month, 0).getDate()
			: 0;
		if (day < 1 || day > daysInMonth) continue;
		return `${String(day).padStart(2, '0')}-${String(month).padStart(2, '0')}-${year}`;
	}
	return '';
}

function findDonorCandidates(text, birthDate, donors) {
	const normalizedText = normalizeMatchText(text);
	const normalizedDonors = Object.entries(donors)
		.map(([codiceFiscale, donor]) => normalizeRefertiDonor(donor, codiceFiscale));
	const nameMatches = normalizedDonors.filter(function(donor) {
		const surname = normalizeMatchText(donor.cognome);
		const firstNames = normalizeMatchText(donor.nome).split(' ').filter(name => name.length >= 3);
		const hasPhrase = phrase => (` ${normalizedText} `).includes(` ${phrase} `);
		return surname && hasPhrase(surname) && firstNames.some(hasPhrase);
	});
	const candidates = birthDate
		? nameMatches.filter(donor => formatDateKey(donor.dataNascita) === birthDate)
		: nameMatches;
	return { nameMatches, candidates };
}

function populateDonorRecord(record, donor) {
	const fileName = `${donor.cognome}-${donor.nome}.${donor.codiceFiscale}.${record.dataReferto || 'ND'}.pdf`;
	const fileNameCrypt = refertiConfig.cryptPath + "\\" + fileName;
	const fileNamePlain = refertiConfig.plainPath + "\\" + fileName;
	record.donatore = `${donor.cognome} ${donor.nome}`;
	record.statoAssociativo = donor.statoAssociativo || '';
	record.codiceFiscale = donor.codiceFiscale || '';
	record.dataNascita = formatDateKey(donor.dataNascita).replace(/-/g, '/');
	const activity = findDonorActivity(record.codiceFiscale, record.dataReferto);
	const activityType = normalizeMatchText(activity?.Tipo || activity?.['Tipo donazione'])
		.replace(/^DONAZIONE DI\s+/, '');
	record.tipoReferto = ['SANGUE', 'PLASMA'].includes(activityType)
		? `Donazione di ${activityType}`
		: '';
	record.strutturaReferto = normalizeActivityStructure(activity?.Struttura || activity?.['Punto prelievo']);
	record.fileNamePlain = fileNamePlain;
	record.fileNameCrypt = fileNameCrypt;
	record.passwordUser = '';
	record.passwordOwner = refertiConfig.ownerPassword;
	record.richiediDonatore = false;
}

async function selectDonorForPage(recid, donor) {
	const record = dataOut[recid];
	if (!record || !donor) return;
	populateDonorRecord(record, donor);
	record.log = 'Donatore selezionato manualmente; salvataggio PDF...';
	RenderPageList();
	try {
		await salvaPagina(recid, donor, record);
		record.log = 'Donatore selezionato manualmente; PDF salvato';
	} catch (error) {
		console.error(`Errore nel salvataggio del referto della pagina ${recid}:`, error);
		record.passwordUser = '';
		record.log = `Donatore selezionato manualmente; errore salvataggio PDF: ${error.message}`;
	}
	RenderPageList();
}

function activityDateKey(value) {
	if (!(value instanceof Date)) {
		const match = String(value || '').match(/^(\d{4})[-/](\d{1,2})[-/](\d{1,2})/);
		if (match) {
			return `${String(match[3]).padStart(2, '0')}-${String(match[2]).padStart(2, '0')}-${match[1]}`;
		}
	}
	return formatDateKey(value);
}

function normalizeActivityStructure(value) {
	const structure = normalizeMatchText(value);
	if (structure.includes('BUSNAGO')) return 'UDR di BUSNAGO';
	if (structure.includes('VIMERCATE')) return 'OSPEDALE di VIMERCATE';
	if (structure.includes('LIMBIATE')) return 'CVF di LIMBIATE';
	return '';
}

function findUniqueActivity(records, codiceFiscale, reportDate) {
	const targetDate = activityDateKey(reportDate);
	const matches = records.filter(activity =>
		String(activity['Codice fiscale'] || '').trim().toUpperCase() === String(codiceFiscale || '').trim().toUpperCase()
		&& (!targetDate || activityDateKey(activity.Orario || activity.Data) === targetDate)
	);
	if (matches.length === 0) return { found: false, activity: null };
	const uniqueActivities = new Map();
	matches.forEach(activity => {
		const key = `${normalizeMatchText(activity.Tipo || activity['Tipo donazione'])}|${normalizeMatchText(activity.Struttura || activity['Punto prelievo'])}`;
		uniqueActivities.set(key, activity);
	});
	return {
		found: true,
		activity: uniqueActivities.size === 1 ? matches[0] : null
	};
}

function findDonorActivity(codiceFiscale, reportDate) {
	const getRecords = name => {
		const records = window.w2ui?.[name]?.records || [];
		return Array.isArray(records) ? records : Object.values(records);
	};
	const donations = window.AVIS?.donazioni || getRecords('gridDonazioni');
	const bookings = window.AVIS?.prenotazioni || getRecords('gridPrenotazioni');
	const donation = findUniqueActivity(donations, codiceFiscale, reportDate);
	if (donation.found) return donation.activity;
	const booking = findUniqueActivity(bookings, codiceFiscale, reportDate);
	if (booking.found) return booking.activity;
	if (!activityDateKey(reportDate)) return null;
	const uniqueDonation = findUniqueActivity(donations, codiceFiscale, '');
	if (uniqueDonation.found) return uniqueDonation.activity;
	return findUniqueActivity(bookings, codiceFiscale, '').activity;
}

/*
 * Estrare il testo da una singola pagina e prova a riconoscerlo
 */
async function renderPage(num, worker, donors) {
	dataOut[num] = { recid: num, pagina: num, log: 'Rendering pagina...' };
	RenderPageList();
	let pdfCanvasId = 'pdfCanvas' + num;
	$("#pdfPages").append("<div id='div" + pdfCanvasId + "' style='text-align:center;'><strong>Pagina " + num + " di " + totalPages + "</strong><br/><canvas id='" + pdfCanvasId + "' style='width:625px; max-width:100%; border:1px solid black; box-shadow:4px 4px 12px rgba(0,0,0,0.5); border-radius:4px;'></canvas></div>");
	let pdfCanvas = document.getElementById(pdfCanvasId);
	let ctx = pdfCanvas.getContext("2d");

	const page = await pdfDocJs.getPage(num);
	let scale = 3;
	let viewport = page.getViewport({ scale });

	pdfCanvas.width = viewport.width;
	pdfCanvas.height = viewport.height;
	await page.render({ canvasContext: ctx, viewport }).promise;

	const pageCanvas = pdfCanvas;
	let yStart = 0;
	let yEnd = viewport.height / 2;

	let cropped = document.createElement("canvas");
	cropped.width = viewport.width;
	cropped.height = yEnd - yStart;
	cropped.getContext("2d").drawImage(
		pageCanvas,
		0, yStart, viewport.width, yEnd - yStart,
		0, 0, viewport.width, yEnd - yStart
	);

	dataOut[num].log = 'Riconoscimento testo...';
	RenderPageList();
	const firstPass = await worker.recognize(cropped);
	const firstPassLines = firstPass.data.lines || [];
	const headerReportDate = extractHeaderReportDate(firstPassLines, viewport);
	firstPassLines.forEach(function(line) {
		const lineText = normalizeMatchText(line.text);
		if (lineText.includes('DATA DI NASCITA')) yStart = Math.max(0, line.bbox.y0 - 10);
		else if (lineText.includes('EGREGIO')) yEnd = line.bbox.y1;
	});

	yEnd = Math.min(viewport.height, Math.max(yStart + 1, yEnd));
	cropped.width = viewport.width;
	cropped.height = yEnd - yStart;
	cropped.getContext("2d").drawImage(
		pageCanvas,
		0, yStart, viewport.width, yEnd - yStart,
		0, 0, viewport.width, yEnd - yStart
	);
	ctx.strokeStyle = "red";  
	ctx.lineWidth = 3;        
	ctx.strokeRect(0, yStart, viewport.width, yEnd - yStart);

	dataOut[num].log = 'Confronto con elenco donatori...';
	RenderPageList();
	const ocr = await worker.recognize(cropped);
	const text = ocr.data.text || '';
	const { birthDate, reportDate: extractedReportDate } = extractReportDates(text);
	const reportDate = extractedReportDate || headerReportDate;
	const { nameMatches, candidates } = findDonorCandidates(text, birthDate, donors);
	const match = candidates.length === 1 ? candidates[0] : null;
	const candidateNames = (candidates.length ? candidates : nameMatches)
		.map(donor => `${donor.cognome} ${donor.nome}`)
		.join('; ');
	const reportDateIso = reportDate
		? `${reportDate.substring(6, 10)}-${reportDate.substring(3, 5)}-${reportDate.substring(0, 2)}`
		: '';

	dataOut[num] = {
		recid: num,
		pagina: num,
		log: match
			? birthDate
				? 'Corrispondenza trovata'
				: 'Corrispondenza per nome; data di nascita non riconosciuta'
			: candidates.length > 1
				? `Corrispondenza ambigua: ${candidates.length} donatori`
				: nameMatches.length > 0 && birthDate
					? 'Data di nascita non corrispondente'
					: 'Donatore non identificato',
		donatore: match ? `${match.cognome} ${match.nome}` : candidateNames,
		statoAssociativo: match ? match.statoAssociativo : '',
		codiceFiscale: match ? match.codiceFiscale : '',
		dataNascita: birthDate
			? birthDate.replace(/-/g, '/')
			: match
				? formatDateKey(match.dataNascita).replace(/-/g, '/')
				: '',
		dataReferto: reportDateIso,
		tipoReferto: '',
		strutturaReferto: '',
		donazioniSangue: '',
		donazioniPlasma: '',
		prenotazione: '',
		fileNamePlain: '',
		fileNameCrypt: '',
		passwordUser: '',
		passwordOwner: '',
		richiediDonatore: !match
	};
	if (match) {
		populateDonorRecord(dataOut[num], match);
		try {
			await salvaPagina(num, match, dataOut[num]);
			dataOut[num].log += '; PDF salvato';
		} catch (error) {
			console.error(`Errore nel salvataggio del referto della pagina ${num}:`, error);
			dataOut[num].passwordUser = '';
			dataOut[num].log += `; errore salvataggio PDF: ${error.message}`;
		}
	}
	RenderPageList();
}
/*
 * Salva la pagina su file
 */
async function salvaPagina(num, donor, detail) {
	if (!donor || !detail || !detail.codiceFiscale) {
		throw new Error('Dati del donatore non disponibili per il salvataggio.');
	}
	if (!pdflibArrayBuffer) {
		throw new Error('PDF originale non disponibile.');
	}
	const pdfDoc = await PDFLib.PDFDocument.load(pdflibArrayBuffer);
	if (num < 1 || num > pdfDoc.getPageCount()) {
		throw new Error(`Pagina PDF non valida: ${num}.`);
	}
	const nuovoPdf = await PDFLib.PDFDocument.create();
	const [pagina] = await nuovoPdf.copyPages(pdfDoc, [num - 1]);
	nuovoPdf.addPage(pagina);
	const pdfBytes = await nuovoPdf.save();
	const formData = new FormData();
	formData.append('file', new Blob([pdfBytes], { type: 'application/pdf' }), 'pagina.pdf');
	formData.append('cognome', donor.cognome || '');
	formData.append('nome', donor.nome || '');
	formData.append('codiceFiscale', detail.codiceFiscale);
	formData.append('dataReferto', detail.dataReferto || '');
	if (!refertiConfig.qpdfPath || !refertiConfig.root || !refertiConfig.ownerPassword
		|| !refertiConfig.plainPath || !refertiConfig.cryptPath) {
		throw new Error('Configurazione del salvataggio PDF incompleta.');
	}
	formData.append('qpdf', refertiConfig.qpdfPath);
	formData.append('ROOT', refertiConfig.root);
	formData.append('REFERTI[PLAIN.PATH]', refertiConfig.plainPath);
	formData.append('REFERTI[CRYPT.PATH]', refertiConfig.cryptPath);
	formData.append('ownerPassword', refertiConfig.ownerPassword);
	const response = await fetch('tabs/referti/savePdf.php', {
		method: 'POST',
		body: formData
	})
	const result = await response.json();
	if (!response.ok || !result.success) {
		throw new Error(result.error || `Risposta server non valida (${response.status}).`);
	}
	detail.fileNamePlain = result.fileNamePlain;
	detail.fileNameCrypt = result.fileNameCrypt;
	detail.passwordUser = result.passwordUser;
	return result;
}
/*
 * Popola la tabella con le pagine scansionate ed il riconoscimento del testo contenuto
 */
function RenderPageList() {
	w2ui['refertiContainer'].records = Object.values(dataOut);
	w2ui['refertiContainer'].refresh()
}

/* Referti popup, messaging, and report actions */
function getRefertiDonor(codiceFiscale) {
	const target = String(codiceFiscale || '').trim().toUpperCase();
	const donors = window.AVIS.donatori || {};
	const match = donors[target]
		? [target, donors[target]]
		: Object.entries(donors).find(([key, info]) =>
			String(info['Codice fiscale'] || key).trim().toUpperCase() === target
		);
	return match ? normalizeRefertiDonor(match[1], match[0]) : null;
}

function normalizeRefertiDonor(donor, codiceFiscale) {
	if (!donor) return null;
	return {
		...donor,
		codiceFiscale: donor['Codice fiscale'] || donor.codiceFiscale || codiceFiscale || '',
		cognome: donor['Cognome'] || donor.cognome || '',
		nome: donor['Nome'] || donor.nome || '',
		nomeProprio: donor['Nome proprio'] || donor.nomeProprio || donor['Nome'] || donor.nome || '',
		eMail: donor['EMail'] || donor['Email'] || donor.eMail || '',
		dataNascita: donor['Data nascita'] || donor.dataNascita || '',
		statoAssociativo: donor['Stato associativo'] || donor.statoAssociativo || '',
		sesso: donor['Sesso'] || donor.sesso || '',
		telefonoCellulare: donor['Telefono portatile'] || donor.telefonoCellulare || ''
	};
}

class Referto {
	data = {}
	constructor(data) {
		const element = document.getElementById('pdfCanvas' + data.pagina);
		if (typeof window.scrollToPdfPage === 'function') window.scrollToPdfPage(data.pagina);
		else if (element) element.scrollIntoView({ behavior: "smooth", block: "start" });
		$('#refertiPopup').dialog('open').parent().css("z-index", 9999)
		this.data = data
		this.data.passwordOwner = refertiConfig.ownerPassword
		this.htmlDettaglioReferto()
		this.htmlMailReferto()
		this.htmlWhatsappReferto()
	}
	/*
	 * html Dettaglio referto
	 */
	htmlDettaglioReferto() {
		let self = this
		let html = "<table style='font-family:OpenSans; font-size:12px; width:100%;'>"
		html += "<tr><td colspan='2' style='text-align:center;'>" +
			"<input type='button' name='action' style='border:1px solid black; margin:0.5em;' value='&lt;- Precedente' onclick='w2ui[\"refertiContainer\"].showDetail(" + (self.data.recid - 1) + ")' />" +
			"<input type='button' name='action' style='border:1px solid black; margin:0.5em;' value='Successiva -&gt;' onclick='w2ui[\"refertiContainer\"].showDetail(" + (self.data.recid + 1) + ")' />" +
		"</td></tr>"
		Object.keys(self.data).forEach(function(k) {
			if (k == "recid" || k == "log" || k == "donazioniSangue" || k == "donazioniPlasma" || k == "prenotazione" || k == "richiediDonatore") {
				return(false);
			} else if (k == "tipoReferto") {
				html += "<tr><td style='width:200px; font-weight:bold; text-transform:uppercase;'>referto</td><td>" +
					"<input type='radio' name='tipoReferto' value='Donazione di SANGUE' />Donazione di SANGUE&nbsp;&nbsp;&nbsp;" +
					"<input type='radio' name='tipoReferto' value='Donazione di PLASMA' />Donazione di PLASMA&nbsp;&nbsp;&nbsp;<br />" +
					"<input type='radio' name='tipoReferto' value='Visita di Idoneita' />Visita di idoneit&agrave;&nbsp;&nbsp;&nbsp;" +
					"<input type='radio' name='tipoReferto' value='Visita di Controllo' />Visita di controllo&nbsp;&nbsp;&nbsp;" +
					"<input type='radio' name='tipoReferto' value='Accertamenti' />Accertamenti&nbsp;&nbsp;&nbsp;" +
				"</td></tr>"
			} else if (k == "strutturaReferto") {
				html += "<tr><td style='width:200px; font-weight:bold; text-transform:uppercase;'>struttura</td><td>" +
						"<input type='radio' name='strutturaReferto' value='OSPEDALE di VIMERCATE' />OSPEDALE di VIMERCATE&nbsp;&nbsp;&nbsp;" +
						"<input type='radio' name='strutturaReferto' value='UDR di BUSNAGO' />UDR di BUSNAGO&nbsp;&nbsp;&nbsp;" +
						"<input type='radio' name='strutturaReferto' value='CVF di LIMBIATE' />CVF di LIMBIATE&nbsp;&nbsp;&nbsp;" +
					"</td></tr>"
			} else if (k == "dataReferto") {
				html += "<tr><td style='width:200px; font-weight:bold; text-transform:uppercase;'>data</td><td>" +
					"<input type='date' name='" + k + "' name='dataReferto' value='" + self.data[k] + "' />" +
				"</td></tr>"
			} else {
				html += "<tr><td style='width:200px; font-weight:bold; text-transform:uppercase;'>" + k + "</td><td>" + self.data[k] + "</td></tr>"
			}
		})
		html += "<tr><td colspan='2'><hr/></td><td>"
		html += "<tr><td style='width:200px; font-weight:bold; text-transform:uppercase; color:red;'>Stato Associativo</td><td style='color:red;'>" + self.data.statoAssociativo + "</td></tr>"
		html += "<tr><td style='width:200px; font-weight:bold; text-transform:uppercase; color:red;'>Donazioni di SANGUE</td><td style='color:red;'>" + (self.data.donazioniSangue ? self.data.donazioniSangue : 0) + "</td></tr>"
		html += "<tr><td style='width:200px; font-weight:bold; text-transform:uppercase; color:red;'>Donazioni di PLASMA</td><td style='color:red;'>" + (self.data.donazioniPlasma ? self.data.donazioniPlasma : 0) + "</td></tr>"
		html += "<tr><td colspan='2'><hr/></td><td>"
		html += "<tr><td style='width:200px; font-weight:bold; text-transform:uppercase;'>Idoneit&agrave;</td><td>" +
				"<input type='radio' name='idoneitaReferto' value='Donazioni di SANGUE' />Sangue&nbsp;&nbsp;&nbsp;" +
				"<input type='radio' name='idoneitaReferto' value='Donazioni di PLASMA' />Plasma&nbsp;&nbsp;&nbsp;" +
				"<input type='radio' name='idoneitaReferto' value='Donazioni di SANGUE e PLASMA' />Sangue & Plasma&nbsp;&nbsp;&nbsp;" +
			"</td></tr>"
		html += "<tr><td style='width:200px; font-weight:bold; text-transform:uppercase;'>Sospensione</td><td>" +
				"<input type='radio' name='idoneitaReferto' value='Sospensione TEMPORANEA' />Temporanea&nbsp;&nbsp;&nbsp;" +
				"<input type='radio' name='idoneitaReferto' value='Sospensione DEFINITIVA' />Definitiva&nbsp;&nbsp;&nbsp;" +
			"</td></tr>";
		html += "<tr><td style='width:200px; font-weight:bold; text-transform:uppercase;'>" + 
			"Nota sanitaria</td><td><input type='text' name='notaSanitariaReferto' /></td>" +
		"</tr>"
		html += "<tr><td style='width:200px; font-weight:bold; text-transform:uppercase;'></td>" + 
			"<td name='validazione' style='color:red'></td>" +
		"</tr>"
		html += "<tr><td style='width:200px; font-weight:bold; text-transform:uppercase;'>" + 
			"Note AVISNET</td><td><div name='notaGeneraleAVISNET'></div><div name='notaSanitariaAVISNET'></div></td>" +
		"</tr>"
		html += "</table>"
		$('#dettaglioReferto').html(html)
		$('#dettaglioReferto').find('input[name="tipoReferto"][value="' + self.data.tipoReferto + '"]').prop('checked', true);
		$('#dettaglioReferto').find('input[name="strutturaReferto"][value="' + self.data.strutturaReferto + '"]').prop('checked', true);
		$('#dettaglioReferto').find('input')
			.on('blur', function() {
				self.readUserChoice()
			}).on('change', function() {
				self.readUserChoice()
			})
		self.readUserChoice()
	}
	/*
	 * valida l'input dell'utente
	 */
	readUserChoice() {
		let self = this
		self.data.scelteUtente = {
			tipoReferto: $('#dettaglioReferto').find('input[name="tipoReferto"]:checked').val(),
			dataReferto: $('#dettaglioReferto').find('input[name="dataReferto"]').val(),
			strutturaReferto: $('#dettaglioReferto').find('input[name="strutturaReferto"]:checked').val(),
			idoneitaReferto: $('#dettaglioReferto').find('input[name="idoneitaReferto"]:checked').val(),
			notaGenerale: $('#dettaglioReferto').find('input[name="notaGeneraleReferto"]').val(),
			notaSanitaria: $('#dettaglioReferto').find('input[name="notaSanitariaReferto"]').val(),
			errori: []
		}
		if (!self.data.scelteUtente.tipoReferto)		self.data.scelteUtente.errori.push('Selezionare il <strong>Tipo di Referto</strong>')
		if (!self.data.scelteUtente.dataReferto)		self.data.scelteUtente.errori.push('Selezionare la <strong>Data del Referto</strong>')
		if (!self.data.scelteUtente.strutturaReferto)	self.data.scelteUtente.errori.push('Selezionare la <strong>Struttura</strong>')
		if (!self.data.scelteUtente.idoneitaReferto)	self.data.scelteUtente.errori.push('Selezionare la <strong>Idoneit&agrave;</strong>')
		if (self.data.scelteUtente.dataReferto && self.data.scelteUtente.idoneitaReferto) {
			let ido = []
			let msg = ""
			if (self.data.scelteUtente.idoneitaReferto.includes('SANGUE')) ido.push('SANGUE')
			if (self.data.scelteUtente.idoneitaReferto.includes('PLASMA')) ido.push('PLASMA')
			if (ido.length > 0) msg = moment(self.data.scelteUtente.dataReferto, 'YYYY-MM-DD').format('DD/MM/YYYY') + ' : Idoneo a ' + ido.join(' e ')
			else				msg = moment(self.data.scelteUtente.dataReferto, 'YYYY-MM-DD').format('DD/MM/YYYY') + ' : ' + self.data.scelteUtente.idoneitaReferto
			$('#dettaglioReferto').find('div[name="notaGeneraleAVISNET"]')
				.html('<u>Nota Generale</u>: ' + msg)
				.on('click', function() {
					navigator.clipboard.writeText(msg)
				})
		}
		if (self.data.scelteUtente.dataReferto && self.data.scelteUtente.notaSanitaria) {
			let msg = moment(self.data.scelteUtente.dataReferto, 'YYYY-MM-DD').format('DD/MM/YYYY') + ' : ' + self.data.scelteUtente.notaSanitaria
			$('#dettaglioReferto').find('div[name="notaSanitariaAVISNET"]')
				.html('<u>Nota Sanitaria</u>: ' + msg)
				.on('click', function() {
					navigator.clipboard.writeText(msg)
				})
		}
		$('#dettaglioReferto').find('td[name="validazione"]').html( self.data.scelteUtente.errori.join('<br/>') )
		/**
		 * Stefano, 03-Oct-2025
		 * Abilita/Disabilita i tab del popup per mandare le mail e whatsapp
		 */
		if (self.data.scelteUtente.errori.length > 0) {
			$("#refertiPopup").find("li[name='tabMail']").hide()
			$("#refertiPopup").find("li[name='tabWhatsapp']").hide()
			$('#refertiPopup').tabs("option", "active", 0)
		} else {
			$("#refertiPopup").find("li[name='tabMail']").show()
			$("#refertiPopup").find("li[name='tabWhatsapp']").show()
		}
		self.htmlMailReferto()
		self.htmlWhatsappReferto()
	}
	/*
	 * html Mail referto
	 */
	htmlMailReferto() {
		let self = this
		let scelteUtente = self.data.scelteUtente
		let donatore = getRefertiDonor(self.data.codiceFiscale)
		if (!donatore) throw new Error(`Donatore ${self.data.codiceFiscale} non trovato.`);
		let soggetto = "[ RISERVATA & PERSONALE ] Referto di idoneit&agrave; " + 
			"della " + scelteUtente.tipoReferto + " " +
			"del " + moment(scelteUtente.dataReferto, "YYYY-MM-DD").format("DD/MM/YYYY")
			
		let messaggio = "Gentile " + capitalizeWords(donatore.nomeProprio || donatore.nome) + ",\n"
		messaggio += "ti mandiamo in allegato il referto della " + scelteUtente.tipoReferto + " di " + moment(scelteUtente.dataReferto, "YYYY-MM-DD").format("dddd LL") + " presso l'" + scelteUtente.strutturaReferto + ".\n\n"
		messaggio += "Trattandosi di un documento RISERVATO e CONFIDENZIALE l'allegato e' protetto da password che ti invieremo via whatsapp (o SMS, se indisponibile).\n"
		messaggio += "Il documento accompagna l'esito del prelievo che ti e' stato caricato sul Fascicolo Sanitario Elettronico di Regione Lombardia.\n\n"
		if (scelteUtente.idoneitaReferto == "Sospensione definitiva") {
			messaggio += "Purtroppo nella comunicazione allegata e' riportata la tua **SOSPENSIONE DEFINITIVA** dalle donazioni e ci dispiace molto che tu non possa"
			messaggio += " " + (donatore.statoAssociativo.match(/ASPIRANTE/) ? " diventare" : " piu' essere")
			messaggio += " " + (donatore.sesso == "F" ? "una donatrice" : "un donatore") + " di AVIS " + refertiConfig.avis + ".\n\n"
			messaggio += "A noi non resta che ringraziarti per il tempo che hai dedicato alla nostra associazione e ti auguriamo ogni bene.\n\n"
		}
		messaggio += "Cordiali saluti,\n"
		messaggio += "AVIS " + refertiConfig.avis + "\n\n"
		messaggio += "Allegato: " + self.data.fileNameCrypt.split("/").pop() + "\n"
		let html = "<table id='mailForm' style='font-family:OpenSans; font-size:12px; width:100%;'>"
		html += "<tr><td style='width:75px;'>To:</td><td style='width:550px;' name='mailRefertoTo' contenteditable='true'>" + donatore.eMail + "</td></tr>";
		html += "<tr><td style='width:75px;'>Soggetto:</td><td style='width:550px;' name='mailRefertoSoggetto' contenteditable='true'>" + soggetto + "</td></tr>";
		html += "<tr><td style='width:75px;'>Messaggio:</td><td style='width:550px; white-space: pre-line;' name='mailRefertoMessaggio' contenteditable='true'>" + messaggio + "</td></tr>";
		html += "<tr><td style='width:75px;'>Allegato:</td><td style='width:550px;' name='mailRefertoAllegato' contenteditable='true'>" + self.data.fileNameCrypt + "</td></tr>";
		html += "<tr><td colspan='2' style='text-align:center'><button class='refertiInputBox' onclick='spedisciMail()'>SPEDISCI</button></td></tr>";
		html += "</table>"
		$('#mailReferto').html(html)
	}
	/*
	 * html Whatsapp referto
	 */
	htmlWhatsappReferto() {
		let self = this
		let scelteUtente = self.data.scelteUtente
		let donatore = getRefertiDonor(self.data.codiceFiscale)
		console.log('wp donatore', window.AVIS.donatori[ self.data.codiceFiscale])
		if (!donatore) throw new Error(`Donatore ${self.data.codiceFiscale} non trovato.`);
		let now = moment();
		let whatsappMessage = "Ciao " + capitalizeWords(donatore.nomeProprio || donatore.nome) + ".\n"
		const reportDate = new Date(scelteUtente.dataReferto + 'T12:00:00Z')
		let italianReportDate = new Intl.DateTimeFormat('it-IT', {
			weekday: 'long',
			day: 'numeric',
			month: 'long',
			year: 'numeric',
			timeZone: 'UTC'
		}).format(reportDate)
		italianReportDate = italianReportDate.charAt(0).toLocaleUpperCase('it-IT') + italianReportDate.slice(1)
		if (now.hours() >= 22 || now.hours() < 6) whatsappMessage += "Perdona l'orario in cui ti scrivo.\n\n"
		if (moment(scelteUtente.dataReferto).isBefore( moment().subtract(45, 'days') )) {
			whatsappMessage += "Ti scrivo perché abbiamo ricevuto (con un ritardo imperdonabile ma dipendente dai tempi dell'Ospedale di Vimercate) il referto di idoneità "
		} else {
			whatsappMessage += "Ti scrivo perché abbiamo ricevuto il referto di idoneità "
		}
		whatsappMessage += "*" + scelteUtente.tipoReferto + "* di _" + italianReportDate + "_ presso l'_" + scelteUtente.strutturaReferto + "_ e che ti ho spedito via mail all'indirizzo " + donatore.eMail + ".\n\n"
		
		whatsappMessage += "Questo referto accompagna l'esito dello stesso prelievo che hai invece trovato sul tuo Fascicolo Sanitario Elettronico di Regione Lombardia.\n\n"
		whatsappMessage += "Essendo un documento _RISERVATO E CONFIDENZIALE_ questa e' la chiave con cui puoi aprirlo: *" + self.data.passwordUser + "*\n\n"
		
		if (scelteUtente.idoneitaReferto == 'Sospensione temporanea') {
			whatsappMessage += "Nel referto e' indicata una *" + scelteUtente.idoneitaReferto + "* dalle donazioni.\n" 
			whatsappMessage += "Se avessi bisogno di chiarimenti sanitari, il mio suggerimento e' quello di condividere il referto con il tuo medico di base e chiedere il mio supporto per un appuntamento per il prelievo di riammissione alle donazioni.\n" 
		} else if (scelteUtente.idoneitaReferto == 'Sospensione definitiva') {
			whatsappMessage += "Nel referto e' indicata una *" + scelteUtente.idoneitaReferto + " dalle donazioni.\n"
			whatsappMessage += "Se avessi bisogno di chiarimenti sanitari, il mio suggerimento rimento e' quello di condividere il referto con il tuo medico di base.\n\n" 
		} else {
			whatsappMessage += "Nel referto e' indicata l'idoneita' alle *" + scelteUtente.idoneitaReferto + "*, ti invito pertanto (e naturalmente se non l'hai già fatto) a pianificare la prossima donazione tramite i canali che trovi sul nostro portale www.avisornago.it/dove-donare/ oppure di chiedere il mio supporto se pensi che possa esserti utile.\n\n"
		}
		whatsappMessage += "Grazie e a presto.\n\n"
		whatsappMessage += "Stefano.\nAVIS " + refertiConfig.avis
		if (scelteUtente.notaSanitaria != "") whatsappMessage += "\n\n_PS: Il referto spedito contiene una nota sanitaria che ti invito a verificare._"
		let html = "<table id='whatsappForm' style='font-family:OpenSans; font-size:12px; width:100%;'>"
		html += "<tr><td style='width:75px;'>Telefono:</td><td style='width:550px;' name='whatsappRefertoTelefono' contenteditable='true'>" + donatore.telefonoCellulare + "</td></tr>";
		html += "<tr><td style='width:75px;'>Messaggio:</td><td style='width:550px; white-space: pre-line;' name='whatsappRefertoMessaggio' contenteditable='true'>" + whatsappMessage + "</td></tr>";
		html += "<tr><td colspan='2' style='text-align:center'><button class='refertiInputBox' onclick='spedisciWhatsapp()'>SPEDISCI</button></td></tr>";
		html += "</table>"
		$('#whatsappReferto').html(html)
	}
}
function spedisciMail() {
	const attachmentPath = $('#mailForm').find('td[name=mailRefertoAllegato]').text().trim();
	const normalizedAttachmentPath = attachmentPath.replace(/[\\/]/g, '\\');
	const absoluteAttachmentPath = /^[A-Za-z]:\\|^\\\\/.test(normalizedAttachmentPath)
		? normalizedAttachmentPath
		: String(refertiConfig.root).replace(/[\\/]+$/, '').replace(/\//g, '\\')
			+ '\\' + normalizedAttachmentPath.replace(/^\\+/, '');
	navigator.clipboard.writeText(absoluteAttachmentPath).catch(error => {
		console.error('Impossibile copiare il percorso del PDF:', error);
	});
	let emailPopup = window.open(
		"https://outlook.office.com/mail/deeplink/compose?to=" + encodeURIComponent($('#mailForm').find('td[name=mailRefertoTo]').text()) +
		"&subject=" + encodeURIComponent( $('#mailForm').find('td[name=mailRefertoSoggetto]').text() ) +
		"&body=" + encodeURIComponent( $('#mailForm').find('td[name=mailRefertoMessaggio]').html() ).replaceAll('<br>','%0A'),
		"eMailPopup",
	)
}
function spedisciWhatsapp() {
	let url = "https://web.whatsapp.com/send/?phone=39" + $('#whatsappForm').find('td[name=whatsappRefertoTelefono]').text() +
		"&text=" + encodeURIComponent( $('#whatsappForm').find('td[name=whatsappRefertoMessaggio]').text() ) +
		"&type=phone_number&app_absent=1"
	let whatsappPopup = window.open(url, "whatsappPopup")
}
</script>