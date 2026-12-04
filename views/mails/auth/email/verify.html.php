<?php $this->layout()->extend('mail/html'); ?>
<?php $this->layout()->startBlock('content'); ?>
<?php $e = fn ($value) => htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8'); ?>
<p><?php echo $e($this->translate('Please confirm that {email} is your email address.', ['email' => $email])); ?></p>
<p><a href="<?php echo $e($url); ?>"><?php echo $this->translate('Confirm my email address'); ?></a></p>
<p><?php echo $this->translate('This link expires in 24 hours and can be used only once.'); ?></p>
<p><?php echo $this->translate('If you did not ask for this, you can ignore this email.'); ?></p>
<?php $this->layout()->endBlock(); ?>
