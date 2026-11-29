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
alasql.query = function(sql) {	
	alasql.lastQuery = sql
	return(alasql(sql))
}