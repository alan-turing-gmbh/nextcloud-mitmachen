<?php
/**
 * Team-Bereich: alle kommenden (oder vergangenen) Veranstaltungen mit Zahl der
 * Zusagen und dem, was noch fehlt.
 *
 * @var array $_
 * @var \OCP\IL10N $l
 */
use OCA\Mitmachen\Service\Zeit;

$url = $_['url'];
$_['active'] = $_['past'] ? 'frueher' : 'kommend';
$month = '';
?>
<div id="app-content" class="mm-seite">
<div class="mm-inhalt mm-schmal">
	<?php require __DIR__ . '/team-kopf.php'; ?>
	<div class="mm-titelzeile">
		<h2><?php p($_['pageTitle']); ?></h2>
		<a class="button primary" href="<?php p($url('team_edit.newEvent')); ?>"><?php p($l->t('New event')); ?></a>
	</div>
	<p class="mm-einleitung"><?php p($l->t('Here the team creates events and sees who has signed up, with contact details and messages. The public pages show only numbers.')); ?></p>

	<?php if ($_['rows'] === []): ?>
		<p class="mm-leer"><?php p($l->t('No events.')); ?></p>
	<?php else: ?>
		<ul class="mm-va-liste">
			<?php foreach ($_['rows'] as $row):
				/** @var \OCA\Mitmachen\Db\Event $e */
				$e = $row['event'];
				$m = Zeit::local($e->getStartsAt())->format('Y-m');
				if ($m !== $month): $month = $m; ?>
					<li class="mm-va-monat"><h3><?php p(Zeit::monthName($e->getStartsAt())); ?></h3></li>
				<?php endif; ?>
				<li class="mm-va">
					<a class="mm-va-link" href="<?php p($url('team.event', ['id' => $e->getId()])); ?>">
						<span class="mm-va-wann"><?php p(Zeit::dateShort($e->getStartsAt())); ?></span>
						<span class="mm-va-titel"><?php p($e->getTitle()); ?></span>
					</a>
					<span class="mm-va-stand">
						<?php if ($e->getExternalUrl() !== null): ?>
							<?php p($l->t('External sign-up')); ?>
						<?php elseif ($row['items'] === 0): ?>
							<span class="mm-leise"><?php p($l->t('No sign-up')); ?></span>
						<?php else: ?>
							<?php p($l->n('%n sign-up', '%n sign-ups', $row['signups'])); ?>
							<?php if (!$_['past']): ?>
								· <?php if ($row['missing'] === []): ?><?php p($l->t('Everything is there')); ?><?php else: ?><strong class="mm-va-fehlt"><?php p($l->t('Still missing: %s', [implode(' · ', $row['missing'])])); ?></strong><?php endif; ?>
							<?php endif; ?>
						<?php endif; ?>
						<?php if ($row['asks'][0] > 0): ?>
							<span class="mm-va-anfragen">· <?php if ($row['asks'][1] > 0 && !$_['past']): ?><strong class="mm-va-fehlt"><?php p($l->n('%n response outstanding', '%n responses outstanding', $row['asks'][1])); ?></strong><?php else: ?><?php p($l->n('%n person asked', '%n people asked', $row['asks'][0])); ?><?php endif; ?></span>
						<?php endif; ?>
					</span>
				</li>
			<?php endforeach; ?>
		</ul>
	<?php endif; ?>
</div>
</div>
