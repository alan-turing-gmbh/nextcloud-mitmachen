<?php
/**
 * „Anfragen an mich“: kommende Veranstaltungen, für die das Team mich um
 * eine Rückmeldung gebeten hat.
 *
 * @var array $_
 * @var \OCP\IL10N $l
 */
use OCA\Mitmachen\Service\Texte;
use OCA\Mitmachen\Service\Zeit;

$url = $_['url'];
?>
<div id="app-content" class="mm-seite">
<div class="mm-inhalt mm-schmal">
	<?php require __DIR__ . '/teil-kopf.php'; ?>
	<h2><?php p($l->t('Requests for me')); ?></h2>
	<p class="mm-einleitung"><?php p($l->t('For these events the team asks you to respond: Are you taking part, and what will you take on?')); ?></p>

	<?php if ($_['rows'] === []): ?>
		<p class="mm-leer"><?php p($l->t('There is no request for you at the moment.')); ?></p>
	<?php else: ?>
		<ul class="mm-va-liste">
			<?php foreach ($_['rows'] as $row):
				/** @var \OCA\Mitmachen\Db\Event $e */
				$e = $row['event'];
				/** @var \OCA\Mitmachen\Db\Ask $a */
				$a = $row['ask'];
				$posts = array_map(static fn (array $pair): string => Texte::postenZeile($pair[0]), $row['posts']);
				?>
				<li class="mm-va">
					<a class="mm-va-link" href="<?php p($url('ask.show', ['id' => $e->getId()])); ?>">
						<span class="mm-va-wann"><?php p(Zeit::dateShort($e->getStartsAt())); ?></span>
						<span class="mm-va-titel"><?php p($e->getTitle()); ?></span>
					</a>
					<span class="mm-va-stand<?php if ($a->isOpen()): ?> mm-va-fehlt<?php endif; ?>">
						<?php if ($a->isOpen()): ?><strong><?php p(Texte::anfrageStand($a->getState(), $a->getAnswer(), $posts)); ?></strong>
						<?php else: ?><?php p(Texte::anfrageStand($a->getState(), $a->getAnswer(), $posts)); ?><?php endif; ?>
					</span>
				</li>
			<?php endforeach; ?>
		</ul>
	<?php endif; ?>
</div>
</div>
