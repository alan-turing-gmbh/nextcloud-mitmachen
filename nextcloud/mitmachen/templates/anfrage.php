<?php
/**
 * Meine Rückmeldung zu einer Veranstaltung, für die ich angefragt bin:
 * dabei oder nicht, was ich übernehme, und die Posten zum Übernehmen.
 *
 * @var array $_
 * @var \OCP\IL10N $l
 */
use OCA\Mitmachen\Db\Ask;
use OCA\Mitmachen\Service\AskRules;
use OCA\Mitmachen\Service\Texte;
use OCA\Mitmachen\Service\Zeit;

$url = $_['url'];
/** @var \OCA\Mitmachen\Db\Event $e */
$e = $_['event'];
/** @var Ask $a */
$a = $_['ask'];
$past = $_['past'];
$token = $_['requesttoken'];
$allDay = Zeit::local($e->getStartsAt())->format('H:i') === '00:00';
$kinds = [
	'attend' => $l->t('Attend'),
	'bring' => $l->t('Bring something'),
	'help' => $l->t('Help'),
	'team' => $l->t('Join the team'),
];
$closed = [
	'full' => $l->t('Nothing is open here any more.'),
	'deadline' => $l->t('The deadline has passed.'),
	'past' => $l->t('The event is over.'),
];
?>
<div id="app-content" class="mm-seite">
<div class="mm-inhalt mm-schmal">
	<?php require __DIR__ . '/teil-kopf.php'; ?>

	<p class="mm-zurueck"><a href="<?php p($url('ask.index')); ?>">← <?php p($l->t('All requests for me')); ?></a></p>

	<header class="mm-va-kopf">
		<h2><?php p($e->getTitle()); ?></h2>
		<p class="mm-termin-wann"><?php p(Zeit::dateLong($e->getStartsAt())); ?><?php if (!$allDay): ?>, <?php p(Zeit::time($e->getStartsAt())); ?> <?php p($l->t('o’clock')); ?><?php endif; ?><?php if ($e->getLocation() !== null): ?> · <?php p($e->getLocation()); ?><?php endif; ?></p>
		<?php if ($e->getDescription() !== null): ?>
			<p class="mm-beschreibung"><?php p($e->getDescription()); ?></p>
		<?php endif; ?>
		<?php if ($_['contact'] !== null || $e->getPhone() !== null): ?>
			<p class="mm-leise">
				<?php if ($_['contact'] !== null): ?><?php p($l->t('Contact person')); ?>: <?php p($_['contact']); ?><?php endif; ?>
				<?php if ($_['contact'] !== null && $e->getPhone() !== null): ?> · <?php endif; ?>
				<?php if ($e->getPhone() !== null): ?><?php p($l->t('Phone for questions')); ?>: <?php p($e->getPhone()); ?><?php endif; ?>
			</p>
		<?php endif; ?>
	</header>

	<section class="mm-kasten mm-rueckmeldung" id="rueckmeldung">
		<h3><?php p($l->t('Your response')); ?></h3>
		<?php if ($a->getState() === Ask::YES): ?>
			<p><span class="mm-ich"><?php p($l->t('You are taking part.')); ?></span><?php if ($a->getAnswer() !== null): ?> <?php p($l->t('You take on: %s', [$a->getAnswer()])); ?><?php endif; ?></p>
		<?php elseif ($a->getState() === Ask::NO): ?>
			<p><strong><?php p($l->t('You have said that you cannot make it.')); ?></strong></p>
		<?php elseif (!$past): ?>
			<p><strong class="mm-va-fehlt"><?php p($l->t('The team asks you to respond: Are you taking part, and what will you take on?')); ?></strong></p>
		<?php endif; ?>
		<?php if ($a->getHint() !== null): ?>
			<p><?php p($l->t('Suggestion from the team:')); ?> <strong><?php p($a->getHint()); ?></strong></p>
		<?php endif; ?>

		<?php if ($past): ?>
			<p class="mm-leise"><?php p($l->t('This event is over.')); ?></p>
		<?php else: ?>
			<form method="post" action="<?php p($url('ask.answer', ['id' => $e->getId()])); ?>" class="mm-formular">
				<input type="hidden" name="requesttoken" value="<?php p($token); ?>">
				<label for="mm-antwort"><?php p($l->t('What will you take on?')); ?></label>
				<input id="mm-antwort" name="answer" type="text" maxlength="<?php p((string)AskRules::MAX); ?>" autocomplete="off" aria-describedby="mm-antwort-hilfe"
					value="<?php p($a->getAnswer() ?? ($a->isOpen() ? (string)$a->getHint() : '')); ?>">
				<p class="mm-hilfe" id="mm-antwort-hilfe"><?php p($l->t('In your own words. If you do not know yet, leave the field empty and add it later.')); ?></p>
				<div class="mm-knoepfe">
					<button type="submit" name="state" value="yes" class="primary"><?php p($a->getState() === Ask::YES ? $l->t('Save') : $l->t('I am taking part')); ?></button>
					<button type="submit" name="state" value="no"><?php p($l->t('I cannot make it')); ?></button>
				</div>
			</form>
		<?php endif; ?>
	</section>

	<?php if ($e->getExternalUrl() !== null): ?>
		<p><?php p($l->t('Sign-up for this event:')); ?> <a href="<?php p($e->getExternalUrl()); ?>" rel="noopener noreferrer"><?php p($e->getExternalUrl()); ?></a></p>
	<?php elseif ($_['withStatus'] !== []): ?>
		<h3><?php p($l->t('What is needed')); ?></h3>
		<?php if (!$past): ?>
			<p class="mm-hilfe"><?php p($l->t('Take something on with one click. That also counts as your response.')); ?></p>
		<?php endif; ?>
		<?php foreach ($_['withStatus'] as [$item, $status]):
			/** @var \OCA\Mitmachen\Db\Item $item */
			$id = $item->getId();
			$own = $_['mine'][$id] ?? null;
			$others = $_['others'][$id] ?? [];
			$slot = Zeit::slot($item->getSlotStartsAt(), $item->getSlotEndsAt());
			$max = $status['remaining'] === null ? 100 : min(100, $status['remaining']);
			?>
			<section class="mm-posten<?php if ($own !== null): ?> mm-posten-meins<?php endif; ?>" id="posten-<?php p((string)$id); ?>">
				<p class="mm-art"><?php p($kinds[$item->getKind()] ?? $item->getKind()); ?><?php if ($item->isInternal()): ?> <span class="mm-marke"><?php p($l->t('only for people who have been asked')); ?></span><?php endif; ?></p>
				<h4><?php p($item->getTitle()); ?><?php if ($slot !== null): ?> <span class="mm-leise">· <?php p($slot); ?></span><?php endif; ?></h4>
				<?php if ($item->getHint() !== null): ?><p class="mm-hilfe"><?php p($item->getHint()); ?></p><?php endif; ?>
				<p class="mm-stand"><?php p(Texte::stand($item, $status)); ?><?php if ($others !== []): ?> · <?php p($l->t('Also from your group: %s', [implode(', ', $others)])); ?><?php endif; ?></p>

				<?php if ($own !== null): ?>
					<div class="mm-posten-zeile">
						<span class="mm-ich"><?php p($l->t('You have taken this on')); ?><?php if ($item->getKind() !== 'team' && ($own->getCount() > 1 || $own->getWhat() !== null || $item->getKind() === 'bring')): ?>: <?php p(Texte::umfang($item, $own->getCount(), $own->getWhat())); ?><?php endif; ?></span>
						<?php if (!$past): ?>
							<form method="post" action="<?php p($url('ask.release', ['id' => $e->getId()])); ?>">
								<input type="hidden" name="requesttoken" value="<?php p($token); ?>">
								<input type="hidden" name="item" value="<?php p((string)$id); ?>">
								<button type="submit"><?php p($l->t('Hand back')); ?></button>
							</form>
						<?php endif; ?>
					</div>
				<?php elseif ($status['open']): ?>
					<form method="post" action="<?php p($url('ask.take', ['id' => $e->getId()])); ?>" class="mm-posten-zeile">
						<input type="hidden" name="requesttoken" value="<?php p($token); ?>">
						<input type="hidden" name="item" value="<?php p((string)$id); ?>">
						<?php if (in_array($item->getKind(), ['bring', 'attend'], true)): ?>
							<label for="anzahl-<?php p((string)$id); ?>"><?php p($item->getKind() === 'attend' ? $l->t('How many people?') : ($item->getUnit() !== null ? $l->t('How many? (%s)', [$item->getUnit()]) : $l->t('How many?'))); ?></label>
							<input id="anzahl-<?php p((string)$id); ?>" class="mm-anzahl" name="count" type="number" inputmode="numeric" min="1" max="<?php p((string)$max); ?>" value="1" required>
						<?php endif; ?>
						<?php if ($item->getKind() === 'bring'): ?>
							<label for="was-<?php p((string)$id); ?>"><?php p($l->t('What exactly? (optional)')); ?></label>
							<input id="was-<?php p((string)$id); ?>" name="what" type="text" maxlength="80" autocomplete="off">
						<?php endif; ?>
						<button type="submit" class="primary"><?php p($l->t('I will do this')); ?></button>
					</form>
				<?php elseif ($status['closed_reason'] !== null): ?>
					<p class="mm-leise"><?php p($closed[$status['closed_reason']] ?? ''); ?></p>
				<?php endif; ?>
			</section>
		<?php endforeach; ?>
	<?php endif; ?>

	<h3><?php p($l->t('Who has been asked')); ?></h3>
	<ul class="mm-zusagen mm-kreis">
		<?php foreach ($_['board'] as $row):
			/** @var Ask $other */
			$other = $row['ask'];
			$posts = array_map(static fn (array $pair): string => Texte::postenZeile($pair[0]), $row['posts']);
			?>
			<li>
				<strong><?php p($row['name']); ?></strong><?php if ($other->getUid() === $_['uid']): ?> <span class="mm-marke"><?php p($l->t('that is you')); ?></span><?php endif; ?>
				– <?php if ($other->isOpen()): ?><span class="mm-leise"><?php p(Texte::werMacht($other->getState(), $other->getAnswer(), $posts)); ?></span><?php else: ?><?php p(Texte::werMacht($other->getState(), $other->getAnswer(), $posts)); ?><?php endif; ?>
			</li>
		<?php endforeach; ?>
	</ul>
</div>
</div>
