<?php
/**
 * Gerüst der öffentlichen Seiten. Die Oberfläche (frontend/, gebaut nach
 * oeffentlich/) füllt #root und liest den Namen der Organisation aus data-name.
 * Ohne Kopfzeile und Stile der Nextcloud; die Hauptfarbe kommt aus Verwaltung → Design.
 *
 * @var array $_
 */
?>
<!doctype html>
<html lang="de" style="--haupt: <?php p($_['colour']); ?>; --haupt-hover: <?php p($_['colourHover']); ?>">
<head>
	<meta charset="utf-8">
	<meta name="viewport" content="width=device-width, initial-scale=1">
	<meta name="robots" content="noindex">
	<meta name="referrer" content="no-referrer">
	<title>Mitmachen – <?php p($_['name']); ?></title>
	<link rel="icon" type="image/svg+xml" href="<?php p($_['icon']); ?>">
	<?php if ($_['built']): ?>
		<link rel="stylesheet" href="<?php p($_['css']); ?>">
		<script type="module" nonce="<?php p($_['cspNonce']); ?>" src="<?php p($_['js']); ?>"></script>
	<?php endif; ?>
</head>
<body>
	<div id="root" data-name="<?php p($_['name']); ?>">
		<?php if (!$_['built']): ?>
			<p>Die Oberfläche ist noch nicht gebaut: <code>cd frontend &amp;&amp; npm run build:nextcloud</code></p>
		<?php endif; ?>
	</div>
	<noscript><p>Bitte schalten Sie JavaScript ein, um zuzusagen. Oder rufen Sie uns an.</p></noscript>
</body>
</html>
