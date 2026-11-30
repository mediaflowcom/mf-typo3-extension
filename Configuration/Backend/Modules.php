<?php

use Mediaflow\Mediaflow\Controller\MediaflowController;

return [
    "mediaflow_module" => [
        "parent" => "file",
        "position" => ["top"],
        "access" => "user,group,admin",
        "workspaces" => "*",
        "path" => "/module/mediaflow",
        "labels" => [
            "title" => "LLL:EXT:mediaflow/Resources/Private/Language/locallang.xlf:module.title",
            "description" => "LLL:EXT:mediaflow/Resources/Private/Language/locallang.xlf:module.description",
            "shortDescription" => "LLL:EXT:mediaflow/Resources/Private/Language/locallang.xlf:module.shortDescription"
        ],
        "iconIdentifier" => "mediaflow-module-icon",
        "navigationComponentId" => "", // Disable tree navigation component
        "inheritNavigationComponentFromMainModule" => false, // Don't inherit File module's navigation
        "routes" => [
            "_default" => [
                "target" => MediaflowController::class . "::handleRequest",
            ]
        ],
    ]
];

