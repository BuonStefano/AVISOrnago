function detectStruttura(inputString) {
	if (inputString.search(/CENTRO AVIS V\. FORMENTANO/) >= 0) 			return("CVF di LIMBIATE")
	else if (inputString.search(/A\.O\. SAN GERARDO DI MONZA/) >= 0)	return("OSPEDALE di MONZA")
	else if (inputString.search(/OSPEDALE VIMERCATE/) >= 0)				return("OSPEDALE di VIMERCATE")
	else if (inputString.search(/UDR IL GLOBO - BUSNAGO/) >= 0)			return("UdR di BUSNAGO");
	else if (inputString.search(/UDR BUSNAGO/) >= 0)					return("UdR di BUSNAGO");
	else if (inputString.search(/UDR GORGONZOLA/) >= 0)					return("UdR di GORGONZOLA")
	else {
		console.warn("Struttura non riconosciuta: ", inputString)
	}
}