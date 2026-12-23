function formatDate(value, format = {day:'numeric', month:'numeric', year:'numeric' }) {
	if (!value) return "";
	const d = new Date(value);
	if (isNaN(d.getTime())) return value;
	if (format == "YYYY-MM-DD")					return(d.toLocaleDateString('sv-SE'))
	else if (format == "YYYY-MM-DD hh:mm:ss")	return(d.toLocaleDateString('sv-SE') + " " + d.toLocaleTimeString('sv-SE'))
	else 										return new Intl.DateTimeFormat('it-IT', format).format(d);
};
alasql.formatDate = formatDate;
alasql.fn.formatDate = formatDate;
alasql.fn.daysSince = function(value, endValue = new Date()) {
	if (!value) return "";
	const date = new Date(value);
	const endDate = new Date(endValue);
	if (isNaN(date.getTime()) || isNaN(endDate.getTime())) return "";

	const dateUtc = Date.UTC(date.getFullYear(), date.getMonth(), date.getDate());
	const endUtc = Date.UTC(endDate.getFullYear(), endDate.getMonth(), endDate.getDate());
	return Math.floor((endUtc - dateUtc) / 86400000);
};
alasql.query = function(sql) {	
	alasql.lastQuery = sql
	return(alasql(sql))
}