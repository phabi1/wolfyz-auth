<?php $this->layout()->extend('auth'); ?>
<?php $this->layout()->startBlock('title'); ?>
<?php echo $this->translate('Two-factor authentication'); ?>
<?php $this->layout()->endBlock(); ?>

<?php $this->layout()->startBlock('content'); ?>
<form method="post" action="<?php echo $this->route('auth-signin-otp'); ?>" class="w-full max-w-sm rounded-lg bg-white p-8 shadow-md">
    <?php if ($error): ?>
        <p class="mb-4 text-sm text-red-700" role="alert"><?php echo htmlspecialchars($error); ?></p>
    <?php endif; ?>
    <p class="mb-4 text-sm text-gray-700"><?php echo $this->translate('Enter the code shown by your authenticator app, or one of your recovery codes.'); ?></p>
    <input type="hidden" name="csrf" value="<?php echo htmlspecialchars($csrf); ?>">
    <label for="code" class="mb-1 block text-sm"><?php echo $this->translate('Code'); ?></label>
    <input type="text" id="code" name="code" required autofocus autocomplete="one-time-code" inputmode="text" maxlength="16"
        class="mb-4 w-full rounded border border-gray-300 p-2 focus:border-blue-600 focus:outline-2 focus:outline-blue-600">
    <button type="submit"
        class="w-full cursor-pointer rounded bg-blue-600 px-4 py-2.5 text-white hover:bg-blue-700 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-blue-600"><?php echo $this->translate('Verify'); ?></button>
    <p class="mt-4 text-center text-sm"><a href="<?php echo $this->route('auth-signin'); ?>"
            class="text-blue-700 underline hover:text-blue-800"><?php echo $this->translate('Back to sign in'); ?></a></p>
</form>
<?php $this->layout()->endBlock(); ?>
