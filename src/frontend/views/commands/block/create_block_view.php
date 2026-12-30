<?php
/**
 * @var string $blockClassName
 * @var array $phpdoc
 * @var string $luyaText
 */

echo "<?php\n";
?>
/**
 * View file for block: <?= $blockClassName; ?> 
 *
 * <?= $luyaText; ?> 
 *
<?php foreach ($phpdoc as $doc): ?>
 * @param <?= $doc; ?>

<?php endforeach; ?>
 *
 * @var \luya\cms\base\PhpBlockView $this
 */
?>
