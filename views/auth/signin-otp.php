<?php $this->layout()->extend('auth'); ?>
<?php $this->layout()->startBlock('title'); ?>
<?php echo $this->translate('Two-factor authentication'); ?>
<?php $this->layout()->endBlock(); ?>

<?php $this->layout()->startBlock('content'); ?>
<form method="post" action="<?php echo $this->route('auth-signin-otp'); ?>" class="w-full max-w-sm rounded-lg bg-white p-8 shadow-md">
    <?php if ($error): ?>
        <p class="mb-4 text-sm text-red-700" role="alert"><?php echo $this->escape($error); ?></p>
    <?php endif; ?>
    <p class="mb-4 text-sm text-gray-700"><?php echo $this->translate('Enter the code shown by your authenticator app, or one of your recovery codes.'); ?></p>
    <input type="hidden" name="csrf" value="<?php echo $this->escape($csrf); ?>">
    <?php echo $this->render('partials/otp-code', ['id' => 'code', 'autofocus' => true, 'recovery' => true]); ?>
    <button type="submit"
        class="w-full cursor-pointer rounded bg-blue-600 px-4 py-2.5 text-white hover:bg-blue-700 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-blue-600"><?php echo $this->translate('Verify'); ?></button>
    <p class="mt-4 text-center text-sm"><a href="<?php echo $this->route('auth-signin'); ?>"
            class="text-blue-700 underline hover:text-blue-800"><?php echo $this->translate('Back to sign in'); ?></a></p>
</form>
<?php $this->layout()->endBlock(); ?>
