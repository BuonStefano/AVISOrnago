function matchDonatore(rec, dataset) {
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

	function normalizeName(value) {
		if (value == null) return '';
		return String(value)
			.normalize('NFD')
			.replace(/[\u0300-\u036f]/g, '')
			.toUpperCase()
			.replace(/[^A-Z0-9]+/g, ' ')
			.trim()
			.replace(/\s+/g, ' ');
	}

	function normalizePhone(value) {
		if (value == null) return '';
		let phone = String(value).replace(/\D/g, '');
		if (phone.startsWith('0039') && phone.length > 10) {
			phone = phone.slice(4);
		} else if (phone.startsWith('39') && phone.length > 10) {
			phone = phone.slice(2);
		}
		return phone;
	}

	function normalizeEmail(value) {
		if (value == null) return '';
		return String(value).trim().toLowerCase();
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
	let cardNumber = null;
	if (rec['Tessera'])			cardNumber = normalize(rec['Tessera']);
	else if (rec['N° tessera']) cardNumber = normalize(rec['N° tessera']);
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

	let name = null
	if (rec['Cognome/Nome'])				name = normalizeName(rec['Cognome/Nome'])
	else if (rec['Cognome'] && rec['Nome']) name = normalizeName(`${rec['Cognome'] || ''} ${rec['Nome'] || ''}`)
	const birthDate = dateKey(rec['Data Nascita']);
	let nameMatches = [];
	if (name) {
		function findNameMatches(allowAdditionalNames) {
			return records.filter(function(donor) {
				const fullName = normalizeName(`${donor['Cognome'] || ''} ${donor['Nome'] || ''}`);
				const reverseName = normalizeName(`${donor['Nome'] || ''} ${donor['Cognome'] || ''}`);
				const isExact = name === fullName || name === reverseName;
				const hasAdditionalNames = fullName.startsWith(`${name} `) || reverseName.startsWith(`${name} `);
				if (allowAdditionalNames ? !hasAdditionalNames : !isExact) return false;
				return !birthDate || dateKey(donor['Data nascita']) === birthDate;
			});
		}

		nameMatches = findNameMatches(false);
		if (nameMatches.length === 0) {
			nameMatches = findNameMatches(true);
		}
	}

	if (nameMatches.length === 1) {
		return nameMatches[0]['Codice fiscale'] || null;
	}

	const phone = normalizePhone(rec['Portatile']);
	const email = normalizeEmail(rec['Email'] || rec['EMail']);
	const contactMatches = [];

	if (phone) {
		contactMatches.push(records.filter(function(donor) {
			return normalizePhone(donor['Telefono portatile']) === phone;
		}));
	}
	if (email) {
		contactMatches.push(records.filter(function(donor) {
			return normalizeEmail(donor['EMail'] || donor['Email']) === email;
		}));
	}

	const matchingContacts = contactMatches.filter(function(matches) {
		return matches.length > 0;
	});
	if (matchingContacts.length === 0) return null;

	const matchingDonors = matchingContacts.reduce(function(matches, nextMatches) {
		return matches.filter(function(donor) {
			return nextMatches.includes(donor);
		});
	});
	if (matchingDonors.length !== 1) return null;
	return matchingDonors[0]['Codice fiscale'] || null;
}