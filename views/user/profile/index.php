<?php
$this->layout()->extend('auth');
?>
<?php $this->layout()->startBlock('title'); ?>
<?php echo $this->translate('User Profile'); ?>
<?php $this->layout()->endBlock(); ?>
<?php
$this->layout()->startBlock('content');
?>
<main class="w-full max-w-md rounded-lg bg-white p-8 shadow-md">
    <?php if ($message ?? ''): ?>
        <p class="mb-4 text-sm text-green-700" role="status"><?php echo $this->escape($message); ?></p>
    <?php endif; ?>

    <dl class="mb-6 grid grid-cols-[auto_1fr] gap-x-4 gap-y-2 text-sm">
        <dt class="text-gray-600"><?php echo $this->translate('Firstname'); ?></dt>
        <dd><?php echo $this->escape($user->firstname ?: '—'); ?></dd>

        <dt class="text-gray-600"><?php echo $this->translate('Lastname'); ?></dt>
        <dd><?php echo $this->escape($user->lastname ?: '—'); ?></dd>

        <dt class="text-gray-600"><?php echo $this->translate('Email'); ?></dt>
        <dd class="break-all">
            <?php echo $this->escape($user->email); ?>
            <?php if ($user->email_verified): ?>
                <span class="ml-1 rounded bg-green-100 px-1.5 py-0.5 text-xs text-green-800"><?php echo $this->translate('verified'); ?></span>
            <?php else: ?>
                <span class="ml-1 rounded bg-amber-100 px-1.5 py-0.5 text-xs text-amber-800"><?php echo $this->translate('not verified'); ?></span>
                <form method="post" action="<?php echo $this->route('user-profile-email-verification'); ?>" class="mt-1">
                    <input type="hidden" name="csrf" value="<?php echo $this->escape($csrf); ?>">
                    <button type="submit" class="cursor-pointer text-xs text-blue-700 underline hover:text-blue-800"><?php echo $this->translate('Send the verification email again'); ?></button>
                </form>
            <?php endif; ?>
        </dd>

        <?php if ($roles): ?>
            <dt class="text-gray-600"><?php echo $this->translate('Roles'); ?></dt>
            <dd><?php echo $this->escape(implode(', ', $roles)); ?></dd>
        <?php endif; ?>

        <?php if ($user->created_at): ?>
            <dt class="text-gray-600"><?php echo $this->translate('Member since'); ?></dt>
            <dd><?php echo $this->escape(date('d/m/Y', $user->created_at)); ?></dd>
        <?php endif; ?>

        <dt class="text-gray-600"><?php echo $this->translate('Two-factor authentication'); ?></dt>
        <dd>
            <?php echo $this->translate($otpEnabled ? 'enabled' : 'disabled'); ?>
            &mdash; <a href="<?php echo $this->route('user-profile-otp'); ?>" class="text-blue-700 underline hover:text-blue-800"><?php echo $this->translate('Manage'); ?></a>
        </dd>
    </dl>

    <p class="mb-4 text-sm"><a href="<?php echo $this->route('user-profile-edit'); ?>" class="text-blue-700 underline hover:text-blue-800"><?php echo $this->translate('Edit my information'); ?></a></p>
    <p class="mb-4 text-sm"><a href="<?php echo $this->route('user-profile-password'); ?>" class="text-blue-700 underline hover:text-blue-800"><?php echo $this->translate('Change my password'); ?></a></p>
    <a href="/signout" class="text-blue-700 underline hover:text-blue-800"><?php echo $this->translate('Sign Out'); ?></a>
</main>
<?php $this->layout()->endBlock(); ?>
