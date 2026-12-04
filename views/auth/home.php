<?php $this->layout()->extend('auth'); ?>
<?php $this->layout()->startBlock('title'); ?>
<?php echo $this->translate('Welcome'); ?>
<?php $this->layout()->endBlock(); ?>
<?php $this->layout()->startBlock('lang'); ?>fr<?php $this->layout()->endBlock(); ?>

<?php $this->layout()->startBlock('content'); ?>
<main class="w-full rounded-lg bg-white p-8 shadow-md">
    <p class="text-center text-gray-600"><?php echo $this->translate('Your account for services.'); ?></p>

    <nav aria-label="<?php echo $this->escape($this->translate('Account navigation')); ?>" class="mt-8 flex flex-col gap-3 sm:flex-row sm:justify-center">
        <?php if ($isLoggedIn): ?>
            <a href="<?php echo $this->route('user-profile'); ?>" class="rounded bg-blue-600 px-6 py-3 text-center font-medium text-white hover:bg-blue-700 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-blue-600"><?php echo $this->translate('View my profile'); ?></a>
            <a href="<?php echo $this->route('auth-signout'); ?>" class="rounded border border-gray-300 px-6 py-3 text-center font-medium hover:bg-gray-100 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-blue-600"><?php echo $this->translate('Sign Out'); ?></a>
        <?php else: ?>
            <a href="<?php echo $this->route('auth-signin'); ?>" class="rounded bg-blue-600 px-6 py-3 text-center font-medium text-white hover:bg-blue-700 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-blue-600"><?php echo $this->translate('Sign in'); ?></a>
            <a href="<?php echo $this->route('auth-signup'); ?>" class="rounded border border-gray-300 px-6 py-3 text-center font-medium hover:bg-gray-100 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-blue-600"><?php echo $this->translate('Create account'); ?></a>
        <?php endif; ?>
    </nav>

    <?php if (!$isLoggedIn): ?>
        <p class="mt-6 text-center text-sm"><a href="<?php echo $this->route('auth-password-forgot'); ?>" class="text-blue-700 underline hover:text-blue-800"><?php echo $this->translate('Forgot password?'); ?></a></p>
    <?php endif; ?>
</main>
<?php $this->layout()->endBlock(); ?>
