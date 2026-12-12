<?php
/**
 * A4-Aushang einer Veranstaltung: was noch fehlt, QR-Code, Adresse, Telefon.
 * Eigenes Gerüst ohne Kopfzeile der Nextcloud. Die Texte sind die der
 * Gemeinde (Deutsch), wie auf den öffentlichen Seiten.
 *
 * @var array $_
 */
use OCA\Mitmachen\Service\Texte;

/** @var \OCA\Mitmachen\Db\Event $e */
$e = $_['event'];
?>
<!doctype html>
<html lang="de">
<head>
	<meta charset="utf-8">
	<meta name="viewport" content="width=device-width, initial-scale=1">
	<meta name="robots" content="noindex">
	<title>Aushang: <?php p($e->getTitle()); ?></title>
	<link rel="stylesheet" href="<?php p($_['css']); ?>">
	<script nonce="<?php p($_['cspNonce']); ?>" src="<?php p($_['js']); ?>"></script>
</head>
<body>
	<div class="leiste nicht-drucken">
		<button type="button" data-drucken hidden>Drucken</button>
		<a href="<?php p($_['back']); ?>">Zurück zur Veranstaltung</a>
		<span class="leise">Drucken geht auch mit Strg+P.</span>
	</div>
	<article class="aushang">
		<p class="gross"><?php p($_['name']); ?></p>
		<p class="gross"><strong>Machen Sie mit!</strong></p>
		<h1><?php p($e->getTitle()); ?></h1>
		<p class="gross"><?php p(Texte::zeitraum($e)); ?></p>
		<?php if ($e->getLocation() !== null): ?><p class="gross"><?php p($e->getLocation()); ?></p><?php endif; ?>
		<?php if ($e->getExternalUrl() === null && $_['hasItems']): ?>
			<?php if ($_['missing'] !== []): ?>
				<h2>Es fehlt noch:</h2>
				<ul>
					<?php foreach ($_['missing'] as $line): ?><li><?php p($line); ?></li><?php endforeach; ?>
				</ul>
			<?php else: ?>
				<p class="gross">Im Moment ist alles da – vielen Dank!</p>
			<?php endif; ?>
		<?php endif; ?>
		<?php if ($_['qr'] !== null): ?>
			<p class="gross">QR-Code mit dem Handy scannen und mit einem Tipp zusagen:</p>
			<div class="qr" role="img" aria-label="QR-Code: <?php p($_['address']); ?>"><?php print_unescaped($_['qr']); ?></div>
		<?php endif; ?>
		<p class="adresse"><?php p($_['address']); ?></p>
		<?php if ($e->getPhone() !== null): ?><p class="gross">Oder rufen Sie an: <strong><?php p($e->getPhone()); ?></strong></p><?php endif; ?>
	</article>
</body>
</html>
