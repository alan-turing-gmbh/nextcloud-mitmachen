<?php

declare(strict_types=1);

namespace OCA\Mitmachen\Controller;

use OCA\Mitmachen\AppInfo\Application;
use OCA\Mitmachen\Service\Organisation;
use OCP\App\IAppManager;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http\Attribute\NoCSRFRequired;
use OCP\AppFramework\Http\Attribute\PublicPage;
use OCP\AppFramework\Http\TemplateResponse;
use OCP\IRequest;
use OCP\IURLGenerator;

/**
 * Die öffentlichen Seiten „Mitmachen“ für alle, ohne Konto: Startseite,
 * Kalender, Veranstaltung, Zusagen und „Meine Zusage“. Jede Adresse liefert
 * dieselbe Seite aus; was sie zeigt, entscheidet die Oberfläche (React) im
 * Browser. Ohne Kopfzeile der Nextcloud, im Aussehen der Mitmach-App.
 */
class OeffentlichController extends Controller {
	private const ASSETS = 'oeffentlich';

	public function __construct(
		IRequest $request,
		private IURLGenerator $urls,
		private IAppManager $apps,
		private Organisation $organisation,
	) {
		parent::__construct(Application::APP_ID, $request);
	}

	#[PublicPage]
	#[NoCSRFRequired]
	public function start(): TemplateResponse {
		return $this->shell();
	}

	#[PublicPage]
	#[NoCSRFRequired]
	public function kalender(): TemplateResponse {
		return $this->shell();
	}

	#[PublicPage]
	#[NoCSRFRequired]
	public function veranstaltung(string $slug): TemplateResponse {
		return $this->shell();
	}

	#[PublicPage]
	#[NoCSRFRequired]
	public function zusagen(string $slug, int $itemId): TemplateResponse {
		return $this->shell();
	}

	/** Ziel des Links in jeder E-Mail an Zusagende */
	#[PublicPage]
	#[NoCSRFRequired]
	public function zusage(string $token): TemplateResponse {
		$response = $this->shell();
		$response->addHeader('Cache-Control', 'no-store');
		return $response;
	}

	private function shell(): TemplateResponse {
		$dir = $this->apps->getAppPath(Application::APP_ID) . '/' . self::ASSETS;
		$asset = function (string $file) use ($dir): string {
			$version = @filemtime($dir . '/' . $file) ?: 0;
			return $this->urls->linkTo(Application::APP_ID, self::ASSETS . '/' . $file) . '?v=' . $version;
		};
		$built = is_file($dir . '/mitmachen.js');

		$response = new TemplateResponse(Application::APP_ID, 'oeffentlich', [
			'built' => $built,
			'js' => $built ? $asset('mitmachen.js') : '',
			'css' => $built ? $asset('mitmachen.css') : '',
			'icon' => $this->urls->imagePath(Application::APP_ID, 'favicon.svg'),
			'name' => $this->organisation->name(),
			'colour' => $this->organisation->colour(),
			'colourHover' => Organisation::darker($this->organisation->colour()),
		], TemplateResponse::RENDER_AS_BLANK);
		$response->addHeader('X-Robots-Tag', 'noindex, nofollow');
		return $response;
	}
}
