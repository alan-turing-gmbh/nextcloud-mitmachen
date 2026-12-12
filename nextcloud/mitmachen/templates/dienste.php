<?php
/**
 * Die Dienste (Spalten des Plans) und wer sie übernehmen darf.
 *
 * @var array $_
 * @var \OCP\IL10N $l
 */
$url = $_['url'];
$token = $_['requesttoken'];
$groups = $_['groups'];
?>
<div id="app-content" class="mm-seite">
<div class="mm-inhalt mm-schmal">
	<?php require __DIR__ . '/teil-kopf.php'; ?>

	<h2><?php p($l->t('Duties')); ?></h2>
	<p class="mm-einleitung">
		<?php p($l->t('Each duty is a column of the roster. Without a group, everyone can take the duty. With a group, only its members can take it themselves; people without an account need a tick on their list entry.')); ?>
	</p>

	<ul class="mm-personen">
		<?php foreach ($_['duties'] as $duty):
			$id = $duty->getId();
			?>
		<li class="mm-person">
			<form method="post" action="<?php p($url('manage.updateDuty', ['id' => $id])); ?>" class="mm-formular mm-dienst-formular">
				<input type="hidden" name="requesttoken" value="<?php p($token); ?>">
				<div>
					<label for="dienst-name-<?php p((string)$id); ?>"><?php p($l->t('Name')); ?></label>
					<input id="dienst-name-<?php p((string)$id); ?>" name="name" type="text" maxlength="100" required value="<?php p($duty->getName()); ?>">
				</div>
				<div>
					<label for="dienst-gruppe-<?php p((string)$id); ?>"><?php p($l->t('Who can take it')); ?></label>
					<select id="dienst-gruppe-<?php p((string)$id); ?>" name="groupId">
						<option value=""><?php p($l->t('Everyone')); ?></option>
						<?php foreach ($groups as $gid => $name): ?>
							<option value="<?php p((string)$gid); ?>"<?php if ($duty->getGroupId() === (string)$gid): ?> selected<?php endif; ?>><?php p($l->t('Only the group %s', [$name])); ?></option>
						<?php endforeach; ?>
					</select>
				</div>
				<div class="mm-schmalfeld">
					<label for="dienst-platz-<?php p((string)$id); ?>"><?php p($l->t('Position')); ?></label>
					<input id="dienst-platz-<?php p((string)$id); ?>" name="sortOrder" type="number" min="0" max="999" value="<?php p((string)$duty->getSortOrder()); ?>">
				</div>
				<button type="submit"><?php p($l->t('Save')); ?></button>
			</form>
			<details class="mm-gefahr">
				<summary><?php p($l->t('Delete this duty')); ?></summary>
				<p><?php p($l->t('The column and all entries in it are deleted. This cannot be undone.')); ?></p>
				<form method="post" action="<?php p($url('manage.deleteDuty', ['id' => $id])); ?>">
					<input type="hidden" name="requesttoken" value="<?php p($token); ?>">
					<button type="submit" class="mm-loeschen"><?php p($l->t('Delete for good')); ?></button>
				</form>
			</details>
		</li>
		<?php endforeach; ?>
	</ul>

	<form method="post" action="<?php p($url('manage.createDuty')); ?>" class="mm-formular mm-kasten">
		<input type="hidden" name="requesttoken" value="<?php p($token); ?>">
		<label for="dienst-neu"><?php p($l->t('Add a duty')); ?></label>
		<input id="dienst-neu" name="name" type="text" maxlength="100" required autocomplete="off">
		<label for="dienst-neu-gruppe"><?php p($l->t('Who can take it')); ?></label>
		<select id="dienst-neu-gruppe" name="groupId">
			<option value=""><?php p($l->t('Everyone')); ?></option>
			<?php foreach ($groups as $gid => $name): ?>
				<option value="<?php p((string)$gid); ?>"><?php p($l->t('Only the group %s', [$name])); ?></option>
			<?php endforeach; ?>
		</select>
		<button type="submit" class="primary"><?php p($l->t('Add')); ?></button>
	</form>
</div>
</div>
