<?php

$EM_CONF[$_EXTKEY] = [
    'title' => 'Mediaflow',
    'description' => 'Integration of the Mediaflow image/video database (DAM) into the TYPO3 CMS.',
    'category' => 'be',
    'constraints' => [
        'depends' => [
            'php' => '8.2.0-8.99.99',
            'typo3' => '13.4.0-13.4.99',
            'fluid_styled_content' => '13.4.0-13.4.99',
            'frontend' => '13.4.0-13.4.99',
        ],
        'conflicts' => [
        ],
        'suggests' => [
        ],
    ],
    'autoload' => [
        'psr-4' => [
            'Mediaflow\\Mediaflow\\' => 'Classes',
        ],
    ],
    'state' => 'stable',
    'author' => 'Mediaflow',
    'author_email' => 'professional-services@mediaflow.com',
    'author_company' => 'Mediaflow Europe AB',
    'version' => '1.0.0',
];
