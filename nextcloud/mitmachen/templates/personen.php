<?php
/**
 * Personen ohne Nextcloud-Konto: die Liste, ihre persönlichen Links und was sie übernehmen dürfen.
 *
 * @var array $_
 * @var \OCP\IL10N $l
 */
$url = $_['url'];
$token = $_['requesttoken'];
$restricted = $_['restricted'];
?>
<div id="app-content" class="mm-seite">
<div class="mm-inhalt mm-schmal">
	<?php require __DIR__ . '/teil-kopf.php'; ?>

	<h2><?php p($l->t('People without an account')); ?></h2>
	<p class="mm-einleitung">
		<?php p($l->t('Everyone on this list can be entered for duties, and everyone has a personal link. With this link they see their own duties and what is still open, and they can take or hand back a duty themselves, without logging in. The page behind the link shows no names of others. Only the name is stored here.')); ?>
	</p>

	<form method="post" action="<?php p($url('manage.createPerson')); ?>" class="mm-formular mm-kasten">
		<input type="hidden" name="requesttoken" value="<?php p($token); ?>">
		<label for="person-neu"><?php p($l->t('Add a name')); ?></label>
		<input id="person-neu" name="name" type="text" maxlength="200" required autocomplete="off" placeholder="<?php p($l->t('A person or a group, for example the youth group')); ?>">
		<?php if ($restricted !== []): ?>
		<fieldset>
			<legend><?php p($l->t('May also take')); ?></legend>
			<?php foreach ($restricted as $duty): ?>
				<label class="mm-haken"><input type="checkbox" name="allowed[]" value="<?php p((string)$duty->getId()); ?>"> <?php p($duty->getName()); ?></label>
			<?php endforeach; ?>
		</fieldset>
		<?php endif; ?>
		<button type="submit" class="primary"><?php p($l->t('Add')); ?></button>
	</form>

	<?php if ($_['persons'] === []): ?>
		<p class="mm-leer"><?php p($l->t('Nobody is on the list yet.')); ?></p>
	<?php endif; ?>

	<ul class="mm-personen">
		<?php foreach ($_['persons'] as $person):
			$id = $person->getId();
			$allowed = $person->getAllowedIds();
			?>
		<li id="person-<?php p((string)$id); ?>" class="mm-person">
			<div class="mm-person-kopf">
				<strong><?php p($person->getName()); ?></strong>
				<span class="mm-leise"><?php p($l->n('%n entry', '%n entries', $_['counts'][$id] ?? 0)); ?></span>
			</div>
			<label for="link-<?php p((string)$id); ?>" class="mm-leise"><?php p($l->t('Personal link, to pass on to this person only')); ?></label>
			<input id="link-<?php p((string)$id); ?>" class="mm-link-feld" type="text" readonly value="<?php p($_['links'][$id]); ?>">

			<details>
				<summary><?php p($l->t('Change')); ?></summary>
				<form method="post" action="<?php p($url('manage.updatePerson', ['id' => $id])); ?>" class="mm-formular">
					<input type="hidden" name="requesttoken" value="<?php p($token); ?>">
					<label for="name-<?php p((string)$id); ?>"><?php p($l->t('Name')); ?></label>
					<input id="name-<?php p((string)$id); ?>" name="name" type="text" maxlength="200" required value="<?php p($person->getName()); ?>">
					<?php if ($restricted !== []): ?>
					<fieldset>
						<legend><?php p($l->t('May also take')); ?></legend>
						<?php foreach ($restricted as $duty): ?>
							<label class="mm-haken"><input type="checkbox" name="allowed[]" value="<?php p((string)$duty->getId()); ?>"<?php if (in_array($duty->getId(), $allowed, true)): ?> checked<?php endif; ?>> <?php p($duty->getName()); ?></label>
						<?php endforeach; ?>
					</fieldset>
					<?php endif; ?>
					<button type="submit" class="primary"><?php p($l->t('Save')); ?></button>
				</form>

				<form method="post" action="<?php p($url('manage.renewLink', ['id' => $id])); ?>" class="mm-nebenformular">
					<input type="hidden" name="requesttoken" value="<?php p($token); ?>">
					<p class="mm-hilfe"><?php p($l->t('If the link got into the wrong hands: A new link replaces the old one.')); ?></p>
					<button type="submit"><?php p($l->t('Create a new link')); ?></button>
				</form>

				<form method="post" action="<?php p($url('manage.linkAccount', ['id' => $id])); ?>" class="mm-formular mm-nebenformular">
					<input type="hidden" name="requesttoken" value="<?php p($token); ?>">
					<label for="konto-<?php p((string)$id); ?>"><?php p($l->t('Now has an account')); ?></label>
					<select id="konto-<?php p((string)$id); ?>" name="account" required>
						<option value=""><?php p($l->t('Please choose')); ?></option>
						<?php foreach ($_['accounts'] as $uid => $name): ?>
							<option value="<?php p((string)$uid); ?>"><?php p($name); ?></option>
						<?php endforeach; ?>
					</select>
					<p class="mm-hilfe"><?php p($l->t('All duties move to the account. The entry on this list and the personal link are removed.')); ?></p>
					<button type="submit"><?php p($l->t('Move duties to the account')); ?></button>
				</form>

				<form method="post" action="<?php p($url('manage.deletePerson', ['id' => $id])); ?>" class="mm-nebenformular">
					<input type="hidden" name="requesttoken" value="<?php p($token); ?>">
					<p class="mm-hilfe"><?php p($l->t('Removes the name and all entries. The duties are open again. This cannot be undone.')); ?></p>
					<button type="submit" class="mm-loeschen"><?php p($l->t('Remove from the list')); ?></button>
				</form>
			</details>
		</li>
		<?php endforeach; ?>
	</ul>
</div>
</div>
