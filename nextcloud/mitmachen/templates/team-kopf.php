<?php
/**
 * Kopf der Seiten im Team-Bereich.
 *
 * @var array $_
 * @var \OCP\IL10N $l
 */
$url = $_['url'];
$active = $_['active'] ?? '';
?>
<nav class="mm-nav" aria-label="<?php p($l->t('Mitmach team')); ?>">
	<a href="<?php p($url('team.index')); ?>"<?php if ($active === 'kommend'): ?> class="mm-aktiv" aria-current="page"<?php endif; ?>><?php p($l->t('Upcoming events')); ?></a>
	<a href="<?php p($url('team.index', ['frueher' => '1'])); ?>"<?php if ($active === 'frueher'): ?> class="mm-aktiv" aria-current="page"<?php endif; ?>><?php p($l->t('Past events')); ?></a>
	<a class="mm-nav-extern" href="<?php p($url('oeffentlich.start')); ?>"><?php p($l->t('Public page')); ?></a>
</nav>
<?php if (($_['flash'] ?? null) !== null): ?>
	<div class="mm-meldung mm-meldung-<?php p($_['flash']['type'] === 'error' ? 'fehler' : 'ok'); ?>" role="<?php p($_['flash']['type'] === 'error' ? 'alert' : 'status'); ?>">
		<span><?php p($_['flash']['text']); ?></span>
	</div>
<?php endif; ?>
