<?php
/**
 * One input per digit of the code from the authenticator app, posted as code[].
 * assets/js/otp.js moves the focus, spreads a pasted or autofilled code and
 * makes the digits required; without JS the inputs still work.
 *
 * @var string $id        prefix of the inputs' ids
 * @var bool   $autofocus focus the first digit
 * @var bool   $recovery  also offer a recovery code field (recovery_code)
 */
$autofocus = !empty($autofocus);
$recovery = !empty($recovery);
$length = \App\Auth\Otp\Totp::DIGITS;
?>
<fieldset class="mb-4 min-w-0" data-otp>
    <legend class="mb-1 block text-sm"><?php echo $this->translate('Code'); ?></legend>
    <div class="flex gap-2">
        <?php for ($i = 0; $i < $length; $i++): ?>
            <input type="text" id="<?php echo $this->escape($id . '-' . $i); ?>" name="code[]" size="1" inputmode="numeric"
                autocomplete="<?php echo $i === 0 ? 'one-time-code' : 'off'; ?>"<?php echo $i === 0 && $autofocus ? ' autofocus' : ''; ?>
                aria-label="<?php echo $this->escape($this->translate('Digit {position} of {count}', ['position' => $i + 1, 'count' => $length])); ?>"
                class="h-12 min-w-0 flex-1 rounded border border-gray-300 text-center font-mono text-xl focus:border-blue-600 focus:outline-2 focus:outline-blue-600">
        <?php endfor; ?>
    </div>
</fieldset>
<?php if ($recovery): ?>
    <details class="mb-4" data-otp-recovery>
        <summary class="cursor-pointer text-sm text-blue-700 underline hover:text-blue-800"><?php echo $this->translate('Use a recovery code'); ?></summary>
        <label for="<?php echo $this->escape($id . '-recovery'); ?>" class="mt-2 mb-1 block text-sm"><?php echo $this->translate('Recovery code'); ?></label>
        <input type="text" id="<?php echo $this->escape($id . '-recovery'); ?>" name="recovery_code" autocomplete="off" maxlength="16"
            class="w-full rounded border border-gray-300 p-2 font-mono focus:border-blue-600 focus:outline-2 focus:outline-blue-600">
    </details>
<?php endif; ?>
