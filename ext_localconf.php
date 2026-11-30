<?php

defined('TYPO3') or die('Access denied.');

// Register custom FormEngine element for Mediaflow video selection
$GLOBALS['TYPO3_CONF_VARS']['SYS']['formEngine']['nodeRegistry'][1640097597] = [
    'nodeName' => 'mediaflowVideoSelect',
    'priority' => 30,
    'class' => \Mediaflow\Mediaflow\FormEngine\MediaflowVideoSelectElement::class,
];

// Add TypoScript configuration
\TYPO3\CMS\Core\Utility\ExtensionManagementUtility::addTypoScriptSetup('
    @import "EXT:mediaflow/Configuration/TypoScript/setup.typoscript"
');

// Register AJAX routes
$GLOBALS['TYPO3_CONF_VARS']['BE']['routing']['routes'][] = 'EXT:mediaflow/Configuration/Backend/AjaxRoutes.php';

// Register DataHandler hooks for file reference tracking
$GLOBALS['TYPO3_CONF_VARS']['SC_OPTIONS']['t3lib/class.t3lib_tcemain.php']['processCmdmapClass']['mediaflow'] = 
    \Mediaflow\Mediaflow\EventListener\FileReferenceEventListener::class;
$GLOBALS['TYPO3_CONF_VARS']['SC_OPTIONS']['t3lib/class.t3lib_tcemain.php']['processDatamapClass']['mediaflow'] = 
    \Mediaflow\Mediaflow\EventListener\FileReferenceEventListener::class;
