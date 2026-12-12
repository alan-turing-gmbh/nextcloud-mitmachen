<?php
/**
 * Team-Bereich: Veranstaltung für das nächste Jahr kopieren.
 *
 * @var array $_
 * @var \OCP\IL10N $l
 */
use OCA\Mitmachen\Service\Texte;

$url = $_['url'];
/** @var \OCA\Mitmachen\Db\Event $e */
$e = $_['event'];
$v = $_['values'];
$err = $_['errors'];
$_['active'] = 'kommend';
?>
<div id="app-content" class="mm-seite">
<div class="mm-inhalt mm-schmal">
	<?php require __DIR__ . '/team-kopf.php'; ?>

	<p class="mm-zurueck"><a href="<?php p($url('team.event', ['id' => $e->getId()])); ?>">← <?php p($e->getTitle()); ?></a></p>
	<h2><?php p($_['pageTitle']); ?></h2>
	<p><strong><?php p($e->getTitle()); ?></strong> · <?php p(Texte::zeitraum($e)); ?></p>
	<p class="mm-einleitung"><?php p($l->t('All items are copied, sign-ups and requests are not. Time slots and deadlines move along. The suggested day is 52 weeks later, so it is the same weekday.')); ?></p>

	<?php if ($err !== []): ?>
		<div class="mm-meldung mm-meldung-fehler" role="alert"><span><?php p($l->t('Not saved yet. Please check the marked fields.')); ?></span></div>
	<?php endif; ?>

	<form method="post" action="<?php p($url('team_edit.copy', ['id' => $e->getId()])); ?>" class="mm-formular mm-formular-gross" novalidate>
		<input type="hidden" name="requesttoken" value="<?php p($_['requesttoken']); ?>">

		<label for="f-start_date"><?php p($l->t('New first day')); ?></label>
		<input id="f-start_date" name="start_date" type="date" required value="<?php p($v['start_date']); ?>"<?php if (isset($err['start_date'])): ?> aria-invalid="true" aria-describedby="f-start_date-fehler"<?php endif; ?>>
		<?php if (isset($err['start_date'])): ?><p class="mm-feldfehler" id="f-start_date-fehler"><?php p($err['start_date']); ?></p><?php endif; ?>

		<label for="f-slug"><?php p($l->t('New short name')); ?></label>
		<input id="f-slug" name="slug" type="text" maxlength="60" required autocapitalize="none" autocomplete="off" spellcheck="false" value="<?php p($v['slug']); ?>"<?php if (isset($err['slug'])): ?> aria-invalid="true" aria-describedby="f-slug-fehler"<?php endif; ?>>
		<p class="mm-hilfe"><?php p($l->t('If you choose another day, please adjust the year in the short name.')); ?></p>
		<?php if (isset($err['slug'])): ?><p class="mm-feldfehler" id="f-slug-fehler"><?php p($err['slug']); ?></p><?php endif; ?>

		<div class="mm-knoepfe">
			<button type="submit" class="primary"><?php p($l->t('Create copy')); ?></button>
			<a class="button" href="<?php p($url('team.event', ['id' => $e->getId()])); ?>"><?php p($l->t('Cancel')); ?></a>
		</div>
	</form>
</div>
</div>
