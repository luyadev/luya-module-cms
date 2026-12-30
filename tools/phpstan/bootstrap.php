<?php

/**
 * PHPStan bootstrap file.
 *
 * Loads the LUYA Yii wrapper the same way as \luya\base\Boot::includeYii() does, so that
 * `Yii::$app` is resolved to the LUYA application classes.
 */

defined('LUYA_YII_VENDOR') || define('LUYA_YII_VENDOR', dirname(__DIR__, 2) . '/vendor/yiisoft/yii2');

require_once LUYA_YII_VENDOR . '/BaseYii.php';
require_once dirname(__DIR__, 2) . '/vendor/luyadev/luya-core/Yii.php';

// defined by the PHPUnit configuration
defined('DB_DSN') || define('DB_DSN', '');
defined('DB_USER') || define('DB_USER', '');
defined('DB_PASS') || define('DB_PASS', '');
