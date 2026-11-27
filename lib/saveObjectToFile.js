function saveObjectToFile(obj, filename = "output", mimeType = "text/plain;charset=utf-8") {
	obj = JSON.stringify(obj)
	const blob = new Blob([obj], { type: mimeType });
	const url = URL.createObjectURL(blob);

	const link = document.createElement("a");
	link.href = url;
	link.download = filename + ".json";
	document.body.appendChild(link);
	link.click();

	document.body.removeChild(link);
	URL.revokeObjectURL(url);
}