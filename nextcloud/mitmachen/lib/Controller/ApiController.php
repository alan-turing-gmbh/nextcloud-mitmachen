<?php

declare(strict_types=1);

namespace OCA\Mitmachen\Controller;

use OCA\Mitmachen\AppInfo\Application;
use OCA\Mitmachen\Service\EventService;
use OCA\Mitmachen\Service\InvalidInput;
use OCA\Mitmachen\Service\PublicJson;
use OCA\Mitmachen\Service\SignupException;
use OCA\Mitmachen\Service\SignupService;
use OCA\Mitmachen\Service\Zeit;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\AnonRateLimit;
use OCP\AppFramework\Http\Attribute\BruteForceProtection;
use OCP\AppFramework\Http\Attribute\NoCSRFRequired;
use OCP\AppFramework\Http\Attribute\PublicPage;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;

/**
 * JSON-Schnittstelle der öffentlichen Seiten, ohne Konto. Aufbau wie bisher in
 * der Elixir-App, damit die Oberfläche unverändert bleibt.
 *
 * Ändernde Anfragen schickt die Oberfläche mit dem Kopf „OCS-APIRequest“.
 * Fremde Webseiten können diesen Kopf nicht setzen; die Nextcloud prüft ihn
 * statt des CSRF-Schlüssels.
 */
class ApiController extends Controller {
	private const BRUTE_FORCE = 'mitmachen-zusage';
	private const FIELDS = ['name', 'count', 'what', 'message', 'contact', 'consent'];

	public function __construct(
		IRequest $request,
		private EventService $events,
		private PublicJson $json,
		private SignupService $signups,
	) {
		parent::__construct(Application::APP_ID, $request);
	}

	/** Alle Veranstaltungen, die noch nicht vorbei sind */
	#[PublicPage]
	#[NoCSRFRequired]
	public function events(): JSONResponse {
		$now = $this->events->now();
		return new JSONResponse(['events' => $this->json->events($this->events->upcoming(), $now)]);
	}

	/** Kalender: alle Termine eines Jahres mit dem Wichtigsten auf einen Blick */
	#[PublicPage]
	#[NoCSRFRequired]
	public function calendar(?string $year = null): JSONResponse {
		$now = $this->events->now();
		if ($year === null || $year === '') {
			$y = Zeit::year($now);
		} elseif (preg_match('/^\d{4}$/', $year) && (int)$year >= 2000 && (int)$year <= 2100) {
			$y = (int)$year;
		} else {
			return new JSONResponse(['error' => 'invalid_year'], Http::STATUS_BAD_REQUEST);
		}

		$list = $this->events->year($y);
		$statuses = $this->events->withStatusMany($list, $now, true);
		[$first, $last] = $this->events->yearRange() ?? [$y, $y];
		return new JSONResponse([
			'year' => $y,
			'years' => ['first' => min($first, $y), 'last' => max($last, $y)],
			'events' => array_map(
				static fn ($event): array => PublicJson::calendarEvent($event, $statuses[$event->getId()], $now),
				$list,
			),
		]);
	}

	#[PublicPage]
	#[NoCSRFRequired]
	public function event(string $slug): JSONResponse {
		$event = $this->events->bySlug($slug);
		if ($event === null) {
			return self::error(Http::STATUS_NOT_FOUND, 'not_found');
		}
		return new JSONResponse(['event' => $this->json->event($event, $this->events->now())]);
	}

	/** Zusagen. Pflicht ist nur der Name. */
	#[PublicPage]
	#[AnonRateLimit(limit: 60, period: 600)]
	public function signup(int $itemId): JSONResponse {
		$params = $this->request->getParams();
		// Einfache Falle für Spam-Programme: Dieses Feld ist für Menschen unsichtbar.
		$trap = $params['website'] ?? null;
		if (is_string($trap) && trim($trap) !== '') {
			return new JSONResponse(['error' => 'invalid', 'fields' => new \stdClass()], Http::STATUS_UNPROCESSABLE_ENTITY);
		}

		try {
			[$signup] = $this->signups->create($itemId, array_intersect_key($params, array_flip(self::FIELDS)));
		} catch (SignupException $e) {
			return match ($e->error) {
				'not_found' => self::error(Http::STATUS_NOT_FOUND, 'not_found'),
				'too_many' => self::error(Http::STATUS_CONFLICT, 'too_many', ['remaining' => $e->remaining]),
				default => self::error(Http::STATUS_CONFLICT, 'closed', ['reason' => $e->reason]),
			};
		} catch (InvalidInput $e) {
			return self::error(Http::STATUS_UNPROCESSABLE_ENTITY, 'invalid', ['fields' => $e->fields]);
		}
		return new JSONResponse(['token' => $signup->getCancelToken()], Http::STATUS_CREATED);
	}

	/** Die eigene Zusage (Link „Meine Zusage“) */
	#[PublicPage]
	#[NoCSRFRequired]
	#[BruteForceProtection(action: self::BRUTE_FORCE)]
	public function ownSignup(string $token): JSONResponse {
		$found = $this->signups->byToken($token);
		if ($found === null) {
			return $this->unknownToken();
		}
		[$signup, $item, $event] = $found;
		return new JSONResponse(['signup' => PublicJson::ownSignup($signup, $item, $event, $this->signups->cancellable($event))]);
	}

	/** Zusage zurücknehmen: Sie wird vollständig gelöscht. */
	#[PublicPage]
	#[BruteForceProtection(action: self::BRUTE_FORCE)]
	public function cancel(string $token): JSONResponse {
		$found = $this->signups->byToken($token);
		if ($found === null) {
			return $this->unknownToken();
		}
		[$signup, , $event] = $found;
		if (!$this->signups->cancellable($event)) {
			return self::error(Http::STATUS_CONFLICT, 'closed', ['reason' => 'past']);
		}
		$this->signups->cancel($signup);
		return new JSONResponse(['ok' => true]);
	}

	/** Nur E-Mail-Adresse oder Telefonnummer löschen, die Zusage bleibt. */
	#[PublicPage]
	#[BruteForceProtection(action: self::BRUTE_FORCE)]
	public function forgetContact(string $token): JSONResponse {
		$found = $this->signups->byToken($token);
		if ($found === null) {
			return $this->unknownToken();
		}
		[$signup, $item, $event] = $found;
		$signup = $this->signups->forgetContact($signup);
		return new JSONResponse(['signup' => PublicJson::ownSignup($signup, $item, $event, $this->signups->cancellable($event))]);
	}

	private function unknownToken(): JSONResponse {
		$response = self::error(Http::STATUS_NOT_FOUND, 'not_found');
		$response->throttle(['action' => self::BRUTE_FORCE]);
		return $response;
	}

	private static function error(int $status, string $error, array $extra = []): JSONResponse {
		return new JSONResponse(['error' => $error] + $extra, $status);
	}
}
