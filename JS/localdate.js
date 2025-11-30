function showLocalDate(selector) {
	const now = new Date();
	const day = String(now.getDate()).padStart(2,'0');
	//const monthNames = ["Jan.","Fév.","Mar.","Avr.","Mai","Juin","Juil.","Aoû.","Sep.","Oct.","Nov.","Déc."];
	const monthNames = ["Jan.","Feb.","Mar.","Apr.","May","Jun.","Jul.","Aug.","Sep.","Oct.","Nov.","Dec."];
	const month = monthNames[now.getMonth()];
	const year = now.getFullYear();
	const hours = String(now.getHours()).padStart(2,'0');
	const minutes = String(now.getMinutes()).padStart(2,'0');
	const formatted = `${day} ${month} ${year}, ${hours}:${minutes}`;
	
	document.querySelectorAll(selector).forEach(el => {
		el.textContent = formatted;
	});
}
