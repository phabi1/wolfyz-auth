<?php
$this->layout()->extend('auth');
$input = 'mb-1 w-full rounded border p-2 focus:border-blue-600 focus:outline-2 focus:outline-blue-600';
$field = function (string $name) use ($errors): string {
    return isset($errors[$name])
        ? '<p id="' . $name . '-error" class="mb-3 text-sm text-red-700">' . $this->escape($errors[$name]) . '</p>'
        : '<div class="mb-3"></div>';
};
// Border colour and ARIA attributes of an input, depending on its error.
$state = fn (string $name) => isset($errors[$name])
    ? 'class="' . $input . ' border-red-700" aria-invalid="true" aria-describedby="' . $name . '-error"'
    : 'class="' . $input . ' border-gray-300"';
?>
<?php $this->layout()->startBlock('title'); ?>
<?php echo $this->translate('Edit my information'); ?>
<?php $this->layout()->endBlock(); ?>
<?php $this->layout()->startBlock('content'); ?>
<main class="w-full max-w-md rounded-lg bg-white p-8 shadow-md">
    <?php if (isset($errors['form'])): ?>
        <p class="mb-4 text-sm text-red-700" role="alert"><?php echo $this->escape($errors['form']); ?></p>
    <?php endif; ?>
    <form method="post" action="<?php echo $this->route('user-profile-edit'); ?>">
        <input type="hidden" name="csrf" value="<?php echo $this->escape($csrf); ?>">

        <label for="firstname" class="mb-1 block text-sm"><?php echo $this->translate('Firstname'); ?></label>
        <input type="text" id="firstname" name="firstname" value="<?php echo $this->escape($firstname); ?>" required maxlength="190" autocomplete="given-name"
            <?php echo $state('firstname'); ?>>
        <?php echo $field('firstname'); ?>

        <label for="lastname" class="mb-1 block text-sm"><?php echo $this->translate('Lastname'); ?></label>
        <input type="text" id="lastname" name="lastname" value="<?php echo $this->escape($lastname); ?>" required maxlength="190" autocomplete="family-name"
            <?php echo $state('lastname'); ?>>
        <?php echo $field('lastname'); ?>

        <label for="email" class="mb-1 block text-sm"><?php echo $this->translate('Email'); ?></label>
        <input type="email" id="email" name="email" value="<?php echo $this->escape($email); ?>" required maxlength="190" autocomplete="email"
            <?php echo $state('email'); ?>>
        <?php echo $field('email'); ?>

        <label for="password" class="mb-1 block text-sm"><?php echo $this->translate('Current password'); ?></label>
        <p class="mb-1 text-xs text-gray-600"><?php echo $this->translate('Required only to change your email.'); ?></p>
        <input type="password" id="password" name="password" autocomplete="current-password"
            <?php echo $state('password'); ?>>
        <?php echo $field('password'); ?>

        <button type="submit"
            class="w-full cursor-pointer rounded bg-blue-600 px-4 py-2.5 text-white hover:bg-blue-700 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-blue-600"><?php echo $this->translate('Save'); ?></button>
    </form>
    <p class="mt-6 text-center text-sm"><a href="<?php echo $this->route('user-profile'); ?>" class="text-blue-700 underline hover:text-blue-800"><?php echo $this->translate('Back to profile'); ?></a></p>
</main>
<?php $this->layout()->endBlock(); ?>
