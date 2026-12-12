// Druckseiten des Team-Bereichs: Der Knopf „Drucken“ öffnet den Druckdialog.
document.addEventListener('DOMContentLoaded', function () {
	document.querySelectorAll('[data-drucken]').forEach(function (knopf) {
		knopf.hidden = false
		knopf.addEventListener('click', function () { window.print() })
	})
})
