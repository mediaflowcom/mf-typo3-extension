<?php

use TYPO3\CMS\Core\Utility\ExtensionManagementUtility;

defined('TYPO3') or die();

// Add Mediaflow ID field to sys_file_metadata
ExtensionManagementUtility::addTCAcolumns(
    'sys_file_metadata',
    [
        'tx_mediaflow_id' => [
            'exclude' => 1,
            'label' => 'LLL:EXT:mediaflow/Resources/Private/Language/locallang_db.xlf:sys_file_metadata.tx_mediaflow_id',
            'config' => [
                'type' => 'number',
                'readOnly' => true,
            ],
        ],
    ]
);

// Add to showitem for all types
ExtensionManagementUtility::addToAllTCAtypes(
    'sys_file_metadata',
    'tx_mediaflow_id'
);
