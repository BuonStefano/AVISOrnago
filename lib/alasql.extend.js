alasql.fn.formatDate = function(value, format = {day:'numeric', month:'numeric', year:'numeric' }) {
	if (!value) return "";
	const d = new Date(value);
	if (isNaN(d.getTime())) return value;
	return new Intl.DateTimeFormat('it-IT', format).format(d);
};