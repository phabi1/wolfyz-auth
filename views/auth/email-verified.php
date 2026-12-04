<?php $this->layout()->extend('auth'); ?>
<?php $this->layout()->startBlock('title'); ?>
<?php echo $this->translate('Email verification'); ?>
<?php $this->layout()->endBlock(); ?>

<?php $this->layout()->startBlock('content'); ?>
<div class="w-full max-w-sm rounded-lg bg-white p-8 shadow-md">
    <?php if ($verified): ?>
        <p role="status" class="mb-4 text-sm text-green-700"><?php echo $this->translate('Your email address is verified.'); ?></p>
    <?php else: ?>
        <p role="alert" class="mb-4 text-sm text-red-700"><?php echo $this->translate('This verification link is invalid or has expired.'); ?></p>
        <p class="mb-4 text-sm"><?php echo $this->translate('You can ask for a new link from your profile.'); ?></p>
    <?php endif; ?>
    <p class="text-center text-sm">
        <?php if ($loggedIn): ?>
            <a href="<?php echo $this->route('user-profile'); ?>" class="text-blue-700 underline hover:text-blue-800"><?php echo $this->translate('Back to profile'); ?></a>
        <?php else: ?>
            <a href="<?php echo $this->route('auth-signin'); ?>" class="text-blue-700 underline hover:text-blue-800"><?php echo $this->translate('Sign in'); ?></a>
        <?php endif; ?>
    </p>
</div>
<?php $this->layout()->endBlock(); ?>
