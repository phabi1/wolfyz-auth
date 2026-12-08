<?php $this->layout()->extend('auth'); ?>
<?php $this->layout()->startBlock('title'); ?>
<?php echo $this->translate('Sign in as another user'); ?>
<?php $this->layout()->endBlock(); ?>

<?php $this->layout()->startBlock('content'); ?>
<div class="w-full max-w-sm rounded-lg bg-white p-8 shadow-md">
    <p role="alert" class="mb-4 text-sm text-red-700"><?php echo $this->escape($message); ?></p>
    <p class="text-center text-sm">
        <a href="<?php echo $this->route('auth-home'); ?>" class="text-blue-700 underline hover:text-blue-800"><?php echo $this->translate('Back to home'); ?></a>
    </p>
</div>
<?php $this->layout()->endBlock(); ?>
