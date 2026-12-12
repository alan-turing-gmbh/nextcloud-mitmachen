<?php
/**
 * Ein Termin mit allen Diensten. Hier trägt man sich ein oder aus, und
 * die Verwaltung trägt andere ein.
 *
 * @var array $_
 * @var \OCP\IL10N $l
 */
use OCA\Mitmachen\Controller\RosterController;

$url = $_['url'];
/** @var \OCA\Mitmachen\Service\Formatter $f */
$f = $_['f'];
/** @var \OCA\Mitmachen\Db\Appointment $w */
$w = $_['appointment'];
$row = $_['row'];
$start = $w->startsAt();
$color = RosterController::colorClass($w->getColor());
$token = $_['requesttoken'];
?>
<div id="app-content" class="mm-seite">
<div class="mm-inhalt mm-schmal">
	<?php require __DIR__ . '/teil-kopf.php'; ?>

	<p class="mm-zurueck"><a href="<?php p($url('plan.index') . '#termin-' . $w->getId()); ?>">← <?php p($l->t('Back to the duty roster')); ?></a></p>

	<header class="mm-termin-kopf">
		<div>
			<h2><?php if ($color !== '' && $_['b']->colours()): ?><span class="mm-farbe mm-farbe-<?php p($color); ?>" title="<?php p($l->t('Colour: %s', [(string)$w->getColor()])); ?>"></span><?php endif; ?><?php p($w->label($_['b']->one())); ?></h2>
			<p class="mm-termin-wann">
				<?php p($f->fullDay($start)); ?><?php if ($w->getTimeKey() !== null): ?>, <?php p($f->time($start)); ?><?php endif; ?>
				<?php if ($w->getTimeKey() === null): ?><span class="mm-leise">· <?php p($l->t('The time has not been set yet.')); ?></span><?php endif; ?>
			</p>
			<?php if ($w->extra() !== ''): ?><p class="mm-termin-besonderheit"><?php p($w->extra()); ?></p><?php endif; ?>
		</div>
		<?php if ($_['planner']): ?>
			<a class="button" href="<?php p($url('manage.editAppointment', ['id' => $w->getId()])); ?>"><?php p($l->t('Edit')); ?></a>
		<?php endif; ?>
	</header>

	<?php if (!$row['upcoming']): ?>
		<p class="mm-leise"><?php p($l->t('This is already over.')); ?></p>
	<?php endif; ?>

	<h3><?php p($l->t('Duties')); ?></h3>
	<ul class="mm-dienste">
		<?php foreach ($_['duties'] as $duty):
			$id = $duty->getId();
			$cell = $row['cells'][$id];
			$state = $cell['state'] === 'filled' ? 'besetzt' : ($cell['state'] === 'none' ? 'ohne' : 'offen');
			?>
		<li id="dienst-<?php p((string)$id); ?>" class="mm-dienst mm-<?php p($state); ?>">
			<div class="mm-dienst-name">
				<strong><?php p($duty->getName()); ?></strong>
				<?php if (isset($_['groupNames'][$id])): ?>
					<small><?php p($l->t('Only for: %s', [$_['groupNames'][$id]])); ?></small>
				<?php endif; ?>
			</div>

			<div class="mm-dienst-wer">
				<?php if ($cell['state'] === 'none'): ?>
					<span class="mm-leise"><?php p($l->t('Not needed here')); ?></span>
					<?php if ($_['planner']): ?>
						<form method="post" action="<?php p($url('manage.needed', ['id' => $w->getId()])); ?>">
							<input type="hidden" name="requesttoken" value="<?php p($token); ?>">
							<input type="hidden" name="duty" value="<?php p((string)$id); ?>">
							<input type="hidden" name="needed" value="1">
							<button type="submit"><?php p($l->t('Needed after all')); ?></button>
						</form>
					<?php endif; ?>
				<?php elseif ($cell['state'] === 'open'): ?>
					<span class="mm-offen-text"><?php p($row['upcoming'] ? $l->t('Still open') : $l->t('nobody')); ?></span>
					<?php if ($cell['canTake']): ?>
						<form method="post" action="<?php p($url('plan.take', ['id' => $w->getId()])); ?>">
							<input type="hidden" name="requesttoken" value="<?php p($token); ?>">
							<input type="hidden" name="duty" value="<?php p((string)$id); ?>">
							<input type="hidden" name="back" value="termin">
							<button type="submit" class="primary"><?php p($l->t('I will do this')); ?></button>
						</form>
					<?php elseif ($row['upcoming'] && $duty->isRestricted() && !$_['planner']): ?>
						<span class="mm-leise"><?php p($l->t('This duty is reserved for certain people.')); ?></span>
					<?php endif; ?>
				<?php else: ?>
					<ul class="mm-eingetragen">
						<?php foreach ($cell['people'] as $who): ?>
						<li>
							<span class="mm-name<?php if ($who['me']): ?> mm-ich<?php endif; ?>"><?php p($who['name']); ?></span>
							<?php if ($who['kind'] === 'person'): ?><small class="mm-leise"><?php p($l->t('without account')); ?></small><?php endif; ?>
							<?php if ($who['note'] !== null): ?><small>(<?php p($who['note']); ?>)</small><?php endif; ?>
							<?php if ($who['me'] && $cell['canRelease']): ?>
								<form method="post" action="<?php p($url('plan.release', ['id' => $w->getId()])); ?>">
									<input type="hidden" name="requesttoken" value="<?php p($token); ?>">
									<input type="hidden" name="duty" value="<?php p((string)$id); ?>">
									<input type="hidden" name="back" value="termin">
									<button type="submit"><?php p($l->t('Hand back')); ?></button>
								</form>
							<?php elseif ($_['planner']): ?>
								<form method="post" action="<?php p($url('manage.unassign', ['id' => $who['id']])); ?>">
									<input type="hidden" name="requesttoken" value="<?php p($token); ?>">
									<button type="submit" aria-label="<?php p($l->t('Remove %s', [$who['name']])); ?>"><?php p($l->t('Remove')); ?></button>
								</form>
							<?php endif; ?>
						</li>
						<?php endforeach; ?>
					</ul>
				<?php endif; ?>
			</div>

			<?php if ($_['planner'] && $cell['state'] !== 'none'): $c = $_['candidates'][$id]; ?>
			<details class="mm-eintragen">
				<summary><?php p($cell['state'] === 'filled' ? $l->t('Enter another person') : $l->t('Enter someone')); ?></summary>
				<form method="post" action="<?php p($url('manage.assign', ['id' => $w->getId()])); ?>" class="mm-formular">
					<input type="hidden" name="requesttoken" value="<?php p($token); ?>">
					<input type="hidden" name="duty" value="<?php p((string)$id); ?>">
					<label for="wer-<?php p((string)$id); ?>"><?php p($l->t('Person')); ?></label>
					<select id="wer-<?php p((string)$id); ?>" name="who">
						<option value=""><?php p($l->t('Please choose')); ?></option>
						<?php if ($c['users'] !== []): ?>
						<optgroup label="<?php p($l->t('With an account')); ?>">
							<?php foreach ($c['users'] as $uid => $name): ?>
								<option value="u:<?php p((string)$uid); ?>"><?php p($name); ?></option>
							<?php endforeach; ?>
						</optgroup>
						<?php endif; ?>
						<?php if ($c['persons'] !== []): ?>
						<optgroup label="<?php p($l->t('Without an account')); ?>">
							<?php foreach ($c['persons'] as $person): ?>
								<option value="p:<?php p((string)$person->getId()); ?>"><?php p($person->getName()); ?></option>
							<?php endforeach; ?>
						</optgroup>
						<?php endif; ?>
					</select>
					<label for="neu-<?php p((string)$id); ?>"><?php p($l->t('Or a new name')); ?></label>
					<input id="neu-<?php p((string)$id); ?>" name="newName" type="text" maxlength="200" autocomplete="off">
					<p class="mm-hilfe"><?php p($l->t('A new name is added to the list of people without an account.')); ?></p>
					<label for="hinweis-<?php p((string)$id); ?>"><?php p($l->t('Note (optional)')); ?></label>
					<input id="hinweis-<?php p((string)$id); ?>" name="note" type="text" maxlength="200" autocomplete="off">
					<button type="submit" class="primary"><?php p($l->t('Enter')); ?></button>
				</form>
				<?php if ($cell['state'] === 'open'): ?>
				<form method="post" action="<?php p($url('manage.needed', ['id' => $w->getId()])); ?>" class="mm-nebenformular">
					<input type="hidden" name="requesttoken" value="<?php p($token); ?>">
					<input type="hidden" name="duty" value="<?php p((string)$id); ?>">
					<input type="hidden" name="needed" value="0">
					<button type="submit"><?php p($l->t('Not needed here')); ?></button>
				</form>
				<?php endif; ?>
			</details>
			<?php endif; ?>
		</li>
		<?php endforeach; ?>
	</ul>
</div>
</div>
