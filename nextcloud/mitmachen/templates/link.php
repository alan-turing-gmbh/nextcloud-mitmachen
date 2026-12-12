<?php
/**
 * Die Seite hinter dem persönlichen Link, ohne Anmeldung.
 * Zeigt nur die eigenen Dienste und was noch offen ist, keine Namen anderer.
 *
 * @var array $_
 * @var \OCP\IL10N $l
 */
/** @var \OCA\Mitmachen\Service\Formatter $f */
$f = $_['f'];
$token = $_['requesttoken'];
$flash = $_['flash'];
?>
<div id="app-content" class="mm-seite mm-oeffentlich">
<div class="mm-inhalt mm-schmal">
	<?php if ($flash !== null): $undo = $flash['undo']; ?>
		<div class="mm-meldung mm-meldung-<?php p($flash['type'] === 'error' ? 'fehler' : 'ok'); ?>" role="<?php p($flash['type'] === 'error' ? 'alert' : 'status'); ?>">
			<span><?php p($flash['text']); ?></span>
			<?php if (($undo['action'] ?? '') !== ''): ?>
				<form method="post" action="<?php p($undo['action'] === 'take' ? $_['takeUrl'] : $_['releaseUrl']); ?>">
					<input type="hidden" name="requesttoken" value="<?php p($token); ?>">
					<input type="hidden" name="appointment" value="<?php p((string)(int)$undo['appointment']); ?>">
					<input type="hidden" name="duty" value="<?php p((string)(int)$undo['duty']); ?>">
					<button type="submit"><?php p($l->t('Undo')); ?></button>
				</form>
			<?php endif; ?>
		</div>
	<?php endif; ?>

	<h2><?php p($l->t('Hello %s', [$_['person']->getName()])); ?></h2>
	<p class="mm-einleitung"><?php p($l->t('This page shows your duties and where someone is still needed.')); ?></p>

	<h3><?php p($l->t('My duties')); ?></h3>
	<?php if ($_['mine'] === []): ?>
		<p class="mm-leer"><?php p($l->t('No duty entered yet.')); ?></p>
	<?php else: ?>
	<ul class="mm-karten">
		<?php foreach ($_['mine'] as $row): $w = $row['appointment']; ?>
		<li class="mm-karte">
			<div class="mm-karte-kopf">
				<strong><?php p($f->start($w->startsAt())); ?></strong>
				<span><?php p($w->label($_['b']->one())); ?></span>
				<?php if ($w->extra() !== ''): ?><span class="mm-leise"><?php p($w->extra()); ?></span><?php endif; ?>
			</div>
			<?php foreach ($row['mine'] as $duty): ?>
			<form method="post" action="<?php p($_['releaseUrl']); ?>" class="mm-karte-dienst">
				<input type="hidden" name="requesttoken" value="<?php p($token); ?>">
				<input type="hidden" name="appointment" value="<?php p((string)$w->getId()); ?>">
				<input type="hidden" name="duty" value="<?php p((string)$duty->getId()); ?>">
				<span class="mm-name mm-ich"><?php p($duty->getName()); ?></span>
				<button type="submit" aria-label="<?php p($l->t('Hand back: %s', [$duty->getName() . ', ' . $f->start($w->startsAt())])); ?>"><?php p($l->t('Hand back')); ?></button>
			</form>
			<?php endforeach; ?>
		</li>
		<?php endforeach; ?>
	</ul>
	<?php endif; ?>

	<h3><?php p($l->t('Someone is still needed here')); ?></h3>
	<?php if ($_['open'] === []): ?>
		<p class="mm-leer"><?php p($l->t('Every duty is taken. Thank you!')); ?></p>
	<?php else: ?>
	<ul class="mm-karten">
		<?php foreach ($_['open'] as $row): $w = $row['appointment']; ?>
		<li class="mm-karte">
			<div class="mm-karte-kopf">
				<strong><?php p($f->start($w->startsAt())); ?></strong>
				<span><?php p($w->label($_['b']->one())); ?></span>
				<?php if ($w->extra() !== ''): ?><span class="mm-leise"><?php p($w->extra()); ?></span><?php endif; ?>
			</div>
			<div class="mm-karte-knoepfe">
				<?php foreach ($row['openForMe'] as $duty): ?>
				<form method="post" action="<?php p($_['takeUrl']); ?>">
					<input type="hidden" name="requesttoken" value="<?php p($token); ?>">
					<input type="hidden" name="appointment" value="<?php p((string)$w->getId()); ?>">
					<input type="hidden" name="duty" value="<?php p((string)$duty->getId()); ?>">
					<button type="submit" aria-label="<?php p($l->t('Take: %s', [$duty->getName() . ', ' . $f->start($w->startsAt())])); ?>"><?php p($l->t('Take: %s', [$duty->getName()])); ?></button>
				</form>
				<?php endforeach; ?>
			</div>
		</li>
		<?php endforeach; ?>
	</ul>
	<?php endif; ?>

	<p class="mm-hilfe mm-fuss"><?php p($l->t('This link is personal. Please do not pass it on. If it got into the wrong hands, it can be replaced.')); ?></p>
</div>
</div>
