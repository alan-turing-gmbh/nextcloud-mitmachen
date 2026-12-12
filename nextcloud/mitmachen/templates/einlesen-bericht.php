<?php
/**
 * Bericht nach dem Hochladen unter Verwaltung → Mitmachen → Daten einlesen.
 *
 * @var array $_
 * @var \OCP\IL10N $l
 */
use OCA\Mitmachen\Service\Bericht;

?>
<div id="app-content" class="mitmachen-bericht-seite">
	<div id="mitmachen-bericht" class="section">
		<p><a href="<?php p($_['zurueck']); ?>">← <?php p($l->t('Back to Administration → Mitmachen')); ?></a></p>
		<h2><?php p($_['titel']); ?></h2>
		<p class="mitmachen-bericht-stand mitmachen-bericht-<?php p($_['ok'] ? 'ok' : 'fehler'); ?>">
			<?php if (!$_['ok']): ?>
				<?php p($_['probe'] ? $l->t('Trial run: there are problems. Nothing has been saved.') : $l->t('Not everything could be imported. See below.')); ?>
			<?php elseif ($_['probe']): ?>
				<?php p($l->t('Trial run: nothing has been saved. If everything is correct, click “Import now”.')); ?>
			<?php else: ?>
				<?php p($l->t('Imported.')); ?>
			<?php endif; ?>
		</p>
		<ul class="mitmachen-bericht">
			<?php foreach ($_['zeilen'] as [$art, $text]): ?>
				<li class="mitmachen-zeile-<?php p($art === Bericht::FEHLER ? 'fehler' : ($art === Bericht::HINWEIS ? 'hinweis' : 'info')); ?>"><?php p(trim($text)); ?></li>
			<?php endforeach; ?>
		</ul>
		<?php if ($_['weiter'] !== null): ?>
			<form method="post" action="<?php p($_['weiter']); ?>" class="mitmachen-weiter">
				<input type="hidden" name="requesttoken" value="<?php p($_['requesttoken']); ?>">
				<input type="hidden" name="modus" value="einlesen">
				<?php foreach ($_['optionen'] as $name => $wert): ?>
					<input type="hidden" name="<?php p($name); ?>" value="<?php p($wert); ?>">
				<?php endforeach; ?>
				<input type="hidden" name="inhalt" value="<?php p($_['inhalt']); ?>">
				<button type="submit" class="primary"><?php p($l->t('Import now')); ?></button>
				<a href="<?php p($_['zurueck']); ?>"><?php p($l->t('Cancel')); ?></a>
			</form>
		<?php endif; ?>
	</div>
</div>
