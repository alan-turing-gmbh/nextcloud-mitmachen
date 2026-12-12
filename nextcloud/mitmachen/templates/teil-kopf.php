<?php
/**
 * Kopf jeder Seite des Dienstplans: die Unterseiten und die Meldung nach einem Formular.
 *
 * @var array $_
 * @var \OCP\IL10N $l
 */
$url = $_['url'];
$tabs = [['plan', 'plan.index', $l->t('Duty roster')]];
// Nur wer für eine kommende Veranstaltung angefragt ist, sieht den Reiter
[$asksAll, $asksOpen] = $_['asks'] ?? [0, 0];
if ($asksAll > 0 || $_['active'] === 'anfragen') {
	$tabs[] = ['anfragen', 'ask.index', $asksOpen > 0 ? $l->t('Requests for me (%s)', [(string)$asksOpen]) : $l->t('Requests for me')];
}
if ($_['planner']) {
	$tabs[] = ['neu', 'manage.newAppointment', $_['b']->t('new')];
	$tabs[] = ['personen', 'manage.persons', $l->t('People without an account')];
	$tabs[] = ['dienste', 'manage.duties', $l->t('Duties')];
}
?>
<nav class="mm-nav" aria-label="<?php p($l->t('Duty roster')); ?>">
	<?php foreach ($tabs as [$key, $route, $text]): ?>
		<a href="<?php p($url($route)); ?>"<?php if ($_['active'] === $key): ?> class="mm-aktiv" aria-current="page"<?php endif; ?>><?php p($text); ?></a>
	<?php endforeach; ?>
	<?php if ($_['mitmachUrl'] !== ''): ?>
		<a class="mm-nav-extern" href="<?php p($_['mitmachUrl']); ?>"><?php p($l->t('Mitmach app')); ?></a>
	<?php endif; ?>
</nav>
<?php if ($_['flash'] !== null): $undo = $_['flash']['undo']; ?>
	<div class="mm-meldung mm-meldung-<?php p($_['flash']['type'] === 'error' ? 'fehler' : 'ok'); ?>" role="<?php p($_['flash']['type'] === 'error' ? 'alert' : 'status'); ?>">
		<span><?php p($_['flash']['text']); ?></span>
		<?php if (($undo['action'] ?? '') !== ''): ?>
			<form method="post" action="<?php p($url($undo['action'] === 'take' ? 'plan.take' : 'plan.release', ['id' => (int)$undo['id']])); ?>">
				<input type="hidden" name="requesttoken" value="<?php p($_['requesttoken']); ?>">
				<input type="hidden" name="duty" value="<?php p((string)(int)$undo['duty']); ?>">
				<input type="hidden" name="view" value="<?php p((string)($undo['view'] ?? '')); ?>">
				<input type="hidden" name="back" value="<?php p((string)($undo['back'] ?? '')); ?>">
				<button type="submit"><?php p($l->t('Undo')); ?></button>
			</form>
		<?php endif; ?>
	</div>
<?php endif; ?>
