<?php

/**
 * Public page behind a personal booking link (board PqBoekingslink).
 *
 * States: `week` (the free slots of a working week), `form` (one chosen slot
 * with name, email, subject and how to meet), `done` (the confirmation) and
 * `invalid` (a link nobody holds). Every step is a plain link or form post.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 */

use OCP\Util;

Util::addStyle('pipelinq', 'booking-link');

/** @var array<string, mixed> $_ */
/** @var \OCP\IL10N $l */
?>
<div class="guest-box pq-booking" data-testid="booking-link-page">
<?php if ($_['state'] === 'invalid') { ?>
	<h2><?php p($l->t('This link does not work')); ?></h2>
	<p><?php p($l->t('The booking link is not valid or has been switched off. Ask the sender for a new one.')); ?></p>
<?php } else { ?>
	<header class="pq-booking__head">
		<h2><?php p($l->t('Appointment with %s', [$_['owner']])); ?></h2>
		<p class="pq-booking__meta"><?php p($l->t('%d minutes · phone or video call', [$_['minutes']])); ?></p>
	</header>

	<?php if ($_['notice'] !== '') { ?>
		<p class="pq-booking__notice" role="alert" data-testid="booking-link-notice"><?php p($_['notice']); ?></p>
	<?php } ?>

	<?php if ($_['state'] === 'week') { ?>
		<nav class="pq-booking__weeknav" aria-label="<?php p($l->t('Week')); ?>">
			<?php if ($_['previousUrl'] !== null) { ?>
				<a href="<?php p($_['previousUrl']); ?>" aria-label="<?php p($l->t('Previous week')); ?>">&lsaquo;</a>
			<?php } else { ?>
				<span aria-hidden="true">&lsaquo;</span>
			<?php } ?>
			<strong><?php p($l->t('Week of %s', [$_['weekLabel']])); ?></strong>
			<?php if ($_['nextUrl'] !== null) { ?>
				<a href="<?php p($_['nextUrl']); ?>" aria-label="<?php p($l->t('Next week')); ?>">&rsaquo;</a>
			<?php } else { ?>
				<span aria-hidden="true">&rsaquo;</span>
			<?php } ?>
		</nav>

		<div class="pq-booking__days">
			<?php foreach ($_['days'] as $day) { ?>
				<section class="pq-booking__day">
					<h3><?php p($day['label']); ?></h3>
					<?php if (count($day['slots']) === 0) { ?>
						<p class="pq-booking__none"><?php p($l->t('no free slots')); ?></p>
					<?php } else { ?>
						<ul>
							<?php foreach ($day['slots'] as $slot) { ?>
								<li><a class="pq-booking__slot" href="<?php p($slot['url']); ?>"><?php p($slot['time']); ?></a></li>
							<?php } ?>
						</ul>
					<?php } ?>
				</section>
			<?php } ?>
		</div>

		<p class="pq-booking__foot"><?php p($l->t('Only free slots in %1$s\'s calendar. Times in %2$s.', [$_['owner'], $_['zone']])); ?></p>
	<?php } elseif ($_['state'] === 'form') { ?>
		<p class="pq-booking__chosen"><strong><?php p($_['slot']['label']); ?></strong></p>
		<form method="post" action="<?php p($_['action']); ?>" class="pq-booking__form">
			<input type="hidden" name="start" value="<?php p($_['slot']['start']); ?>">
			<label for="pq-booking-name"><?php p($l->t('Your name')); ?></label>
			<input id="pq-booking-name" type="text" name="name" required maxlength="120" autocomplete="name" value="<?php p($_['entered']['name']); ?>">
			<label for="pq-booking-email"><?php p($l->t('Email')); ?></label>
			<input id="pq-booking-email" type="email" name="email" required autocomplete="email" value="<?php p($_['entered']['email']); ?>">
			<label for="pq-booking-subject"><?php p($l->t('What is it about')); ?></label>
			<textarea id="pq-booking-subject" name="subject" rows="3" maxlength="500"><?php p($_['entered']['subject']); ?></textarea>
			<fieldset class="pq-booking__channel">
				<legend><?php p($l->t('How')); ?></legend>
				<label><input type="radio" name="channel" value="phone"<?php if ($_['entered']['channel'] !== 'video') { ?> checked<?php } ?>> <?php p($l->t('Phone call')); ?></label>
				<label><input type="radio" name="channel" value="video"<?php if ($_['entered']['channel'] === 'video') { ?> checked<?php } ?>> <?php p($l->t('Video call')); ?></label>
			</fieldset>
			<button type="submit" class="primary"><?php p($l->t('Confirm appointment')); ?></button>
			<a href="<?php p($_['weekUrl']); ?>"><?php p($l->t('Pick another moment')); ?></a>
		</form>
	<?php } else { ?>
		<p class="pq-booking__done" role="status" data-testid="booking-link-done"><strong><?php p($l->t('Done: %s.', [$_['slot']['label']])); ?></strong></p>
		<p><?php p($l->t('The appointment is in %s\'s calendar.', [$_['owner']])); ?></p>
	<?php } ?>
<?php } ?>
</div>
