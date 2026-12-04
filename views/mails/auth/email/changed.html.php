<?php $this->layout()->extend('mail/html'); ?>
<?php $this->layout()->startBlock('content'); ?>
<?php $e = fn ($value) => htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8'); ?>
<?php $vars = ['formerEmail' => $formerEmail, 'newEmail' => $newEmail, 'date' => $date, 'time' => $time]; ?>
<p><?php echo $e($this->translate('The email address of your account was changed from {formerEmail} to {newEmail} on {date} at {time}.', $vars)); ?></p>
<p><?php echo $this->translate('This address will no longer receive the emails of your account.'); ?></p>
<p><?php echo $this->translate('If you made this change, you can ignore this email.'); ?></p>
<?php if ($contactEmail ?? null): ?>
<p><strong><?php echo $this->translate('If you did not, someone may have taken over your account: contact the club right away at'); ?>
<a href="mailto:<?php echo $e($contactEmail); ?>"><?php echo $e($contactEmail); ?></a>.</strong></p>
<?php else: ?>
<p><strong><?php echo $this->translate('If you did not, someone may have taken over your account: contact the club right away.'); ?></strong></p>
<?php endif; ?>
<?php $this->layout()->endBlock(); ?>
