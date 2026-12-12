<?php
/**
 * Team-Bereich: eine Veranstaltung mit allen Posten und Zusagen.
 *
 * @var array $_
 * @var \OCP\IL10N $l
 */
use OCA\Mitmachen\Service\Texte;
use OCA\Mitmachen\Service\Zeit;

$url = $_['url'];
/** @var \OCA\Mitmachen\Db\Event $e */
$e = $_['event'];
$_['active'] = $_['past'] ? 'frueher' : 'kommend';
$kinds = [
	'attend' => $l->t('Attend'),
	'bring' => $l->t('Bring something'),
	'help' => $l->t('Help'),
	'team' => $l->t('Join the team'),
];
$closed = [
	'full' => $l->t('Full'),
	'deadline' => $l->t('The deadline has passed.'),
	'past' => $l->t('The event is over.'),
];
?>
<div id="app-content" class="mm-seite">
<div class="mm-inhalt mm-schmal">
	<?php require __DIR__ . '/team-kopf.php'; ?>

	<header class="mm-va-kopf">
		<h2><?php p($e->getTitle()); ?></h2>
		<p class="mm-termin-wann"><?php p(Zeit::dateLong($e->getStartsAt())); ?>, <?php p(Zeit::time($e->getStartsAt())); ?> <?php p($l->t('o’clock')); ?><?php if ($e->getLocation() !== null): ?> · <?php p($e->getLocation()); ?><?php endif; ?></p>
		<ul class="mm-angaben">
			<li><span class="mm-leise"><?php p($l->t('Public page')); ?>:</span> <a href="<?php p($_['publicUrl']); ?>"><?php p($_['publicUrl']); ?></a></li>
			<li><span class="mm-leise"><?php p($l->t('Contact person')); ?>:</span> <?php p($_['contact'] ?? '–'); ?><?php if ($_['deputy'] !== null): ?> · <span class="mm-leise"><?php p($l->t('Deputy')); ?>:</span> <?php p($_['deputy']); ?><?php endif; ?></li>
			<?php if ($e->getPhone() !== null): ?>
				<li><span class="mm-leise"><?php p($l->t('Phone for questions')); ?>:</span> <?php p($e->getPhone()); ?></li>
			<?php endif; ?>
		</ul>
	</header>

	<?php if ($_['past']): ?>
		<p class="mm-leise"><?php p($l->t('This event is over.')); ?></p>
	<?php endif; ?>

	<nav class="mm-aktionen" aria-label="<?php p($l->t('Actions for this event')); ?>">
		<a class="button" href="<?php p($url('team_edit.editEvent', ['id' => $e->getId()])); ?>"><?php p($l->t('Edit event')); ?></a>
		<?php if ($e->getExternalUrl() === null): ?>
			<a class="button" href="<?php p($url('team_edit.newItem', ['id' => $e->getId()])); ?>"><?php p($l->t('Add item')); ?></a>
		<?php endif; ?>
		<a class="button" href="<?php p($url('team_edit.copyForm', ['id' => $e->getId()])); ?>"><?php p($l->t('Copy for next year')); ?></a>
		<a class="button" href="<?php p($url('team_print.aushang', ['id' => $e->getId()])); ?>"><?php p($l->t('Print notice')); ?></a>
		<?php if ($e->getExternalUrl() === null): ?>
			<a class="button" href="<?php p($url('team_print.liste', ['id' => $e->getId()])); ?>"><?php p($l->t('Checklist')); ?></a>
		<?php endif; ?>
	</nav>

	<section class="mm-anfragen" id="anfragen">
		<h3><?php p($l->t('People who have been asked')); ?></h3>
		<p class="mm-hilfe"><?php p($l->t('For when it is settled who takes part, but not yet who does what: The people you ask see this event on their dashboard under “Requests for me” and respond there.')); ?></p>
		<?php if ($_['board'] === []): ?>
			<p class="mm-leise"><?php p($l->t('Nobody has been asked yet.')); ?></p>
		<?php else:
			$answered = count(array_filter($_['board'], static fn (array $row): bool => !$row['ask']->isOpen()));
			?>
			<p class="mm-stand"><?php p($l->t('%1$s of %2$s have responded.', [(string)$answered, (string)count($_['board'])])); ?></p>
			<ul class="mm-zusagen">
				<?php foreach ($_['board'] as $row):
					/** @var \OCA\Mitmachen\Db\Ask $a */
					$a = $row['ask'];
					$posts = array_map(static fn (array $pair): string => Texte::postenZeile($pair[0]), $row['posts']);
					?>
					<li class="mm-anfrage">
						<div>
							<strong><?php p($row['name']); ?></strong>
							– <?php if ($a->isOpen()): ?><span class="mm-va-fehlt"><?php p(Texte::werMacht($a->getState(), $a->getAnswer(), $posts)); ?></span><?php else: ?><?php p(Texte::werMacht($a->getState(), $a->getAnswer(), $posts)); ?><?php endif; ?>
							<?php if ($a->getHint() !== null): ?><span class="mm-leise"> · <?php p($l->t('Suggestion: %s', [$a->getHint()])); ?></span><?php endif; ?>
							<?php if ($a->getAnsweredAt() !== null): ?><span class="mm-leise"> · <?php p($l->t('responded on %s', [Zeit::dateNumeric($a->getAnsweredAt())])); ?></span><?php endif; ?>
						</div>
						<form method="post" action="<?php p($url('team.unask', ['id' => $a->getId()])); ?>">
							<input type="hidden" name="requesttoken" value="<?php p($_['requesttoken']); ?>">
							<button type="submit" aria-label="<?php p($l->t('Remove %s', [$row['name']])); ?>"><?php p($l->t('Remove')); ?></button>
						</form>
					</li>
				<?php endforeach; ?>
			</ul>
		<?php endif; ?>

		<?php if (!$_['past']): ?>
			<details class="mm-eintragen">
				<summary><?php p($_['board'] === [] ? $l->t('Ask someone') : $l->t('Ask another person')); ?></summary>
				<form method="post" action="<?php p($url('team.ask', ['id' => $e->getId()])); ?>" class="mm-formular">
					<input type="hidden" name="requesttoken" value="<?php p($_['requesttoken']); ?>">
					<label for="mm-wer"><?php p($l->t('Person')); ?></label>
					<select id="mm-wer" name="who">
						<option value=""><?php p($l->t('Please choose')); ?></option>
						<?php foreach ($_['candidates']['users'] as $uid => $name): ?>
							<option value="<?php p((string)$uid); ?>"><?php p($name); ?></option>
						<?php endforeach; ?>
					</select>
					<label for="mm-gruppe"><?php p($l->t('Or everyone in a group')); ?></label>
					<select id="mm-gruppe" name="group">
						<option value=""><?php p($l->t('Please choose')); ?></option>
						<?php foreach ($_['candidates']['groups'] as $gid => $name): ?>
							<option value="<?php p((string)$gid); ?>"><?php p($name); ?></option>
						<?php endforeach; ?>
					</select>
					<label for="mm-vorschlag"><?php p($l->t('Suggestion (optional)')); ?></label>
					<input id="mm-vorschlag" name="hint" type="text" maxlength="200" autocomplete="off" aria-describedby="mm-vorschlag-hilfe">
					<p class="mm-hilfe" id="mm-vorschlag-hilfe"><?php p($l->t('What this person could take on, for example “Bake a cake”. They can accept it with one click or write something else.')); ?></p>
					<button type="submit" class="primary"><?php p($l->t('Ask')); ?></button>
				</form>
				<p class="mm-hilfe"><?php p($l->t('Removing a request also deletes the response and what this person has taken on for this event.')); ?></p>
			</details>
		<?php endif; ?>

		<?php if ($_['board'] !== []): ?>
			<h4><label for="mm-wer-macht-was"><?php p($l->t('Who does what – text to copy')); ?></label></h4>
			<p class="mm-hilfe"><?php p($l->t('Contains names: Please pass it on only among those involved.')); ?></p>
			<textarea id="mm-wer-macht-was" class="mm-kopiertext" readonly rows="<?php p((string)min(20, substr_count($_['whoDoesWhat'], "\n") + 2)); ?>"><?php p($_['whoDoesWhat']); ?></textarea>
		<?php endif; ?>
	</section>

	<?php if ($e->getExternalUrl() !== null): ?>
		<p><?php p($l->t('This event has an external sign-up. The public page only shows this link:')); ?> <a href="<?php p($e->getExternalUrl()); ?>" rel="noopener noreferrer"><?php p($e->getExternalUrl()); ?></a></p>
	<?php else: ?>
		<?php if (!$_['past'] && $_['hasPublicItems']): ?>
			<section class="mm-kasten">
				<h3><label for="mm-fehlt-text"><?php p($l->t('Still missing – text to copy')); ?></label></h3>
				<p class="mm-hilfe"><?php p($l->t('For announcements, notices and messengers.')); ?></p>
				<textarea id="mm-fehlt-text" class="mm-kopiertext" readonly rows="9"><?php p($_['missingText']); ?></textarea>
			</section>
		<?php endif; ?>

		<?php if ($_['withStatus'] === []): ?>
			<p class="mm-leer"><?php p($l->t('This event has no items yet, so nobody can sign up.')); ?> <a href="<?php p($url('team_edit.newItem', ['id' => $e->getId()])); ?>"><?php p($l->t('Add item')); ?></a></p>
		<?php endif; ?>

		<?php foreach ($_['withStatus'] as [$item, $status]):
			/** @var \OCA\Mitmachen\Db\Item $item */
			$list = $_['signups'][$item->getId()] ?? [];
			$slot = Zeit::slot($item->getSlotStartsAt(), $item->getSlotEndsAt());
			?>
			<section class="mm-posten" id="posten-<?php p((string)$item->getId()); ?>">
				<p class="mm-art"><?php p($kinds[$item->getKind()] ?? $item->getKind()); ?><?php if ($item->isInternal()): ?> <span class="mm-marke"><?php p($l->t('only for people who have been asked')); ?></span><?php endif; ?></p>
				<h3><?php p($item->getTitle()); ?><?php if ($slot !== null): ?> <span class="mm-leise">· <?php p($slot); ?></span><?php endif; ?></h3>
				<?php if ($item->getHint() !== null): ?><p class="mm-leise"><?php p($item->getHint()); ?></p><?php endif; ?>
				<p class="mm-stand"><?php p(Texte::stand($item, $status)); ?>
					<?php if (!$status['open'] && $status['closed_reason'] !== null): ?> · <?php p($closed[$status['closed_reason']] ?? ''); ?><?php endif; ?>
					<?php if ($item->getDeadline() !== null): ?> · <?php p($l->t('Sign-ups until %s', [Zeit::dateLong($item->getDeadline())])); ?><?php endif; ?>
				</p>
				<?php if ($list === []): ?>
					<p class="mm-leise"><?php p($l->t('No sign-ups yet.')); ?></p>
				<?php else: ?>
					<ul class="mm-zusagen">
						<?php foreach ($list as $s):
							/** @var \OCA\Mitmachen\Db\Signup $s */
							$contact = $s->getContact();
							?>
							<li>
								<div>
									<strong><?php p($s->getName() ?? $l->t('(name deleted)')); ?></strong>
									– <?php p(Texte::umfang($item, $s->getCount(), null)); ?><?php if ($s->getWhat() !== null): ?> (<?php p($s->getWhat()); ?>)<?php endif; ?>
									<?php if ($s->isByTeam()): ?><span class="mm-marke"><?php p($l->t('entered by the team')); ?></span><?php endif; ?>
									<?php if ($s->getUid() !== null): ?><span class="mm-marke"><?php p($l->t('asked')); ?></span><?php endif; ?>
								</div>
								<?php if ($contact !== null): ?>
									<div>
										<?php if (str_contains($contact, '@')): ?>
											<a href="mailto:<?php p($contact); ?>"><?php p($contact); ?></a>
										<?php else: ?>
											<a href="tel:<?php p((string)preg_replace('/[^0-9+]/', '', $contact)); ?>"><?php p($contact); ?></a>
										<?php endif; ?>
										<?php if ($s->getConsentAt() !== null): ?><span class="mm-leise"> · <?php p($l->t('Consent given on %s', [Zeit::dateNumeric($s->getConsentAt())])); ?></span><?php endif; ?>
									</div>
								<?php endif; ?>
								<?php if ($s->getMessage() !== null): ?>
									<div class="mm-nachricht">„<?php p($s->getMessage()); ?>“</div>
								<?php endif; ?>
								<details class="mm-zuruecknehmen">
									<summary><?php p($l->t('Withdraw')); ?></summary>
									<form method="post" action="<?php p($url('team.cancel', ['id' => $s->getId()])); ?>">
										<input type="hidden" name="requesttoken" value="<?php p($_['requesttoken']); ?>">
										<span><?php p($l->t('The sign-up is deleted. The contact person is told by email.')); ?></span>
										<button type="submit" class="mm-loeschen" aria-label="<?php p($l->t('Really withdraw the sign-up of %s', [$s->getName() ?? $l->t('(name deleted)')])); ?>"><?php p($l->t('Really withdraw')); ?></button>
									</form>
								</details>
							</li>
						<?php endforeach; ?>
					</ul>
				<?php endif; ?>

				<div class="mm-posten-fuss">
					<?php if ($status['open']):
						$fid = 'e' . $item->getId();
						?>
						<details class="mm-eintragen">
							<summary><?php p($l->t('Enter for someone')); ?></summary>
							<p class="mm-hilfe"><?php p($l->t('For example after a phone call, from a slip of paper or from a conversation.')); ?></p>
							<form method="post" action="<?php p($url('team.enter', ['id' => $item->getId()])); ?>" class="mm-formular">
								<input type="hidden" name="requesttoken" value="<?php p($_['requesttoken']); ?>">
								<label for="<?php p($fid); ?>-name"><?php p($l->t('Name')); ?></label>
								<input id="<?php p($fid); ?>-name" name="name" type="text" maxlength="80" required autocomplete="off">
								<?php if ($item->getKind() !== 'team'): ?>
									<label for="<?php p($fid); ?>-count"><?php p($item->getKind() === 'bring' ? $l->t('How many?') : $l->t('How many people?')); ?></label>
									<input id="<?php p($fid); ?>-count" name="count" type="number" class="mm-anzahl" min="1" max="<?php p((string)min(100, $status['remaining'] ?? 100)); ?>" value="1" inputmode="numeric" required>
								<?php endif; ?>
								<?php if ($item->getKind() === 'bring'): ?>
									<label for="<?php p($fid); ?>-what"><?php p($l->t('What exactly? (optional)')); ?></label>
									<input id="<?php p($fid); ?>-what" name="what" type="text" maxlength="80" autocomplete="off">
								<?php endif; ?>
								<label for="<?php p($fid); ?>-contact"><?php p($item->getKind() === 'team' ? $l->t('Email or phone') : $l->t('Email or phone (optional)')); ?></label>
								<input id="<?php p($fid); ?>-contact" name="contact" type="text" maxlength="120" autocomplete="off">
								<label class="mm-haken">
									<input type="checkbox" name="consent" value="1">
									<?php p($l->t('The person agrees that their email address or phone number is stored for this event.')); ?>
								</label>
								<label for="<?php p($fid); ?>-message"><?php p($l->t('Message (optional)')); ?></label>
								<input id="<?php p($fid); ?>-message" name="message" type="text" maxlength="1000" autocomplete="off">
								<button type="submit" class="primary"><?php p($l->t('Enter sign-up')); ?></button>
							</form>
						</details>
					<?php endif; ?>
					<a href="<?php p($url('team_edit.editItem', ['id' => $item->getId()])); ?>"><?php p($l->t('Edit item')); ?><span class="hidden-visually">: <?php p($item->getTitle()); ?></span></a>
				</div>
			</section>
		<?php endforeach; ?>
	<?php endif; ?>
</div>
</div>
