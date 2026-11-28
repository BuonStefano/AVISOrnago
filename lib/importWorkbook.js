function importWorkbook(workbook) {
	const sheetName = workbook.SheetNames[0];
	if (!sheetName) throw new Error('Il file Excel non contiene fogli.');

	const result = XLSX.utils.sheet_to_json(workbook.Sheets[sheetName], {
		defval: ''
	});
	const data = detectDataset(result);
	if (data.type != null) dataSet.write(data);
	return data;
}