<?php $this->layout()->extend('mail/text'); ?>

<?php $this->layout()->startBlock('content'); ?>
<?php $vars = ['name' => $this->authName(), 'formerEmail' => $formerEmail, 'newEmail' => $newEmail, 'date' => $date, 'time' => $time]; ?>
<?php echo $this->translate('The email address of your {name} account was changed from {formerEmail} to {newEmail} on {date} at {time}.', $vars) . "\n\n"; ?>
<?php echo $this->translate('This address will no longer receive the emails of your account.') . "\n\n"; ?>
<?php echo $this->translate('If you made this change, you can ignore this email.') . "\n\n"; ?>
<?php if ($contactEmail ?? null): ?>
<?php echo $this->translate('If you did not, someone may have taken over your account: contact the club right away at') . ' ' . $contactEmail . ".\n"; ?>
<?php else: ?>
<?php echo $this->translate('If you did not, someone may have taken over your account: contact the club right away.') . "\n"; ?>
<?php endif; ?>
<?php $this->layout()->endBlock(); ?>
