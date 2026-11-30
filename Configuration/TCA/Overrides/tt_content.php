<?php

defined('TYPO3') or die();

/***************
 * Add Content Element: Mediaflow Video
 */
\TYPO3\CMS\Core\Utility\ExtensionManagementUtility::addTcaSelectItem(
    'tt_content',
    'CType',
    [
        'label' => 'LLL:EXT:mediaflow/Resources/Private/Language/locallang_db.xlf:tt_content.CType.mediaflow_video',
        'value' => 'mediaflow_video',
        'icon' => 'content-media',
        'group' => 'special',
        'description' => 'LLL:EXT:mediaflow/Resources/Private/Language/locallang_db.xlf:tt_content.CType.mediaflow_video.description',
    ]
);

// Configure the new content element
$GLOBALS['TCA']['tt_content']['types']['mediaflow_video'] = [
    'showitem' => '
        --div--;LLL:EXT:core/Resources/Private/Language/Form/locallang_tabs.xlf:general,
            --palette--;;general,
            --palette--;;headers,
        --div--;LLL:EXT:mediaflow/Resources/Private/Language/locallang_db.xlf:tt_content.tabs.mediaflow,
            tx_mediaflow_id,
            tx_mediaflow_embed_code,
            tx_mediaflow_embed_method,
            tx_mediaflow_poster,
        --div--;LLL:EXT:frontend/Resources/Private/Language/locallang_ttc.xlf:tabs.appearance,
            --palette--;;frames,
            --palette--;;appearanceLinks,
        --div--;LLL:EXT:core/Resources/Private/Language/Form/locallang_tabs.xlf:language,
            --palette--;;language,
        --div--;LLL:EXT:core/Resources/Private/Language/Form/locallang_tabs.xlf:access,
            --palette--;;hidden,
            --palette--;;access,
        --div--;LLL:EXT:core/Resources/Private/Language/Form/locallang_tabs.xlf:categories,
            categories,
        --div--;LLL:EXT:core/Resources/Private/Language/Form/locallang_tabs.xlf:notes,
            rowDescription,
        --div--;LLL:EXT:core/Resources/Private/Language/Form/locallang_tabs.xlf:extended,
    ',
    'columnsOverrides' => [
        'tx_mediaflow_embed_code' => [
            'config' => [
                'enableRichtext' => false,
            ],
        ],
    ],
];

// Add new fields to tt_content table
$tempColumns = [
    'tx_mediaflow_id' => [
        'exclude' => 0,
        'label' => 'LLL:EXT:mediaflow/Resources/Private/Language/locallang_db.xlf:tt_content.tx_mediaflow_id',
        'config' => [
            'type' => 'user',
            'renderType' => 'mediaflowVideoSelect',
        ],
    ],
    'tx_mediaflow_embed_code' => [
        'exclude' => 0,
        'label' => 'LLL:EXT:mediaflow/Resources/Private/Language/locallang_db.xlf:tt_content.tx_mediaflow_embed_code',
        'config' => [
            'type' => 'text',
            'cols' => 80,
            'rows' => 8,
        ],
    ],
    'tx_mediaflow_embed_method' => [
        'exclude' => 0,
        'label' => 'LLL:EXT:mediaflow/Resources/Private/Language/locallang_db.xlf:tt_content.tx_mediaflow_embed_method',
        'config' => [
            'type' => 'select',
            'renderType' => 'selectSingle',
            'items' => [
                ['label' => 'LLL:EXT:mediaflow/Resources/Private/Language/locallang_db.xlf:tt_content.tx_mediaflow_embed_method.javascript', 'value' => 'javascript'],
                ['label' => 'LLL:EXT:mediaflow/Resources/Private/Language/locallang_db.xlf:tt_content.tx_mediaflow_embed_method.iframe', 'value' => 'iframe'],
            ],
        ],
    ],
    'tx_mediaflow_poster' => [
        'exclude' => 0,
        'label' => 'LLL:EXT:mediaflow/Resources/Private/Language/locallang_db.xlf:tt_content.tx_mediaflow_poster',
        'config' => [
            'type' => 'link',
        ],
    ],
];

\TYPO3\CMS\Core\Utility\ExtensionManagementUtility::addTCAcolumns('tt_content', $tempColumns);
