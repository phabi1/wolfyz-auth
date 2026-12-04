<?php $this->layout()->extend('mail/html'); ?>
<?php $this->layout()->startBlock('content'); ?>
<?php $vars = ['name' => $this->authName(), 'formerEmail' => $formerEmail, 'newEmail' => $newEmail, 'date' => $date, 'time' => $time]; ?>
<p><?php echo $this->escape($this->translate('The email address of your {name} account was changed from {formerEmail} to {newEmail} on {date} at {time}.', $vars)); ?></p>
<p><?php echo $this->translate('This address will no longer receive the emails of your account.'); ?></p>
<p><?php echo $this->translate('If you made this change, you can ignore this email.'); ?></p>
<?php if ($contactEmail ?? null): ?>
<p><strong><?php echo $this->translate('If you did not, someone may have taken over your account: contact the club right away at'); ?> <a href="mailto:<?php echo $this->escape($contactEmail); ?>"><?php echo $this->escape($contactEmail); ?></a>.</strong></p>
<?php else: ?>
<p><strong><?php echo $this->translate('If you did not, someone may have taken over your account: contact the club right away.'); ?></strong></p>
<?php endif; ?>
<?php $this->layout()->endBlock(); ?>
