function detectStruttura(inputString) {
	if (inputString.search(/CENTRO AVIS V\. FORMENTANO/) >= 0) 			return("CVF LIMBIATE")
	else if (inputString.search(/A\.O\. SAN GERARDO DI MONZA/) >= 0)	return("OSPEDALE MONZA")
	else if (inputString.search(/OSPEDALE VIMERCATE/) >= 0)				return("OSPEDALE VIMERCATE")
	else if (inputString.search(/UDR IL GLOBO - BUSNAGO/) >= 0)			return("UDR BUSNAGO");
	else if (inputString.search(/UDR GORGONZOLA/) >= 0)					return("UDR GORGONZOLA")
	else if (record['Cognome'] == "") {
		alert("Struttura non riconosciuta: " + inputString)
	}
}