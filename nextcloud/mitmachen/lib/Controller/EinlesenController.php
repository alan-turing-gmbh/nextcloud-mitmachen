<?php

declare(strict_types=1);

namespace OCA\Mitmachen\Controller;

use OCA\Mitmachen\AppInfo\Application;
use OCA\Mitmachen\Service\Bericht;
use OCA\Mitmachen\Service\Einlesen;
use OCA\Mitmachen\Service\RosterImport;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http\TemplateResponse;
use OCP\IL10N;
use OCP\IRequest;
use OCP\IURLGenerator;
use OCP\Util;

/**
 * Dateien hochladen und einlesen unter Verwaltung → Mitmachen: Dienstplan-Tabelle,
 * Termine und die Übernahme aus der bisherigen Mitmach-App. Nur für Administratoren
 * (die Voreinstellung jedes Controllers ohne #[NoAdminRequired]). Die Datei wird nur
 * gelesen, nicht aufbewahrt. Der Bericht kommt gleich als Antwort auf das Hochladen.
 * Nach einer fehlerfreien Probe enthält er den gelesenen Text in einem verborgenen Feld
 * („inhalt“, Base64, damit der Browser die Zeilenenden nicht ändert), damit „Jetzt
 * einlesen“ ohne erneutes Auswählen der Datei geht.
 */
class EinlesenController extends Controller {
	public const MAX_BYTES = 5 * 1024 * 1024;

	public function __construct(
		IRequest $request,
		private Einlesen $einlesen,
		private IURLGenerator $urls,
		private IL10N $l,
	) {
		parent::__construct(Application::APP_ID, $request);
	}

	public function dienstplan(string $modus = 'probe', string $jahr = '', string $ersetzen = '', string $leer = RosterImport::EMPTY_OPEN, string $inhalt = ''): TemplateResponse {
		$text = $this->datei($inhalt, $fehler);
		$year = trim($jahr) === '' ? null : (int)$jahr;
		$bericht = $fehler ?? $this->einlesen->dienstplan((string)$text, $year, $ersetzen !== '', $leer, [], $this->probe($modus));
		return $this->bericht($this->l->t('Duty roster table'), 'dienstplan', $modus, $bericht, $text,
			['jahr' => trim($jahr), 'ersetzen' => $ersetzen !== '' ? '1' : '', 'leer' => $leer]);
	}

	public function termine(string $modus = 'probe', string $inhalt = ''): TemplateResponse {
		$text = $this->datei($inhalt, $fehler);
		$bericht = $fehler ?? $this->einlesen->termine((string)$text, $this->probe($modus));
		return $this->bericht($this->l->t('Events (JSON)'), 'termine', $modus, $bericht, $text);
	}

	public function alt(string $modus = 'probe', string $inhalt = ''): TemplateResponse {
		$text = $this->datei($inhalt, $fehler);
		$bericht = $fehler ?? $this->einlesen->alt((string)$text, $this->probe($modus));
		return $this->bericht($this->l->t('Take over from the previous Mitmach app'), 'alt', $modus, $bericht, $text);
	}

	/** Alles außer ausdrücklich „einlesen“ ist eine Probe */
	private function probe(string $modus): bool {
		return $modus !== 'einlesen';
	}

	/**
	 * Inhalt der hochgeladenen Datei oder, nach einer Probe, des verborgenen Feldes;
	 * bei einem Problem null und in $bericht der Grund
	 */
	private function datei(string $inhalt, ?Bericht &$bericht): ?string {
		$bericht = null;
		$file = $this->request->getUploadedFile('datei');
		$ohneDatei = !is_array($file) || ($file['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE;
		if ($ohneDatei && $inhalt !== '') {
			$inhalt = (string)base64_decode($inhalt, true);
			$fehler = $inhalt === '' ? $this->l->t('Please choose a file.') : (strlen($inhalt) > self::MAX_BYTES ? $this->l->t('The file is too large (at most 5 MB).')
				: (mb_check_encoding($inhalt, 'UTF-8') ? null : $this->l->t('The file is not saved as UTF-8 text.')));
			if ($fehler !== null) {
				$bericht = new Bericht();
				$bericht->fehler($fehler);
				return null;
			}
			return $inhalt;
		}
		$fehler = null;
		if (!is_array($file) || ($file['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE || ($file['size'] ?? 0) === 0) {
			$fehler = $this->l->t('Please choose a file.');
		} elseif (($file['error'] ?? 0) === UPLOAD_ERR_INI_SIZE || ($file['error'] ?? 0) === UPLOAD_ERR_FORM_SIZE || ($file['size'] ?? 0) > self::MAX_BYTES) {
			$fehler = $this->l->t('The file is too large (at most 5 MB).');
		} elseif (($file['error'] ?? 0) !== UPLOAD_ERR_OK || !is_uploaded_file((string)($file['tmp_name'] ?? ''))) {
			$fehler = $this->l->t('The file could not be uploaded. Please try again.');
		}
		$text = $fehler === null ? @file_get_contents((string)$file['tmp_name']) : false;
		if ($fehler === null && ($text === false || !mb_check_encoding($text, 'UTF-8'))) {
			$fehler = $this->l->t('The file is not saved as UTF-8 text.');
		}
		if ($fehler !== null) {
			$bericht = new Bericht();
			$bericht->fehler($fehler);
			return null;
		}
		// Byte-Reihenfolge-Marke am Anfang, wie sie manche Programme schreiben
		return str_starts_with((string)$text, "\u{FEFF}") ? substr((string)$text, 3) : (string)$text;
	}

	/** @param array<string, string> $optionen werden für „Jetzt einlesen“ unverändert mitgeschickt */
	private function bericht(string $titel, string $ziel, string $modus, Bericht $bericht, ?string $text, array $optionen = []): TemplateResponse {
		Util::addStyle(Application::APP_ID, 'admin');
		$weiter = $this->probe($modus) && $bericht->ok() && $text !== null;
		return new TemplateResponse(Application::APP_ID, 'einlesen-bericht', [
			'titel' => $titel,
			'probe' => $this->probe($modus),
			'ok' => $bericht->ok(),
			'zeilen' => $bericht->zeilen(),
			'weiter' => $weiter ? $this->urls->linkToRoute(Application::APP_ID . '.einlesen.' . $ziel) : null,
			'inhalt' => $weiter ? base64_encode((string)$text) : '',
			'optionen' => $optionen,
			'zurueck' => $this->urls->linkToRoute('settings.AdminSettings.index', ['section' => Application::APP_ID]) . '#mitmachen-einlesen',
		]);
	}
}
