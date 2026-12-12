<?php
/**
 * Formular: Termin anlegen oder ändern.
 *
 * @var array $_
 * @var \OCP\IL10N $l
 */
$url = $_['url'];
/** @var \OCA\Mitmachen\Db\Appointment|null $w */
$w = $_['appointment'];
$action = $w === null ? $url('manage.createAppointment') : $url('manage.updateAppointment', ['id' => $w->getId()]);
$current = (string)$w?->getColor();
$colors = $_['colors'];
if ($current !== '' && !in_array($current, $colors, true)) {
	$colors[] = $current;
}
?>
<div id="app-content" class="mm-seite">
<div class="mm-inhalt mm-schmal">
	<?php require __DIR__ . '/teil-kopf.php'; ?>

	<?php if ($w !== null): ?>
		<p class="mm-zurueck"><a href="<?php p($url('plan.show', ['id' => $w->getId()])); ?>">← <?php p($l->t('Back')); ?></a></p>
	<?php endif; ?>
	<h2><?php p($w === null ? $_['b']->t('new') : $_['b']->t('edit')); ?></h2>

	<form method="post" action="<?php p($action); ?>" class="mm-formular mm-formular-gross">
		<input type="hidden" name="requesttoken" value="<?php p($_['requesttoken']); ?>">

		<div class="mm-paar">
			<div>
				<label for="termin-datum"><?php p($l->t('Date')); ?></label>
				<input id="termin-datum" name="date" type="date" required value="<?php p((string)$w?->getDateKey()); ?>">
			</div>
			<div>
				<label for="termin-zeit"><?php p($l->t('Time')); ?></label>
				<input id="termin-zeit" name="time" type="time" value="<?php p((string)$w?->getTimeKey()); ?>">
			</div>
		</div>
		<p class="mm-hilfe"><?php p($l->t('The time can stay empty if it has not been set yet.')); ?></p>

		<label for="termin-titel"><?php p($l->t('Title')); ?></label>
		<input id="termin-titel" name="title" type="text" maxlength="300" value="<?php p((string)$w?->getTitle()); ?>" placeholder="<?php p($l->t('for example: 1st Sunday of Advent, home match, summer party')); ?>">

		<label for="termin-besonderheiten"><?php p($l->t('Special notes')); ?></label>
		<input id="termin-besonderheiten" name="notes" type="text" maxlength="500" value="<?php p((string)$w?->getNotes()); ?>" placeholder="<?php p($l->t('for example: outdoors, with buffet')); ?>">

		<?php if ($_['b']->colours()): ?>
		<label for="termin-farbe"><?php p($l->t('Colour')); ?></label>
		<select id="termin-farbe" name="color">
			<option value=""><?php p($l->t('none')); ?></option>
			<?php foreach ($colors as $c): ?>
				<option value="<?php p($c); ?>"<?php if ($c === $current): ?> selected<?php endif; ?>><?php p($c); ?></option>
			<?php endforeach; ?>
		</select>
		<?php else: ?>
		<input type="hidden" name="color" value="<?php p($current); ?>">
		<?php endif; ?>

		<?php if ($_['duties'] !== []): ?>
		<fieldset>
			<legend><?php p($l->t('These duties are needed')); ?></legend>
			<?php foreach ($_['duties'] as $duty):
				$state = $_['cells'][$duty->getId()]['state'] ?? 'open';
				?>
				<label class="mm-haken">
					<input type="checkbox" name="needed[]" value="<?php p((string)$duty->getId()); ?>"<?php if ($state !== 'none'): ?> checked<?php endif; ?>>
					<?php p($duty->getName()); ?>
					<?php if ($state === 'filled'): ?><small class="mm-leise"><?php p($l->t('someone is entered')); ?></small><?php endif; ?>
				</label>
			<?php endforeach; ?>
			<p class="mm-hilfe"><?php p($l->t('A duty without a tick is shown as “not needed” and nobody is asked to take it.')); ?></p>
		</fieldset>
		<?php endif; ?>

		<div class="mm-knoepfe">
			<button type="submit" class="primary"><?php p($l->t('Save')); ?></button>
			<a class="button" href="<?php p($w === null ? $url('plan.index') : $url('plan.show', ['id' => $w->getId()])); ?>"><?php p($l->t('Cancel')); ?></a>
		</div>
	</form>

	<?php if ($w !== null): ?>
	<details class="mm-gefahr">
		<summary><?php p($_['b']->t('delete')); ?></summary>
		<p><?php p($l->t('All entries for its duties are deleted as well. This cannot be undone.')); ?></p>
		<form method="post" action="<?php p($url('manage.deleteAppointment', ['id' => $w->getId()])); ?>">
			<input type="hidden" name="requesttoken" value="<?php p($_['requesttoken']); ?>">
			<button type="submit" class="mm-loeschen"><?php p($l->t('Delete for good')); ?></button>
		</form>
	</details>
	<?php endif; ?>
</div>
</div>
