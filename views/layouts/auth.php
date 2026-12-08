<?php
// The auth server's name is shown here once for every page: the pages only
// give their own title.
$name = $appName;
$title = trim((string) $this->layout()->block('title', ''));
?>
<!DOCTYPE html>
<html lang="<?php echo $this->escape($this->layout()->block('lang', $lang ?? 'fr')); ?>">

<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?php echo $this->escape($title !== '' && $title !== $name ? $title . ' – ' . $name : $name); ?></title>
    <?php echo $this->vite('assets/js/index.js'); ?>
</head>

<body class="flex min-h-screen items-center justify-center bg-gray-100 p-4 font-sans text-gray-900">
    <div class="w-full md:w-100">
        <?php if (!empty($impersonation)): ?>
            <div role="status" class="mb-4 rounded-md border border-amber-300 bg-amber-50 p-3 text-sm text-amber-900">
                <p><?php echo $this->escape($this->translate('You are signed in as {user}, by {impersonator}.', [
                    'user' => $impersonation['user'],
                    'impersonator' => $impersonation['impersonator'],
                ])); ?></p>
                <a href="<?php echo $this->route('auth-impersonate-stop'); ?>" class="font-medium underline hover:text-amber-950"><?php echo $this->translate('Stop the impersonation'); ?></a>
            </div>
        <?php endif; ?>
        <img src="<?php echo $this->asset('img/logo.png'); ?>" alt="<?php echo $this->escape($name); ?>" class="mb-2 mx-auto h-20 w-20">
        <p class="mb-4 text-center text-sm font-medium text-gray-600"><?php echo $this->escape($name); ?></p>
        <?php if ($title !== '' && $title !== $name): ?>
            <h1 class="mb-4 text-center text-2xl font-semibold"><?php echo $this->escape($title); ?></h1>
        <?php endif; ?>
        <?php echo $this->layout()->block('content'); ?>
    </div>
</body>

</html>