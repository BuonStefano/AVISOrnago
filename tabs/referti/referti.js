function getRefertiDonor(codiceFiscale) {
	const target = String(codiceFiscale || '').trim().toUpperCase();
	return (window.refertiDonatori || []).find(donor =>
		String(donor.codiceFiscale || '').trim().toUpperCase() === target
	) || null;
}

class Referto {
	data = {}
	constructor(data) {
		const element = document.getElementById('pdfCanvas' + data.pagina);
		if (typeof window.scrollToPdfPage === 'function') window.scrollToPdfPage(data.pagina);
		else if (element) element.scrollIntoView({ behavior: "smooth", block: "start" });
		$('#refertiPopup').dialog('open').parent().css("z-index", 9999)
		this.data = data
		this.data.passwordOwner = AVIS.data.configurazione['PDF.OWNER.PASSWORD']
		this.data.qpdfBin = AVIS.data.configurazione['QPDF.PATH']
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
			if (k == "recid" || k == "log" || k == "donazioniSangue" || k == "donazioniPlasma" || k == "statoAssociativo") {
				return(false);
			} else if (k == "tipoReferto") {
				html += "<tr><td style='width:100px; font-weight:bold; text-transform:uppercase;'>referto</td><td>" +
					"<input type='radio' name='tipoReferto' value='Donazione di SANGUE' />Donazione di Sangue&nbsp;&nbsp;&nbsp;" +
					"<input type='radio' name='tipoReferto' value='Donazione di PLASMA' />Donazione di Plasma&nbsp;&nbsp;&nbsp;<br />" +
					"<input type='radio' name='tipoReferto' value='Visita di Idoneita' />Visita di idoneit&agrave;&nbsp;&nbsp;&nbsp;" +
					"<input type='radio' name='tipoReferto' value='Visita di Controllo' />Visita di controllo&nbsp;&nbsp;&nbsp;" +
					"<input type='radio' name='tipoReferto' value='Accertamenti' />Accertamenti&nbsp;&nbsp;&nbsp;" +
				"</td></tr>"
			} else if (k == "strutturaReferto") {
				html += "<tr><td style='width:100px; font-weight:bold; text-transform:uppercase;'>struttura</td><td>" +
						"<input type='radio' name='strutturaReferto' value='Ospedale di Vimercate' />Ospedale di Vimercate&nbsp;&nbsp;&nbsp;" +
						"<input type='radio' name='strutturaReferto' value='UdR di Busnago' />UdR di Busnago&nbsp;&nbsp;&nbsp;" +
						"<input type='radio' name='strutturaReferto' value='CVF di Limbiate' />CVF di Limbiate&nbsp;&nbsp;&nbsp;" +
					"</td></tr>"
			} else if (k == "dataReferto") {
				html += "<tr><td style='width:100px; font-weight:bold; text-transform:uppercase;'>data</td><td>" +
					"<input type='date' name='" + k + "' name='dataReferto' value='" + self.data[k] + "' />" +
				"</td></tr>"
			} else {
				html += "<tr><td style='width:100px; font-weight:bold; text-transform:uppercase;'>" + k + "</td><td>" + self.data[k] + "</td></tr>"
			}
		})
		html += "<tr><td colspan='2'><hr/></td><td>"
		html += "<tr><td style='width:100px; font-weight:bold; text-transform:uppercase; color:red;'>Stato Associativo</td><td style='color:red;'>" + self.data.statoAssociativo + "</td></tr>"
		html += "<tr><td style='width:100px; font-weight:bold; text-transform:uppercase; color:red;'>Donazioni di SANGUE</td><td style='color:red;'>" + (self.data.donazioniSangue ? self.data.donazioniSangue : 0) + "</td></tr>"
		html += "<tr><td style='width:100px; font-weight:bold; text-transform:uppercase; color:red;'>Donazioni di PLASMA</td><td style='color:red;'>" + (self.data.donazioniPlasma ? self.data.donazioniPlasma : 0) + "</td></tr>"
		html += "<tr><td colspan='2'><hr/></td><td>"
		html += "<tr><td style='width:100px; font-weight:bold; text-transform:uppercase;'>Idoneit&agrave;</td><td>" +
				"<input type='radio' name='idoneitaReferto' value='Donazioni di SANGUE' />Sangue&nbsp;&nbsp;&nbsp;" +
				"<input type='radio' name='idoneitaReferto' value='Donazioni di PLASMA' />Plasma&nbsp;&nbsp;&nbsp;" +
				"<input type='radio' name='idoneitaReferto' value='Donazioni di SANGUE e PLASMA' />Sangue & Plasma&nbsp;&nbsp;&nbsp;" +
			"</td></tr>"
		html += "<tr><td style='width:100px; font-weight:bold; text-transform:uppercase;'>Sospensione</td><td>" +
				"<input type='radio' name='idoneitaReferto' value='Sospensione TEMPORANEA' />Temporanea&nbsp;&nbsp;&nbsp;" +
				"<input type='radio' name='idoneitaReferto' value='Sospensione DEFINITIVA' />Definitiva&nbsp;&nbsp;&nbsp;" +
			"</td></tr>";
		html += "<tr><td style='width:100px; font-weight:bold; text-transform:uppercase;'>" + 
			"Nota sanitaria</td><td><input type='text' name='notaSanitariaReferto' /></td>" +
		"</tr>"
		html += "<tr><td style='width:100px; font-weight:bold; text-transform:uppercase;'></td>" + 
			"<td name='validazione' style='color:red'></td>" +
		"</tr>"
		html += "<tr><td style='width:100px; font-weight:bold; text-transform:uppercase;'>" + 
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
		salvaPagina(self.data.pagina)
		let scelteUtente = self.data.scelteUtente
		let donatore = getRefertiDonor(self.data.codiceFiscale)
		if (!donatore) throw new Error(`Donatore ${self.data.codiceFiscale} non trovato.`);
		let soggetto = "[ RISERVATA & PERSONALE ] Referto di idoneit&agrave; " + 
			"della " + scelteUtente.tipoReferto + " " +
			"del " + moment(scelteUtente.dataReferto, "YYYY-MM-DD").format("DD/MM/YYYY")
			
		let messaggio = "Gentile " + ucfirst(donatore.nome) + ",\n"
		messaggio += "ti mandiamo in allegato il referto della " + scelteUtente.tipoReferto + " di " + moment(scelteUtente.dataReferto, "YYYY-MM-DD").format("dddd LL") + " presso l'" + scelteUtente.strutturaReferto + ".\n\n"
		messaggio += "Trattandosi di un documento RISERVATO e CONFIDENZIALE l'allegato e' protetto da password che ti invieremo via whatsapp (o SMS, se indisponibile).\n"
		messaggio += "Il documento accompagna l'esito del prelievo che ti e' stato caricato sul Fascicolo Sanitario Elettronico di Regione Lombardia.\n\n"
		if (scelteUtente.idoneitaReferto == "Sospensione definitiva") {
			messaggio += "Purtroppo nella comunicazione allegata e' riportata la tua **SOSPENSIONE DEFINITIVA** dalle donazioni e ci dispiace molto che tu non possa"
			messaggio += " " + (donatore.statoAssociativo.match(/ASPIRANTE/) ? " diventare" : " piu' essere")
			messaggio += " " + (donatore.sesso == "F" ? "una donatrice" : "un donatore") + " di AVIS " + AVIS.data.configurazione['AVIS'] + ".\n\n"
			messaggio += "A noi non resta che ringraziarti per il tempo che hai dedicato alla nostra associazione e ti auguriamo ogni bene.\n\n"
		}
		messaggio += "Cordiali saluti,\n"
		messaggio += "AVIS " + AVIS.data.configurazione['AVIS'] + "\n\n"
		messaggio += "Allegato: " + self.data.fileNameCrypt.split("\\").pop() + "\n"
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
		if (!donatore) throw new Error(`Donatore ${self.data.codiceFiscale} non trovato.`);
		let now = moment();
		let whatsappMessage = "Ciao " + ucfirst(donatore.nome) + ".\n"
		if (now.hours() >= 22 || now.hours() < 6) whatsappMessage += "Perdona l'orario in cui ti scrivo.\n\n"
		if (moment(scelteUtente.dataReferto).isBefore( moment().subtract(45, 'days') )) {
			whatsappMessage += "Ti scrivo perché abbiamo ricevuto (con un ritardo imperdonabile ma dipendente dai tempi dell'Ospedale di Vimercate) il referto di idoneità "
		} else {
			whatsappMessage += "Ti scrivo perché abbiamo ricevuto il referto di idoneità "
		}
		whatsappMessage += "*" + scelteUtente.tipoReferto + "* di _" + moment(scelteUtente.dataReferto).format("dddd LL") + "_ presso l'_" + scelteUtente.strutturaReferto + "_ e che ti ho spedito via mail all'indirizzo " + donatore.eMail + ".\n\n"
		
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
		whatsappMessage += "Stefano.\nAVIS " + AVIS.data.configurazione['AVIS']
		if (scelteUtente.notaSanitaria != "") whatsappMessage += "\n\n_PS: Il referto spedito contiene una nota sanitaria che ti invito a verificare._"
		let html = "<table id='whatsappForm' style='font-family:OpenSans; font-size:12px; width:100%;'>"
		html += "<tr><td style='width:75px;'>Telefono:</td><td style='width:550px;' name='whatsappRefertoTelefono' contenteditable='true'>" + donatore.telefonoCellulare + "</td></tr>";
		html += "<tr><td style='width:75px;'>Messaggio:</td><td style='width:550px; white-space: pre-line;' name='whatsappRefertoMessaggio' contenteditable='true'>" + whatsappMessage + "</td></tr>";
		html += "<tr><td colspan='2' style='text-align:center'><button class='refertiInputBox' onclick='spedisciWhatsapp()'>SPEDISCI</button></td></tr>";
		html += "</table>"
		$('#whatsappReferto').html(html)

		/*
		whatsappPopup = window.open(
			"https://web.whatsapp.com/send/?phone=39" + donatore.telefonoCellulare +
			"&text=" + encodeURIComponent(whatsappMessage) +
			"&type=phone_number&app_absent=1",
			"whatsappPopup",
			"width=" + ($(window).width() - 50) + ", height=" + ($(window).height() - 50)
		)
		*/
	}
}
function spedisciMail() {
	navigator.clipboard.writeText($('#mailForm').find('td[name=mailRefertoAllegato]').text())
	let emailPopup = window.open(
		"https://outlook.office.com/mail/deeplink/compose?to=" + $('#mailForm').find('td[name=mailRefertoTo]').text() + 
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