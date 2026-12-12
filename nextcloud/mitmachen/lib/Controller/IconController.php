<?php

declare(strict_types=1);

namespace OCA\Mitmachen\Controller;

use OCA\Mitmachen\AppInfo\Application;
use OCA\Mitmachen\Service\DateIcon;
use OCA\Mitmachen\Service\Formatter;
use OCA\Mitmachen\Service\Organisation;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\Attribute\NoCSRFRequired;
use OCP\AppFramework\Http\DataDisplayResponse;
use OCP\IL10N;
use OCP\IRequest;

/** Kalenderblätter für die Einträge im Dashboard */
class IconController extends Controller {
	public function __construct(
		IRequest $request,
		private IL10N $l,
		private Organisation $organisation,
	) {
		parent::__construct(Application::APP_ID, $request);
	}

	#[NoAdminRequired]
	#[NoCSRFRequired]
	public function date(string $variant, string $date): DataDisplayResponse {
		$day = \DateTimeImmutable::createFromFormat('!Y-m-d', $date, new \DateTimeZone(Formatter::TIMEZONE));
		if ($day === false || $day->format('Y-m-d') !== $date) {
			return new DataDisplayResponse('', Http::STATUS_NOT_FOUND);
		}
		$locale = $this->l->getLocaleCode() ?: $this->l->getLanguageCode();
		$response = new DataDisplayResponse(DateIcon::svg($day, $variant, $locale, $this->organisation->colour()), Http::STATUS_OK, [
			'Content-Type' => 'image/svg+xml',
		]);
		$response->cacheFor(86400);
		return $response;
	}
}
