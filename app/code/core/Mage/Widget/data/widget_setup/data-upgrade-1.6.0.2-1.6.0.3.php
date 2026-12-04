<?php

/**
 * @copyright  For copyright and license information, read the COPYING.txt file.
 * @link       /COPYING.txt
 * @license    Open Software License (OSL 3.0)
 * @package    Mage_Widget
 */

/**
 * Remove the parameters their widget type does not declare in widget.xml from stored widget
 * instances, and rebuild their storefront layout updates without them.
 *
 * Saving a widget instance now keeps only the parameters its type declares, and only those reach
 * the widget block. Instances saved before may still hold other parameters, which their layout
 * updates pass to the block. The layout updates keep their ids, handles, sort orders, store links,
 * block names, templates and declared parameters.
 *
 * Each change is written to var/log/widget_instance_cleanup.log before it is made, with the
 * previous parameters or layout update XML, so it can be reviewed. Instances whose type is not
 * declared are left as they are; they cannot be saved and have no layout updates (see the 1.6.0.2
 * data upgrade).
 */

use Monolog\Level;

if (!isset($this) || !$this instanceof Mage_Core_Model_Resource_Setup) {
    return;
}

$installer = $this;
$installer->startSetup();

// Read the widget declarations of the modules enabled now, not a list cached before this upgrade
Mage::app()->removeCache('widget_config');
Mage::getSingleton('widget/widget')->resetDeclaredTypes();

$log = static function (string $message): void {
    Mage::log($message, Level::Warning, 'widget_instance_cleanup.log', true);
};
// Encoded: stored parameters and XML may contain quotes, markup or line breaks
$encode = static fn(mixed $data): string => json_encode(
    $data,
    JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE | JSON_THROW_ON_ERROR,
);

/** @var Mage_Widget_Model_Resource_Widget_Instance $resource */
$resource = Mage::getResourceSingleton('widget/widget_instance');

$resource->removeUndeclaredInstanceParameters(static function (array $updates) use ($log, $encode): void {
    foreach ($updates as $update) {
        $log(sprintf(
            'Removing parameters %s from widget instance #%d (type %s): its type does not declare them in widget.xml, so the widget form never shows them. Previous parameters: %s',
            $encode($update['removed']),
            $update['instance_id'],
            $encode($update['type']),
            $encode($update['widget_parameters']),
        ));
    }
});

$resource->rebuildLayoutUpdatesWithUndeclaredParameters(static function (array $updates) use ($log, $encode): void {
    foreach ($updates as $update) {
        $log(sprintf(
            'Rebuilding layout update #%d of widget instance #%d (type %s) without the parameters %s, which its type does not declare in widget.xml. Previous layout update XML: %s',
            $update['layout_update_id'],
            $update['instance_id'],
            $encode($update['type']),
            $encode($update['removed']),
            $encode($update['xml']),
        ));
    }
});

// Clean (not just invalidate) the caches that hold widget layout, so the rebuilt updates are used now.
// This runs every time: a rerun after a run that stopped part way changes nothing, but its changes may not be cached yet.
$config = Mage::getConfig();
$cacheTypes = $config instanceof Mage_Core_Model_Config
    ? $config->getNode(Mage_Widget_Model_Widget_Instance::XML_NODE_RELATED_CACHE)
    : false;
if ($cacheTypes instanceof Mage_Core_Model_Config_Element) {
    $cacheTypes = $cacheTypes->asArray();
    foreach (is_array($cacheTypes) ? array_keys($cacheTypes) : [] as $cacheType) {
        Mage::app()->getCacheInstance()->cleanType($cacheType);
    }
}

$installer->endSetup();
