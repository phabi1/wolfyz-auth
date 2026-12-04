<?php
$this->layout()->extend('default');
?>
<?php
$this->layout()->startBlock('content');
?>
<main class="w-full max-w-sm rounded-lg bg-white p-8 shadow-md">
    <h1 class="mb-4 text-xl font-semibold"><?php echo $this->translate('User Profile'); ?></h1>
    <p class="mb-4 text-sm">
        <a href="<?php echo $this->route('user-profile-otp'); ?>" class="text-blue-700 underline hover:text-blue-800"><?php echo $this->translate('Two-factor authentication'); ?></a>
        &mdash; <?php echo $this->translate(($otpEnabled ?? false) ? 'enabled' : 'disabled'); ?>
    </p>
    <a href="/signout" class="text-blue-700 underline hover:text-blue-800"><?php echo $this->translate('Sign Out'); ?></a>
</main>
<?php $this->layout()->endBlock(); ?>