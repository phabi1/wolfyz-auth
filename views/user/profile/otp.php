<?php
$this->layout()->extend('auth');
?>
<?php $this->layout()->startBlock('title'); ?>
<?php echo $this->translate('Two-factor authentication'); ?>
<?php $this->layout()->endBlock(); ?>
<?php $this->layout()->startBlock('content'); ?>
<main class="w-full max-w-md rounded-lg bg-white p-8 shadow-md">
    <?php if ($error): ?>
        <p class="mb-4 text-sm text-red-700" role="alert"><?php echo $this->escape($error); ?></p>
    <?php endif; ?>
    <?php if ($message): ?>
        <p class="mb-4 text-sm text-green-700" role="status"><?php echo $this->escape($message); ?></p>
    <?php endif; ?>

    <?php if ($recoveryCodes): ?>
        <section class="mb-6 rounded border border-amber-300 bg-amber-50 p-4">
            <h2 class="mb-2 font-semibold"><?php echo $this->translate('Recovery codes'); ?></h2>
            <p class="mb-3 text-sm"><?php echo $this->translate('Keep these codes in a safe place. Each one can be used once to sign in if you lose access to your authenticator app. They will not be shown again.'); ?></p>
            <ul class="grid grid-cols-2 gap-1 font-mono text-sm">
                <?php foreach ($recoveryCodes as $recoveryCode): ?>
                    <li><?php echo $this->escape($recoveryCode); ?></li>
                <?php endforeach; ?>
            </ul>
        </section>
    <?php endif; ?>

    <?php if ($enabled): ?>
        <p class="mb-2 text-sm"><?php echo $this->translate('Two-factor authentication is enabled: a code from your authenticator app is required at each sign-in.'); ?></p>
        <p class="mb-6 text-sm text-gray-700"><?php echo $this->translate('Remaining recovery codes: {count}', ['count' => $remainingRecoveryCodes]); ?></p>

        <form method="post" action="<?php echo $this->route('user-profile-otp'); ?>" class="mb-6">
            <h2 class="mb-2 font-semibold"><?php echo $this->translate('Generate new recovery codes'); ?></h2>
            <input type="hidden" name="csrf" value="<?php echo $this->escape($csrf); ?>">
            <input type="hidden" name="action" value="regenerate">
            <label for="regenerate-password" class="mb-1 block text-sm"><?php echo $this->translate('Password'); ?></label>
            <input type="password" id="regenerate-password" name="password" required autocomplete="current-password"
                class="mb-4 w-full rounded border border-gray-300 p-2 focus:border-blue-600 focus:outline-2 focus:outline-blue-600">
            <button type="submit" class="w-full cursor-pointer rounded bg-blue-600 px-4 py-2.5 text-white hover:bg-blue-700 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-blue-600"><?php echo $this->translate('Generate new recovery codes'); ?></button>
        </form>

        <form method="post" action="<?php echo $this->route('user-profile-otp'); ?>">
            <h2 class="mb-2 font-semibold"><?php echo $this->translate('Disable two-factor authentication'); ?></h2>
            <input type="hidden" name="csrf" value="<?php echo $this->escape($csrf); ?>">
            <input type="hidden" name="action" value="disable">
            <label for="disable-password" class="mb-1 block text-sm"><?php echo $this->translate('Password'); ?></label>
            <input type="password" id="disable-password" name="password" required autocomplete="current-password"
                class="mb-4 w-full rounded border border-gray-300 p-2 focus:border-blue-600 focus:outline-2 focus:outline-blue-600">
            <label for="disable-code" class="mb-1 block text-sm"><?php echo $this->translate('Code'); ?></label>
            <input type="text" id="disable-code" name="code" required autocomplete="one-time-code" maxlength="16"
                class="mb-4 w-full rounded border border-gray-300 p-2 focus:border-blue-600 focus:outline-2 focus:outline-blue-600">
            <button type="submit"
                class="w-full cursor-pointer rounded bg-red-600 px-4 py-2.5 text-white hover:bg-red-700 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-red-600"><?php echo $this->translate('Disable'); ?></button>
        </form>
    <?php elseif ($setupSecret !== null): ?>
        <ol class="mb-4 list-decimal pl-5 text-sm">
            <li><?php echo $this->translate('Scan this QR code with your authenticator app (Google Authenticator, Microsoft Authenticator, Aegis, 2FAS…).'); ?></li>
            <li><?php echo $this->translate('Enter the 6-digit code it shows to confirm.'); ?></li>
        </ol>
        <div class="mb-4 flex justify-center"><?php echo $qrCode; ?></div>
        <p class="mb-4 text-sm text-gray-700"><?php echo $this->translate('Or enter this key manually:'); ?>
            <code class="block break-all font-mono"><?php echo $this->escape(trim(chunk_split($setupSecret, 4, ' '))); ?></code></p>
        <form method="post" action="<?php echo $this->route('user-profile-otp'); ?>" class="mb-4">
            <input type="hidden" name="csrf" value="<?php echo $this->escape($csrf); ?>">
            <input type="hidden" name="action" value="confirm">
            <label for="code" class="mb-1 block text-sm"><?php echo $this->translate('Code'); ?></label>
            <input type="text" id="code" name="code" required autofocus autocomplete="one-time-code" inputmode="numeric" maxlength="7"
                class="mb-4 w-full rounded border border-gray-300 p-2 focus:border-blue-600 focus:outline-2 focus:outline-blue-600">
            <button type="submit" class="w-full cursor-pointer rounded bg-blue-600 px-4 py-2.5 text-white hover:bg-blue-700 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-blue-600"><?php echo $this->translate('Enable'); ?></button>
        </form>
        <form method="post" action="<?php echo $this->route('user-profile-otp'); ?>" class="text-center">
            <input type="hidden" name="csrf" value="<?php echo $this->escape($csrf); ?>">
            <input type="hidden" name="action" value="cancel">
            <button type="submit" class="cursor-pointer text-sm text-blue-700 underline hover:text-blue-800"><?php echo $this->translate('Cancel'); ?></button>
        </form>
    <?php else: ?>
        <p class="mb-4 text-sm"><?php echo $this->translate('Protect your account with a code generated by an app on your phone, asked in addition to your password at each sign-in.'); ?></p>
        <form method="post" action="<?php echo $this->route('user-profile-otp'); ?>">
            <input type="hidden" name="csrf" value="<?php echo $this->escape($csrf); ?>">
            <input type="hidden" name="action" value="start">
            <button type="submit" class="w-full cursor-pointer rounded bg-blue-600 px-4 py-2.5 text-white hover:bg-blue-700 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-blue-600"><?php echo $this->translate('Enable two-factor authentication'); ?></button>
        </form>
    <?php endif; ?>

    <p class="mt-6 text-center text-sm"><a href="<?php echo $this->route('user-profile'); ?>" class="text-blue-700 underline hover:text-blue-800"><?php echo $this->translate('Back to profile'); ?></a></p>
</main>
<?php $this->layout()->endBlock(); ?>
