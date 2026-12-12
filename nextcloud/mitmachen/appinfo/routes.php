<?php

declare(strict_types=1);

$id = ['id' => '\d+'];
$token = ['token' => '[A-Za-z0-9]{20,64}'];
$slug = ['slug' => '[A-Za-z0-9-]{1,60}'];
$signupToken = ['token' => '[A-Za-z0-9_-]{16,64}'];

return [
	'routes' => [
		// Verwaltung → Mitmachen
		['name' => 'settings#saveGeneral', 'url' => '/settings/allgemein', 'verb' => 'POST'],
		['name' => 'settings#savePlanner', 'url' => '/settings/dienstplan', 'verb' => 'POST'],
		['name' => 'settings#saveTeam', 'url' => '/settings/team', 'verb' => 'POST'],
		['name' => 'einlesen#dienstplan', 'url' => '/settings/einlesen/dienstplan', 'verb' => 'POST'],
		['name' => 'einlesen#termine', 'url' => '/settings/einlesen/termine', 'verb' => 'POST'],
		['name' => 'einlesen#alt', 'url' => '/settings/einlesen/alt', 'verb' => 'POST'],
		[
			'name' => 'icon#date',
			'url' => '/icon/{variant}/{date}',
			'verb' => 'GET',
			'requirements' => ['variant' => 'termin|offen', 'date' => '\d{4}-\d{2}-\d{2}'],
		],

		// Öffentliche Seiten „Mitmachen“, ohne Konto (Oberfläche im Browser)
		['name' => 'oeffentlich#start', 'url' => '/', 'verb' => 'GET'],
		['name' => 'oeffentlich#kalender', 'url' => '/kalender', 'verb' => 'GET'],
		['name' => 'oeffentlich#veranstaltung', 'url' => '/v/{slug}', 'verb' => 'GET', 'requirements' => $slug],
		['name' => 'oeffentlich#zusagen', 'url' => '/v/{slug}/p/{itemId}', 'verb' => 'GET', 'requirements' => $slug + ['itemId' => '\\d+']],
		['name' => 'oeffentlich#zusage', 'url' => '/z/{token}', 'verb' => 'GET', 'requirements' => $signupToken],

		// Schnittstelle der öffentlichen Seiten
		['name' => 'api#events', 'url' => '/api/events', 'verb' => 'GET'],
		['name' => 'api#calendar', 'url' => '/api/calendar', 'verb' => 'GET'],
		['name' => 'api#event', 'url' => '/api/events/{slug}', 'verb' => 'GET', 'requirements' => $slug],
		['name' => 'api#signup', 'url' => '/api/items/{itemId}/signups', 'verb' => 'POST', 'requirements' => ['itemId' => '\\d+']],
		['name' => 'api#ownSignup', 'url' => '/api/signups/{token}', 'verb' => 'GET', 'requirements' => $signupToken],
		['name' => 'api#cancel', 'url' => '/api/signups/{token}', 'verb' => 'DELETE', 'requirements' => $signupToken],
		['name' => 'api#forgetContact', 'url' => '/api/signups/{token}/forget-contact', 'verb' => 'POST', 'requirements' => $signupToken],

		// Team-Bereich der Mitmach-App
		['name' => 'team#index', 'url' => '/team', 'verb' => 'GET'],
		['name' => 'team#event', 'url' => '/team/v/{id}', 'verb' => 'GET', 'requirements' => $id],
		['name' => 'team#ask', 'url' => '/team/v/{id}/anfragen', 'verb' => 'POST', 'requirements' => $id],
		['name' => 'team#unask', 'url' => '/team/anfrage/{id}/entfernen', 'verb' => 'POST', 'requirements' => $id],
		['name' => 'team#enter', 'url' => '/team/posten/{id}/eintragen', 'verb' => 'POST', 'requirements' => $id],
		['name' => 'team#cancel', 'url' => '/team/zusage/{id}/zuruecknehmen', 'verb' => 'POST', 'requirements' => $id],

		// Team-Bereich: Veranstaltungen und Posten pflegen
		['name' => 'team_edit#newEvent', 'url' => '/team/neu', 'verb' => 'GET'],
		['name' => 'team_edit#createEvent', 'url' => '/team/neu', 'verb' => 'POST'],
		['name' => 'team_edit#editEvent', 'url' => '/team/v/{id}/bearbeiten', 'verb' => 'GET', 'requirements' => $id],
		['name' => 'team_edit#updateEvent', 'url' => '/team/v/{id}/bearbeiten', 'verb' => 'POST', 'requirements' => $id],
		['name' => 'team_edit#deleteEvent', 'url' => '/team/v/{id}/loeschen', 'verb' => 'POST', 'requirements' => $id],
		['name' => 'team_edit#copyForm', 'url' => '/team/v/{id}/kopieren', 'verb' => 'GET', 'requirements' => $id],
		['name' => 'team_edit#copy', 'url' => '/team/v/{id}/kopieren', 'verb' => 'POST', 'requirements' => $id],
		['name' => 'team_edit#newItem', 'url' => '/team/v/{id}/posten', 'verb' => 'GET', 'requirements' => $id],
		['name' => 'team_edit#createItem', 'url' => '/team/v/{id}/posten', 'verb' => 'POST', 'requirements' => $id],
		['name' => 'team_edit#editItem', 'url' => '/team/posten/{id}', 'verb' => 'GET', 'requirements' => $id],
		['name' => 'team_edit#updateItem', 'url' => '/team/posten/{id}', 'verb' => 'POST', 'requirements' => $id],
		['name' => 'team_edit#deleteItem', 'url' => '/team/posten/{id}/loeschen', 'verb' => 'POST', 'requirements' => $id],

		// Team-Bereich: zum Drucken
		['name' => 'team_print#aushang', 'url' => '/team/v/{id}/aushang', 'verb' => 'GET', 'requirements' => $id],
		['name' => 'team_print#liste', 'url' => '/team/v/{id}/liste', 'verb' => 'GET', 'requirements' => $id],

		// Anfragen an mich: zurückmelden, was ich übernehme ({id} ist die Veranstaltung)
		['name' => 'ask#index', 'url' => '/anfragen', 'verb' => 'GET'],
		['name' => 'ask#show', 'url' => '/anfragen/{id}', 'verb' => 'GET', 'requirements' => $id],
		['name' => 'ask#answer', 'url' => '/anfragen/{id}/antwort', 'verb' => 'POST', 'requirements' => $id],
		['name' => 'ask#take', 'url' => '/anfragen/{id}/uebernehmen', 'verb' => 'POST', 'requirements' => $id],
		['name' => 'ask#release', 'url' => '/anfragen/{id}/abgeben', 'verb' => 'POST', 'requirements' => $id],

		// Dienstplan: ansehen, übernehmen, abgeben
		['name' => 'plan#index', 'url' => '/dienstplan', 'verb' => 'GET'],
		['name' => 'plan#show', 'url' => '/termin/{id}', 'verb' => 'GET', 'requirements' => $id],
		['name' => 'plan#take', 'url' => '/termin/{id}/uebernehmen', 'verb' => 'POST', 'requirements' => $id],
		['name' => 'plan#release', 'url' => '/termin/{id}/abgeben', 'verb' => 'POST', 'requirements' => $id],

		// Dienstplan verwalten
		['name' => 'manage#newAppointment', 'url' => '/verwalten/termin', 'verb' => 'GET'],
		['name' => 'manage#createAppointment', 'url' => '/verwalten/termin', 'verb' => 'POST'],
		['name' => 'manage#editAppointment', 'url' => '/verwalten/termin/{id}', 'verb' => 'GET', 'requirements' => $id],
		['name' => 'manage#updateAppointment', 'url' => '/verwalten/termin/{id}', 'verb' => 'POST', 'requirements' => $id],
		['name' => 'manage#deleteAppointment', 'url' => '/verwalten/termin/{id}/loeschen', 'verb' => 'POST', 'requirements' => $id],
		['name' => 'manage#assign', 'url' => '/verwalten/termin/{id}/eintragen', 'verb' => 'POST', 'requirements' => $id],
		['name' => 'manage#needed', 'url' => '/verwalten/termin/{id}/bedarf', 'verb' => 'POST', 'requirements' => $id],
		['name' => 'manage#unassign', 'url' => '/verwalten/eintrag/{id}/entfernen', 'verb' => 'POST', 'requirements' => $id],
		['name' => 'manage#persons', 'url' => '/verwalten/personen', 'verb' => 'GET'],
		['name' => 'manage#createPerson', 'url' => '/verwalten/personen', 'verb' => 'POST'],
		['name' => 'manage#updatePerson', 'url' => '/verwalten/personen/{id}', 'verb' => 'POST', 'requirements' => $id],
		['name' => 'manage#renewLink', 'url' => '/verwalten/personen/{id}/link', 'verb' => 'POST', 'requirements' => $id],
		['name' => 'manage#linkAccount', 'url' => '/verwalten/personen/{id}/konto', 'verb' => 'POST', 'requirements' => $id],
		['name' => 'manage#deletePerson', 'url' => '/verwalten/personen/{id}/loeschen', 'verb' => 'POST', 'requirements' => $id],
		['name' => 'manage#duties', 'url' => '/verwalten/dienste', 'verb' => 'GET'],
		['name' => 'manage#createDuty', 'url' => '/verwalten/dienste', 'verb' => 'POST'],
		['name' => 'manage#updateDuty', 'url' => '/verwalten/dienste/{id}', 'verb' => 'POST', 'requirements' => $id],
		['name' => 'manage#deleteDuty', 'url' => '/verwalten/dienste/{id}/loeschen', 'verb' => 'POST', 'requirements' => $id],

		// Persönlicher Link für Personen ohne Konto
		['name' => 'link#show', 'url' => '/p/{token}', 'verb' => 'GET', 'requirements' => $token],
		['name' => 'link#take', 'url' => '/p/{token}/uebernehmen', 'verb' => 'POST', 'requirements' => $token],
		['name' => 'link#release', 'url' => '/p/{token}/abgeben', 'verb' => 'POST', 'requirements' => $token],
	],
];
