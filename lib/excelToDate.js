function excelToDate(serial, useUTC = false) {
	if (serial == "") return(false)
	if (typeof serial !== "number" || Number.isNaN(serial)) {
		throw new TypeError("Il valore seriale deve essere un numero valido.");
	}
	const MS_PER_DAY = 86_400_000;
	const utcMilliseconds = Math.round((serial - 25569) * MS_PER_DAY);
	const date = new Date(utcMilliseconds);
	if (useUTC) {
		return date;
	}
	return new Date(
		date.getUTCFullYear(),
		date.getUTCMonth(),
		date.getUTCDate(),
		date.getUTCHours(),
		date.getUTCMinutes(),
		date.getUTCSeconds(),
		date.getUTCMilliseconds()
	);
}