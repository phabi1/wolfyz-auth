<?php $this->layout()->extend('mail/html'); ?>
<?php $this->layout()->startBlock('content'); ?>
<?php $e = fn ($value) => htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8'); ?>
<p><?php echo $e($this->translate('The password of your account {email} was changed on {date} at {time}.', ['email' => $email, 'date' => $date, 'time' => $time])); ?></p>
<p><?php echo $this->translate('If you made this change, you can ignore this email.'); ?></p>
<p><strong><?php echo $this->translate('If you did not, someone may have access to your account: reset your password right away.'); ?></strong></p>
<p><a href="<?php echo $e($resetUrl); ?>"><?php echo $this->translate('Reset your password'); ?></a></p>
<?php if ($contactEmail ?? null): ?>
<p><?php echo $this->translate('If you need help, contact the club at'); ?>
<a href="mailto:<?php echo $e($contactEmail); ?>"><?php echo $e($contactEmail); ?></a>.</p>
<?php endif; ?>
<?php $this->layout()->endBlock(); ?>
