<?php
/**
 * Team-Bereich: Veranstaltung anlegen oder ändern.
 *
 * @var array $_
 * @var \OCP\IL10N $l
 */
$url = $_['url'];
/** @var \OCA\Mitmachen\Db\Event|null $e */
$e = $_['event'];
$v = $_['values'];
$err = $_['errors'];
$_['active'] = 'kommend';
$action = $e === null ? $url('team_edit.createEvent') : $url('team_edit.updateEvent', ['id' => $e->getId()]);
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

	<p class="mm-zurueck"><a href="<?php p($e === null ? $url('team.index') : $url('team.event', ['id' => $e->getId()])); ?>">← <?php p($e === null ? $l->t('Back to the overview') : $l->t('Back to the event')); ?></a></p>
	<h2><?php p($_['pageTitle']); ?></h2>

	<?php if ($err !== []): ?>
		<div class="mm-meldung mm-meldung-fehler" role="alert"><span><?php p($l->t('Not saved yet. Please check the marked fields.')); ?></span></div>
	<?php endif; ?>

	<form method="post" action="<?php p($action); ?>" class="mm-formular mm-formular-gross" novalidate>
		<input type="hidden" name="requesttoken" value="<?php p($_['requesttoken']); ?>">

		<label for="f-title"><?php p($l->t('Title')); ?></label>
		<input id="f-title" name="title" type="text" maxlength="255" required value="<?php p($v['title']); ?>"<?php $attr('title'); ?>>
		<p class="mm-hilfe"><?php p($l->t('For example “Coffee stand at the village fair”.')); ?></p>
		<?php $fehler('title'); ?>

		<label for="f-slug"><?php p($l->t('Short name for the address')); ?></label>
		<input id="f-slug" name="slug" type="text" maxlength="60" required autocapitalize="none" autocomplete="off" spellcheck="false" value="<?php p($v['slug']); ?>"<?php $attr('slug'); ?>>
		<p class="mm-hilfe"><?php p($l->t('Only lower-case letters, digits and hyphens. The page is then called %s', [$_['publicBase'] . ($v['slug'] !== '' ? $v['slug'] : 'kurzname')])); ?></p>
		<?php if ($e !== null): ?><p class="mm-hilfe"><?php p($l->t('If you change the short name, links and QR codes that are already printed no longer work.')); ?></p><?php endif; ?>
		<?php $fehler('slug'); ?>

		<div class="mm-paar">
			<div>
				<label for="f-starts_at"><?php p($l->t('Start')); ?></label>
				<input id="f-starts_at" name="starts_at" type="datetime-local" required value="<?php p($v['starts_at']); ?>"<?php $attr('starts_at'); ?>>
				<?php $fehler('starts_at'); ?>
			</div>
			<div>
				<label for="f-ends_at"><?php p($l->t('End')); ?></label>
				<input id="f-ends_at" name="ends_at" type="datetime-local" required value="<?php p($v['ends_at']); ?>"<?php $attr('ends_at'); ?>>
				<?php $fehler('ends_at'); ?>
			</div>
		</div>

		<label for="f-location"><?php p($l->t('Place')); ?></label>
		<input id="f-location" name="location" type="text" maxlength="255" value="<?php p($v['location']); ?>"<?php $attr('location'); ?>>
		<?php $fehler('location'); ?>

		<label for="f-description"><?php p($l->t('Description')); ?></label>
		<textarea id="f-description" name="description" rows="4" maxlength="4000"<?php $attr('description'); ?>><?php p($v['description']); ?></textarea>
		<?php $fehler('description'); ?>

		<div class="mm-paar">
			<div>
				<label for="f-contact_uid"><?php p($l->t('Contact person')); ?></label>
				<select id="f-contact_uid" name="contact_uid">
					<option value=""><?php p($l->t('– nobody –')); ?></option>
					<?php foreach ($_['contacts'] as $uid => $name): ?>
						<option value="<?php p((string)$uid); ?>"<?php if ((string)$uid === $v['contact_uid']): ?> selected<?php endif; ?>><?php p($name); ?></option>
					<?php endforeach; ?>
				</select>
			</div>
			<div>
				<label for="f-deputy_uid"><?php p($l->t('Deputy')); ?></label>
				<select id="f-deputy_uid" name="deputy_uid">
					<option value=""><?php p($l->t('– nobody –')); ?></option>
					<?php foreach ($_['contacts'] as $uid => $name): ?>
						<option value="<?php p((string)$uid); ?>"<?php if ((string)$uid === $v['deputy_uid']): ?> selected<?php endif; ?>><?php p($name); ?></option>
					<?php endforeach; ?>
				</select>
			</div>
		</div>
		<p class="mm-hilfe"><?php p($l->t('Both get an email for every sign-up and every cancellation, to the address of their account.')); ?></p>

		<label for="f-phone"><?php p($l->t('Phone for questions')); ?></label>
		<input id="f-phone" name="phone" type="tel" maxlength="50" value="<?php p($v['phone']); ?>"<?php $attr('phone'); ?>>
		<p class="mm-hilfe"><?php p($l->t('It is shown on the public page, on the notice and in the emails.')); ?></p>
		<?php $fehler('phone'); ?>

		<label for="f-external_url"><?php p($l->t('External sign-up link (optional)')); ?></label>
		<input id="f-external_url" name="external_url" type="url" maxlength="500" value="<?php p($v['external_url']); ?>"<?php $attr('external_url'); ?>>
		<p class="mm-hilfe"><?php p($l->t('Only for registrations with address, date of birth or payment, for example retreats. The public page then shows only this link.')); ?></p>
		<?php $fehler('external_url'); ?>

		<div class="mm-knoepfe">
			<button type="submit" class="primary"><?php p($l->t('Save')); ?></button>
			<a class="button" href="<?php p($e === null ? $url('team.index') : $url('team.event', ['id' => $e->getId()])); ?>"><?php p($l->t('Cancel')); ?></a>
		</div>
	</form>

	<?php if ($e !== null): ?>
	<details class="mm-gefahr">
		<summary><?php p($l->t('Delete this event')); ?></summary>
		<p><?php p($l->t('The event is deleted with all its items, sign-ups and requests. This cannot be undone.')); ?>
			<?php if ($_['signups'] > 0): ?><strong><?php p($l->n('There is %n sign-up.', 'There are %n sign-ups.', $_['signups'])); ?></strong><?php endif; ?></p>
		<form method="post" action="<?php p($url('team_edit.deleteEvent', ['id' => $e->getId()])); ?>">
			<input type="hidden" name="requesttoken" value="<?php p($_['requesttoken']); ?>">
			<button type="submit" class="mm-loeschen"><?php p($l->t('Delete for good')); ?></button>
		</form>
	</details>
	<?php endif; ?>
</div>
</div>
