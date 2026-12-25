<?php

/**
 * Public page behind a personal booking link (board PqBookingLink).
 *
 * States: `week` (the free slots of a working week), `form` (one chosen slot
 * with name, email, subject and how to meet), `done` (the confirmation) and
 * `invalid` (a link nobody holds). From the address in the confirmation:
 * `appointment` (the booked appointment with Cancel and Move), `cancelled`
 * (it was cancelled now) and `closed` (cancelled before, or started). Every
 * step is a plain link or form post.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 */

use OCP\Util;

Util::addStyle('pipelinq', 'booking-link');

// Nextcloud hands the template its parameters as $_ and the translations as $l.
$view = $_;
?>
<div class="guest-box pq-booking" data-testid="booking-link-page">
<?php if ($view['state'] === 'invalid') { ?>
	<h2><?php p($l->t('This link does not work')); ?></h2>
	<p><?php p($l->t('The booking link is not valid or has been switched off. Ask the sender for a new one.')); ?></p>
<?php } elseif ($view['state'] === 'error') { ?>
	<h2><?php p($l->t('Something went wrong. Please try again.')); ?></h2>
<?php } elseif (in_array($view['state'], ['appointment', 'cancelled', 'closed'], true) === true) { ?>
	<header class="pq-booking__head">
		<h2><?php p($l->t('Your appointment with %s', [$view['owner']])); ?></h2>
	</header>
	<div class="pq-booking__appointment" data-testid="booking-link-appointment">
		<p class="pq-booking__chosen"><strong><?php p($view['slot']['label']); ?></strong></p>
		<?php if ($view['howLine'] !== '') { ?>
			<p><?php p($view['howLine']); ?></p>
		<?php } ?>
		<?php if ($view['subject'] !== '') { ?>
			<p><?php p($l->t('About: %s', [$view['subject']])); ?></p>
		<?php } ?>
		<p class="pq-booking__foot"><?php p($l->t('Times in %s.', [$view['zone']])); ?></p>
	</div>
	<?php if ($view['state'] === 'appointment') { ?>
		<form method="post" action="<?php p($view['changeAction']); ?>" class="pq-booking__form pq-booking__manage">
			<button type="submit" name="do" value="move" class="primary" data-testid="booking-link-move"><?php p($l->t('Pick another moment')); ?></button>
			<button type="submit" name="do" value="cancel" data-testid="booking-link-cancel"><?php p($l->t('Cancel appointment')); ?></button>
		</form>
		<p class="pq-booking__foot"><?php p($l->t('Another moment cancels this appointment first; then you pick a new one.')); ?></p>
	<?php } elseif ($view['state'] === 'cancelled') { ?>
		<p class="pq-booking__done" role="status" data-testid="booking-link-cancelled">
			<strong><?php p($l->t('The appointment is cancelled.')); ?></strong>
		</p>
		<p><?php p($l->t('%s has been told.', [$view['owner']])); ?></p>
		<p><a href="<?php p($view['weekUrl']); ?>"><?php p($l->t('Book a new appointment')); ?></a></p>
	<?php } else { ?>
		<p class="pq-booking__notice" role="alert" data-testid="booking-link-closed"><?php
		if ($view['wasCancelled'] === true) {
			p($l->t('This appointment was cancelled.'));
		} else {
			p($l->t('This appointment has started or is over, so it can no longer be changed here. Reply to the confirmation mail instead.'));
		}
		?></p>
		<p><a href="<?php p($view['weekUrl']); ?>"><?php p($l->t('Book a new appointment')); ?></a></p>
	<?php } ?>
<?php } else { ?>
	<header class="pq-booking__head">
		<h2><?php p($l->t('Appointment with %s', [$view['owner']])); ?></h2>
		<p class="pq-booking__meta"><?php
		if ($view['how'] === 'phone') {
			p($l->t('%d minutes · phone call', [$view['minutes']]));
		} elseif ($view['how'] === 'desk') {
			p($l->t('%d minutes · at the desk', [$view['minutes']]));
		} else {
			p($l->t('%d minutes · phone or video call', [$view['minutes']]));
		}
		?></p>
	</header>

	<?php if ($view['notice'] !== '') { ?>
		<p class="pq-booking__notice" role="alert" data-testid="booking-link-notice"><?php p($view['notice']); ?></p>
	<?php } ?>

	<?php if ($view['state'] === 'week') { ?>
		<nav class="pq-booking__weeknav" aria-label="<?php p($l->t('Week')); ?>">
			<?php if ($view['previousUrl'] !== null) { ?>
				<a href="<?php p($view['previousUrl']); ?>">
					<span aria-hidden="true">&lsaquo;</span><span class="hidden-visually"><?php p($l->t('Previous week')); ?></span>
				</a>
			<?php } else { ?>
				<span aria-hidden="true">&lsaquo;</span>
			<?php } ?>
			<strong><?php p($l->t('Week of %s', [$view['weekLabel']])); ?></strong>
			<?php if ($view['nextUrl'] !== null) { ?>
				<a href="<?php p($view['nextUrl']); ?>">
					<span aria-hidden="true">&rsaquo;</span><span class="hidden-visually"><?php p($l->t('Next week')); ?></span>
				</a>
			<?php } else { ?>
				<span aria-hidden="true">&rsaquo;</span>
			<?php } ?>
		</nav>

		<div class="pq-booking__days">
			<?php foreach ($view['days'] as $day) { ?>
				<section class="pq-booking__day">
					<h3><?php p($day['label']); ?></h3>
					<?php if (count($day['slots']) === 0) { ?>
						<p class="pq-booking__none"><?php p($l->t('no free slots')); ?></p>
					<?php } else { ?>
						<ul>
							<?php foreach ($day['slots'] as $slot) { ?>
								<li>
									<a class="pq-booking__slot" href="<?php p($slot['url']); ?>"
										aria-label="<?php p($l->t('Pick %1$s at %2$s', [$day['label'], $slot['time']])); ?>"><?php p($slot['time']); ?></a>
								</li>
							<?php } ?>
						</ul>
					<?php } ?>
				</section>
			<?php } ?>
		</div>

		<p class="pq-booking__foot"><?php p($l->t('Only free slots in %1$s\'s calendar. Times in %2$s.', [$view['owner'], $view['zone']])); ?></p>
	<?php } elseif ($view['state'] === 'form') { ?>
		<p class="pq-booking__chosen"><strong><?php p($view['slot']['label']); ?></strong></p>
		<form method="post" action="<?php p($view['action']); ?>" class="pq-booking__form">
			<input type="hidden" name="start" value="<?php p($view['slot']['start']); ?>">
			<label for="pq-booking-name"><?php p($l->t('Your name')); ?></label>
			<input id="pq-booking-name" type="text" name="name" required maxlength="120" autocomplete="name"
				value="<?php p($view['entered']['name']); ?>">
			<label for="pq-booking-email"><?php p($l->t('Email')); ?></label>
			<input id="pq-booking-email" type="email" name="email" required autocomplete="email"
				value="<?php p($view['entered']['email']); ?>">
			<label for="pq-booking-subject"><?php p($l->t('What is it about')); ?></label>
			<textarea id="pq-booking-subject" name="subject" rows="3" maxlength="500"><?php p($view['entered']['subject']); ?></textarea>
			<?php if ($view['how'] === 'phone-or-video') { ?>
			<fieldset class="pq-booking__channel">
				<legend><?php p($l->t('How')); ?></legend>
				<?php $video = ($view['entered']['channel'] === 'video'); ?>
				<label>
					<input type="radio" name="channel" value="phone"<?php if ($video === false) { ?> checked<?php } ?>>
					<?php p($l->t('Phone call')); ?>
				</label>
				<label>
					<input type="radio" name="channel" value="video"<?php if ($video === true) { ?> checked<?php } ?>>
					<?php p($l->t('Video call')); ?>
				</label>
			</fieldset>
			<?php } ?>
			<button type="submit" class="primary"><?php p($l->t('Confirm appointment')); ?></button>
			<a href="<?php p($view['weekUrl']); ?>"><?php p($l->t('Pick another moment')); ?></a>
		</form>
	<?php } else { ?>
		<p class="pq-booking__done" role="status" data-testid="booking-link-done">
			<strong><?php p($l->t('Done: %s.', [$view['slot']['label']])); ?></strong>
		</p>
		<p><?php p($l->t('The appointment is in %s\'s calendar.', [$view['owner']])); ?></p>
	<?php } ?>
<?php } ?>
</div>
