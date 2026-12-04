<?php $siteName = $this->authName(); ?>
<?php echo $this->layout()->block('content'); ?>

<?php echo $this->translate("Team {siteName}", ['siteName' => $siteName]); ?>