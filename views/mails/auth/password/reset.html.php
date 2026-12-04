<?php $this->layout()->extend('mail/html'); ?>
<?php $this->layout()->startBlock('content'); ?>
<p><?php echo $this->escape($this->translate('A password reset was requested for your {name} account.', ['name' => $this->authName()])); ?></p>
<p><a href="<?php echo $this->escape($url); ?>"><?php echo $this->translate('Reset your password'); ?></a></p>
<p><?php echo $this->translate('This link expires in one hour and can be used only once.'); ?></p>
<p><?php echo $this->translate('If you did not request this reset, you can ignore this email.'); ?></p>
<?php if ($contactEmail ?? null): ?>
<p><?php echo $this->translate('If you need help, contact the club at'); ?> <a href="mailto:<?php echo $this->escape($contactEmail); ?>"><?php echo $this->escape($contactEmail); ?></a>.</p>
<?php endif; ?>
<?php $this->layout()->endBlock(); ?>
