<?php

use Mediaflow\Mediaflow\Controller\AjaxController;

return [
    'mediaflow_import_file' => [
        'path' => '/mediaflow/import-file',
        'methods' => ['POST'],
        'target' => AjaxController::class . '::importFileAction'
    ],
    'mediaflow_import_file_to_field' => [
        'path' => '/mediaflow/import-file-to-field',
        'methods' => ['POST'],
        'target' => AjaxController::class . '::importFileToFieldAction'
    ],
];
