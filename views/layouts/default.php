<?php
$title = $this->layout()->block('title', $this->authName());
?>
<!DOCTYPE html>
<html lang="<?php echo $this->escape($this->layout()->block('lang', 'en')); ?>">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?php echo $this->escape($title); ?></title>
    <?php echo $this->vite('assets/js/index.js'); ?>
</head>
<body class="flex min-h-screen items-center justify-center bg-gray-100 p-4 font-sans text-gray-900">
    <?php echo $this->layout()->block('content'); ?>
</body>
</html>
