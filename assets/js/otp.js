// One input per digit of an OTP code (views/partials/otp-code.php): typing a
// digit moves to the next input, Backspace to the previous one, and a pasted
// or autofilled code is spread over the inputs.

function setupOtp(fieldset) {
  const inputs = [...fieldset.querySelectorAll('input')];
  const recovery = fieldset.nextElementSibling?.matches('[data-otp-recovery]')
    ? fieldset.nextElementSibling
    : null;

  // Writes the digits from the input at `start`, then focuses the next empty one.
  const fill = (start, text) => {
    const digits = text.replace(/\D/g, '').slice(0, inputs.length - start);
    [...digits].forEach((digit, offset) => {
      inputs[start + offset].value = digit;
    });
    const next = Math.min(start + digits.length, inputs.length - 1);
    inputs[next].focus();
    inputs[next].select();
  };

  const setRequired = (required) => {
    inputs.forEach((input) => {
      input.required = required;
    });
  };
  setRequired(true);

  inputs.forEach((input, index) => {
    input.addEventListener('focus', () => input.select());

    input.addEventListener('input', () => {
      const value = input.value;
      input.value = '';
      if (value.replace(/\D/g, '') === '') {
        return;
      }
      // Several characters: an autofilled code, or a digit typed over a selection.
      fill(index, value.length > 1 && index < inputs.length - 1 ? value : value.slice(-1));
    });

    input.addEventListener('paste', (event) => {
      event.preventDefault();
      fill(index, event.clipboardData?.getData('text') ?? '');
    });

    input.addEventListener('keydown', (event) => {
      if (event.key === 'Backspace' && input.value === '' && index > 0) {
        event.preventDefault();
        inputs[index - 1].value = '';
        inputs[index - 1].focus();
      } else if (event.key === 'ArrowLeft' && index > 0) {
        event.preventDefault();
        inputs[index - 1].focus();
      } else if (event.key === 'ArrowRight' && index < inputs.length - 1) {
        event.preventDefault();
        inputs[index + 1].focus();
      }
    });
  });

  // With a recovery code, the app's code is not needed.
  recovery?.addEventListener('toggle', () => {
    const field = recovery.querySelector('input');
    setRequired(!recovery.open);
    field.required = recovery.open;
    fieldset.disabled = recovery.open;
    (recovery.open ? field : inputs[0]).focus();
  });
}

document.querySelectorAll('[data-otp]').forEach(setupOtp);
