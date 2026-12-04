<?php
$this->layout()->extend('default');
$e = fn ($value) => htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
$input = 'mb-1 w-full rounded border p-2 focus:border-blue-600 focus:outline-2 focus:outline-blue-600';
// Border colour and ARIA attributes of an input, depending on its error.
$state = fn (string $name) => isset($errors[$name])
    ? 'class="' . $input . ' border-red-700" aria-invalid="true" aria-describedby="' . $name . '-error"'
    : 'class="' . $input . ' border-gray-300"';
$error = fn (string $name) => isset($errors[$name])
    ? '<p id="' . $name . '-error" class="mb-3 text-sm text-red-700">' . $e($errors[$name]) . '</p>'
    : '<div class="mb-3"></div>';
?>
<?php $this->layout()->startBlock('content'); ?>
<main class="w-full max-w-md rounded-lg bg-white p-8 shadow-md">
    <h1 class="mb-4 text-xl font-semibold"><?php echo $this->translate('Change my password'); ?></h1>
    <?php if (isset($errors['form'])): ?>
        <p class="mb-4 text-sm text-red-700" role="alert"><?php echo $e($errors['form']); ?></p>
    <?php endif; ?>
    <form method="post" action="<?php echo $this->route('user-profile-password'); ?>">
        <input type="hidden" name="csrf" value="<?php echo $e($csrf); ?>">

        <label for="current_password" class="mb-1 block text-sm"><?php echo $this->translate('Current password'); ?></label>
        <input type="password" id="current_password" name="current_password" required autofocus autocomplete="current-password"
            <?php echo $state('current_password'); ?>>
        <?php echo $error('current_password'); ?>

        <label for="password" class="mb-1 block text-sm"><?php echo $this->translate('New password'); ?></label>
        <input type="password" id="password" name="password" required minlength="8" maxlength="72" autocomplete="new-password"
            <?php echo $state('password'); ?>>
        <?php echo $error('password'); ?>

        <label for="password_confirmation" class="mb-1 block text-sm"><?php echo $this->translate('Confirm password'); ?></label>
        <input type="password" id="password_confirmation" name="password_confirmation" required minlength="8" maxlength="72" autocomplete="new-password"
            <?php echo $state('password_confirmation'); ?>>
        <?php echo $error('password_confirmation'); ?>

        <button type="submit"
            class="w-full cursor-pointer rounded bg-blue-600 px-4 py-2.5 text-white hover:bg-blue-700 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-blue-600"><?php echo $this->translate('Change my password'); ?></button>
    </form>
    <p class="mt-6 text-center text-sm"><a href="<?php echo $this->route('user-profile'); ?>" class="text-blue-700 underline hover:text-blue-800"><?php echo $this->translate('Back to profile'); ?></a></p>
</main>
<?php $this->layout()->endBlock(); ?>
