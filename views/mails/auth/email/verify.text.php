<?php $this->layout()->extend('mail/text'); ?>

<?php $this->layout()->startBlock('content'); ?>
<?php echo $this->translate('Please confirm that {email} is the email address of your {name} account.', ['email' => $email, 'name' => $this->authName()]) . "\n\n"; ?>
<?php echo $url . "\n\n"; ?>
<?php echo $this->translate('This link expires in 24 hours and can be used only once.') . "\n"; ?>
<?php echo $this->translate('If you did not ask for this, you can ignore this email.') . "\n"; ?>
<?php if ($contactEmail ?? null): ?>

<?php echo $this->translate('If you need help, contact the club at') . ' ' . $contactEmail . ".\n"; ?>
<?php endif; ?>
<?php $this->layout()->endBlock(); ?>
