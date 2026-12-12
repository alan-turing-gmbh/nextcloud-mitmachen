<?php
/**
 * Liste zum Abhaken: alle Zusagen je Posten, mit leeren Zeilen für offene
 * Plätze, damit sie auch als Eintragezettel dient. Eigenes Gerüst ohne
 * Kopfzeile der Nextcloud.
 *
 * @var array $_
 */
use OCA\Mitmachen\Service\Texte;
use OCA\Mitmachen\Service\Zeit;

/** @var \OCA\Mitmachen\Db\Event $e */
$e = $_['event'];
?>
<!doctype html>
<html lang="de">
<head>
	<meta charset="utf-8">
	<meta name="viewport" content="width=device-width, initial-scale=1">
	<meta name="robots" content="noindex">
	<title>Liste: <?php p($e->getTitle()); ?></title>
	<link rel="stylesheet" href="<?php p($_['css']); ?>">
	<script nonce="<?php p($_['cspNonce']); ?>" src="<?php p($_['js']); ?>"></script>
</head>
<body>
	<div class="leiste nicht-drucken">
		<button type="button" data-drucken hidden>Drucken</button>
		<a href="<?php p($_['back']); ?>">Zurück zur Veranstaltung</a>
		<span class="leise">Drucken geht auch mit Strg+P.</span>
	</div>
	<main class="liste">
		<h1>Liste zum Abhaken: <?php p($e->getTitle()); ?></h1>
		<p><?php p(Texte::zeitraum($e)); ?><?php if ($e->getLocation() !== null): ?> · <?php p($e->getLocation()); ?><?php endif; ?></p>
		<p class="leise">Stand: <?php p($_['asOf']); ?> · Enthält Namen und Kontakte: bitte nach der Veranstaltung vernichten.</p>

		<?php if ($_['withStatus'] === []): ?>
			<p class="leise">Für diese Veranstaltung gibt es keine Posten.</p>
		<?php endif; ?>

		<?php foreach ($_['withStatus'] as [$item, $status]):
			/** @var \OCA\Mitmachen\Db\Item $item */
			$list = $_['signups'][$item->getId()] ?? [];
			$slot = Zeit::slot($item->getSlotStartsAt(), $item->getSlotEndsAt());
			$sum = array_sum(array_map(static fn ($s): int => $s->getCount(), $list));
			// Leere Zeilen für offene Plätze
			$empty = $status['open'] ? min($status['remaining'] ?? 3, 10) : 0;
			$bring = $item->getKind() === 'bring';
			?>
			<section>
				<h2><?php p($item->getTitle()); ?><?php if ($slot !== null): ?>, <?php p($slot); ?><?php endif; ?><?php if ($item->isInternal()): ?> <small>(nur für Angefragte)</small><?php endif; ?></h2>
				<p><?php p(Texte::stand($item, $status)); ?></p>
				<?php if ($list === [] && $empty === 0): ?>
					<p class="leise">Keine Zusagen</p>
				<?php else: ?>
					<table class="abhaken">
						<thead>
							<tr>
								<th scope="col">Da</th>
								<th scope="col">Name</th>
								<th scope="col">Anzahl</th>
								<?php if ($bring): ?><th scope="col">Was genau</th><?php endif; ?>
								<th scope="col">Kontakt</th>
								<th scope="col">Nachricht</th>
							</tr>
						</thead>
						<tbody>
							<?php foreach ($list as $s): ?>
								<tr>
									<td class="haken">☐</td>
									<td><?php p($s->getName() ?? '(Name gelöscht)'); ?></td>
									<td><?php p((string)$s->getCount()); ?></td>
									<?php if ($bring): ?><td><?php p((string)$s->getWhat()); ?></td><?php endif; ?>
									<td><?php p((string)$s->getContact()); ?></td>
									<td><?php p((string)$s->getMessage()); ?></td>
								</tr>
							<?php endforeach; ?>
							<?php for ($i = 0; $i < $empty; $i++): ?>
								<tr class="leerzeile"><td class="haken">☐</td><td></td><td></td><?php if ($bring): ?><td></td><?php endif; ?><td></td><td></td></tr>
							<?php endfor; ?>
						</tbody>
						<tfoot>
							<tr><td></td><th scope="row">Summe: <?php p((string)$sum); ?></th><td colspan="<?php p($bring ? '4' : '3'); ?>"></td></tr>
						</tfoot>
					</table>
				<?php endif; ?>
			</section>
		<?php endforeach; ?>
	</main>
</body>
</html>
