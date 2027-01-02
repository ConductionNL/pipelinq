<?php

use OCP\Util;

$appId = OCA\Pipelinq\AppInfo\Application::APP_ID;
// Load the shared webpack chunks before the settings entry chunk — see the
// comment in templates/index.php for why all three are required.
Util::addScript($appId, $appId . '-shared-vendor');
Util::addScript($appId, $appId . '-shared-nc-vue');
// nextcloud-vue's stylesheet, copied to css/ by the build (webpack.config.js).
Util::addStyle($appId, 'nextcloud-vue');
// The bundles' own component styles, extracted to css/ by the build.
Util::addStyle($appId, $appId . '-shared-nc-vue');
Util::addStyle($appId, $appId . '-adminSettings');
Util::addScript($appId, $appId . '-settings');
?>
<div id="pipelinq-settings" data-config="<?php p($_['config'] ?? '{}'); ?>"></div>
