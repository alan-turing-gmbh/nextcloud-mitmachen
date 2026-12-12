<?php
/**
 * Team-Bereich: Posten einer Veranstaltung anlegen oder ändern.
 *
 * @var array $_
 * @var \OCP\IL10N $l
 */
$url = $_['url'];
/** @var \OCA\Mitmachen\Db\Event $e */
$e = $_['event'];
/** @var \OCA\Mitmachen\Db\Item|null $item */
$item = $_['item'];
$v = $_['values'];
$err = $_['errors'];
$_['active'] = 'kommend';
$action = $item === null ? $url('team_edit.createItem', ['id' => $e->getId()]) : $url('team_edit.updateItem', ['id' => $item->getId()]);
$kinds = [
	'attend' => [$l->t('Attend'), $l->t('“I am coming” – with the number of people, for example for a breakfast.')],
	'bring' => [$l->t('Bring something'), $l->t('Bring something – with a target (“12 cakes”) or without.')],
	'help' => [$l->t('Help'), $l->t('A task with a time slot, for example a shift at the stand.')],
	'team' => [$l->t('Join the team'), $l->t('Show interest in the team – a contact is required, the team gets in touch.')],
];
$fehler = static function (string $field) use ($err): void {
	if (isset($err[$field])) {
		echo '<p class="mm-feldfehler" id="f-' . \OCP\Util::sanitizeHTML($field) . '-fehler">' . \OCP\Util::sanitizeHTML($err[$field]) . '</p>';
	}
};
$attr = static function (string $field) use ($err): void {
	if (isset($err[$field])) {
		echo ' aria-invalid="true" aria-describedby="f-' . \OCP\Util::sanitizeHTML($field) . '-fehler"';
	}
};
?>
<div id="app-content" class="mm-seite">
<div class="mm-inhalt mm-schmal">
	<?php require __DIR__ . '/team-kopf.php'; ?>

	<p class="mm-zurueck"><a href="<?php p($url('team.event', ['id' => $e->getId()])); ?>">← <?php p($e->getTitle()); ?></a></p>
	<h2><?php p($_['pageTitle']); ?></h2>

	<?php if ($err !== []): ?>
		<div class="mm-meldung mm-meldung-fehler" role="alert"><span><?php p($l->t('Not saved yet. Please check the marked fields.')); ?></span></div>
	<?php endif; ?>

	<form method="post" action="<?php p($action); ?>" class="mm-formular mm-formular-gross" novalidate>
		<input type="hidden" name="requesttoken" value="<?php p($_['requesttoken']); ?>">

		<fieldset<?php $attr('kind'); ?>>
			<legend><?php p($l->t('Kind')); ?></legend>
			<?php foreach ($kinds as $kind => [$name, $help]): ?>
				<label class="mm-haken mm-wahl">
					<input type="radio" name="kind" value="<?php p($kind); ?>"<?php if ($v['kind'] === $kind): ?> checked<?php endif; ?>>
					<span><strong><?php p($name); ?></strong><br><small class="mm-leise"><?php p($help); ?></small></span>
				</label>
			<?php endforeach; ?>
			<?php $fehler('kind'); ?>
		</fieldset>

		<label for="f-title"><?php p($l->t('Title')); ?></label>
		<input id="f-title" name="title" type="text" maxlength="255" required value="<?php p($v['title']); ?>"<?php $attr('title'); ?>>
		<p class="mm-hilfe"><?php p($l->t('For example “Cake”, “Shift at the stand” or “I am coming to the breakfast”.')); ?></p>
		<?php $fehler('title'); ?>

		<label for="f-hint"><?php p($l->t('Note (optional)')); ?></label>
		<input id="f-hint" name="hint" type="text" maxlength="1000" value="<?php p($v['hint']); ?>"<?php $attr('hint'); ?>>
		<?php $fehler('hint'); ?>

		<div class="mm-paar">
			<div>
				<label for="f-target"><?php p($l->t('Target or number of people (optional)')); ?></label>
				<input id="f-target" name="target" type="number" min="1" inputmode="numeric" value="<?php p($v['target']); ?>"<?php $attr('target'); ?>>
				<?php $fehler('target'); ?>
			</div>
			<div>
				<label for="f-unit"><?php p($l->t('Unit (only for “Bring something”)')); ?></label>
				<input id="f-unit" name="unit" type="text" maxlength="50" value="<?php p($v['unit']); ?>" placeholder="<?php p($l->t('for example: cakes')); ?>"<?php $attr('unit'); ?>>
				<?php $fehler('unit'); ?>
			</div>
		</div>
		<p class="mm-hilfe"><?php p($l->t('Once the target is reached, the item closes. Leave it empty for “as many as possible”. “Attend” and “Help” count people; “Join the team” has no target.')); ?></p>

		<div class="mm-paar">
			<div>
				<label for="f-slot_starts_at"><?php p($l->t('Time slot from (optional)')); ?></label>
				<input id="f-slot_starts_at" name="slot_starts_at" type="datetime-local" value="<?php p($v['slot_starts_at']); ?>"<?php $attr('slot_starts_at'); ?>>
				<?php $fehler('slot_starts_at'); ?>
			</div>
			<div>
				<label for="f-slot_ends_at"><?php p($l->t('Time slot until')); ?></label>
				<input id="f-slot_ends_at" name="slot_ends_at" type="datetime-local" value="<?php p($v['slot_ends_at']); ?>"<?php $attr('slot_ends_at'); ?>>
				<?php $fehler('slot_ends_at'); ?>
			</div>
		</div>

		<label for="f-deadline"><?php p($l->t('Deadline (optional)')); ?></label>
		<input id="f-deadline" name="deadline" type="datetime-local" value="<?php p($v['deadline']); ?>"<?php $attr('deadline'); ?>>
		<p class="mm-hilfe"><?php p($l->t('After that no more sign-ups are possible.')); ?></p>
		<?php $fehler('deadline'); ?>

		<label class="mm-haken">
			<input type="checkbox" name="internal" value="1"<?php if ($v['internal'] !== ''): ?> checked<?php endif; ?>>
			<?php p($l->t('Only for people who have been asked')); ?>
		</label>
		<p class="mm-hilfe"><?php p($l->t('The item is then not shown on the public pages. Only people the team has asked for this event can take it.')); ?></p>

		<div class="mm-knoepfe">
			<button type="submit" class="primary"><?php p($l->t('Save')); ?></button>
			<a class="button" href="<?php p($url('team.event', ['id' => $e->getId()])); ?>"><?php p($l->t('Cancel')); ?></a>
		</div>
	</form>

	<?php if ($item !== null): ?>
	<details class="mm-gefahr">
		<summary><?php p($l->t('Delete this item')); ?></summary>
		<p><?php p($l->t('The item is deleted with its sign-ups. This cannot be undone.')); ?>
			<?php if ($_['signups'] > 0): ?><strong><?php p($l->n('There is %n sign-up.', 'There are %n sign-ups.', $_['signups'])); ?></strong><?php endif; ?></p>
		<form method="post" action="<?php p($url('team_edit.deleteItem', ['id' => $item->getId()])); ?>">
			<input type="hidden" name="requesttoken" value="<?php p($_['requesttoken']); ?>">
			<button type="submit" class="mm-loeschen"><?php p($l->t('Delete for good')); ?></button>
		</form>
	</details>
	<?php endif; ?>
</div>
</div>
