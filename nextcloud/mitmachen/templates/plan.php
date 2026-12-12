<?php
/**
 * Der Dienstplan: Termine als Zeilen, Dienste als Spalten.
 * Auf schmalen Bildschirmen wird aus jeder Zeile eine Karte (siehe dienstplan.css).
 *
 * @var array $_
 * @var \OCP\IL10N $l
 */
use OCA\Mitmachen\Controller\RosterController;

$url = $_['url'];
/** @var \OCA\Mitmachen\Service\Formatter $f */
$f = $_['f'];
$duties = $_['duties'];
$view = $_['view'];
$past = $_['past'] ? ['frueher' => '1'] : [];
$filters = [
	'' => $l->t('All'),
	'offen' => $l->t('Open duties only'),
	'meine' => $l->t('My duties'),
];
?>
<div id="app-content" class="mm-seite">
<div class="mm-inhalt">
	<?php require __DIR__ . '/teil-kopf.php'; ?>

	<div class="mm-titel">
		<h2><?php p($l->t('Duty roster')); ?></h2>
		<p class="mm-zahlen">
			<?php p($l->n('%n open duty', '%n open duties', $_['open'])); ?>
			· <?php p($l->n('%n duty of my own', '%n duties of my own', $_['mine'])); ?>
		</p>
	</div>

	<div class="mm-filter">
		<?php foreach ($filters as $key => $text): ?>
			<a href="<?php p($url('plan.index', ($key === '' ? [] : ['zeige' => $key]) + $past)); ?>"
				class="mm-chip<?php if ($view === $key): ?> mm-aktiv<?php endif; ?>"<?php if ($view === $key): ?> aria-current="true"<?php endif; ?>><?php p($text); ?></a>
		<?php endforeach; ?>
		<a class="mm-chip mm-chip-rechts" href="<?php p($url('plan.index', ($view === '' ? [] : ['zeige' => $view]) + ($_['past'] ? [] : ['frueher' => '1']))); ?>">
			<?php p($_['past'] ? $l->t('Hide earlier ones') : $l->t('Show earlier ones')); ?>
		</a>
	</div>

	<?php if ($_['months'] === []): ?>
		<p class="mm-leer">
			<?php if ($_['total'] === 0): ?>
				<?php p($_['b']->t('none')); ?>
			<?php elseif ($view === 'meine'): ?>
				<?php p($l->t('No duty entered yet. Open duties can be taken with one click.')); ?>
			<?php else: ?>
				<?php p($l->t('Every duty is taken. Thank you!')); ?>
			<?php endif; ?>
		</p>
	<?php else: ?>
	<table class="mm-plan">
		<thead>
			<tr>
				<th scope="col"><?php p($l->t('Date')); ?></th>
				<th scope="col"><?php p($_['b']->one()); ?></th>
				<?php foreach ($duties as $duty): ?>
					<th scope="col"><?php p($duty->getName()); ?></th>
				<?php endforeach; ?>
			</tr>
		</thead>
		<?php foreach ($_['months'] as $rows): ?>
		<tbody>
			<tr class="mm-monat">
				<th colspan="<?php p((string)(count($duties) + 2)); ?>" scope="colgroup"><?php p($f->month($rows[0]['appointment']->startsAt())); ?></th>
			</tr>
			<?php foreach ($rows as $row):
				/** @var \OCA\Mitmachen\Db\Appointment $w */
				$w = $row['appointment'];
				$start = $w->startsAt();
				$detail = $url('plan.show', ['id' => $w->getId()]);
				$color = RosterController::colorClass($w->getColor());
				?>
			<tr id="termin-<?php p((string)$w->getId()); ?>" class="mm-zeile<?php if (!$row['upcoming']): ?> mm-vorbei<?php endif; ?>">
				<th scope="row" class="mm-datum">
					<a href="<?php p($detail); ?>">
						<span class="mm-tag"><?php p($f->day($start)); ?></span>
						<?php if ($w->getTimeKey() !== null): ?><span class="mm-zeit"><?php p($f->time($start)); ?></span><?php endif; ?>
					</a>
				</th>
				<td class="mm-anlass">
					<?php if ($_['b']->colours()): ?><span class="mm-farbe mm-farbe-<?php p($color === '' ? 'keine' : $color); ?>"<?php if ($color !== ''): ?> title="<?php p($l->t('Colour: %s', [(string)$w->getColor()])); ?>"<?php endif; ?>></span><?php endif; ?><a href="<?php p($detail); ?>"><?php p($w->label($_['b']->one())); ?></a>
					<?php if ($w->extra() !== ''): ?><span class="mm-besonderheit"><?php p($w->extra()); ?></span><?php endif; ?>
				</td>
				<?php foreach ($duties as $duty):
					$cell = $row['cells'][$duty->getId()];
					$what = $duty->getName() . ', ' . $f->start($start);
					?>
				<td class="mm-zelle mm-<?php p($cell['state'] === 'filled' ? 'besetzt' : ($cell['state'] === 'none' ? 'ohne' : 'offen')); ?>" data-label="<?php p($duty->getName()); ?>">
					<?php if ($cell['state'] === 'none'): ?>
						<span class="mm-strich" title="<?php p($l->t('Not needed')); ?>">–<span class="hidden-visually"><?php p($l->t('Not needed')); ?></span></span>
					<?php elseif ($cell['state'] === 'filled'): ?>
						<span class="mm-wer">
							<?php foreach ($cell['people'] as $who): ?>
								<span class="mm-name<?php if ($who['me']): ?> mm-ich<?php endif; ?>"><?php p($who['name']); ?><?php if ($who['note'] !== null): ?> <small>(<?php p($who['note']); ?>)</small><?php endif; ?></span>
							<?php endforeach; ?>
						</span>
						<?php if ($cell['canRelease']): ?>
							<form method="post" action="<?php p($url('plan.release', ['id' => $w->getId()])); ?>">
								<input type="hidden" name="requesttoken" value="<?php p($_['requesttoken']); ?>">
								<input type="hidden" name="duty" value="<?php p((string)$duty->getId()); ?>">
								<input type="hidden" name="view" value="<?php p($view); ?>">
								<button type="submit" class="mm-abgeben" aria-label="<?php p($l->t('Hand back: %s', [$what])); ?>"><?php p($l->t('Hand back')); ?></button>
							</form>
						<?php endif; ?>
					<?php elseif ($cell['canTake']): ?>
						<form method="post" action="<?php p($url('plan.take', ['id' => $w->getId()])); ?>">
							<input type="hidden" name="requesttoken" value="<?php p($_['requesttoken']); ?>">
							<input type="hidden" name="duty" value="<?php p((string)$duty->getId()); ?>">
							<input type="hidden" name="view" value="<?php p($view); ?>">
							<button type="submit" class="mm-nehmen" aria-label="<?php p($l->t('Take: %s', [$what])); ?>"><?php p($l->t('Take')); ?></button>
						</form>
					<?php elseif (!$row['upcoming']): ?>
						<span class="mm-strich"><?php p($l->t('nobody')); ?></span>
					<?php elseif ($_['planner']): ?>
						<a class="mm-offen-text" href="<?php p($detail . '#dienst-' . $duty->getId()); ?>"><?php p($l->t('open')); ?></a>
					<?php else: ?>
						<span class="mm-offen-text" title="<?php p($l->t('This duty is reserved for certain people.')); ?>"><?php p($l->t('open')); ?></span>
					<?php endif; ?>
				</td>
				<?php endforeach; ?>
			</tr>
			<?php endforeach; ?>
		</tbody>
		<?php endforeach; ?>
	</table>
	<?php endif; ?>
</div>
</div>
