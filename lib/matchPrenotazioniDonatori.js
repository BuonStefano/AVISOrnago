function trovaCodiceFiscaleDonatore(rec, dataset) {
	if (!rec || typeof rec !== 'object') {
		throw new TypeError('La prenotazione deve essere un oggetto.');
	}
	if (!dataset || typeof dataset !== 'object') {
		throw new TypeError('Il dataset deve essere un oggetto.');
	}

	const donatori = dataset['donatori'] || dataset['donatori.anagrafica'];
	if (!donatori || typeof donatori !== 'object') {
		throw new TypeError('Il dataset non contiene i record dei donatori.');
	}
	const records = Array.isArray(donatori) ? donatori : Object.values(donatori);

	function normalize(value) {
		if (value == null) return '';
		return String(value)
			.normalize('NFD')
			.replace(/[\u0300-\u036f]/g, '')
			.toUpperCase()
			.replace(/[^A-Z0-9]/g, '');
	}

	function dateKey(value) {
		if (value && typeof value.getTime === 'function' && !Number.isNaN(value.getTime())) {
			return [
				value.getFullYear(),
				String(value.getMonth() + 1).padStart(2, '0'),
				String(value.getDate()).padStart(2, '0')
			].join('-');
		}
		if (typeof value !== 'string' || value.trim() === '') return '';

		const isoDate = value.match(/^(\d{4})-(\d{2})-(\d{2})/);
		if (isoDate) return `${isoDate[1]}-${isoDate[2]}-${isoDate[3]}`;

		const parsed = new Date(value);
		return Number.isNaN(parsed.getTime()) ? '' : dateKey(parsed);
	}

	const fiscalCode = normalize(rec['Codice fiscale']);
	const cardNumber = normalize(rec['Tessera']);
	const byFiscalCode = fiscalCode
		? records.filter(function(donor) {
			return normalize(donor['Codice fiscale']) === fiscalCode;
		})
		: [];
	const byCardNumber = cardNumber
		? records.filter(function(donor) {
			return normalize(donor['Tessera']) === cardNumber;
		})
		: [];
	const fiscalCodeDonor = byFiscalCode.length === 1 ? byFiscalCode[0] : null;
	const cardNumberDonor = byCardNumber.length === 1 ? byCardNumber[0] : null;

	if (fiscalCodeDonor && cardNumberDonor && fiscalCodeDonor !== cardNumberDonor) {
		return null;
	}
	if (fiscalCodeDonor || cardNumberDonor) {
		const donor = fiscalCodeDonor || cardNumberDonor;
		return donor['Codice fiscale'] || null;
	}

	const name = normalize(rec['Cognome/Nome']);
	if (!name) return null;

	const birthDate = dateKey(rec['Data Nascita']);
	const nameMatches = records.filter(function(donor) {
		const fullName = normalize(`${donor['Cognome'] || ''} ${donor['Nome'] || ''}`);
		const reverseName = normalize(`${donor['Nome'] || ''} ${donor['Cognome'] || ''}`);
		if (name !== fullName && name !== reverseName) return false;
		return !birthDate || dateKey(donor['Data nascita']) === birthDate;
	});

	if (nameMatches.length !== 1) return null;
	return nameMatches[0]['Codice fiscale'] || null;
}