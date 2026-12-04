<?php $this->layout()->extend('mail/text'); ?>

<?php $this->layout()->startBlock('content'); ?>
<?php echo $this->translate('The password of your {name} account {email} was changed on {date} at {time}.', ['name' => $this->authName(), 'email' => $email, 'date' => $date, 'time' => $time]) . "\n\n"; ?>
<?php echo $this->translate('If you made this change, you can ignore this email.') . "\n\n"; ?>
<?php echo $this->translate('If you did not, someone may have access to your account: reset your password right away.') . "\n"; ?>
<?php echo $resetUrl . "\n"; ?>
<?php if ($contactEmail ?? null): ?>

<?php echo $this->translate('If you need help, contact the club at') . ' ' . $contactEmail . ".\n"; ?>
<?php endif; ?>
<?php $this->layout()->endBlock(); ?>
