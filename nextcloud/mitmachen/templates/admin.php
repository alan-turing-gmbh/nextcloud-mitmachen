<?php
/**
 * Verwaltung → Mitmachen
 *
 * @var array $_
 * @var \OCP\IL10N $l
 */
?>
<div id="mitmachen-allgemein" class="section">
	<h2><?php p($l->t('Name and e-mails')); ?></h2>
	<p class="settings-hint"><?php p($l->t('The name appears in the header of the public pages, in the page title and as the sender of all e-mails. Without an entry, the name from Administration → Theming is used.')); ?></p>
	<form method="post" action="<?php p($_['generalUrl']); ?>" class="mitmachen-form mitmachen-spalte">
		<input type="hidden" name="requesttoken" value="<?php p($_['requesttoken']); ?>">
		<label for="mitmachen-name"><?php p($l->t('Name of the organisation')); ?></label>
		<input id="mitmachen-name" name="orgName" type="text" maxlength="<?php p((string)$_['maxLength']); ?>" value="<?php p($_['orgName']); ?>" placeholder="<?php p($_['orgNameDefault']); ?>">
		<p class="settings-hint"><?php p($l->t('For example: Protestant Parish of Sample Town, or Sample Town Sports Club')); ?></p>
		<label for="mitmachen-gruss"><?php p($l->t('Signature in e-mails')); ?></label>
		<input id="mitmachen-gruss" name="signature" type="text" maxlength="<?php p((string)$_['maxLength']); ?>" value="<?php p($_['signature']); ?>" placeholder="<?php p($_['signatureDefault']); ?>">
		<p class="settings-hint"><?php p($l->t('Appears below “Kind regards”, for example “Your parish” or “Your club board”. Without an entry: the name.')); ?></p>
		<button type="submit" class="primary"><?php p($l->t('Save')); ?></button>
	</form>
</div>

<div id="mitmachen-dienstplan" class="section">
	<h2><?php p($l->t('Duty roster')); ?></h2>
	<p class="settings-hint">
		<?php p($_['b']->t('adminHint')); ?>
		<a href="<?php p($_['planUrl']); ?>"><?php p($l->t('Open the duty roster')); ?></a>
	</p>
	<form method="post" action="<?php p($_['plannerUrl']); ?>" class="mitmachen-form mitmachen-spalte">
		<input type="hidden" name="requesttoken" value="<?php p($_['requesttoken']); ?>">
		<input type="hidden" name="roster" value="1">
		<fieldset>
			<legend><?php p($l->t('What the appointments in the duty roster are called')); ?></legend>
			<div class="mitmachen-begriffe">
				<div>
					<label for="mitmachen-einzahl"><?php p($l->t('Singular')); ?></label>
					<input id="mitmachen-einzahl" name="termOne" type="text" maxlength="<?php p((string)$_['maxTerm']); ?>" value="<?php p($_['termOne']); ?>" placeholder="<?php p($l->t('Appointment')); ?>">
				</div>
				<div>
					<label for="mitmachen-mehrzahl"><?php p($l->t('Plural')); ?></label>
					<input id="mitmachen-mehrzahl" name="termMany" type="text" maxlength="<?php p((string)$_['maxTerm']); ?>" value="<?php p($_['termMany']); ?>" placeholder="<?php p($l->t('Appointments')); ?>">
				</div>
			</div>
			<p class="settings-hint"><?php p($l->t('For example: service and services, rehearsal and rehearsals, shift and shifts. Without an entry: appointment and appointments.')); ?></p>
			<p class="settings-hint"><?php p($l->t('In the duty roster this reads, for example: “%1$s” and “%2$s”', [$_['b']->t('new'), $_['b']->t('none')])); ?></p>
			<label class="mitmachen-wahl"><input type="checkbox" name="colours" value="1"<?php if ($_['colours']): ?> checked<?php endif; ?>> <?php p($l->t('Colour marker for each appointment, for example the liturgical colour')); ?></label>
		</fieldset>
		<label for="mitmachen-planer"><?php p($l->t('Who manages the duty roster')); ?></label>
		<select id="mitmachen-planer" name="plannerGroup">
			<option value=""><?php p($l->t('Administrators only')); ?></option>
			<?php foreach ($_['groups'] as $gid => $name): ?>
				<option value="<?php p((string)$gid); ?>"<?php if ($_['plannerGroup'] === (string)$gid): ?> selected<?php endif; ?>><?php p($l->t('Administrators and the group %s', [$name])); ?></option>
			<?php endforeach; ?>
		</select>
		<button type="submit" class="primary"><?php p($l->t('Save')); ?></button>
	</form>
</div>

<div id="mitmachen-admin" class="section">
	<h2><?php p($l->t('Mitmach pages')); ?></h2>
	<p class="settings-hint">
		<?php p($l->t('Every call for help gets a public page. People sign up there without an account. The team sees in Nextcloud who has signed up, with contact details and messages.')); ?>
	</p>
	<p><?php p($l->t('Address for notices, newsletters and the QR code:')); ?> <a href="<?php p($_['publicUrl']); ?>"><?php p($_['publicUrl']); ?></a></p>
	<p><?php p($l->n('%n event is stored.', '%n events are stored.', $_['eventCount'])); ?></p>
	<form method="post" action="<?php p($_['teamUrl']); ?>" class="mitmachen-form">
		<input type="hidden" name="requesttoken" value="<?php p($_['requesttoken']); ?>">
		<label for="mitmachen-team"><?php p($l->t('Who belongs to the Mitmach team')); ?></label>
		<select id="mitmachen-team" name="teamGroup">
			<option value=""><?php p($l->t('Administrators only')); ?></option>
			<?php foreach ($_['groups'] as $gid => $name): ?>
				<option value="<?php p((string)$gid); ?>"<?php if ($_['teamGroup'] === (string)$gid): ?> selected<?php endif; ?>><?php p($l->t('Administrators and the group %s', [$name])); ?></option>
			<?php endforeach; ?>
		</select>
		<button type="submit" class="primary"><?php p($l->t('Save')); ?></button>
	</form>
	<p class="settings-hint"><a href="<?php p($_['teamPage']); ?>"><?php p($l->t('Open the team area')); ?></a></p>
</div>

<div id="mitmachen-einlesen" class="section">
	<h2><?php p($l->t('Import data')); ?></h2>
	<p class="settings-hint"><?php p($l->t('Try first: a trial run only reads the file and reports what would happen; nothing is saved. Uploaded files are only read for this run and are not kept.')); ?></p>

	<form method="post" action="<?php p($_['importRosterUrl']); ?>" enctype="multipart/form-data" class="mitmachen-form mitmachen-spalte">
		<input type="hidden" name="requesttoken" value="<?php p($_['requesttoken']); ?>">
		<h3><?php p($l->t('Duty roster table')); ?></h3>
		<p class="settings-hint"><?php p($l->t('A Markdown table as it comes from the spreadsheet, one row per date. Names become people without an account. Which duties only certain groups may take is set afterwards under Duty roster → Duties.')); ?></p>
		<label for="mitmachen-einlesen-dienstplan"><?php p($l->t('File')); ?></label>
		<input id="mitmachen-einlesen-dienstplan" name="datei" type="file" accept=".md,.txt,text/markdown,text/plain" required>
		<label for="mitmachen-einlesen-jahr"><?php p($l->t('Year')); ?></label>
		<input id="mitmachen-einlesen-jahr" name="jahr" type="number" min="2000" max="2100" placeholder="<?php p($l->t('from the heading of the file')); ?>">
		<label for="mitmachen-einlesen-leer"><?php p($l->t('Empty cells mean')); ?></label>
		<select id="mitmachen-einlesen-leer" name="leer">
			<option value="offen"><?php p($l->t('open, someone is still needed')); ?></option>
			<option value="nicht-noetig"><?php p($l->t('not needed this time')); ?></option>
		</select>
		<label class="mitmachen-wahl"><input type="checkbox" name="ersetzen" value="1"> <?php p($l->t('Delete all entries of this year first')); ?></label>
		<div class="mitmachen-knoepfe">
			<button type="submit" name="modus" value="probe" class="primary"><?php p($l->t('Trial run')); ?></button>
			<button type="submit" name="modus" value="einlesen"><?php p($l->t('Import')); ?></button>
		</div>
	</form>

	<form method="post" action="<?php p($_['importEventsUrl']); ?>" enctype="multipart/form-data" class="mitmachen-form mitmachen-spalte">
		<input type="hidden" name="requesttoken" value="<?php p($_['requesttoken']); ?>">
		<h3><?php p($l->t('Events (JSON)')); ?></h3>
		<p class="settings-hint"><?php p($l->t('Events with their posts in the format of beispiel-termine.json. Events whose short name already exists are skipped.')); ?></p>
		<label for="mitmachen-einlesen-termine"><?php p($l->t('File')); ?></label>
		<input id="mitmachen-einlesen-termine" name="datei" type="file" accept=".json,application/json" required>
		<div class="mitmachen-knoepfe">
			<button type="submit" name="modus" value="probe" class="primary"><?php p($l->t('Trial run')); ?></button>
			<button type="submit" name="modus" value="einlesen"><?php p($l->t('Import')); ?></button>
		</div>
	</form>

	<form method="post" action="<?php p($_['importLegacyUrl']); ?>" enctype="multipart/form-data" class="mitmachen-form mitmachen-spalte">
		<input type="hidden" name="requesttoken" value="<?php p($_['requesttoken']); ?>">
		<h3><?php p($l->t('Take over from the previous Mitmach app')); ?></h3>
		<p class="settings-hint"><?php p($l->t('The export file of the previous app with events, posts and sign-ups. Links from old confirmation e-mails keep working. The file contains names and contact details: delete it afterwards.')); ?></p>
		<label for="mitmachen-einlesen-alt"><?php p($l->t('File')); ?></label>
		<input id="mitmachen-einlesen-alt" name="datei" type="file" accept=".json,application/json" required>
		<div class="mitmachen-knoepfe">
			<button type="submit" name="modus" value="probe" class="primary"><?php p($l->t('Trial run')); ?></button>
			<button type="submit" name="modus" value="einlesen"><?php p($l->t('Import')); ?></button>
		</div>
	</form>
</div>
