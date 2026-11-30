<?php

declare(strict_types=1);

use TYPO3\CMS\Core\Imaging\IconProvider\BitmapIconProvider;
use TYPO3\CMS\Core\Imaging\IconProvider\SvgIconProvider;

return [
    "mediaflow-module-icon" => [
        "provider" => BitmapIconProvider::class,
        "source" => "EXT:mediaflow/Resources/Public/Icons/Mediaflow Logo 512x512 sharp corners.png",
    ]
];
